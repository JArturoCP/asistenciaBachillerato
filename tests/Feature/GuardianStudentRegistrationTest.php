<?php

use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->group = Grupo::create([
        'codigo_grupo' => 'G-1-1',
        'grado' => '1',
        'turno' => 'matutino',
        'ciclo_escolar' => '2026-2027',
    ]);
    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));

    $this->registration = [
        'form_modal_id' => 'modalCreateGuardian',
        'nombre' => 'Mariana',
        'apellido_paterno' => 'López',
        'email' => 'mariana.lopez@example.test',
        'relationship' => 'madre',
        'password' => 'UnaClaveDePrueba',
        'students' => [[
            'nombre' => 'Valeria',
            'apellido_paterno' => 'García',
            'apellido_materno' => 'López',
            'group_id' => $this->group->id,
        ]],
        'consent_accepted' => '1',
    ];
});

test('el modal permite registrar y vincular al tutor y al alumno con consentimiento', function () {
    $this->get(route('admin.guardians.index'))
        ->assertOk()
        ->assertSee('Registrar tutor y alumno')
        ->assertSee('Agregar otro alumno')
        ->assertSee('Comunidad escolar')
        ->assertSee('aria-current="page"', false)
        ->assertSee($this->group->nombre_visible);

    $matricula = Estudiante::generateNextMatricula($this->group);

    $this->post(route('admin.guardians.store'), $this->registration)
        ->assertRedirect(route('admin.guardians.index'))
        ->assertSessionHasNoErrors();

    $student = Estudiante::where('matricula', $matricula)->firstOrFail();
    $user = User::where('email', $this->registration['email'])->firstOrFail();
    $guardian = $user->tutor()->firstOrFail();

    expect($student->user->nombre_completo)->toBe('Valeria García López')
        ->and($student->grupo_id)->toBe($this->group->id)
        ->and($guardian->parentesco)->toBe('madre')
        ->and(Hash::check($this->registration['password'], $user->password))->toBeTrue();

    $this->assertDatabaseHas('estudiante_tutor', ['estudiante_id' => $student->id, 'tutor_id' => $guardian->id]);
    $this->assertDatabaseHas('consentimientos', [
        'estudiante_id' => $student->id,
        'tutor_id' => $guardian->id,
        'aceptado' => true,
    ]);
});

test('el alta inválida vuelve a abrir el modal en español sin guardar registros', function () {
    $this->group->delete();
    $index = route('admin.guardians.index');

    $this->from($index)
        ->post(route('admin.guardians.store'), array_replace($this->registration, [
            'students' => [array_replace($this->registration['students'][0], ['nombre' => ''])],
            'consent_accepted' => '0',
        ]))
        ->assertRedirect($index)
        ->assertSessionHasErrors([
            'students.0.nombre' => 'El campo nombre del alumno es obligatorio.',
            'students.0.group_id' => 'El grupo seleccionado ya no está disponible.',
            'consent_accepted' => 'Confirme que el tutor otorgó su consentimiento.',
        ])
        ->assertSessionHasInput('form_modal_id', 'modalCreateGuardian')
        ->assertSessionMissing('_old_input.password');

    $this->get($index)->assertOk()->assertSee('El grupo seleccionado ya no está disponible.');
    $this->assertDatabaseMissing('users', ['email' => $this->registration['email']]);
    $this->assertDatabaseCount('estudiantes', 0);
    $this->assertDatabaseCount('tutores', 0);
    $this->assertDatabaseCount('estudiante_tutor', 0);
    $this->assertDatabaseCount('consentimientos', 0);
});

test('el mismo tutor queda vinculado a varios alumnos y las matrículas automáticas respetan las manuales', function () {
    $reserved = Estudiante::generateNextMatricula($this->group);
    $this->registration['students'][2] = [
        'nombre' => 'Andrés',
        'apellido_paterno' => 'García',
        'apellido_materno' => 'López',
        'group_id' => $this->group->id,
        'matricula' => $reserved,
    ];
    $this->registration['students'][3] = [
        'nombre' => 'Mónica',
        'apellido_paterno' => 'García',
        'apellido_materno' => 'López',
        'group_id' => $this->group->id,
    ];

    $this->post(route('admin.guardians.store'), $this->registration)
        ->assertRedirect(route('admin.guardians.index'))
        ->assertSessionHasNoErrors();

    $guardian = User::where('email', $this->registration['email'])->firstOrFail()->tutor;
    expect($guardian->estudiantes()->count())->toBe(3)
        ->and($guardian->estudiantes()->where('matricula', $reserved)->firstOrFail()->user->nombre)->toBe('Andrés')
        ->and($guardian->consentimientos()->where('aceptado', true)->count())->toBe(3);
});

test('las matrículas repetidas señalan ambos alumnos y conservan las filas del modal', function () {
    $this->registration['students'][0]['matricula'] = 'ESC-PRUEBA';
    $this->registration['students'][2] = array_replace($this->registration['students'][0], [
        'nombre' => 'Andrés',
        'matricula' => 'esc-prueba',
    ]);
    $index = route('admin.guardians.index');

    $this->from($index)->post(route('admin.guardians.store'), $this->registration)
        ->assertRedirect($index)
        ->assertSessionHasErrors([
            'students.0.matricula' => 'Cada alumno debe tener una matrícula diferente.',
            'students.2.matricula' => 'Cada alumno debe tener una matrícula diferente.',
        ]);

    $this->get($index)->assertOk()->assertSee('students[2][matricula]')->assertSee('Andrés');
    $this->assertDatabaseCount('estudiantes', 0);
    $this->assertDatabaseCount('tutores', 0);
});
