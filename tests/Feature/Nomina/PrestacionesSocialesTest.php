<?php

use App\Models\Nomina\Dotacion;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\LiquidacionContrato;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\ParametroLiquidacion;
use App\Models\User;
use App\Services\Nomina\NominaLiquidacionService;
use App\Services\Nomina\PrestacionesSocialesService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR]);
    ParametroLiquidacion::factory()->create(['vigente_desde' => '2025-01-01']);
});

/**
 * Nómina aprobada del mes con los empleados vinculados (30 días, sin novedades).
 */
function nominaAprobada(int $anio, int $mes): LiquidacionNomina
{
    $liquidacion = app(NominaLiquidacionService::class)->crear($anio, $mes);
    $liquidacion->update(['estado' => LiquidacionNomina::ESTADO_APROBADA]);

    return $liquidacion;
}

test('cuenta los dias como DAYS360 de la plantilla y liquida el contrato al retiro', function () {
    $servicio = app(PrestacionesSocialesService::class);
    // Ejemplo de la hoja LIQUIDADOR PREST. SOC.: ingreso 01/12/2025, retiro 22/08/2026.
    expect($servicio->dias360(CarbonImmutable::parse('2025-12-01'), CarbonImmutable::parse('2026-08-22')))->toBe(262)
        ->and($servicio->dias360(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-08-22')))->toBe(232)
        ->and($servicio->dias360(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-08-22')))->toBe(52)
        ->and($servicio->dias360(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31')))->toBe(360);

    // Sin nóminas aprobadas la base es sueldo + auxilio: 1.750.905 + 249.095 = 2.000.000.
    $empleado = Empleado::factory()->create(['nombre_corto' => 'MICHAEL', 'fecha_ingreso' => '2025-12-01']);

    $this->actingAs($this->admin)->post(route('nomina.liquidaciones-contrato.store'), [
        'empleado_id' => $empleado->id,
        'fecha_retiro' => '2026-08-22',
        'motivo_retiro' => 'Finalización de contrato a término fijo',
        'sueldo_pendiente' => 1228400,
        'auxilio_transporte' => 146600,
        'otras_deducciones' => 29550,
        'registrar_retiro' => 1,
    ])->assertSessionHasNoErrors();

    $liquidacion = LiquidacionContrato::sole();
    expect($liquidacion->only(['salario_base', 'dias_anio', 'dias_semestre', 'dias_contrato', 'cesantias', 'intereses_cesantias', 'prima', 'vacaciones', 'salud', 'pension']))->toBe([
        'salario_base' => 2000000.0, 'dias_anio' => 232, 'dias_semestre' => 52, 'dias_contrato' => 262,
        // Vacaciones del libro: 262 días desde el ingreso = 10,92 días × base ÷ 30.
        'cesantias' => 1288889.0, 'intereses_cesantias' => 99674.0, 'prima' => 288889.0, 'vacaciones' => 727778.0,
        'salud' => 49136.0, 'pension' => 49136.0,
    ])
        ->and($liquidacion->dias_vacaciones)->toBe(10.92)
        ->and($liquidacion->neto_pagar)->toBe(1228400 + 146600 + 1288889 + 99674 + 288889 + 727778 - 49136 - 49136 - 29550.0)
        ->and($empleado->fresh())->activo->toBeFalse()->fecha_retiro->toDateString()->toBe('2026-08-22');

    $this->actingAs($this->admin)->get(route('nomina.liquidaciones-contrato.show', $liquidacion))
        ->assertOk()->assertSee('LIQUIDACIÓN CONTRATO DE TRABAJO')->assertSee('$ 1.288.889');
    $this->actingAs($this->admin)->get(route('nomina.liquidaciones-contrato.show', [$liquidacion, 'pdf' => 1]))->assertOk()->assertDownload();

    // Comprobante de liquidación: cuadra y reversa la provisión de las prestaciones.
    $comprobante = $this->actingAs($this->admin)->get(route('nomina.liquidaciones-contrato.show', $liquidacion))
        ->assertSee('COMPROBANTE CONTABLE DE LIQUIDACIÓN DE CONTRATO Y PRESTACIONES SOCIALES')->viewData('comprobante');
    expect($comprobante['debito'])->toBe($comprobante['credito'])
        ->and(collect($comprobante['lineas'])->firstWhere('clave', 'banco')['credito'])->toBe($liquidacion->neto_pagar)
        ->and(collect($comprobante['lineas'])->firstWhere('clave', 'reversa_pasivo')['debito'])->toBe($liquidacion->subtotalPrestaciones());

    // Corregir: 10 días de sanción y salario base digitado.
    $this->actingAs($this->admin)->get(route('nomina.liquidaciones-contrato.edit', $liquidacion))->assertOk()
        ->assertSee('Corregir liquidación de contrato')->assertSee('Días de sanción a descontar')->assertSee('10,92 días pendientes');
    $this->actingAs($this->admin)->put(route('nomina.liquidaciones-contrato.update', $liquidacion), [
        'fecha_retiro' => '2026-08-22', 'motivo_retiro' => 'Finalización de contrato a término fijo',
        'sueldo_pendiente' => 1228400, 'auxilio_transporte' => 146600, 'otras_deducciones' => 29550,
        'dias_sancion' => 10, 'salario_base' => 1800000,
    ])->assertSessionHasNoErrors()->assertRedirect(route('nomina.liquidaciones-contrato.show', $liquidacion));
    expect($liquidacion->fresh()->only(['salario_base', 'base_manual', 'dias_anio', 'dias_semestre', 'dias_sancion', 'cesantias', 'prima']))->toBe([
        'salario_base' => 1800000.0, 'base_manual' => true, 'dias_anio' => 222, 'dias_semestre' => 42, 'dias_sancion' => 10,
        'cesantias' => round(1800000 / 360 * 222), 'prima' => round(1800000 / 2 / 180 * 42),
    ])->and(LiquidacionContrato::count())->toBe(1);

    // La fecha de retiro no puede ser anterior al ingreso.
    $this->actingAs($this->admin)->post(route('nomina.liquidaciones-contrato.store'), [
        'empleado_id' => $empleado->id, 'fecha_retiro' => '2025-01-01', 'motivo_retiro' => 'Renuncia voluntaria',
    ])->assertSessionHasErrors('fecha_retiro');
});

test('acumula las nominas aprobadas, calcula la prima del semestre y la lleva a la nomina de diciembre', function () {
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA', 'fecha_ingreso' => '2024-01-01']);
    // Ingresó el 16 de octubre: 75 días del segundo semestre.
    $nuevo = Empleado::factory()->create(['nombre_corto' => 'NUEVO', 'fecha_ingreso' => '2026-10-16', 'recibe_auxilio_transporte' => false]);

    nominaAprobada(2026, 7);
    $agosto = nominaAprobada(2026, 8);
    // Una nómina en borrador no cuenta.
    app(NominaLiquidacionService::class)->crear(2026, 9);
    $agosto->empleados()->where('empleado_id', $rosa->id)->update(['prima' => 100000]);

    $acumulados = collect(app(PrestacionesSocialesService::class)->acumulados(2026))->keyBy(fn ($fila) => $fila['empleado']->nombre_corto);
    expect($acumulados['ROSA'])->toMatchArray(['meses' => 2, 'sueldo' => 3501810.0, 'auxilio' => 498190.0, 'total_salarios' => 4000000.0, 'prima' => 100000.0])
        ->and($acumulados->has('NUEVO'))->toBeFalse();

    $prima = collect(app(PrestacionesSocialesService::class)->primaSemestral(2026, 2))->keyBy(fn ($fila) => $fila['empleado']->nombre_corto);
    // ROSA: promedio 2.000.000 × 180 días / 360. NUEVO: sin historial, sueldo sin auxilio × 75 / 360.
    expect($prima['ROSA'])->toMatchArray(['dias' => 180, 'promedio' => 2000000.0, 'prima' => 1000000.0, 'sin_historial' => false, 'ya_pagada' => 100000.0])
        ->and($prima['NUEVO'])->toMatchArray(['dias' => 75, 'prima' => round(1750905 * 75 / 360), 'sin_historial' => true]);

    $this->actingAs($this->admin)->get(route('nomina.prestaciones.prima', ['anio' => 2026, 'semestre' => 2]))
        ->assertOk()->assertSee('Prima semestral · Segundo semestre 2026')->assertSee('1.000.000');

    // Llevar a nómina crea la nómina adicional de liquidación de prestaciones sociales de diciembre.
    $diciembre = app(NominaLiquidacionService::class)->crear(2026, 12);
    $aplicar = ['concepto' => 'prima', 'anio' => 2026, 'mes' => 12, 'valores' => [$rosa->id => 1000000, $nuevo->id => 364772]];
    $this->actingAs($this->admin)->post(route('nomina.prestaciones.aplicar'), $aplicar)->assertSessionHasNoErrors();

    $prestaciones = LiquidacionNomina::query()->where('tipo', LiquidacionNomina::TIPO_PRESTACIONES)->sole();
    $filaRosa = $prestaciones->empleados()->where('empleado_id', $rosa->id)->sole();
    expect($prestaciones->mes)->toBe(12)
        ->and($filaRosa->prima)->toBe(1000000.0)
        ->and($filaRosa->basico)->toBe(0.0)
        ->and($filaRosa->neto_pagar)->toBe(1000000.0)
        ->and((float) $diciembre->empleados()->sum('prima'))->toBe(0.0);

    // Se vuelve a llevar a la misma nómina mientras esté abierta; cerrada, se crea otra.
    $this->actingAs($this->admin)->post(route('nomina.prestaciones.aplicar'), $aplicar)->assertRedirect(route('nomina.nominas.show', $prestaciones));
    $prestaciones->update(['estado' => LiquidacionNomina::ESTADO_APROBADA]);
    $this->actingAs($this->admin)->post(route('nomina.prestaciones.aplicar'), $aplicar)->assertSessionHasNoErrors();
    expect(LiquidacionNomina::query()->where('tipo', LiquidacionNomina::TIPO_PRESTACIONES)->count())->toBe(2);
    $prestaciones->update(['estado' => LiquidacionNomina::ESTADO_BORRADOR]);

    // Certificado de ingresos del año.
    $this->actingAs($this->admin)->get(route('nomina.acumulados.certificado', [$rosa, 'anio' => 2026]))
        ->assertOk()->assertSee('CERTIFICADO DE INGRESOS LABORALES AÑO GRAVABLE 2026')->assertSee('$ 4.100.000');
    $this->actingAs($this->admin)->get(route('nomina.acumulados.certificado', [$nuevo, 'anio' => 2026]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('nomina.acumulados.index', ['anio' => 2026]))->assertOk()->assertSee('TOTAL INGRESOS LABORALES');
});

test('consolida cesantias, intereses y vacaciones del año', function () {
    Empleado::factory()->create(['nombre_corto' => 'ROSA', 'fecha_ingreso' => '2024-01-01']);
    nominaAprobada(2026, 1);

    $rosa = Empleado::query()->sole();
    // Disfrutó 15 días: de 1.080 días (45 causados) se deben 30.
    $rosa->vacaciones()->create(['fecha_inicio' => '2025-06-01', 'dias_disfrutados' => 15, 'periodo' => '2024-2025']);

    $fila = app(PrestacionesSocialesService::class)->consolidacion(2026)[0];
    // Cesantías = promedio × días / 360; intereses 12 %; vacaciones = días que se deben × promedio / 30; sin salud ni pensión.
    expect($fila)->toMatchArray(['dias' => 360, 'promedio' => 2000000.0, 'cesantias' => 2000000.0, 'intereses' => 240000.0,
        'dias_vacaciones' => 30.0, 'vacaciones' => 2000000.0])
        ->and($fila)->not->toHaveKeys(['salud', 'pension'])
        // La prima del segundo semestre no se ha pagado: queda pendiente.
        ->and($fila['prima_pendiente'])->toBeGreaterThan(0.0);

    $pantalla = $this->actingAs($this->admin)->get(route('nomina.prestaciones.consolidacion', ['anio' => 2026]))
        ->assertOk()->assertSee('Cesantías a consignar al fondo')->assertSee('240.000')->assertSee('PRIMA PENDIENTE')
        ->assertSee('COMPROBANTE CONTABLE DE CONSOLIDACIÓN DE PRESTACIONES SOCIALES');
    $comprobante = $pantalla->viewData('comprobante');
    $lineas = collect($comprobante['lineas']);
    expect($comprobante['debito'])->toBe($comprobante['credito'])
        ->and($lineas->firstWhere('clave', 'consolidado_cesantias|'.$rosa->id))->toMatchArray(['cuenta' => '251010', 'credito' => 2000000.0])
        ->and($lineas->firstWhere('clave', 'vacaciones|'.$rosa->id))->toMatchArray(['cuenta' => '510539', 'debito' => 2000000.0])
        ->and($lineas->firstWhere('clave', 'reversa_pasivo'))->toMatchArray(['cuenta' => '261025', 'debito' => 2000000.0 + 240000.0 + 2000000.0]);
});

test('en termino fijo la prima va desde el ingreso salvo que las prestaciones se hayan liquidado al renovar', function () {
    // Renovaciones sin liquidar: el semestre completo.
    $fijo = Empleado::factory()->create(['nombre_corto' => 'GROSSO', 'fecha_ingreso' => '2025-11-05', 'tipo_contrato' => 'fijo', 'fecha_vencimiento_contrato' => '2027-11-05']);
    $prima = fn () => collect(app(PrestacionesSocialesService::class)->primaSemestral(2026, 2))->firstWhere('empleado.id', $fijo->id);
    expect($prima())->toMatchArray(['dias' => 180, 'termino_fijo' => true]);

    // Al renovar se liquidaron las prestaciones hasta el 31 de agosto: cuenta desde el 1 de septiembre.
    $this->actingAs($this->admin)->get(route('nomina.empleados.edit', $fijo))->assertOk()->assertSee('Prestaciones liquidadas hasta');
    $fijo->update(['prestaciones_liquidadas_hasta' => '2026-08-31']);
    expect($prima())->toMatchArray(['dias' => 120])
        ->and($prima()['prestaciones_desde']->toDateString())->toBe('2026-09-01');

    $this->actingAs($this->admin)->get(route('nomina.prestaciones.prima', ['anio' => 2026, 'semestre' => 2]))
        ->assertOk()->assertSee('Término fijo · prestaciones desde 01/09/2026')->assertSee('NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE DICIEMBRE 2026');
});

test('controla vacaciones, dotacion y emite la certificacion laboral', function () {
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA', 'nombres' => 'Rosa', 'apellidos' => 'Rivera', 'fecha_ingreso' => '2024-01-01', 'cargo' => 'OPERARIO DE ISLAS']);

    $control = app(PrestacionesSocialesService::class)->controlVacaciones($rosa, CarbonImmutable::parse('2025-12-30'));
    expect($control)->toMatchArray(['dias_laborados' => 720, 'periodos' => 2, 'causados' => 30.0, 'tomados' => 0, 'semaforo' => 'rojo']);

    $this->actingAs($this->admin)->post(route('nomina.vacaciones.store', $rosa), ['fecha_inicio' => '2025-06-01', 'dias_disfrutados' => 15, 'periodo' => '2024-2025'])
        ->assertRedirect(route('nomina.vacaciones.show', $rosa));
    $this->actingAs($this->admin)->post(route('nomina.vacaciones.store', $rosa), ['fecha_inicio' => '2025-07-01'])->assertSessionHasErrors('dias_disfrutados');
    expect(app(PrestacionesSocialesService::class)->controlVacaciones($rosa->fresh(), CarbonImmutable::parse('2025-12-30')))
        ->toMatchArray(['tomados' => 15, 'saldo' => 15.0, 'semaforo' => 'amarillo']);
    $this->actingAs($this->admin)->get(route('nomina.vacaciones.index'))->assertOk()->assertSee('Rosa Rivera');

    $this->actingAs($this->admin)->post(route('nomina.dotaciones.store'), [
        'empleado_id' => $rosa->id, 'anio' => 2026, 'entrega' => 1, 'fecha_entrega' => '2026-04-20', 'elementos' => '2 camisas y 1 pantalón',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('nomina.dotaciones.store'), [
        'empleado_id' => $rosa->id, 'anio' => 2026, 'entrega' => 1, 'fecha_entrega' => '2026-04-21', 'elementos' => 'Botas',
    ])->assertSessionHasErrors('entrega');
    expect(Dotacion::count())->toBe(1);
    $this->actingAs($this->admin)->get(route('nomina.dotaciones.index', ['anio' => 2026]))->assertOk()->assertSee('Entregada 20/04/2026');

    $this->actingAs($this->admin)->get(route('nomina.empleados.certificacion', [$rosa, 'dirigido_a' => 'Banco Agrario']))
        ->assertOk()->assertSee('BANCO AGRARIO')->assertSee('OPERARIO DE ISLAS')->assertSee('$1.750.905');
    $this->actingAs($this->admin)->get(route('nomina.empleados.certificacion', [$rosa, 'incluir_salario' => 0]))
        ->assertOk()->assertDontSee('$1.750.905');
    $this->actingAs($this->admin)->get(route('nomina.empleados.certificacion', [$rosa, 'pdf' => 1]))->assertOk()->assertDownload();
});

test('muestra las cifras de las nominas que componen la base de liquidacion del contrato', function () {
    $empleado = Empleado::factory()->create(['nombre_corto' => 'MICHAEL', 'fecha_ingreso' => '2025-12-01', 'salario_basico' => 1750905]);
    nominaAprobada(2026, 6);
    $julio = nominaAprobada(2026, 7);
    $julio->empleados()->update(['dias_trabajados' => 15]);
    app(NominaLiquidacionService::class)->recalcular($julio);

    $detalle = app(PrestacionesSocialesService::class)->detalleBaseLiquidacion($empleado, CarbonImmutable::parse('2026-08-22'));
    expect($detalle['filas'])->toHaveCount(2)
        ->and(array_column($detalle['filas'], 'dias'))->toBe([30, 15])
        // Julio con 15 días se lleva a 30 para no bajar el promedio.
        ->and($detalle['filas'][1]['a_30_dias'])->toEqualWithDelta($detalle['filas'][1]['ingreso'] * 2, 0.01)
        ->and($detalle['promedio'])->toBe(app(PrestacionesSocialesService::class)->salarioBaseLiquidacion($empleado, CarbonImmutable::parse('2026-08-22')));

    $this->actingAs($this->admin)->get(route('nomina.liquidaciones-contrato.create', ['empleado' => $empleado->id, 'fecha_retiro' => '2026-08-22']))
        ->assertOk()->assertSee('Cifras de la base de liquidación (2 nómina(s)');
    $this->actingAs($this->admin)->post(route('nomina.liquidaciones-contrato.store'), [
        'empleado_id' => $empleado->id, 'fecha_retiro' => '2026-08-22', 'motivo_retiro' => 'Renuncia voluntaria',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('nomina.liquidaciones-contrato.show', LiquidacionContrato::sole()))
        ->assertOk()->assertSee('PROMEDIO (SALARIO BASE DE LIQUIDACIÓN)')->assertSee($julio->titulo());
});
