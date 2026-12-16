<?php

use App\Models\Banco;
use App\Models\Nomina\ComprobanteNomina;
use App\Models\Nomina\CuentaContableNomina;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\ParametroLiquidacion;
use App\Models\Nomina\PlanillaTurno;
use App\Models\Nomina\Turno;
use App\Models\User;
use App\Services\Nomina\ComprobantesNominaService;
use App\Services\Nomina\NominaLiquidacionService;
use App\Services\Nomina\PlanillaTurnosService;
use App\Services\Nomina\PrestacionesSocialesService;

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
        'pagos' => [['medio' => (string) $banco->id]],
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

test('el mes se puede liquidar por quincenas con los recargos de cada quincena', function () {
    $turno = Turno::factory()->create(['hora_inicio' => '22:00', 'hora_fin' => '06:00']);
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::query()->where('nombre_corto', 'ROSA')->sole();
    app(PlanillaTurnosService::class)->guardar($planilla, [$rosa->id => ['2026-11-03' => $turno->id, '2026-11-20' => [$turno->id], '2026-11-21' => $turno->id]]);

    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11, 'tipo' => 'quincena', 'quincena' => 1])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11, 'tipo' => 'quincena', 'quincena' => 2])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11, 'tipo' => 'quincena', 'quincena' => 2])
        ->assertSessionHasErrors(['mes' => 'Ya existe la nómina de esa quincena.']);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11])
        ->assertSessionHasErrors(['mes' => 'Ese mes ya se liquida por quincenas.']);

    [$primera, $segunda] = LiquidacionNomina::query()->orderBy('quincena')->get()->all();
    $filaPrimera = $primera->empleados()->where('empleado_id', $rosa->id)->sole();
    $filaSegunda = $segunda->empleados()->where('empleado_id', $rosa->id)->sole();

    expect($primera->titulo())->toBe('NÓMINA DE LA PRIMERA QUINCENA DE NOVIEMBRE 2026')
        ->and($filaPrimera->dias_trabajados)->toBe(15)
        ->and($filaSegunda->dias_trabajados)->toBe(15)
        ->and($filaPrimera->horas_nocturnas)->toBe(8.0)
        ->and($filaSegunda->horas_nocturnas)->toBe(16.0)
        ->and(array_keys($this->actingAs($this->admin)->get(route('nomina.nominas.show', $primera))->assertOk()->viewData('comprobantes')))->toBe(['nomina', 'parafiscales', 'provision']);

    // La primera quincena no cierra la planilla; la segunda sí.
    $this->actingAs($this->admin)->patch(route('nomina.nominas.aprobar', $primera))->assertSessionHas('success');
    expect($planilla->fresh()->estaCerrada())->toBeFalse();
    $this->actingAs($this->admin)->patch(route('nomina.nominas.aprobar', $segunda))->assertSessionHas('success');
    expect($planilla->fresh()->estaCerrada())->toBeTrue()
        ->and(app(PrestacionesSocialesService::class)->acumulados(2026)[0]['meses'])->toBe(1);
});

test('una nomina se reabre para corregirla o se anula y deja de contar', function () {
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();
    $this->actingAs($this->admin)->patch(route('nomina.nominas.aprobar', $liquidacion));

    $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertOk()
        ->assertSee('Reabrir para corregir')->assertSee('Anular nómina');
    expect(app(PrestacionesSocialesService::class)->acumulados(2026))->toHaveCount(2);

    $this->actingAs($this->admin)->patch(route('nomina.nominas.anular', $liquidacion), [])->assertSessionHasErrors('motivo_anulacion');
    $this->actingAs($this->admin)->patch(route('nomina.nominas.anular', $liquidacion), ['motivo_anulacion' => 'Se liquidó con el sueldo errado'])
        ->assertSessionHas('success');

    $anulada = $liquidacion->fresh();
    expect($anulada->estaAnulada())->toBeTrue()
        ->and($anulada->anulada_por)->toBe('GERMAN ADMIN')
        ->and(app(PrestacionesSocialesService::class)->acumulados(2026))->toBe([]);

    // Anulada no se modifica ni se reabre, y deja crear de nuevo la nómina del mes.
    $this->actingAs($this->admin)->put(route('nomina.nominas.update', $anulada), ['filas' => []])->assertSessionHas('error', 'La nómina está anulada: no se puede modificar.');
    $this->actingAs($this->admin)->patch(route('nomina.nominas.reabrir', $anulada))->assertSessionHas('error');
    $this->actingAs($this->admin)->get(route('nomina.nominas.show', $anulada))->assertOk()->assertSee('ANULADA')->assertSee('Se liquidó con el sueldo errado');
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11])->assertSessionHasNoErrors();
    expect(LiquidacionNomina::query()->count())->toBe(2);
});

