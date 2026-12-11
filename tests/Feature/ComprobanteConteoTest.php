<?php

use App\Models\Conteo;
use App\Models\ConteoCuenta;
use App\Models\User;
use App\Services\ComprobanteConteoService;
use App\Services\ConteoService;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRADOR]);
    $this->destino = fn (string $cuenta): int => ConteoCuenta::query()->where('cuenta', $cuenta)->value('id');
});

/**
 * Destino de los fondos del ejemplo de la plantilla (conteo No. 2): una sola selección por fila y su valor.
 *
 * @return list<array<string, mixed>>
 */
function destinosDelEjemplo(object $test): array
{
    return [
        ['conteo_cuenta_id' => ($test->destino)('23050501'), 'valor' => '9.200.000'],
        ['conteo_cuenta_id' => ($test->destino)('210507'), 'valor' => '1.200.000'],
        ['conteo_cuenta_id' => ($test->destino)('530520'), 'valor' => '100.000'],
    ];
}

function crearConteoComprobante(object $test, string $fecha, bool $primero = true): Conteo
{
    $test->actingAs($test->admin)->post(route('conteos.store'), $primero
        ? ['fecha' => $fecha, 'consignacion_anterior' => '100', 'saldo_moneda_inicial' => '0']
        : ['fecha' => $fecha]);

    return Conteo::query()->latest('numero')->first();
}

test('el destino de los fondos toma la fila completa y el comprobante del conteo sale de ella, como la plantilla', function () {
    $conteo = crearConteoComprobante($this, '2026-11-17');

    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'gastos']), ['aplicaciones' => destinosDelEjemplo($this)])
        ->assertSessionHasNoErrors();

    // La tabla del destino de los fondos muestra en la fila la cuenta, el tercero y el NIT del destino elegido.
    $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'gastos']))
        ->assertOk()
        ->assertSee('DESTINO DE LOS FONDOS DEL CONTEO')
        ->assertSeeInOrder(['ABONO A CUENTA MAYORISTA', '23050501', 'CHEVRON PETROLEUM COMPANY', '860005223'])
        // La lista desplegable muestra el destino y su tercero separados por un guion.
        ->assertSee('>ABONO A CUENTA MAYORISTA - CHEVRON PETROLEUM COMPANY</option>', false)
        ->assertSee('>CUOTA CREDITO FINAGRO BBVA - BANCO BBVA</option>', false)
        ->assertDontSee('BANCO / TERCERO');

    // Comprobante del conteo: solo consulta, con el No. del conteo.
    $comprobante = $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'comprobante']))
        ->assertOk()
        ->assertSee('COMPROBANTE CONTABLE DE CONTEO No. 1')
        ->assertSee('Sumas iguales')
        ->assertDontSee('name="cuentas[', false)
        ->viewData('comprobante');

    expect(array_map(fn (array $linea): array => [$linea['cuenta'], $linea['concepto'], $linea['tercero'], $linea['nit'], $linea['debito'], $linea['credito']], $comprobante['lineas']))->toBe([
        ['23050501', 'ABONO A CUENTA MAYORISTA CON CONTEO No.1', 'CHEVRON PETROLEUM COMPANY', '860005223', 9200000.0, 0.0],
        ['210507', 'CUOTA CREDITO FINAGRO BBVA CON CONTEO No.1', 'BANCO BBVA', '860003020', 1200000.0, 0.0],
        ['530520', 'INTERESES CREDITO CON CONTEO No.1', 'BANCO BBVA', '860003020', 100000.0, 0.0],
        ['11050501', 'CONTEO No.1', null, null, 0.0, 10500000.0],
    ])
        ->and($comprobante['debito'])->toBe(10500000.0)
        ->and($comprobante['credito'])->toBe(10500000.0);

    // El comprobante ya no se edita desde el conteo.
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'comprobante']), ['cuentas' => []])->assertNotFound();

    // Una fila con valor exige el destino de los fondos.
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'gastos']), ['aplicaciones' => [['conteo_cuenta_id' => '', 'valor' => '5.000']]])
        ->assertSessionHasErrors(['aplicaciones.0.conteo_cuenta_id' => 'Seleccione el destino de los fondos de la fila 1.']);
    expect($conteo->aplicaciones()->count())->toBe(3);
});

