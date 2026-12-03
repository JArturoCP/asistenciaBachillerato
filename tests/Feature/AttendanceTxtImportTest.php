<?php

use App\Models\Asistencia;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

test('el admin importa por fecha, conserva los horarios y puede repetir la carga', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    $this->actingAs($admin);
    $group = Grupo::create(['codigo_grupo' => 'G-1-1', 'grado' => '1', 'turno' => 'matutino', 'ciclo_escolar' => '2026-2027']);
    $students = User::factory()->count(3)->create(['role' => 'student'])
        ->map(fn (User $user) => Estudiante::create(['user_id' => $user->id, 'grupo_id' => $group->id]));
    $date = now('America/Mexico_City')->subDay()->toDateString();
    Asistencia::create(['estudiante_id' => $students[1]->id, 'fecha' => $date, 'estado' => 'falta']);
    Asistencia::create(['estudiante_id' => $students[2]->id, 'fecha' => $date, 'estado' => 'retardo', 'hora_entrada' => '08:40:00']);
    $text = "\xEF\xBB\xBF".strtoupper($students[0]->uuid)."\r\n".$students[1]->uuid."\n"
        .$students[2]->uuid."\n".$students[0]->uuid."\n".Str::uuid();
    $index = route('admin.attendance.txt.index');
    $store = route('admin.attendance.txt.store');

    $this->get($index)->assertOk()->assertSee('Importar asistencia TXT')
        ->assertSee('value="'.now('America/Mexico_City')->toDateString().'"', false);
    $post = fn () => $this->post($store, [
        'fecha' => $date, 'archivo' => UploadedFile::fake()->createWithContent('asistencia.txt', $text),
    ]);
    $post()->assertRedirect($index)->assertSessionHas('attendanceTxtResult.created', 1)
        ->assertSessionHas('attendanceTxtResult.updated', 1)->assertSessionHas('attendanceTxtResult.duplicates', 1)
        ->assertSessionHas('attendanceTxtResult.unmatched', 1);
    $this->assertDatabaseHas('asistencias', ['estudiante_id' => $students[0]->id, 'estado' => 'presente', 'hora_entrada' => null]);
    $this->assertDatabaseHas('asistencias', ['estudiante_id' => $students[1]->id, 'estado' => 'presente']);
    $this->assertDatabaseHas('asistencias', ['estudiante_id' => $students[2]->id, 'estado' => 'retardo', 'hora_entrada' => '08:40:00']);
    expect(Asistencia::whereDate('fecha', $date)->count())->toBe(3);
    $post()->assertRedirect($index)->assertSessionHas('attendanceTxtResult.unchanged', 3);
    $this->assertDatabaseCount('asistencias', 3);
});

test('el kiosco completa la entrada sin duplicar una asistencia importada', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    $group = Grupo::create(['codigo_grupo' => 'G-1-1', 'grado' => '1', 'turno' => 'matutino', 'ciclo_escolar' => '2026-2027']);
    $student = Estudiante::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'grupo_id' => $group->id]);
    $this->actingAs($admin)->post(route('admin.attendance.txt.store'), [
        'fecha' => now('America/Mexico_City')->toDateString(),
        'archivo' => UploadedFile::fake()->createWithContent('asistencia.txt', $student->uuid),
    ])->assertSessionHasNoErrors();

    $this->postJson(route('scan.process'), ['qr_code' => $student->uuid, 'scan_method' => 'qr_usb'])
        ->assertOk()->assertJsonPath('attendance.type', 'checkin');
    $this->assertDatabaseCount('asistencias', 1);
    expect(Asistencia::firstOrFail()->hora_entrada)->not->toBeNull();
});

test('el módulo rechaza un archivo mal formado y está reservado al rol admin', function () {
    $index = route('admin.attendance.txt.index');
    $store = route('admin.attendance.txt.store');
    $this->actingAs(User::factory()->create(['role' => 'superadmin', 'is_approved' => true]))
        ->get($index)->assertForbidden();
    $this->post($store)->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]))
        ->from($index)->post($store, [
            'fecha' => now('America/Mexico_City')->toDateString(),
            'archivo' => UploadedFile::fake()->createWithContent('asistencia.txt', Str::uuid()."\nmalformado"),
        ])->assertRedirect($index)->assertSessionHasErrors('archivo');
    $this->assertDatabaseCount('asistencias', 0);
});

test('el admin descarga un TXT importable con los códigos de los alumnos activos del grupo elegido', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
    $group = Grupo::create(['codigo_grupo' => 'G-1-1', 'grado' => '1', 'turno' => 'matutino', 'ciclo_escolar' => '2026-2027']);
    $other = Grupo::create(['codigo_grupo' => 'G-1-2', 'grado' => '1', 'turno' => 'matutino', 'ciclo_escolar' => '2026-2027']);
    $student = Estudiante::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'grupo_id' => $group->id]);
    Estudiante::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'grupo_id' => $group->id, 'is_active' => false]);
    Estudiante::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'grupo_id' => $other->id]);
    $download = route('admin.attendance.txt.download', ['grupo_id' => $group->id]);

    $this->actingAs(User::factory()->create(['role' => 'superadmin', 'is_approved' => true]))->get($download)->assertForbidden();
    $response = $this->actingAs($admin)->get($download)->assertOk()
        ->assertDownload('credenciales-grupo-G-1-1.txt')->assertHeaderContains('Cache-Control', 'no-store');
    expect($response->streamedContent())->toBe($student->uuid."\n");
    $this->assertDatabaseCount('asistencias', 0);
});
