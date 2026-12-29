<?php

use App\Models\CodigoVinculacion;
use App\Models\DetalleVenta;
use App\Models\LogSistema;
use App\Models\Producto;
use App\Models\SesionBot;
use App\Models\User;
use App\Models\Venta;
use App\Models\VinculoBot;
use App\Services\Bot\VinculoService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.telegram.token' => 'token-de-prueba',
        'services.telegram.webhook_secret' => 'secreto-de-prueba',
    ]);

    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

    $this->vendedor = crearUsuarioBot('vendedor');
    $this->externalId = 1001;
});

it('muestra instrucciones a un chat no vinculado', function () {
    procesarActualizacion(actualizarMensaje('/menu', $this->externalId));

    expect(implode("\n", mensajesEnviados()))->toContain('Cuenta no vinculada')
        ->and(VinculoBot::count())->toBe(0);
});

it('vincula una cuenta con un código válido', function () {
    $codigo = app(VinculoService::class)->generarCodigo($this->vendedor)['codigo'];

    procesarActualizacion(actualizarMensaje('/start '.$codigo, $this->externalId));

    $vinculo = VinculoBot::query()->sole();

    expect($vinculo->id_usuario)->toBe($this->vendedor->id)
        ->and($vinculo->external_id)->toBe((string) $this->externalId)
        ->and($vinculo->username)->toBe('vendedor')
        ->and(CodigoVinculacion::query()->sole()->usado_en)->not->toBeNull()
        ->and(LogSistema::query()->where('accion', 'bot_vinculo_creado')->exists())->toBeTrue();

    expect(implode("\n", mensajesEnviados()))->toContain('Cuenta vinculada');
});

it('rechaza un código inválido y bloquea tras varios intentos', function () {
    for ($intento = 0; $intento < 5; $intento++) {
        procesarActualizacion(actualizarMensaje('/vincular CODIGOMALO', $this->externalId));
    }

    expect(VinculoBot::count())->toBe(0);
    expect(implode("\n", mensajesEnviados()))->toContain('no es válido');

    procesarActualizacion(actualizarMensaje('/vincular CODIGOMALO', $this->externalId));

    expect(implode("\n", mensajesEnviados()))->toContain('Demasiados intentos');
});

it('invalida el código anterior al generar uno nuevo', function () {
    $servicio = app(VinculoService::class);
    $primero = $servicio->generarCodigo($this->vendedor)['codigo'];
    $servicio->generarCodigo($this->vendedor);

    procesarActualizacion(actualizarMensaje('/vincular '.$primero, $this->externalId));

    expect(VinculoBot::count())->toBe(0);
});

it('no permite vincular un chat ya vinculado a otro usuario', function () {
    vincularBot(User::factory()->create(), $this->externalId);
    $codigo = app(VinculoService::class)->generarCodigo($this->vendedor)['codigo'];

    procesarActualizacion(actualizarMensaje('/vincular '.$codigo, $this->externalId));

    expect(VinculoBot::count())->toBe(1);
    expect(implode("\n", mensajesEnviados()))->toContain('ya está vinculado a otro usuario');
});

it('no vincula a usuarios sin un rol autorizado', function () {
    $codigo = app(VinculoService::class)->generarCodigo(crearUsuarioBot('cliente'))['codigo'];

    procesarActualizacion(actualizarMensaje('/vincular '.$codigo, $this->externalId));

    expect(VinculoBot::count())->toBe(0);
    expect(implode("\n", mensajesEnviados()))->toContain('no es válido');
});

it('rechaza a un usuario vinculado que no tiene permisos', function () {
    vincularBot(User::factory()->create(), $this->externalId);

    procesarActualizacion(actualizarMensaje('/menu', $this->externalId));

    expect(implode("\n", mensajesEnviados()))->toContain('no tiene permisos');
});

it('ignora los mensajes de grupos', function () {
    procesarActualizacion(actualizarMensaje('/menu', $this->externalId, 'group'));

    expect(implode("\n", mensajesEnviados()))->toContain('solo funciona en un chat privado');
});