test('los gastos se eligen de la lista del destino de los fondos y van al comprobante con su cuenta y contra caja', function () {
    $conteo = crearConteoComprobante($this, '2026-11-23');
    $fletes = ConteoCuenta::create(['cuenta' => '52355001', 'concepto' => 'FLETES COMBUSTIBLE', 'tercero' => 'TRANSPORTES ANDINOS', 'nit' => '900123456']);

    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'gastos']), [
        'filas' => [['conteo_cuenta_id' => $fletes->id, 'valor' => '2.000.000']],
        'aplicaciones' => [['conteo_cuenta_id' => ($this->destino)('23050501'), 'valor' => '9.200.000']],
    ])->assertSessionHasNoErrors();

    // El concepto del gasto es la misma lista DESTINO - TERCERO y se guarda también como texto.
    expect($conteo->movimientos()->where('tipo', 'gasto')->sole())->conteo_cuenta_id->toBe($fletes->id)->concepto->toBe('FLETES COMBUSTIBLE - TRANSPORTES ANDINOS');
    $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'gastos']))
        ->assertSee('name="filas[0][conteo_cuenta_id]"', false)
        ->assertSee('>FLETES COMBUSTIBLE - TRANSPORTES ANDINOS</option>', false);

    $comprobante = $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'comprobante']))->viewData('comprobante');
    expect(array_map(fn (array $linea): array => [$linea['cuenta'], $linea['concepto'], $linea['debito'], $linea['credito']], $comprobante['lineas']))->toBe([
        ['23050501', 'ABONO A CUENTA MAYORISTA CON CONTEO No.1', 9200000.0, 0.0],
        ['11050501', 'CONTEO No.1', 0.0, 9200000.0],
        ['52355001', 'FLETES COMBUSTIBLE CON CONTEO No.1', 2000000.0, 0.0],
        ['11050501', 'CONTEO No.1', 0.0, 2000000.0],
    ])
        ->and($comprobante['debito'])->toBe(11200000.0)
        ->and($comprobante['credito'])->toBe(11200000.0);

    // Una fila de gastos con valor exige el concepto.
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'gastos']), ['filas' => [['conteo_cuenta_id' => '', 'valor' => '5.000']]])
        ->assertSessionHasErrors(['filas.0.conteo_cuenta_id' => 'Seleccione el concepto de la fila 1 de gastos y retiros.']);

    // Un gasto anterior al cambio (texto sin cuenta) se muestra para elegir su concepto y en el comprobante sale sin destino.
    $conteo->movimientos()->where('tipo', 'gasto')->update(['conteo_cuenta_id' => null, 'concepto' => 'PAGO DE FLETE']);
    $this->flushSession();
    $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'gastos']))->assertSee('Antes: PAGO DE FLETE. Elija su concepto.');
    $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'comprobante']))
        ->assertSee('PAGO DE FLETE CON CONTEO No.1')->assertSee('1 línea(s) sin destino de los fondos', false);
});

test('los retiros antes de este cierre se eligen de la misma lista y los anteriores se muestran para elegir su concepto', function () {
    $conteo = crearConteoComprobante($this, '2026-11-23');

    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'efectivo']), [
        'billetes' => [['denominacion' => '100 MIL', 'valor' => '1.000.000']],
        'filas' => [['conteo_cuenta_id' => ($this->destino)('53051501'), 'valor' => '550.000']],
    ])->assertSessionHasNoErrors();

    expect($conteo->movimientos()->where('tipo', 'retiro')->sole())->nombre->toBeNull()->concepto->toBe('COMISIONES BANCARIAS CREDITO - BANCO BBVA')
        ->and(app(ConteoService::class)->resumen($conteo->fresh())['retiros'])->toBe(550000.0);

    // El retiro va al comprobante, después de los gastos: débito a su cuenta y crédito a caja.
    $conteo->movimientos()->create(['tipo' => 'gasto', 'conteo_cuenta_id' => ($this->destino)('23050501'), 'concepto' => 'ABONO A CUENTA MAYORISTA', 'valor' => 15000]);
    $comprobante = app(ComprobanteConteoService::class)->comprobante($conteo->fresh());
    expect(array_map(fn (array $linea): array => [$linea['cuenta'], $linea['concepto'], $linea['debito'], $linea['credito']], $comprobante['lineas']))->toBe([
        ['23050501', 'ABONO A CUENTA MAYORISTA CON CONTEO No.1', 15000.0, 0.0],
        ['11050501', 'CONTEO No.1', 0.0, 15000.0],
        ['53051501', 'COMISIONES BANCARIAS CREDITO CON CONTEO No.1', 550000.0, 0.0],
        ['11050501', 'CONTEO No.1', 0.0, 550000.0],
    ]);

    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'efectivo']), ['filas' => [['conteo_cuenta_id' => '', 'valor' => '5.000']]])
        ->assertSessionHasErrors(['filas.0.conteo_cuenta_id' => 'Seleccione el concepto de la fila 1 de retiros antes de este cierre.']);

    // Retiro anterior al cambio (nombre y concepto digitados).
    $conteo->movimientos()->where('tipo', 'retiro')->update(['conteo_cuenta_id' => null, 'nombre' => 'CARLOS BELTRAN', 'concepto' => 'PAGO SERVICIO LUZ']);
    $this->flushSession();
    $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'efectivo']))
        ->assertSee('Antes: CARLOS BELTRAN · PAGO SERVICIO LUZ. Elija su concepto.');
    $this->actingAs($this->admin)->get(route('conteos.reporte', $conteo))->assertSee('CARLOS BELTRAN - PAGO SERVICIO LUZ');
    expect(collect(app(ComprobanteConteoService::class)->comprobante($conteo->fresh())['lineas'])->firstWhere('cuenta', null)['concepto'])->toBe('CARLOS BELTRAN - PAGO SERVICIO LUZ CON CONTEO No.1');
});

