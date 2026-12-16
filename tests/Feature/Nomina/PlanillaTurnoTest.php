<?php

use App\Http\Controllers\Nomina\PlanillaTurnoController;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Festivo;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\ParametroLiquidacion;
use App\Models\Nomina\PlanillaTurno;
use App\Models\Nomina\Turno;
use App\Models\User;
use App\Services\Nomina\PlanillaTurnosService;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR]);
    ParametroLiquidacion::factory()->create();
    $this->noche = Turno::factory()->create(['nombre' => '10PM-6AM', 'hora_inicio' => '22:00', 'hora_fin' => '06:00']);
    $this->manana = Turno::factory()->create(['nombre' => '6AM-2PM', 'hora_inicio' => '06:00', 'hora_fin' => '14:00']);
});

test('crea la planilla del mes una sola vez', function () {
    $this->actingAs($this->admin)->post(route('nomina.planillas-turnos.store'), ['anio' => 2026, 'mes' => 11])
        ->assertRedirect(route('nomina.planillas-turnos.edit', PlanillaTurno::sole()));

    $this->actingAs($this->admin)->post(route('nomina.planillas-turnos.store'), ['anio' => 2026, 'mes' => 11])
        ->assertSessionHasErrors('mes');
});

test('las semanas van de domingo a sabado y cubren todo el mes', function () {
    $semanas = app(PlanillaTurnosService::class)->semanas(PlanillaTurno::factory()->make(['anio' => 2026, 'mes' => 12]));

    expect($semanas)->toHaveCount(5)
        ->and($semanas[0][0]->toDateString())->toBe('2026-11-29')
        ->and($semanas[0][0]->isSunday())->toBeTrue()
        ->and($semanas[4][6]->toDateString())->toBe('2027-01-02');
});

test('incluye solo a los empleados con recargos vinculados en el mes', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $islero = Empleado::factory()->create(['nombre_corto' => 'ROSA']);
    $retiradoEnElMes = Empleado::factory()->create(['nombre_corto' => 'MARIA', 'activo' => false, 'fecha_retiro' => '2026-11-10']);
    Empleado::factory()->create(['nombre_corto' => 'ELKIN', 'aplica_recargos' => false]);
    Empleado::factory()->create(['nombre_corto' => 'NUEVO', 'fecha_ingreso' => '2026-12-01']);
    Empleado::factory()->create(['nombre_corto' => 'ANTIGUO', 'activo' => false, 'fecha_retiro' => '2026-10-31']);

    expect(app(PlanillaTurnosService::class)->empleados($planilla)->pluck('id')->all())
        ->toEqualCanonicalizing([$islero->id, $retiradoEnElMes->id]);
});

test('guarda los turnos y liquida recargos nocturnos, festivos y horas por semana', function () {
    Festivo::create(['fecha' => '2026-11-16', 'nombre' => 'Independencia de Cartagena']);
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA']);

    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'turnos' => [$rosa->id => [
            '2026-11-08' => $this->noche->id,
            '2026-11-09' => $this->manana->id,
            '2026-11-10' => '',
            '2026-11-16' => $this->manana->id,
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('nomina.planillas-turnos.edit', [$planilla, 'vista' => 'empleados']));

    $fila = app(PlanillaTurnosService::class)->resumen($planilla)[$rosa->id];

    expect($planilla->asignaciones()->count())->toBe(3)
        ->and($fila['horas_trabajadas'])->toBe(24.0)
        ->and($fila['horas_nocturnas'])->toBe(8.0)
        ->and($fila['horas_festivas'])->toBe(10.0)
        ->and($fila['semanas'])->toBe([0.0, 16.0, 8.0, 0.0, 0.0])
        ->and(round($fila['valor_nocturnas']))->toBe(22285.0)
        ->and(round($fila['valor_festivas']))->toBe(63672.0);

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.liquidacion', $planilla))
        ->assertOk()
        ->assertSee('$ 22.285')
        ->assertSee('$ 63.672');
});

test('rechaza dias fuera del mes y empleados que no estan en la planilla', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create();
    $administrativo = Empleado::factory()->create(['aplica_recargos' => false]);

    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'turnos' => [$rosa->id => ['2026-12-01' => $this->manana->id]],
    ])->assertSessionHasErrors('turnos');

    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'turnos' => [$administrativo->id => ['2026-11-02' => $this->manana->id]],
    ])->assertSessionHasErrors('turnos');

    expect($planilla->asignaciones()->count())->toBe(0);
});