test('la forma de pago se cambia con la nomina cerrada y cambia el comprobante', function () {
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();
    $this->actingAs($this->admin)->patch(route('nomina.nominas.aprobar', $liquidacion));
    $maria = $liquidacion->empleados()->whereRelation('empleado', 'nombre_corto', 'MARIA')->sole();

    $this->actingAs($this->admin)->patch(route('nomina.nominas.medios-pago', $liquidacion), ['medios' => [$maria->id => 'Efectivo']])
        ->assertSessionHas('success');

    $comprobante = $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertOk()->viewData('comprobantes')['nomina'];
    expect($maria->fresh()->medio_pago)->toBe('Efectivo')
        ->and($liquidacion->fresh()->estaAprobada())->toBeTrue()
        ->and(collect($comprobante['lineas'])->firstWhere('clave', 'neto_efectivo')['credito'])->toBe((float) $maria->neto_pagar);
});

test('el neto del comprobante se paga con varios bancos, varios pagos del mismo banco y efectivo', function () {
    CuentaContableNomina::query()->where('concepto', 'efectivo')->update(['cuenta' => '11050501']);
    $davivienda = Banco::query()->create(['name' => 'Davivienda', 'cuenta_contable' => '11100501']);
    $bbva = Banco::query()->create(['name' => 'BBVA', 'cuenta_contable' => '11100502']);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();
    $total = (float) collect(app(ComprobantesNominaService::class)->generar('parafiscales', $liquidacion)['lineas'])->firstWhere('clave', 'banco')['credito'];

    $this->actingAs($this->admin)->post(route('nomina.comprobantes.guardar', ['parafiscales', $liquidacion->id]), [
        'pagos' => [['medio' => (string) $davivienda->id, 'valor' => 100000], ['medio' => (string) $davivienda->id, 'valor' => 50000], ['medio' => 'efectivo', 'valor' => 20000], ['medio' => (string) $bbva->id, 'valor' => '']],
    ])->assertSessionHasNoErrors();

    $comprobante = app(ComprobantesNominaService::class)->generar('parafiscales', $liquidacion);
    $pagos = collect($comprobante['lineas'])->filter(fn (array $linea): bool => $linea['banco'])->values();
    expect($pagos->map(fn (array $linea): array => [$linea['cuenta'], $linea['tercero'], $linea['credito']])->all())->toBe([
        ['11100501', 'DAVIVIENDA', 100000.0],
        ['11100501', 'DAVIVIENDA', 50000.0],
        ['11050501', 'GENERAL', 20000.0],
        ['11100502', 'BBVA', $total - 170000],
    ])->and($comprobante['debito'])->toBe($comprobante['credito']);

    // Solo un pago puede ir sin valor (el que lleva el resto).
    $this->actingAs($this->admin)->post(route('nomina.comprobantes.guardar', ['parafiscales', $liquidacion->id]), [
        'pagos' => [['medio' => (string) $davivienda->id, 'valor' => ''], ['medio' => (string) $bbva->id, 'valor' => '']],
    ])->assertSessionHasErrors('pagos');
});

