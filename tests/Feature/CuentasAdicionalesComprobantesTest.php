<?php

use App\Models\ComprobanteCuentaAdicional;
use App\Models\ComprobanteMovimientoAdicional;
use App\Models\ComprobanteRecaudoCuenta;
use App\Models\MargenMayorista;
use App\Models\User;
use App\Services\ComprobanteContableComprasService;
use App\Services\ControlCajaService;
use App\Services\RecaudosCarteraService;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR]);
});

test('compras, ventas y recaudos agregan, editan y eliminan cuentas como conteo', function (string $comprobante) {
    $this->actingAs($this->admin)->post(route('informes.cuentas-adicionales.store', $comprobante), ['cuenta' => '236540', 'concepto' => 'retencion en la fuente', 'tercero' => 'dian', 'nit' => '800197268'])
        ->assertRedirect(route('informes.cuentas-contables.index', ['pestana' => $comprobante]));
    $cuenta = ComprobanteCuentaAdicional::query()->where('comprobante', $comprobante)->sole();
    expect($cuenta)->concepto->toBe('RETENCION EN LA FUENTE')->tercero->toBe('DIAN');

    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index', ['pestana' => $comprobante]))
        ->assertSee('CUENTAS AGREGADAS')
        ->assertSee('value="RETENCION EN LA FUENTE"', false);

    $this->actingAs($this->admin)->post(route('informes.cuentas-adicionales.store', $comprobante), ['cuenta' => '23-65', 'concepto' => 'X'])->assertSessionHasErrors('cuenta');
    $this->actingAs($this->admin)->post(route('informes.cuentas-adicionales.store', $comprobante), ['cuenta' => '236540', 'concepto' => 'RETENCION EN LA FUENTE'])->assertSessionHasErrors('concepto');

    $this->actingAs($this->admin)->put(route('informes.cuentas-adicionales.update', $cuenta), ['cuenta' => '236541', 'concepto' => 'RETENCION EN LA FUENTE'])->assertSessionHasNoErrors();
    expect($cuenta->fresh()->cuenta)->toBe('236541');

    $this->actingAs($this->admin)->delete(route('informes.cuentas-adicionales.destroy', $cuenta))->assertSessionHasNoErrors();
    expect(ComprobanteCuentaAdicional::query()->exists())->toBeFalse();
})->with(['compras', 'ventas', 'recaudos']);

test('solo administracion agrega cuentas y un comprobante sin cuentas agregadas no existe', function () {
    $islero = User::factory()->create(['role' => User::ROLE_ISLERO]);

    $this->actingAs($islero)->post(route('informes.cuentas-adicionales.store', 'compras'), ['cuenta' => '1', 'concepto' => 'X'])->assertForbidden();
    $this->actingAs($this->admin)->post('/informes/cuentas-contables/nomina/cuentas', ['cuenta' => '1', 'concepto' => 'X'])->assertNotFound();
});

test('el movimiento con una cuenta agregada sale en el comprobante cuadrado con su contrapartida', function () {
    $retencion = ComprobanteCuentaAdicional::create(['comprobante' => 'recaudos', 'cuenta' => '135515', 'concepto' => 'RETENCION CLIENTES', 'tercero' => 'CLIENTE X', 'nit' => '900111222']);

    $this->actingAs($this->admin)->post(route('informes.movimientos-adicionales.store'), [
        'comprobante_cuenta_adicional_id' => $retencion->id,
        'fecha' => '2026-11-10',
        'naturaleza' => 'debito',
        'contrapartida' => 'fija:'.ComprobanteRecaudoCuenta::CARTERA_CLIENTES,
        'valor' => '25.000',
        'detalle' => 'fc 123',
    ])->assertSessionHasNoErrors();

    $comprobante = app(RecaudosCarteraService::class)->comprobanteRecaudos('2026-11-01', '2026-11-30')['comprobante'];
    expect($comprobante['lineas'])->toBe([
        ['cuenta' => '135515', 'nombre' => 'CLIENTE X', 'nit' => '900111222', 'debito' => 25000.0, 'credito' => 0.0],
        ['cuenta' => '13050501', 'nombre' => 'CLIENTE X', 'nit' => '900111222', 'debito' => 0.0, 'credito' => 25000.0],
    ])->and($comprobante['diferencia'])->toBe(0.0);

    // Fuera del periodo no sale; la cuenta con movimientos no se elimina.
    expect(app(RecaudosCarteraService::class)->comprobanteRecaudos('2026-12-01', '2026-12-31')['comprobante']['lineas'])->toBe([]);
    $this->actingAs($this->admin)->delete(route('informes.cuentas-adicionales.destroy', $retencion))->assertSessionHasErrors('cuenta');

    $this->actingAs($this->admin)->get(route('informes.comprobante-recaudos.index', ['desde' => '2026-11-01', 'hasta' => '2026-11-30']))
        ->assertOk()->assertSee('MOVIMIENTOS CON CUENTAS AGREGADAS')->assertSee('FC 123');

    $movimiento = ComprobanteMovimientoAdicional::query()->sole();
    $this->actingAs($this->admin)->delete(route('informes.movimientos-adicionales.destroy', $movimiento))->assertSessionHasNoErrors();
    expect(ComprobanteMovimientoAdicional::query()->exists())->toBeFalse();
});

