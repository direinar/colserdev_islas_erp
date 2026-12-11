<?php

use App\Models\Banco;
use App\Models\Nomina\ComprobanteNomina;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\ParametroLiquidacion;
use App\Models\Nomina\PlanillaTurno;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR, 'name' => 'GERMAN ADMIN']);
    ParametroLiquidacion::factory()->create();
    Empleado::factory()->create(['nombre_corto' => 'ROSA', 'fecha_ingreso' => '2024-01-01', 'arl' => 'Sura', 'eps' => 'Nueva EPS', 'fondo_pension' => 'Porvenir']);
    Empleado::factory()->create(['nombre_corto' => 'MARIA', 'fecha_ingreso' => '2024-01-01', 'arl' => 'Sura', 'eps' => 'Sanitas', 'fondo_pension' => 'Colpensiones']);
});

test('crea una nomina de liquidacion de prestaciones sociales ademas de la del mes', function () {
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 12])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 12, 'tipo' => LiquidacionNomina::TIPO_PRESTACIONES])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 12])->assertSessionHasErrors('mes');

    $prestaciones = LiquidacionNomina::query()->where('tipo', LiquidacionNomina::TIPO_PRESTACIONES)->sole();
    expect(LiquidacionNomina::query()->count())->toBe(2)
        ->and($prestaciones->titulo())->toBe('NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE DICIEMBRE 2026')
        ->and((int) $prestaciones->empleados()->sum('dias_trabajados'))->toBe(0)
        ->and((float) $prestaciones->empleados()->sum('provision_cesantias'))->toBe(0.0);

    $pantalla = $this->actingAs($this->admin)->get(route('nomina.nominas.show', $prestaciones))->assertOk()
        ->assertSee('NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE DICIEMBRE 2026');
    expect(array_keys($pantalla->viewData('comprobantes')))->toBe(['prestaciones'])
        ->and($pantalla->viewData('parafiscales'))->toBeNull();
});

test('cerrar la nomina del mes cierra su planilla de turnos', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();

    $this->actingAs($this->admin)->patch(route('nomina.nominas.aprobar', $liquidacion))->assertSessionHas('success');

    expect($liquidacion->fresh()->estaAprobada())->toBeTrue()
        ->and($planilla->fresh()->estado)->toBe(PlanillaTurno::ESTADO_CERRADA);
});

test('comprobante de aportes parafiscales por entidad, ajustable al PILA, e informe de parafiscales a pagar', function () {
    $banco = Banco::query()->create(['name' => 'Davivienda', 'cuenta_contable' => '11100501']);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();
    $filas = $liquidacion->empleados()->get();

    $pantalla = $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertOk()
        ->assertSee('APORTES PARAFISCALES')->assertSee('COSTO TOTAL DE LA NÓMINA (SIN SALUD)');
    $comprobante = $pantalla->viewData('comprobantes')['parafiscales'];
    $lineas = collect($comprobante['lineas']);

    // Una línea por entidad: ARL Sura suma los dos empleados; EPS una por cada entidad.
    expect($lineas->firstWhere('clave', 'aporte_riesgos|SURA'))->toMatchArray(['cuenta' => '510568', 'debito' => (float) $filas->sum('aporte_riesgos')])
        ->and($lineas->filter(fn (array $linea): bool => str_starts_with($linea['clave'], 'aporte_salud|'))->pluck('tercero')->all())->toBe(['NUEVA EPS', 'SANITAS'])
        ->and($comprobante['debito'])->toBe($comprobante['credito'])
        ->and($lineas->firstWhere('clave', 'banco')['credito'])->toBe((float) $filas->sum(fn ($fila) => $fila->aporte_riesgos + $fila->aporte_salud + $fila->aporte_pension + $fila->aporte_caja));

    // Costo total de la nómina sin salud.
    $fila = $filas->first();
    expect((float) $fila->costo_total)->toBe((float) ($fila->total_devengado + $fila->aporte_pension + $fila->aporte_riesgos + $fila->aporte_caja + $fila->totalProvisiones()));

    // Se ajusta la ARL a lo liquidado en el PILA y se elige el banco: el banco cuadra el comprobante.
    $arl = $lineas->firstWhere('clave', 'aporte_riesgos|SURA');
    $this->actingAs($this->admin)->post(route('nomina.comprobantes.guardar', ['parafiscales', $liquidacion->id]), [
        'banco_id' => $banco->id,
        'lineas' => [['clave' => 'aporte_riesgos|SURA', 'debito' => $arl['debito'] + 100, 'credito' => 0]],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $ajustado = $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertSee('Cifras ajustadas');
    $comprobante = $ajustado->viewData('comprobantes')['parafiscales'];
    $informe = $ajustado->viewData('parafiscales');
    expect($comprobante['ajustado'])->toBeTrue()
        ->and($comprobante['debito'])->toBe($comprobante['credito'])
        ->and(collect($comprobante['lineas'])->firstWhere('clave', 'banco'))->toMatchArray(['cuenta' => '11100501', 'tercero' => 'DAVIVIENDA'])
        ->and(collect($informe['beneficiarios'])->firstWhere('tipo', 'RIESGOS PROFESIONALES (ARL)')['valor'])->toBe($arl['debito'] + 100)
        ->and($informe['total_eps'])->toBe((float) $filas->sum('aporte_salud'))
        ->and($informe['total'])->toBe($informe['subtotal'] + $informe['total_eps'])
        ->and($informe['total'])->toBe($comprobante['credito']);

    // Restablecer vuelve a lo calculado y conserva el banco.
    $this->actingAs($this->admin)->delete(route('nomina.comprobantes.restablecer', ['parafiscales', $liquidacion->id]))->assertSessionHas('success');
    expect(ComprobanteNomina::sole())->valores->toBeNull()->banco_id->toBe($banco->id);
});

test('el comprobante de nomina lleva el neto por forma de pago y la provision general', function () {
    Empleado::query()->where('nombre_corto', 'MARIA')->update(['forma_pago' => 'efectivo']);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();
    $filas = $liquidacion->empleados()->get();

    $comprobantes = $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertOk()->viewData('comprobantes');
    $nomina = collect($comprobantes['nomina']['lineas']);
    $provision = collect($comprobantes['provision']['lineas']);
    $totalProvisiones = (float) $filas->sum(fn ($fila) => $fila->totalProvisiones());

    expect($nomina->where('clave', 'neto_efectivo')->count() + $nomina->where('clave', 'neto_bancos')->count())->toBe(2)
        ->and($nomina->firstWhere('clave', 'neto_efectivo')['credito'] + $nomina->firstWhere('clave', 'neto_bancos')['credito'])->toBe((float) $filas->sum('neto_pagar'))
        ->and($comprobantes['nomina']['debito'])->toBe($comprobantes['nomina']['credito'])
        ->and($provision->firstWhere('clave', 'provision_gasto'))->toMatchArray(['cuenta' => '510599', 'debito' => round($totalProvisiones), 'tercero' => 'GENERAL'])
        ->and($provision->firstWhere('clave', 'provision_pasivo'))->toMatchArray(['cuenta' => '261025', 'credito' => round($totalProvisiones)]);
});