test('los retiros de moneda se eligen del destino de los fondos y van al comprobante contra caja', function () {
    $conteo = crearConteoComprobante($this, '2026-11-23');
    $chevron = ConteoCuenta::create(['cuenta' => '22050501', 'concepto' => 'CONSIGNACION CHEVRON', 'tercero' => 'CHEVRON PETROLEUM', 'nit' => '860005223']);

    $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'moneda']))->assertOk()
        ->assertSee('name="filas[0][conteo_cuenta_id]"', false)
        ->assertSee('>CONSIGNACION CHEVRON - CHEVRON PETROLEUM</option>', false);

    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'moneda']), [
        'filas' => [['conteo_cuenta_id' => $chevron->id, 'valor' => '1.500.000']],
        'saldo_moneda_inicial' => '2.000.000',
    ])->assertSessionHasNoErrors();

    expect($conteo->movimientos()->where('tipo', 'retiro_moneda')->sole())->conteo_cuenta_id->toBe($chevron->id)->concepto->toBe('CONSIGNACION CHEVRON - CHEVRON PETROLEUM')
        ->and(app(ConteoService::class)->resumen($conteo->fresh())['retiros_moneda'])->toBe(1500000.0);

    $comprobante = $this->actingAs($this->admin)->get(route('conteos.seccion', [$conteo, 'comprobante']))->viewData('comprobante');
    expect(array_map(fn (array $linea): array => [$linea['cuenta'], $linea['concepto'], $linea['tercero'], $linea['debito'], $linea['credito']], $comprobante['lineas']))->toBe([
        ['22050501', 'CONSIGNACION CHEVRON CON CONTEO No.1', 'CHEVRON PETROLEUM', 1500000.0, 0.0],
        ['11050501', 'CONTEO No.1', null, 0.0, 1500000.0],
    ])->and($comprobante['debito'])->toBe($comprobante['credito']);

    // Una fila con valor exige el concepto.
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'moneda']), ['filas' => [['conteo_cuenta_id' => '', 'valor' => '5.000']]])
        ->assertSessionHasErrors(['filas.0.conteo_cuenta_id' => 'Seleccione el concepto de la fila 1 de retiros de moneda.']);
});