test('la forma de pago de la nomina la define el administrador con bancos y efectivo sin depender de los empleados', function () {
    CuentaContableNomina::query()->where('concepto', 'efectivo')->update(['cuenta' => '11050501']);
    $davivienda = Banco::query()->create(['name' => 'Davivienda', 'cuenta_contable' => '11100501']);
    $bbva = Banco::query()->create(['name' => 'BBVA', 'cuenta_contable' => '11100502']);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11]);
    $liquidacion = LiquidacionNomina::sole();
    $this->actingAs($this->admin)->patch(route('nomina.nominas.aprobar', $liquidacion));
    $maria = $liquidacion->empleados()->whereRelation('empleado', 'nombre_corto', 'MARIA')->sole();
    $maria->update(['medio_pago' => 'Efectivo']);
    $neto = (float) $liquidacion->empleados()->sum('neto_pagar');
    $servicio = app(ComprobantesNominaService::class);

    // Sin definirla se propone el efectivo de los empleados que cobran en efectivo.
    expect($servicio->formaDePago($liquidacion)['pagos'][0])->toBe(['medio' => 'efectivo', 'valor' => round($maria->neto_pagar)]);

    $this->actingAs($this->admin)->put(route('nomina.nominas.forma-pago', $liquidacion), [
        'pagos' => [['medio' => 'efectivo', 'valor' => 300000], ['medio' => (string) $davivienda->id, 'valor' => 1000000], ['medio' => (string) $bbva->id, 'valor' => '']],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $forma = $servicio->formaDePago($liquidacion);
    expect($forma['definida'])->toBeTrue()
        ->and(collect($forma['detalle'])->map(fn (array $pago): array => [$pago['medio'], $pago['valor']])->all())->toBe([
            ['Efectivo (caja)', 300000.0], ['DAVIVIENDA', 1000000.0], ['BBVA', $neto - 1300000],
        ])
        ->and($forma['diferencia'])->toBe(0.0);
    $comprobante = $servicio->generar('nomina', $liquidacion);
    expect(collect($comprobante['lineas'])->firstWhere('clave', 'neto_efectivo'))->toBeNull()
        ->and($comprobante['debito'])->toBe($comprobante['credito']);

    $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertOk()->assertSee('Guardar forma de pago')->assertSee('Forma de pago definida por el administrador');

    // Solo un pago sin valor, y nada en una nómina anulada.
    $this->actingAs($this->admin)->put(route('nomina.nominas.forma-pago', $liquidacion), [
        'pagos' => [['medio' => (string) $davivienda->id, 'valor' => ''], ['medio' => (string) $bbva->id, 'valor' => '']],
    ])->assertSessionHasErrors('pagos');
    $liquidacion->update(['estado' => LiquidacionNomina::ESTADO_ANULADA]);
    $this->actingAs($this->admin)->put(route('nomina.nominas.forma-pago', $liquidacion), ['pagos' => [['medio' => 'efectivo', 'valor' => '']]])
        ->assertSessionHas('error');
});

test('acumula dos nominas del mes en una con su forma de pago y contabilidad', function () {
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11, 'tipo' => 'quincena', 'quincena' => 1]);
    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11, 'tipo' => 'quincena', 'quincena' => 2]);
    [$primera, $segunda] = LiquidacionNomina::query()->orderBy('id')->get()->all();

    $respuesta = $this->actingAs($this->admin)->get(route('nomina.nominas.acumulada', ['ids' => [$primera->id, $segunda->id]]))
        ->assertOk()->assertSee('Nómina acumulada')->assertSee('COMPROBANTE CONTABLE DE LA NÓMINA ACUMULADA');
    $neto = (float) $primera->empleados()->sum('neto_pagar') + (float) $segunda->empleados()->sum('neto_pagar');
    $comprobantes = collect($respuesta->viewData('comprobantes'))->keyBy('tipo');

    expect($respuesta->viewData('empleados'))->toHaveCount(2)
        ->and($respuesta->viewData('empleados')->sum('neto'))->toBe($neto)
        ->and($respuesta->viewData('formaPago')['neto'])->toBe($neto)
        ->and($comprobantes->keys()->all())->toBe(['nomina', 'parafiscales', 'provision'])
        ->and($comprobantes['nomina']['debito'])->toBe($comprobantes['nomina']['credito'])
        ->and(collect($comprobantes['nomina']['lineas'])->contains(fn (array $linea): bool => str_contains($linea['concepto'], 'NÓMINAS No. '.$primera->id.' Y '.$segunda->id)))->toBeTrue();

    // Una sola nómina o de meses distintos no se acumula.
    $this->actingAs($this->admin)->get(route('nomina.nominas.acumulada', ['ids' => [$primera->id]]))->assertSessionHasErrors('ids');
    $diciembre = app(NominaLiquidacionService::class)->crear(2026, 12);
    $this->actingAs($this->admin)->get(route('nomina.nominas.acumulada', ['ids' => [$primera->id, $diciembre->id]]))
        ->assertRedirect(route('nomina.nominas.index'))->assertSessionHas('error', 'Solo se acumulan nóminas del mismo mes.');
});