test('cerrar recalcula las horas y bloquea la edicion hasta reabrir', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create();

    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'turnos' => [$rosa->id => ['2026-11-16' => $this->manana->id]],
    ]);
    expect($planilla->asignaciones()->sole()->horas_festivas)->toBe(0.0);

    // El festivo se registró después de programar: al cerrar se tiene en cuenta.
    Festivo::create(['fecha' => '2026-11-16', 'nombre' => 'Independencia de Cartagena']);

    $this->actingAs($this->admin)->patch(route('nomina.planillas-turnos.cerrar', $planilla))
        ->assertRedirect(route('nomina.planillas-turnos.liquidacion', $planilla));

    expect($planilla->fresh()->estaCerrada())->toBeTrue()
        ->and($planilla->asignaciones()->sole()->horas_festivas)->toBe(8.0);

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', $planilla))->assertRedirect(route('nomina.planillas-turnos.show', $planilla));
    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), ['turnos' => []])->assertSessionHas('error');
    expect($planilla->asignaciones()->count())->toBe(1);

    $this->actingAs($this->admin)->patch(route('nomina.planillas-turnos.reabrir', $planilla));
    expect($planilla->fresh()->estaCerrada())->toBeFalse();
});

test('muestra la programacion y la planilla de turnos para imprimir', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA']);
    $planilla->asignaciones()->create(['empleado_id' => $rosa->id, 'turno_id' => $this->noche->id, 'fecha' => '2026-11-03']);

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.index'))->assertOk()->assertSee('NOVIEMBRE 2026');
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', $planilla))
        ->assertOk()
        ->assertSee('name="programacion[2026-11-03]['.$this->noche->id.'][]"', false)
        ->assertSee('Copiar semana anterior');
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', [$planilla, 'vista' => 'empleados']))
        ->assertOk()
        ->assertSee('name="turnos['.$rosa->id.'][2026-11-03][]"', false)
        ->assertSee('Copiar semana anterior');
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.show', $planilla))
        ->assertOk()
        ->assertSeeInOrder(['ROSA', 'Descanso', '10PM-6AM']);
});

test('programa por turno con uno o varios operarios por dia', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA']);
    $maria = Empleado::factory()->create(['nombre_corto' => 'MARIA']);

    // El turno de la noche del 3 lo cubren dos operarios; la mañana del 4, uno.
    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'vista' => 'turnos',
        'programacion' => [
            '2026-11-03' => [$this->noche->id => [$rosa->id, $maria->id]],
            '2026-11-04' => [$this->manana->id => [$rosa->id]],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect(route('nomina.planillas-turnos.edit', [$planilla, 'vista' => 'turnos']));

    expect($planilla->asignaciones()->count())->toBe(3)
        ->and($planilla->asignaciones()->whereDate('fecha', '2026-11-03')->pluck('empleado_id')->sort()->values()->all())->toBe(collect([$rosa->id, $maria->id])->sort()->values()->all());

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', $planilla))->assertOk()->assertSee('MARIA, ROSA');

});

test('las horas de la primera semana incluyen los dias del mes anterior', function () {
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA', 'fecha_ingreso' => '2024-01-01']);
    $noviembre = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $diciembre = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 12]);
    $servicio = app(PlanillaTurnosService::class);

    // La semana 1 de diciembre va del domingo 29 de noviembre al sábado 5 de diciembre.
    $servicio->guardar($noviembre, [$rosa->id => ['2026-11-29' => $this->manana->id, '2026-11-30' => $this->manana->id]]);
    $servicio->guardar($diciembre, [$rosa->id => ['2026-12-01' => $this->manana->id]]);

    $fila = $servicio->resumen($diciembre)[$rosa->id];
    expect($fila['semanas'][0])->toBe(24.0)
        ->and($fila['horas_trabajadas'])->toBe(8.0)
        ->and(array_keys($fila['fuera']))->toBe(['2026-11-29', '2026-11-30']);

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', [$diciembre, 'vista' => 'empleados']))->assertOk()
        ->assertSee('<td class="dia-fuera" data-posicion="0">6AM-2PM</td>', false);
});