test('los comprobantes se consultan por rango de fechas en Informes, uno por conteo con su No., en pantalla y en Excel', function () {
    $primero = crearConteoComprobante($this, '2026-11-08');
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$primero, 'gastos']), ['aplicaciones' => destinosDelEjemplo($this)]);
    $segundo = crearConteoComprobante($this, '2026-11-17', false);
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$segundo, 'gastos']), ['aplicaciones' => [
        ['conteo_cuenta_id' => ($this->destino)('11100507'), 'valor' => '2.000.000'],
    ]]);

    $periodo = $this->actingAs($this->admin)->get(route('informes.comprobante-conteo.index', ['desde' => '2026-11-01', 'hasta' => '2026-11-30']))
        ->assertOk()
        // Columna FECHA antes de CUENTA; la fecha de cada conteo lleva a su destino de los fondos.
        ->assertSeeInOrder(['<th>FECHA</th>', '<th>CUENTA</th>', '08/11/2026', '23050501', '17/11/2026', '11100507'], false)
        ->assertSee(route('conteos.seccion', [$primero, 'gastos']).'#aplicaciones', false)
        ->assertDontSee('COMPROBANTE CONTABLE DE CONTEO No.')
        ->assertDontSee('Ver destino de los fondos')
        ->assertSee('Sumas iguales')
        ->viewData('periodo');
    expect($periodo['debito'])->toBe(12500000.0)->and($periodo['credito'])->toBe(12500000.0);

    // Solo el periodo pedido.
    expect($this->actingAs($this->admin)->get(route('informes.comprobante-conteo.index', ['desde' => '2026-11-10', 'hasta' => '2026-11-30']))
        ->viewData('periodo')['comprobantes'])->toHaveCount(1);

    $respuesta = $this->actingAs($this->admin)->get(route('informes.comprobante-conteo.exportar', ['desde' => '2026-11-01', 'hasta' => '2026-11-30']))
        ->assertOk()->assertDownload('comprobante-conteo-2026-11-01-a-2026-11-30.xlsx');
    $archivo = tempnam(sys_get_temp_dir(), 'cc');
    file_put_contents($archivo, $respuesta->streamedContent());
    $valores = collect(IOFactory::load($archivo)->getActiveSheet()->toArray())->flatten()->filter()->values();
    unlink($archivo);
    expect($valores)->toContain('COMPROBANTE CONTABLE DE CONTEO', 'FECHA', '17/11/2026', '11100507', 'CONSIGNACION CTA CORRIENTE BBVA CON CONTEO No.2', 'SUMAS IGUALES');

    // Está en Informes → Contables; la dirección anterior lleva allí y solo lo ve administración.
    $this->actingAs($this->admin)->get(route('conteos.index'))->assertSee(route('informes.comprobante-conteo.index'));
    $this->actingAs($this->admin)->get('/conteos/comprobante')->assertRedirect('/informes/comprobante-conteo');
    $islero = User::factory()->create(['role' => User::ROLE_ISLERO]);
    $this->actingAs($islero)->get(route('informes.comprobante-conteo.index'))->assertForbidden();
});

test('la tabla de destinos de los fondos va en orden alfabetico, se amplia y no se elimina un destino ya usado', function () {
    $this->actingAs($this->admin)->post(route('conteos.cuentas.store'), ['cuenta' => '210518', 'concepto' => 'cuota credito vehiculo', 'tercero' => 'Banco de Bogota', 'nit' => '860002964'])
        ->assertSessionHasNoErrors();
    expect(ConteoCuenta::query()->where('cuenta', '210518')->sole())->concepto->toBe('CUOTA CREDITO VEHICULO')->tercero->toBe('BANCO DE BOGOTA');

    $this->actingAs($this->admin)->post(route('conteos.cuentas.store'), ['cuenta' => '21-05', 'concepto' => 'X'])->assertSessionHasErrors('cuenta');
    $this->actingAs($this->admin)->post(route('conteos.cuentas.store'), ['cuenta' => '210518', 'concepto' => 'CUOTA CREDITO VEHICULO'])->assertSessionHasErrors('concepto');

    $this->actingAs($this->admin)->get(route('informes.cuentas-contables.index', ['pestana' => 'conteo']))
        ->assertOk()
        ->assertSee('Destinos de los fondos del conteo')
        ->assertSeeInOrder(['value="ABONO A CUENTA MAYORISTA"', 'value="ABONO TC BBVA"', 'value="COMISIONES BANCARIAS CREDITO"', 'value="CUOTA CREDITO VEHICULO"'], false)
        ->assertDontSee('BANCOS Y TERCEROS');

    $conteo = crearConteoComprobante($this, '2026-11-17');
    $this->actingAs($this->admin)->post(route('conteos.guardar', [$conteo, 'gastos']), ['aplicaciones' => [['conteo_cuenta_id' => ($this->destino)('23050501'), 'valor' => '1.000']]]);

    $this->actingAs($this->admin)->delete(route('conteos.cuentas.destroy', ($this->destino)('23050501')))->assertSessionHasErrors('catalogo');
    $this->actingAs($this->admin)->delete(route('conteos.cuentas.destroy', ($this->destino)('210518')))->assertSessionHasNoErrors();
    expect(ConteoCuenta::query()->where('cuenta', '210518')->exists())->toBeFalse();
});