it('muestra el menú principal a un usuario vinculado', function () {
    vincularBot($this->vendedor, $this->externalId);

    procesarActualizacion(actualizarMensaje('/menu', $this->externalId));

    expect(implode("\n", mensajesEnviados()))->toContain('¿Qué deseas hacer?')
        ->and(ultimoCallbackData(0, 0))->toBe('menu:stock');
});

it('cancela la operación en curso', function () {
    vincularBot($this->vendedor, $this->externalId);

    procesarActualizacion(actualizarCallback('menu:venta', $this->externalId));
    expect(SesionBot::count())->toBe(1);

    procesarActualizacion(actualizarMensaje('/cancelar', $this->externalId));

    expect(SesionBot::count())->toBe(0);
    expect(implode("\n", mensajesEnviados()))->toContain('Operación cancelada');
});

it('consulta el stock de un producto', function () {
    vincularBot($this->vendedor, $this->externalId);
    $producto = Producto::factory()->create([
        'nombre' => 'Gaseosa Test',
        'precio_venta' => 30.0,
        'stock_actual' => 7,
    ]);

    procesarActualizacion(actualizarCallback('menu:stock', $this->externalId));
    procesarActualizacion(actualizarMensaje('Gaseosa', $this->externalId));

    expect(ultimoCallbackData(0, 0))->toBe('stock:p:'.$producto->id);

    procesarActualizacion(actualizarCallback('stock:p:'.$producto->id, $this->externalId));

    $mensajes = implode("\n", mensajesEnviados());

    expect($mensajes)->toContain('Gaseosa Test')
        ->toContain('Precio de venta: $30.00')
        ->toContain('Stock: 7')
        ->not->toContain('Costo:');
});

it('muestra el costo solo a los administradores', function () {
    vincularBot(crearUsuarioBot('admin'), 2002);
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'costo' => 12.5]);

    procesarActualizacion(actualizarCallback('stock:p:'.$producto->id, 2002));

    expect(implode("\n", mensajesEnviados()))->toContain('Costo: $12.50');
});

it('lista las ventas recientes y muestra el detalle', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'precio_venta' => 30.0]);
    $venta = Venta::factory()->completada()->create([
        'id_cliente' => $cliente->id,
        'id_usuario' => $this->vendedor->id,
        'total' => 60,
    ]);
    DetalleVenta::factory()->create([
        'id_venta' => $venta->id,
        'id_producto' => $producto->id,
        'cantidad' => 2,
        'precio_unitario' => 30,
        'total' => 60,
    ]);

    procesarActualizacion(actualizarCallback('menu:ventas', $this->externalId));

    $callback = ultimoCallbackData(0, 0);
    $botones = collect(ultimoTeclado())->flatten(1)->pluck('text')->implode("\n");

    expect($callback)->toBe('ventas:v:'.$venta->id)
        ->and($botones)->toContain($venta->numero_factura);

    procesarActualizacion(actualizarCallback((string) $callback, $this->externalId));

    $mensajes = implode("\n", mensajesEnviados());

    expect($mensajes)->toContain('Zulema Test')
        ->toContain('2 × Gaseosa Test')
        ->toContain('Total: <b>$60.00</b>');
});

it('registra una venta con el precio de catálogo', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create([
        'nombre' => 'Gaseosa Test',
        'precio_venta' => 30.0,
        'stock_actual' => 10,
    ]);

    $confirmar = prepararVentaBot($cliente, $producto, 2);

    expect($confirmar)->toStartWith('rv:confirmar:');
    expect(implode("\n", mensajesEnviados()))->toContain('Resumen de la venta');

    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));

    $venta = Venta::query()->sole();
    $detalle = $venta->detalleVentas()->sole();

    expect($venta->id_cliente)->toBe($cliente->id)
        ->and($venta->id_usuario)->toBe($this->vendedor->id)
        ->and($venta->estado)->toBe('completado')
        ->and($venta->metodo_pago)->toBe('efectivo')
        ->and($venta->total)->toEqual(60.0)
        ->and($detalle->cantidad)->toBe(2)
        ->and($detalle->precio_unitario)->toEqual(30.0)
        ->and($producto->fresh()->stock_actual)->toBe(8)
        ->and(SesionBot::count())->toBe(0)
        ->and(LogSistema::query()->where('accion', 'venta_registrada_bot')->exists())->toBeTrue();

    expect(implode("\n", mensajesEnviados()))->toContain('Venta registrada');
});

