<?php

use App\Models\Nomina\Ausencia;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\ParametroLiquidacion;
use App\Models\User;
use App\Services\Nomina\PrestacionesSocialesService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR]);
    ParametroLiquidacion::factory()->create(['vigente_desde' => '2025-01-01']);
    $this->rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA', 'fecha_ingreso' => '2024-01-01']);
});

test('registra incapacidades y permisos sin cruces de fechas', function () {
    $this->actingAs($this->admin)->post(route('nomina.ausencias.store'), [
        'empleado_id' => $this->rosa->id, 'tipo' => 'incapacidad', 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-14',
    ])->assertSessionHasNoErrors()->assertRedirect(route('nomina.ausencias.index', ['anio' => 2026]));

    $this->actingAs($this->admin)->post(route('nomina.ausencias.store'), [
        'empleado_id' => $this->rosa->id, 'tipo' => 'permiso_no_remunerado', 'fecha_inicio' => '2026-11-14', 'fecha_fin' => '2026-11-15',
    ])->assertSessionHasErrors(['fecha_inicio' => 'El empleado ya tiene una novedad en esas fechas.']);

    expect(Ausencia::sole()->dias())->toBe(5)
        ->and($this->rosa->diasAusente(CarbonImmutable::parse('2026-11-12'), CarbonImmutable::parse('2026-11-30')))->toBe(3);

    $this->actingAs($this->admin)->get(route('nomina.ausencias.index', ['anio' => 2026]))->assertOk()->assertSee($this->rosa->nombre_completo)->assertSee('Incapacidad');
});

test('las ausencias descuentan dias de la nomina, la prima y la liquidacion del contrato', function () {
    Ausencia::query()->create(['empleado_id' => $this->rosa->id, 'tipo' => 'suspension', 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-14']);

    $this->actingAs($this->admin)->post(route('nomina.nominas.store'), ['anio' => 2026, 'mes' => 11])->assertSessionHasNoErrors();
    $liquidacion = LiquidacionNomina::sole();
    expect($liquidacion->empleados()->sole()->dias_trabajados)->toBe(25);
    $this->actingAs($this->admin)->get(route('nomina.nominas.show', $liquidacion))->assertSee('5 día(s) de incapacidad, suspensión o permiso no remunerado');

    $servicio = app(PrestacionesSocialesService::class);
    $prima = collect($servicio->primaSemestral(2026, 2))->first();
    $contrato = $servicio->liquidarContrato($this->rosa, CarbonImmutable::parse('2026-12-31'));

    expect($prima['dias_ausencia'])->toBe(5)->and($prima['dias'])->toBe(175)
        ->and($contrato['dias_ausencia'])->toBe(5)
        ->and($contrato['dias_anio'])->toBe(355)
        ->and($contrato['dias_semestre'])->toBe(175);
});