test('no se elimina un empleado ni un turno que ya tienen turnos en planillas', function () {
    $planilla = PlanillaTurno::factory()->create();
    $rosa = Empleado::factory()->create();
    $planilla->asignaciones()->create(['empleado_id' => $rosa->id, 'turno_id' => $this->noche->id, 'fecha' => '2026-11-03']);

    $this->actingAs($this->admin)->delete(route('nomina.empleados.destroy', $rosa))->assertSessionHas('error');
    $this->actingAs($this->admin)->delete(route('nomina.turnos.destroy', $this->noche))->assertSessionHas('error');

    expect($rosa->fresh())->not->toBeNull()
        ->and($this->noche->fresh())->not->toBeNull();
});

test('un operario puede tener varios turnos el mismo dia si los horarios no se cruzan', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $armando = Empleado::factory()->create(['nombre_corto' => 'ARMANDO']);
    $tarde = Turno::factory()->create(['nombre' => '2PM-10PM', 'hora_inicio' => '14:00', 'hora_fin' => '22:00']);

    // Mañana y tarde el 3 (se tocan a las 2 p. m.), y la noche del 3 que empieza cuando acaba la tarde.
    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'vista' => 'turnos',
        'programacion' => ['2026-11-03' => [
            $this->manana->id => [$armando->id],
            $tarde->id => [$armando->id],
            $this->noche->id => [$armando->id],
        ]],
    ])->assertSessionHasNoErrors();

    $fila = app(PlanillaTurnosService::class)->resumen($planilla)[$armando->id];
    expect($planilla->asignaciones()->count())->toBe(3)
        ->and(collect($fila['dias']['2026-11-03'])->pluck('turno.nombre')->all())->toBe(['6AM-2PM', '2PM-10PM', '10PM-6AM'])
        ->and($fila['horas_trabajadas'])->toBe(24.0);

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.show', $planilla))->assertOk()->assertSee('6AM-2PM<br>2PM-10PM<br>10PM-6AM', false);
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.liquidacion', $planilla))->assertOk()->assertSee('6AM-2PM<br>2PM-10PM<br>10PM-6AM', false);

    // Por empleado también se pueden marcar varios turnos en el día.
    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'turnos' => [$armando->id => ['2026-11-04' => [$this->manana->id, $tarde->id]]],
    ])->assertSessionHasNoErrors();
    expect($planilla->asignaciones()->whereDate('fecha', '2026-11-04')->count())->toBe(2);
});

test('bloquea programar a un operario en horarios que se cruzan', function (array $programacion, string $mensaje) {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $armando = Empleado::factory()->create(['nombre_corto' => 'ARMANDO']);
    $turnos = [
        'manana' => $this->manana,
        'noche' => $this->noche,
        'medio' => Turno::factory()->create(['nombre' => '12PM-8PM', 'hora_inicio' => '12:00', 'hora_fin' => '20:00']),
        'madrugada' => Turno::factory()->create(['nombre' => '5AM-1PM', 'hora_inicio' => '05:00', 'hora_fin' => '13:00']),
    ];
    $enviado = [];
    foreach ($programacion as $fecha => $nombres) {
        foreach ($nombres as $nombre) {
            $enviado[$fecha][$turnos[$nombre]->id] = [$armando->id];
        }
    }

    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), ['vista' => 'turnos', 'programacion' => $enviado])
        ->assertSessionHasErrors(['turnos' => $mensaje]);
    expect($planilla->asignaciones()->count())->toBe(0);
})->with([
    'el mismo día' => [
        ['2026-11-24' => ['manana', 'medio']],
        'ARMANDO ya está en el turno 6AM-2PM del 24/11: no se puede programar en 12PM-8PM del 24/11 porque los horarios se cruzan.',
    ],
    'la noche anterior' => [
        ['2026-11-23' => ['noche'], '2026-11-24' => ['madrugada']],
        'ARMANDO ya está en el turno 10PM-6AM del 23/11: no se puede programar en 5AM-1PM del 24/11 porque los horarios se cruzan.',
    ],
]);