it('no registra la venta dos veces al confirmar dos veces', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create([
        'nombre' => 'Gaseosa Test',
        'precio_venta' => 30.0,
        'stock_actual' => 10,
    ]);

    $confirmar = prepararVentaBot($cliente, $producto, 2);

    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));
    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));

    expect(Venta::count())->toBe(1);
    expect(collect(mensajesEnviados())->last())
        ->toContain('ya fue registrada')
        ->toContain(Venta::sole()->numero_factura);
});

it('reconoce una venta ya registrada aunque haya otra en curso', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'stock_actual' => 10]);

    $confirmar = prepararVentaBot($cliente, $producto, 2);
    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));
    procesarActualizacion(actualizarCallback('menu:venta', $this->externalId));
    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));

    expect(Venta::count())->toBe(1)
        ->and(SesionBot::query()->sole()->paso)->toBe('cliente')
        ->and(collect(mensajesEnviados())->last())->toContain('ya fue registrada');
});

it('no afirma que la venta falló cuando la confirmación es desconocida', function () {
    vincularBot($this->vendedor, $this->externalId);

    procesarActualizacion(actualizarCallback('rv:confirmar:desconocido', $this->externalId));

    expect(Venta::count())->toBe(0)
        ->and(collect(mensajesEnviados())->last())
        ->toContain('ya no es válida')
        ->not->toContain('no fue registrada');
});

it('confirma la venta aunque falle el registro en logs', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create(['nombre' => 'Gaseosa Test', 'stock_actual' => 10]);
    LogSistema::creating(fn () => throw new RuntimeException('Fallo simulado'));

    procesarActualizacion(actualizarCallback(prepararVentaBot($cliente, $producto, 2), $this->externalId));

    expect(Venta::count())->toBe(1)
        ->and(collect(mensajesEnviados())->last())->toContain('Venta registrada');
});

it('rechaza la venta completada cuando no hay stock suficiente', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create([
        'nombre' => 'Gaseosa Test',
        'precio_venta' => 30.0,
        'stock_actual' => 1,
    ]);

    $confirmar = prepararVentaBot($cliente, $producto, 5);

    expect(implode("\n", mensajesEnviados()))->toContain('supera el stock disponible');

    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));

    expect(Venta::count())->toBe(0)
        ->and($producto->fresh()->stock_actual)->toBe(1)
        ->and(SesionBot::query()->sole()->paso)->toBe('producto');

    expect(implode("\n", mensajesEnviados()))->toContain('Stock insuficiente');
});

it('permite registrar la venta como pendiente sin stock', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create([
        'nombre' => 'Gaseosa Test',
        'precio_venta' => 30.0,
        'stock_actual' => 1,
    ]);

    $confirmar = prepararVentaBot($cliente, $producto, 5, 'pendiente');

    procesarActualizacion(actualizarCallback($confirmar, $this->externalId));

    $venta = Venta::query()->sole();

    expect($venta->estado)->toBe('pendiente')
        ->and($venta->total)->toEqual(150.0)
        ->and($producto->fresh()->stock_actual)->toBe(1);
});

it('cancela el registro de venta desde el resumen', function () {
    vincularBot($this->vendedor, $this->externalId);
    $cliente = User::factory()->create(['name' => 'Zulema Test']);
    $producto = Producto::factory()->create([
        'nombre' => 'Gaseosa Test',
        'precio_venta' => 30.0,
        'stock_actual' => 10,
    ]);

    prepararVentaBot($cliente, $producto, 2);

    procesarActualizacion(actualizarCallback('rv:cancelar', $this->externalId));

    expect(Venta::count())->toBe(0)
        ->and(SesionBot::count())->toBe(0);

    expect(implode("\n", mensajesEnviados()))->toContain('Registro de venta cancelado');
});
