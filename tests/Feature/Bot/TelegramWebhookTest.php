<?php

use App\Jobs\Bot\ProcessTelegramUpdate;
use App\Models\ActualizacionBot;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.telegram.webhook_secret' => 'secreto-de-prueba']);

    $this->headers = ['X-Telegram-Bot-Api-Secret-Token' => 'secreto-de-prueba'];
});

it('rechaza las peticiones sin el secreto válido', function () {
    Queue::fake();

    $this->postJson('/api/webhooks/telegram', ['update_id' => 1])->assertForbidden();
    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'incorrecto'])
        ->postJson('/api/webhooks/telegram', ['update_id' => 1])
        ->assertForbidden();

    Queue::assertNothingPushed();
});

it('rechaza las peticiones cuando el secreto no está configurado', function () {
    config(['services.telegram.webhook_secret' => null]);

    $this->withHeaders($this->headers)
        ->postJson('/api/webhooks/telegram', ['update_id' => 1])
        ->assertForbidden();
});

it('despacha el job al recibir una actualización válida', function () {
    Queue::fake();

    $response = $this->withHeaders($this->headers)->postJson('/api/webhooks/telegram', [
        'update_id' => 10,
        'message' => ['text' => '/menu'],
    ]);

    $response->assertSuccessful()->assertJson(['ok' => true]);

    Queue::assertPushed(ProcessTelegramUpdate::class, fn (ProcessTelegramUpdate $job): bool => $job->update['update_id'] === 10);
    expect(ActualizacionBot::count())->toBe(1);
});

it('ignora las actualizaciones duplicadas', function () {
    Queue::fake();

    $this->withHeaders($this->headers)->postJson('/api/webhooks/telegram', ['update_id' => 11])->assertSuccessful();
    $this->withHeaders($this->headers)->postJson('/api/webhooks/telegram', ['update_id' => 11])->assertSuccessful();

    Queue::assertPushed(ProcessTelegramUpdate::class, 1);
    expect(ActualizacionBot::count())->toBe(1);
});

it('rechaza los payloads sin update_id', function () {
    Queue::fake();

    $this->withHeaders($this->headers)
        ->postJson('/api/webhooks/telegram', ['message' => ['text' => '/menu']])
        ->assertBadRequest();

    Queue::assertNothingPushed();
});

it('no aplica los middleware de sesión ni de CSRF al webhook', function () {
    $ruta = app('router')->getRoutes()->getByName('webhooks.telegram');

    expect($ruta)->not->toBeNull()
        ->and($ruta->gatherMiddleware())->toBe(['throttle:bot-webhook']);
});

it('procesa la actualización a través de la cola', function () {
    config(['queue.default' => 'sync', 'services.telegram.token' => 'token-de-prueba']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

    ProcessTelegramUpdate::dispatch(actualizarMensaje('/start'));

    expect(implode("\n", mensajesEnviados()))->toContain('Cuenta no vinculada');
});
