<?php

use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use App\Models\VinculoBot;
use App\Services\Bot\TelegramUpdateHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Crea un usuario con el rol indicado para las pruebas del bot.
 */
function crearUsuarioBot(string $rol = 'vendedor'): User
{
    $usuario = User::factory()->create();
    $usuario->roles()->attach(Role::factory()->create(['nombre' => $rol]));

    return $usuario;
}

function vincularBot(User $usuario, int|string $externalId = 1001): VinculoBot
{
    return VinculoBot::create([
        'id_usuario' => $usuario->id,
        'canal' => 'telegram',
        'external_id' => (string) $externalId,
        'vinculado_en' => now(),
    ]);
}

/**
 * @return array<string, mixed>
 */
function actualizarMensaje(string $texto, int|string $externalId = 1001, string $tipoChat = 'private'): array
{
    return [
        'update_id' => 1,
        'message' => [
            'message_id' => 1,
            'from' => ['id' => $externalId, 'username' => 'vendedor'],
            'chat' => ['id' => $externalId, 'type' => $tipoChat],
            'text' => $texto,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function actualizarCallback(string $data, int|string $externalId = 1001): array
{
    return [
        'update_id' => 2,
        'callback_query' => [
            'id' => 'callback-1',
            'from' => ['id' => $externalId, 'username' => 'vendedor'],
            'message' => [
                'message_id' => 5,
                'chat' => ['id' => $externalId, 'type' => 'private'],
            ],
            'data' => $data,
        ],
    ];
}

/**
 * @param  array<string, mixed>  $update
 */
function procesarActualizacion(array $update): void
{
    app(TelegramUpdateHandler::class)->handle($update);
}

/**
 * @return list<string>
 */
function mensajesEnviados(): array
{
    return collect(Http::recorded())
        ->map(fn (array $par): ?string => $par[0]->data()['text'] ?? null)
        ->filter()
        ->values()
        ->all();
}

function ultimoCallbackData(int $fila = 0, int $columna = 0): ?string
{
    return ultimoTeclado()[$fila][$columna]['callback_data'] ?? null;
}

/**
 * @return array<int, array<int, array{text: string, callback_data: string}>>|null
 */
function ultimoTeclado(): ?array
{
    $enviado = collect(Http::recorded())
        ->map(fn (array $par): array => $par[0]->data())
        ->filter(fn (array $datos): bool => isset($datos['reply_markup']))
        ->last();

    return $enviado['reply_markup']['inline_keyboard'] ?? null;
}

/**
 * Recorre el flujo de registro de venta hasta el resumen y devuelve el callback de confirmación.
 */
function prepararVentaBot(User $cliente, Producto $producto, int $cantidad, string $estado = 'completado'): string
{
    procesarActualizacion(actualizarCallback('menu:venta'));
    procesarActualizacion(actualizarMensaje($cliente->name));
    procesarActualizacion(actualizarCallback((string) ultimoCallbackData(0, 0)));
    procesarActualizacion(actualizarMensaje($producto->nombre));
    procesarActualizacion(actualizarCallback((string) ultimoCallbackData(0, 0)));
    procesarActualizacion(actualizarMensaje((string) $cantidad));
    procesarActualizacion(actualizarCallback('rv:fin'));
    procesarActualizacion(actualizarCallback('rv:pago:efectivo'));
    procesarActualizacion(actualizarCallback('rv:estado:'.$estado));

    return (string) ultimoCallbackData(0, 0);
}
