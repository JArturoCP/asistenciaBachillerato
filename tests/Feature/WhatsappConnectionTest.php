<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.whatsapp.url' => 'http://127.0.0.1:3001', 'services.whatsapp.token' => 'test-token']);
    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));
});

test('la pantalla y el sondeo muestran el QR vigente sin almacenarlo en caché', function () {
    $baseUrl = config('services.whatsapp.url');
    $image = 'data:image/png;base64,VEVTVA==';
    Http::fake([
        $baseUrl.'/status' => Http::response(['ok' => true, 'connected' => false, 'status' => 'waiting_qr']),
        $baseUrl.'/qr' => Http::sequence()
            ->push(['ok' => true, 'qr' => $image])
            ->push(['ok' => false, 'message' => 'El código QR se está renovando.'], 404),
    ]);

    $this->get(route('admin.whatsapp.index'))->assertOk()->assertSee($image)
        ->assertHeaderContains('Cache-Control', 'no-store');
    $this->getJson(route('admin.whatsapp.status'))->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertJsonPath('qr', null)->assertJsonPath('qrMessage', 'El código QR se está renovando.');
});

test('un token rechazado informa el fallo de configuración y evita otra llamada por el QR', function () {
    Http::fake(['*' => Http::response(['ok' => false], 401)]);

    $this->getJson(route('admin.whatsapp.status'))->assertOk()
        ->assertJsonPath('status.ok', false)
        ->assertJsonPath('qr', null)
        ->assertJsonPath('qrMessage', 'Baileys rechazó la autenticación. Verifique que Laravel y el microservicio usen el mismo token.');

    Http::assertSentCount(1);
});