test('la planilla muestra solo los horarios que se llamaron y enlaza al catalogo', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA']);

    // Sin horarios elegidos se muestran todos los activos.
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', $planilla))->assertOk()
        ->assertSee('<tr data-turno="'.$this->noche->id.'" class="">', false)
        ->assertSee('<tr data-turno="'.$this->manana->id.'" class="">', false)
        ->assertSee(route('nomina.turnos.index'), false);

    $this->actingAs($this->admin)->put(route('nomina.planillas-turnos.update', $planilla), [
        'vista' => 'turnos',
        'horarios' => [$this->manana->id],
        'programacion' => ['2026-11-03' => [$this->noche->id => [$rosa->id]]],
    ])->assertSessionHasNoErrors();

    expect($planilla->fresh()->horarios)->toBe([$this->manana->id]);

    // Se muestran el horario llamado y el que ya tiene operarios; los demás quedan ocultos.
    $otro = Turno::factory()->create(['nombre' => '2PM-10PM', 'hora_inicio' => '14:00', 'hora_fin' => '22:00']);
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.edit', $planilla))->assertOk()
        ->assertSee('<tr data-turno="'.$this->manana->id.'" class="">', false)
        ->assertSee('<tr data-turno="'.$this->noche->id.'" class="">', false)
        ->assertSee('<tr data-turno="'.$otro->id.'" class="d-none">', false);
});

test('una planilla cerrada se reabre o se anula mientras la nomina del mes no este cerrada', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11, 'estado' => PlanillaTurno::ESTADO_CERRADA]);

    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.index'))->assertOk()->assertSee('Reabrir')->assertSee('Anular');
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.show', $planilla))->assertOk()->assertSee('Reabrir para modificar');
    $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.liquidacion', $planilla))->assertOk()
        ->assertSee('<th class="text-end">Valor RN</th>', false)->assertSee('<th class="text-end">Total recargos</th>', false);

    $this->actingAs($this->admin)->patch(route('nomina.planillas-turnos.reabrir', $planilla))->assertRedirect(route('nomina.planillas-turnos.edit', $planilla));
    expect($planilla->fresh()->estaCerrada())->toBeFalse();

    // Con la nómina del mes cerrada no se anula: sus recargos ya se pagaron.
    $planilla->update(['estado' => PlanillaTurno::ESTADO_CERRADA]);
    $nomina = LiquidacionNomina::factory()->create(['anio' => 2026, 'mes' => 11, 'estado' => LiquidacionNomina::ESTADO_APROBADA]);
    $this->actingAs($this->admin)->delete(route('nomina.planillas-turnos.destroy', $planilla))->assertSessionHas('error');
    expect($planilla->fresh())->not->toBeNull();

    $nomina->update(['estado' => LiquidacionNomina::ESTADO_ANULADA]);
    $this->actingAs($this->admin)->delete(route('nomina.planillas-turnos.destroy', $planilla))->assertSessionHas('success');
    expect($planilla->fresh())->toBeNull();
});

test('la planilla se comparte con los empleados con un enlace firmado de solo consulta', function () {
    $planilla = PlanillaTurno::factory()->create(['anio' => 2026, 'mes' => 11]);
    $rosa = Empleado::factory()->create(['nombre_corto' => 'ROSA']);
    app(PlanillaTurnosService::class)->guardar($planilla, [$rosa->id => ['2026-11-03' => $this->noche->id]]);

    $enlace = $this->actingAs($this->admin)->get(route('nomina.planillas-turnos.show', $planilla))
        ->assertOk()->assertSee('Compartir con los empleados')->viewData('enlaceCompartido');
    auth()->logout();

    $this->get($enlace)->assertOk()->assertSee('Planilla de turnos · NOVIEMBRE 2026')->assertSeeInOrder(['ROSA', 'Descanso', '10PM-6AM'])
        ->assertDontSee('Programar');
    $this->get(route('planillas-turnos.compartida', $planilla))->assertForbidden();
    $this->travel(PlanillaTurnoController::DIAS_ENLACE_COMPARTIDO + 1)->days();
    $this->get($enlace)->assertForbidden();
});