test('compras y ventas suman el movimiento agregado al final del comprobante', function () {
    $compras = ComprobanteCuentaAdicional::create(['comprobante' => 'compras', 'cuenta' => '236540', 'concepto' => 'RETENCION COMPRAS']);
    $ventas = ComprobanteCuentaAdicional::create(['comprobante' => 'ventas', 'cuenta' => '530505', 'concepto' => 'GASTOS BANCARIOS', 'tercero' => 'BANCOLOMBIA', 'nit' => '890903938']);
    ComprobanteMovimientoAdicional::create(['comprobante_cuenta_adicional_id' => $compras->id, 'fecha' => '2026-11-05', 'naturaleza' => 'credito', 'contrapartida' => 'fija:proveedor_canastilla', 'valor' => 3500]);
    ComprobanteMovimientoAdicional::create(['comprobante_cuenta_adicional_id' => $ventas->id, 'fecha' => '2026-11-05', 'naturaleza' => 'debito', 'contrapartida' => 'fija:consignaciones_pagos', 'valor' => 12000]);

    $lineasCompras = app(ComprobanteContableComprasService::class)->generar('2026-11-01', '2026-11-30')['lineas'];
    expect(array_map(fn (array $linea): array => [$linea['cuenta'], $linea['tercero'], $linea['debito'], $linea['credito']], array_slice($lineasCompras, -2)))->toBe([
        ['236540', 'GENERAL', 0.0, 3500.0],
        ['233501', 'GENERAL', 3500.0, 0.0],
    ]);

    $ventasComprobante = app(ControlCajaService::class)->comprobanteVentas('2026-11-01', '2026-11-30')['comprobante'];
    expect(array_map(fn (array $linea): array => [$linea['cuenta'], $linea['concepto'], $linea['debito'], $linea['credito']], array_slice($ventasComprobante['lineas'], -2)))->toBe([
        ['530505', 'GASTOS BANCARIOS', 12000.0, 0.0],
        ['11050501', 'GASTOS BANCARIOS', 0.0, 12000.0],
    ])->and($ventasComprobante['diferencia'])->toBe(0.0);
});

test('el movimiento exige valor y una contrapartida distinta de la misma cuenta', function () {
    $cuenta = ComprobanteCuentaAdicional::create(['comprobante' => 'ventas', 'cuenta' => '530505', 'concepto' => 'GASTOS BANCARIOS']);
    $datos = ['comprobante_cuenta_adicional_id' => $cuenta->id, 'fecha' => '2026-11-05', 'naturaleza' => 'debito', 'valor' => '1.000'];

    $this->actingAs($this->admin)->post(route('informes.movimientos-adicionales.store'), $datos + ['contrapartida' => 'adicional:'.$cuenta->id])->assertSessionHasErrors('contrapartida');
    $this->actingAs($this->admin)->post(route('informes.movimientos-adicionales.store'), $datos + ['contrapartida' => 'fija:no_existe'])->assertSessionHasErrors('contrapartida');
    $this->actingAs($this->admin)->post(route('informes.movimientos-adicionales.store'), ['valor' => '0', 'contrapartida' => 'fija:varios'] + $datos)->assertSessionHasErrors('valor');
});

test('el margen mayorista y su porcentaje se modifican en la pestaña de compras', function () {
    MargenMayorista::query()->delete();

    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index'))
        ->assertSee('Compras: falta el % y el margen por galón del convenio de mayorista');

    $this->actingAs($this->admin)->post(route('informes.margen-mayorista.parametros'), ['volver' => 'cuentas', 'vigente_desde' => '2026-01-01', 'porcentaje' => '0,3', 'margen' => '585,71'])
        ->assertRedirect(route('informes.cuentas-contables.index', ['pestana' => 'compras']));
    $this->actingAs($this->admin)->post(route('informes.margen-mayorista.parametros'), ['volver' => 'cuentas', 'vigente_desde' => '2026-01-01', 'porcentaje' => '0,35', 'margen' => '600']);

    expect(MargenMayorista::query()->sole())->porcentaje->toBe('0.3500')->margen->toBe('600.00');
    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index', ['pestana' => 'compras']))
        ->assertSee('MARGEN MAYORISTA (DESCUENTOS COMPRAS)')
        ->assertSee('value="0,35"', false)
        ->assertDontSee('falta el % y el margen');
    $this->actingAs($this->admin)->get(route('informes.margen-mayorista.index'))
        ->assertSee('Configurar margen mayorista')->assertDontSee('Información del convenio de');
});
