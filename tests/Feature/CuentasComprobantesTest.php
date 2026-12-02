<?php

use App\Models\Banco;
use App\Models\ComprobanteCompraCuenta;
use App\Models\ComprobanteVentaCuenta;
use App\Models\ConteoCuenta;
use App\Models\Nomina\CuentaContableNomina;
use App\Models\Proveedor;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR]);
});

test('solo administracion entra a las cuentas de los comprobantes', function () {
    $islero = User::factory()->create(['role' => User::ROLE_ISLERO]);

    $this->actingAs($islero)->get(route('informes.cuentas-contables.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index', ['pestana' => 'otra']))->assertSessionHasErrors('pestana');
});

test('cada pestaña muestra las cuentas de su comprobante con la misma tabla', function (string $pestana, string $texto) {
    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index', ['pestana' => $pestana]))
        ->assertOk()
        ->assertSee('No. DE CUENTA')
        ->assertSee($texto, false);
})->with([
    'compras' => ['compras', 'name="proveedor_combustibles_id"'],
    'ventas' => ['ventas', 'name="volver" value="cuentas"'],
    'recaudos' => ['recaudos', 'Según cada movimiento'],
    'bancos' => ['bancos', 'BANCO O CAJA'],
    'conteo' => ['conteo', '+ AGREGAR'],
    'nomina' => ['nomina', 'NATURALEZA'],
]);

test('al entrar se resume lo que falta configurar', function () {
    Banco::create(['name' => 'BANCO SIN CUENTA']);
    ComprobanteVentaCuenta::query()->orderBy('id')->first()->update(['cuenta' => '']);

    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index'))
        ->assertOk()
        ->assertSee('Falta configurar')
        ->assertSee('Bancos y cajas: BANCO SIN CUENTA sin cuenta.')
        ->assertSee('Compras: falta elegir el proveedor de combustibles');
});

test('cada pestaña guarda con su comprobante y vuelve a la misma pestaña', function () {
    $proveedor = Proveedor::create(['name' => 'TERPEL', 'document' => '830095213']);
    $banco = Banco::create(['name' => 'BANCOLOMBIA']);
    $nomina = CuentaContableNomina::query()->where('concepto', 'bancos')->sole();
    $volverA = fn (string $pestana): string => route('informes.cuentas-contables.index', ['pestana' => $pestana]);

    $this->actingAs($this->admin)->post(route('informes.comprobante-contable-compras.cuentas'), [
        'volver' => 'cuentas',
        'cuentas' => [ComprobanteCompraCuenta::INVENTARIO_COMBUSTIBLES => ['cuenta' => '14350801']],
        'proveedor_combustibles_id' => $proveedor->id,
    ])->assertRedirect($volverA('compras'));
    expect(ComprobanteCompraCuenta::query()->where('clave', ComprobanteCompraCuenta::PROVEEDOR_COMBUSTIBLES)->value('proveedor_id'))->toBe($proveedor->id);

    $this->actingAs($this->admin)->post(route('informes.comprobante-recaudos.cuentas'), [
        'volver' => 'cuentas', 'pestana' => 'bancos', 'bancos' => [$banco->id => '11100505'],
    ])->assertRedirect($volverA('bancos'));
    expect($banco->fresh()->cuenta_contable)->toBe('11100505');

    $this->actingAs($this->admin)->put(route('nomina.cuentas-contables.update'), ['cuentas' => [$nomina->id => '11100506']])
        ->assertRedirect($volverA('nomina'));

    $this->actingAs($this->admin)->post(route('conteos.cuentas.store'), ['cuenta' => '51359501', 'concepto' => 'fletes'])
        ->assertRedirect($volverA('conteo'));
    expect(ConteoCuenta::query()->where('cuenta', '51359501')->value('concepto'))->toBe('FLETES');

    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index', ['pestana' => 'compras']))
        ->assertDontSee('falta elegir el proveedor de combustibles')
        ->assertSee('830095213');
});

test('las paginas anteriores de cuentas llevan a su pestaña', function () {
    $this->actingAs($this->admin)->get(route('conteos.catalogos'))
        ->assertRedirect('/informes/cuentas-contables?pestana=conteo');
    $this->actingAs($this->admin)->get(route('nomina.cuentas-contables.index'))
        ->assertRedirect('/informes/cuentas-contables?pestana=nomina');
});

test('cada comprobante lleva a configurar sus cuentas', function (string $ruta, string $pestana) {
    $this->actingAs($this->admin)->get(route($ruta))
        ->assertOk()
        ->assertSee(route('informes.cuentas-contables.index', ['pestana' => $pestana]), false)
        ->assertDontSee('Cuentas contables del comprobante');
})->with([
    ['informes.comprobante-contable-compras.index', 'compras'],
    ['informes.comprobante-ventas.index', 'ventas'],
    ['informes.comprobante-recaudos.index', 'recaudos'],
]);
