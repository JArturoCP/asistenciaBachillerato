<?php

use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Tutor;
use App\Models\User;

test('el administrador cambia en lote los consentimientos de los alumnos vinculados', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));
    $group = Grupo::create(['codigo_grupo' => 'G-1-1', 'grado' => '1', 'turno' => 'matutino', 'ciclo_escolar' => '2026-2027']);
    $guardians = User::factory()->count(3)->create(['role' => 'parent', 'is_approved' => true])
        ->map(fn (User $user) => Tutor::create(['user_id' => $user->id]));
    foreach ([0, 0, 1, 2] as $index => $guardianIndex) {
        $student = Estudiante::create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'grupo_id' => $group->id,
            'matricula' => 'PRUEBA-'.($index + 1),
        ]);
        $guardians[$guardianIndex]->estudiantes()->attach($student);
    }

    $index = route('admin.guardians.index');
    $action = route('admin.guardians.updateConsentStatus');
    $selection = ['guardian_ids' => [$guardians[0]->id, $guardians[1]->id]];
    $this->get($index)->assertOk()->assertSee('Cambiar estado de consentimiento');
    $this->from($index)->post($action, $selection + ['consent_status' => 'accepted'])
        ->assertSessionHasErrors('consent_confirmed');
    $this->assertDatabaseCount('consentimientos', 0);

    $this->post($action, $selection + ['consent_status' => 'accepted', 'consent_confirmed' => '1'])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('consentimientos', 3);
    expect($guardians[0]->consentimientos()->whereNull('fecha_revocado')->count())->toBe(2)
        ->and($guardians[2]->consentimientos()->count())->toBe(0);
    $this->get($index)->assertOk()->assertSee('Aceptado (');

    $this->post($action, ['guardian_ids' => [$guardians[0]->id], 'consent_status' => 'pending'])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    expect($guardians[0]->consentimientos()->whereNotNull('fecha_revocado')->count())->toBe(2)
        ->and($guardians[1]->consentimientos()->whereNull('fecha_revocado')->count())->toBe(1);

    $this->post($action, $selection + ['consent_status' => 'accepted', 'consent_confirmed' => '1'])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('consentimientos', 5);
});

test('un tutor no puede cambiar el consentimiento desde la ruta administrativa', function () {
    $user = User::factory()->create(['role' => 'parent', 'is_approved' => true]);
    $guardian = Tutor::create(['user_id' => $user->id]);

    $this->actingAs($user)->post(route('admin.guardians.updateConsentStatus'), [
        'guardian_ids' => [$guardian->id], 'consent_status' => 'pending',
    ])->assertForbidden();
});
