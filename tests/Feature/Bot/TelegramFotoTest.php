<?php

use App\Models\Producto;
use App\Models\SesionBot;
use App\Models\Venta;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.telegram.token' => 'token-de-prueba',
        'services.gemini.key' => 'clave-de-prueba',
        'services.gemini.model' => 'modelo-de-prueba',
    ]);

    $this->externalId = 1001;
    $this->vendedor = crearUsuarioBot('vendedor');
    vincularBot($this->vendedor, $this->externalId);
});

/**
 * @param  list<int>  $ids  Productos que Gemini reconoce en la foto.
 */
function simularFoto(array $ids = [], int $estadoGemini = 200, bool $descarga = true): void
{
    Http::fake([
        'api.telegram.org/file/*' => Http::response($descarga ? 'contenido-jpeg' : '', $descarga ? 200 : 404),
        'api.telegram.org/*/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/1.jpg']]),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
        'generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed',
            'steps' => [
                ['type' => 'thought'],
                ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode(['ids' => $ids])]]],
            ],
        ], $estadoGemini),
    ]);
}

/**
 * @return array<string, mixed>
 */
function actualizarFoto(int|string $externalId = 1001): array
{
    $actualizacion = actualizarMensaje('', $externalId);
    unset($actualizacion['message']['text']);
    $actualizacion['message']['photo'] = [['file_id' => 'pequena'], ['file_id' => 'grande']];

    return $actualizacion;
}

it('comienza una venta con el producto reconocido en la foto', function () {
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'stock_actual' => 5]);
    Producto::factory()->inactivo()->create(['nombre' => 'Producto Retirado']);
    simularFoto([$producto->id]);

    procesarActualizacion(actualizarFoto());

    expect(collect(mensajesEnviados())->last())->toContain('¿Es <b>Gaseosa Test</b>?')
        ->and(ultimoCallbackData())->toBe('rv:prod:'.$producto->id)
        ->and(SesionBot::query()->sole()->datos['items'])->toBe([]);

    Http::assertSent(fn (Request $peticion): bool => str_ends_with($peticion->url(), '/getFile')
        && $peticion['file_id'] === 'grande');
    Http::assertSent(fn (Request $peticion): bool => str_contains($peticion->url(), 'generativelanguage')
        && $peticion->hasHeader('x-goog-api-key', 'clave-de-prueba')
        && $peticion['store'] === false
        && $peticion['input'][1]['data'] === base64_encode('contenido-jpeg')
        && str_contains($peticion['input'][0]['text'], 'Gaseosa Test')
        && ! str_contains($peticion['input'][0]['text'], 'Producto Retirado'));

    procesarActualizacion(actualizarCallback('rv:prod:'.$producto->id));
    procesarActualizacion(actualizarMensaje('2'));
    procesarActualizacion(actualizarCallback('rv:fin'));
    procesarActualizacion(actualizarCallback('rv:pago:efectivo'));
    procesarActualizacion(actualizarCallback((string) ultimoCallbackData()));

    expect(Venta::count())->toBe(1)
        ->and($producto->fresh()->stock_actual)->toBe(3);
});

it('conserva el carrito al enviar otra foto y descarta ids desconocidos', function () {
    $primero = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'stock_actual' => 5]);
    $segundo = Producto::factory()->create(['nombre' => 'Arroz Test', 'stock_actual' => 5]);
    simularFoto([$segundo->id, 99999, $primero->id, $segundo->id]);

    procesarActualizacion(actualizarCallback('menu:venta'));
    procesarActualizacion(actualizarCallback('rv:prod:'.$primero->id));
    procesarActualizacion(actualizarMensaje('2'));
    procesarActualizacion(actualizarFoto());

    expect(collect(ultimoTeclado())->flatten(1)->pluck('callback_data')->all())->toBe([
        'rv:prod:'.$segundo->id,
        'rv:prod:'.$primero->id,
        'rv:quitar:0',
        'rv:fin',
        'menu:volver',
    ])->and(SesionBot::query()->sole()->datos['items'])->toHaveCount(1);
});

it('muestra el stock del producto de la foto durante una consulta', function () {
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'stock_actual' => 7]);
    simularFoto([$producto->id]);

    procesarActualizacion(actualizarCallback('menu:stock'));
    procesarActualizacion(actualizarFoto());

    expect(collect(mensajesEnviados())->last())->toContain('Cantidad disponible: 7');
});

it('permite escribir el producto cuando la foto no sirve', function (array $simulacion, string $esperado) {
    Producto::factory()->create(['nombre' => 'Gaseosa Test']);
    simularFoto(...$simulacion);

    procesarActualizacion(actualizarFoto());

    expect(collect(mensajesEnviados())->last())->toContain($esperado)
        ->toContain('nombre o código')
        ->and(SesionBot::query()->sole()->paso)->toBe('producto');
})->with([
    'sin coincidencias' => [['ids' => []], 'No reconocí ningún producto'],
    'error de Gemini' => [['estadoGemini' => 500], 'No pude analizar la foto'],
    'error de descarga' => [['descarga' => false], 'No pude descargar la foto'],
]);

it('avisa si el reconocimiento por foto no está configurado', function () {
    config(['services.gemini.key' => null]);
    Producto::factory()->create();
    simularFoto();

    procesarActualizacion(actualizarFoto());

    expect(collect(mensajesEnviados())->last())->toContain('no está configurado');
    Http::assertNotSent(fn (Request $peticion): bool => str_contains($peticion->url(), 'generativelanguage'));
});

it('no analiza fotos de chats sin vincular', function () {
    Producto::factory()->create();
    simularFoto();

    procesarActualizacion(actualizarFoto(2002));

    expect(collect(mensajesEnviados())->last())->toContain('Cuenta no vinculada');
    Http::assertNotSent(fn (Request $peticion): bool => str_contains($peticion->url(), 'generativelanguage'));
});

it('no analiza la foto mientras se confirma una venta', function () {
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'stock_actual' => 5]);
    simularFoto([$producto->id]);
    prepararVentaBot($producto, 1);

    procesarActualizacion(actualizarFoto());

    expect(collect(mensajesEnviados())->last())->toContain('Usa los botones')
        ->and(SesionBot::query()->sole()->paso)->toBe('confirmacion');
    Http::assertNotSent(fn (Request $peticion): bool => str_contains($peticion->url(), 'generativelanguage'));
});
