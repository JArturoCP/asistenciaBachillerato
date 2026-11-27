<?php

use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

test('un administrador restablece únicamente las contraseñas de tutores seleccionados', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    $users = User::factory()->count(3)->create([
        'role' => 'parent', 'is_approved' => true, 'password' => 'Anterior112',
    ]);
    $guardians = $users->map(fn (User $user) => Tutor::create(['user_id' => $user->id]));
    $index = route('admin.guardians.index');
    $action = route('admin.guardians.resetPasswords');

    $this->actingAs($users[0])->post($action, ['guardian_ids' => [$guardians[1]->id]])->assertForbidden();

    $this->actingAs($admin)->get($index)->assertOk()->assertSee('Restablecer contraseñas');
    $this->from($index)->post($action, ['guardian_ids' => [$guardians[0]->id, 999999]])
        ->assertRedirect($index)->assertSessionHasErrors('guardian_ids');
    expect(Hash::check('Anterior112', $users[0]->fresh()->password))->toBeTrue();

    $this->post($action, ['guardian_ids' => $guardians->take(2)->modelKeys()])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    expect(Hash::check('sigo_112', $users[0]->fresh()->password))->toBeTrue()
        ->and(Hash::check('sigo_112', $users[1]->fresh()->password))->toBeTrue()
        ->and(Hash::check('Anterior112', $users[2]->fresh()->password))->toBeTrue();
});

test('el CSV aplica los valores iniciales a tutores nuevos y conserva los de tutores existentes', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    $group = Grupo::create(['codigo_grupo' => 'G-1-1', 'grado' => '1', 'turno' => 'matutino', 'ciclo_escolar' => '2026-2027']);
    $existing = User::factory()->create([
        'nombre' => 'Elena', 'apellido_paterno' => 'García', 'apellido_materno' => null,
        'email' => 'elena@example.test', 'role' => 'parent', 'password' => 'Anterior112',
    ]);
    $existingTutor = Tutor::create([
        'user_id' => $existing->id, 'parentesco' => 'madre',
        'alertas_correo_activadas' => false, 'alertas_whatsapp_activadas' => false,
    ]);
    foreach (['Daniela', 'Renata'] as $name) {
        $student = User::factory()->create([
            'nombre' => $name, 'apellido_paterno' => 'García', 'apellido_materno' => null, 'role' => 'student',
        ]);
        Estudiante::create(['user_id' => $student->id, 'matricula' => 'G-'.$name, 'grupo_id' => $group->id]);
    }

    $path = 'imports/student_tutors/prueba.csv';
    Storage::disk('local')->put($path, implode("\n", [
        'matricula,nombre,apellido_paterno,grupo,tutor_nombre,tutor_apellido_paterno,tutor_parentesco,tutor_email',
        'G-Daniela,Daniela,García,G-1-1,Héctor,García,padre,hector@example.test',
        'G-Renata,Renata,García,G-1-1,Elena,García,madre,elena@example.test',
    ]));
    $this->actingAs($admin)->withSession(['student_tutor_import' => ['path' => $path, 'at' => time(), 'owner' => $admin->id]])
        ->post(route('admin.students.tutors-import.commit'))->assertRedirect();

    $newUser = User::where('email', 'hector@example.test')->firstOrFail();
    $newTutor = $newUser->tutor;
    $existingTutor->refresh();
    expect(Hash::check('sigo_112', $newUser->password))->toBeTrue()
        ->and(Hash::check('Anterior112', $existing->fresh()->password))->toBeTrue()
        ->and($newTutor->alertas_correo_activadas)->toBeTrue()
        ->and($newTutor->alertas_whatsapp_activadas)->toBeTrue()
        ->and($existingTutor->alertas_correo_activadas)->toBeFalse()
        ->and($existingTutor->alertas_whatsapp_activadas)->toBeFalse();
    $this->assertDatabaseCount('consentimientos', 0);
});
