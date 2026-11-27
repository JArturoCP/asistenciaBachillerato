<?php

use App\Models\Tutor;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('el tutor con contraseña predeterminada debe reemplazarla antes de acceder al portal', function () {
    $user = User::factory()->create([
        'role' => 'parent',
        'is_approved' => true,
        'password' => Tutor::DEFAULT_PASSWORD,
    ]);
    Tutor::create(['user_id' => $user->id]);
    $initial = route('password.initial.show');
    $dashboard = route('parent.dashboard');

    $this->post(route('login'), ['email' => $user->email, 'password' => Tutor::DEFAULT_PASSWORD])
        ->assertRedirect($initial);
    $this->get($initial)->assertOk()
        ->assertSee('Cambio de contraseña obligatorio')
        ->assertDontSee('data-bs-dismiss="modal"', false);
    $this->get($dashboard)->assertRedirect($initial);
    $this->get(route('profile.edit'))->assertRedirect($initial);
    $this->postJson(route('parent.alerts.update'))->assertStatus(423);

    $this->from($initial)->put(route('password.initial.update'), [
        'password' => Tutor::DEFAULT_PASSWORD,
        'password_confirmation' => Tutor::DEFAULT_PASSWORD,
    ])->assertRedirect($initial)
        ->assertSessionHasErrors(['password' => 'Elija una contraseña distinta de la predeterminada.']);
    $this->from($initial)->put(route('password.initial.update'), [
        'password' => 'OtraClave112',
        'password_confirmation' => 'NoCoincide',
    ])->assertRedirect($initial)
        ->assertSessionHasErrors(['password' => 'La confirmación de la contraseña no coincide.']);

    $this->put(route('password.initial.update'), [
        'password' => 'OtraClave112',
        'password_confirmation' => 'OtraClave112',
    ])->assertRedirect($dashboard)->assertSessionHasNoErrors();
    expect(Hash::check('OtraClave112', $user->fresh()->password))->toBeTrue();
    $this->actingAs($user->fresh())->get($dashboard)->assertOk();
    $this->get($initial)->assertRedirect($dashboard);
});

test('un restablecimiento a la contraseña predeterminada bloquea también una sesión que ya estaba abierta', function () {
    $user = User::factory()->create([
        'role' => 'parent',
        'is_approved' => true,
        'password' => 'Anterior112',
    ]);
    Tutor::create(['user_id' => $user->id]);
    $this->actingAs($user)->get(route('parent.dashboard'))->assertOk()->assertSessionHas('tutor_password_verified');

    $user->update(['password' => Tutor::DEFAULT_PASSWORD]);

    $this->actingAs($user->fresh())->get(route('parent.dashboard'))->assertRedirect(route('password.initial.show'));
});

test('una sesión abierta con la contraseña predeterminada caduca si el cambio se completa en otra sesión', function () {
    $user = User::factory()->create([
        'role' => 'parent', 'is_approved' => true, 'password' => Tutor::DEFAULT_PASSWORD,
    ]);
    $this->post(route('login'), ['email' => $user->email, 'password' => Tutor::DEFAULT_PASSWORD])
        ->assertRedirect(route('password.initial.show'));

    $user->update(['password' => 'OtraClave112']);

    $this->actingAs($user->fresh())->get(route('parent.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});
