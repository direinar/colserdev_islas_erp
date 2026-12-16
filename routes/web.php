<?php

use App\Http\Controllers\AnticipoBimestralController;
use App\Http\Controllers\BancoController;
use App\Http\Controllers\CarteraController;
use App\Http\Controllers\CarteraSaldoInicialController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\CompraLubricanteController;
use App\Http\Controllers\ComprobanteContableCompraController;
use App\Http\Controllers\ComprobanteConteoController;
use App\Http\Controllers\ComprobanteCuentaAdicionalController;
use App\Http\Controllers\ContabilidadController;
use App\Http\Controllers\ConteoCatalogoController;
use App\Http\Controllers\ConteoController;
use App\Http\Controllers\ControlPlanillasController;
use App\Http\Controllers\ControlTanqueController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventoAplicacionController;
use App\Http\Controllers\FuelPriceController;
use App\Http\Controllers\InformeAnticipoBimestralController;
use App\Http\Controllers\InformeCierreController;
use App\Http\Controllers\InformeComisionesController;
use App\Http\Controllers\InformeComprobanteComprasController;
use App\Http\Controllers\InformeComprobanteRecaudosController;
use App\Http\Controllers\InformeComprobanteVentasController;
use App\Http\Controllers\InformeControlCajaController;
use App\Http\Controllers\InformeCuentasContablesController;
use App\Http\Controllers\InformeGobernacionSicomController;
use App\Http\Controllers\InformeMargenMayoristaController;
use App\Http\Controllers\InformeRecaudosCarteraController;
use App\Http\Controllers\InformeSaldosController;
use App\Http\Controllers\InventarioAcpmController;
use App\Http\Controllers\InventarioAjusteController;
use App\Http\Controllers\InventarioGasolinaController;
use App\Http\Controllers\InventarioLubricanteController;
use App\Http\Controllers\InventarioSaldoInicialController;
use App\Http\Controllers\LecturaElectronicaController;
use App\Http\Controllers\LubricantController;
use App\Http\Controllers\Nomina\AcumuladoNominaController;
use App\Http\Controllers\Nomina\AusenciaController;
use App\Http\Controllers\Nomina\CertificacionLaboralController;
use App\Http\Controllers\Nomina\ComprobanteNominaController;
use App\Http\Controllers\Nomina\CuentaContableNominaController;
use App\Http\Controllers\Nomina\DashboardController as NominaDashboardController;
use App\Http\Controllers\Nomina\DotacionController;
use App\Http\Controllers\Nomina\EmpleadoController;
use App\Http\Controllers\Nomina\FestivoController;
use App\Http\Controllers\Nomina\LiquidacionContratoController;
use App\Http\Controllers\Nomina\LiquidacionNominaController;
use App\Http\Controllers\Nomina\ParametroLiquidacionController;
use App\Http\Controllers\Nomina\PlanillaTurnoController;
use App\Http\Controllers\Nomina\PrestacionSocialController;
use App\Http\Controllers\Nomina\TurnoController as NominaTurnoController;
use App\Http\Controllers\Nomina\VacacionController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\TurnoController;
use App\Http\Controllers\UserController;
use App\Models\ComprobanteCuentaAdicional;
use App\Models\User;
use App\Services\Nomina\ComprobantesNominaService;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// Planilla de turnos compartida con los empleados: enlace firmado y con vencimiento, sin iniciar sesión.
Route::get('planilla-de-turnos/{planilla}', [PlanillaTurnoController::class, 'compartida'])->middleware('signed')->name('planillas-turnos.compartida');

Route::middleware(['auth', 'verified'])->group(function () {
    $administracion = 'role:'.implode(',', User::rolesAdministrativos());

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::middleware('role:'.implode(',', User::rolesOperaciones()))->group(function () {
        Route::get('/turnos/create', [TurnoController::class, 'create'])
            ->name('turnos.create');

        Route::post('/turnos', [TurnoController::class, 'store'])
            ->name('turnos.store');

        Route::get('/turnos/{turno}/estado', [TurnoController::class, 'estado'])
            ->name('turnos.estado');

        Route::get('/turnos/{turno}/pdf', [TurnoController::class, 'pdf'])
            ->name('turnos.pdf');

        Route::get('/turnos/{turno}/excel', [TurnoController::class, 'excel'])
            ->name('turnos.excel');

        // Lectura electrónica por fecha: la registran los mismos roles que la planilla de turnos
        // (islero, jefe de patios y administradores), como cuando iba dentro de la planilla.
        Route::get('/lectura-electronica', [LecturaElectronicaController::class, 'index'])
            ->name('lectura-electronica.index');

        Route::post('/lectura-electronica', [LecturaElectronicaController::class, 'guardar'])
            ->name('lectura-electronica.guardar');
    });

    Route::middleware($administracion)->group(function () {
        // CONTEO: lo registran el administrador o el gerente; cada tabla es un submódulo.
        Route::get('/conteos', [ConteoController::class, 'index'])->name('conteos.index');
        Route::post('/conteos', [ConteoController::class, 'store'])->name('conteos.store');
        // Los destinos de los fondos se administran en Informes → Contables → Cuentas de los comprobantes.
        Route::redirect('/conteos/catalogos', '/informes/cuentas-contables?pestana=conteo')->name('conteos.catalogos');
        // DESTINOS DE LOS FONDOS DEL CONTEO: cuenta, destino, tercero y NIT de cada destino.
        Route::post('/conteos/catalogos/cuentas', [ConteoCatalogoController::class, 'guardarCuenta'])->name('conteos.cuentas.store');
        Route::put('/conteos/catalogos/cuentas/{cuenta}', [ConteoCatalogoController::class, 'guardarCuenta'])->name('conteos.cuentas.update');
        Route::delete('/conteos/catalogos/cuentas/{cuenta}', [ConteoCatalogoController::class, 'eliminarCuenta'])->name('conteos.cuentas.destroy');
        // El comprobante contable de conteo está en Informes → Contables (antes en /conteos/comprobante).
        Route::redirect('/conteos/comprobante', '/informes/comprobante-conteo');
        Route::get('/informes/comprobante-conteo', [ComprobanteConteoController::class, 'index'])->name('informes.comprobante-conteo.index');
        Route::get('/informes/comprobante-conteo/exportar', [ComprobanteConteoController::class, 'exportar'])->name('informes.comprobante-conteo.exportar');
        Route::get('/conteos/{conteo}/reporte', [ConteoController::class, 'reporte'])->name('conteos.reporte');
        Route::get('/conteos/{conteo}/pdf', [ConteoController::class, 'pdf'])->name('conteos.pdf');
        Route::get('/conteos/{conteo}/exportar', [ConteoController::class, 'exportar'])->name('conteos.exportar');
        Route::get('/conteos/{conteo}/{seccion}', [ConteoController::class, 'seccion'])->name('conteos.seccion');
        Route::post('/conteos/{conteo}/{seccion}', [ConteoController::class, 'guardar'])->name('conteos.guardar');

        Route::get('/turnos/pendientes', [TurnoController::class, 'pendientes'])
            ->name('turnos.pendientes');

        Route::post('/turnos/{turno}/revisar', [TurnoController::class, 'revisar'])
            ->name('turnos.revisar');

        Route::post('/turnos/{turno}/reabrir', [TurnoController::class, 'reabrir'])
            ->name('turnos.reabrir');

        Route::post('/turnos/{turno}/anular', [TurnoController::class, 'anular'])
            ->name('turnos.anular');

        // Control de planillas borradas o incompletas.
        Route::get('/control-planillas', [ControlPlanillasController::class, 'index'])
            ->name('control-planillas.index');

        Route::get('/control-planillas/turno/{numero}', [ControlPlanillasController::class, 'historial'])
            ->whereNumber('numero')
            ->name('control-planillas.historial');

        Route::post('/control-planillas/{auditoria}/atender', [ControlPlanillasController::class, 'atender'])
            ->name('control-planillas.atender');

        // Fallas y eventos de la aplicación (semáforo y gestión).
        Route::get('/control-planillas/eventos', [EventoAplicacionController::class, 'index'])
            ->name('control-planillas.eventos.index');

        Route::patch('/control-planillas/eventos/{evento}', [EventoAplicacionController::class, 'gestionar'])
            ->name('control-planillas.eventos.gestionar');

        Route::patch('/control-planillas/eventos', [EventoAplicacionController::class, 'gestionarVarios'])
            ->name('control-planillas.eventos.gestionar-varios');
    });

    // El jefe de patios, además de la planilla de turnos, accede a Cartera - Estado de cuenta y a Control de tanques.
    Route::middleware('role:'.implode(',', [User::ROLE_JEFE_PATIOS, ...User::rolesAdministrativos()]))->group(function () {
        Route::get('/cartera', [CarteraController::class, 'index'])
            ->name('cartera.index');

        Route::post('/cartera', [CarteraController::class, 'store'])
            ->name('cartera.store');

        Route::get('/cartera/exportar', [CarteraController::class, 'exportar'])
            ->name('cartera.exportar');

        Route::get('/cartera/pdf', [CarteraController::class, 'pdf'])
            ->name('cartera.pdf');
    });

    // Control de tanques: también los isleros (consultan y registran aforos e ingresos del pedido;
    // el saldo inicial sigue siendo solo de administración).
    Route::middleware('role:'.implode(',', [User::ROLE_ISLERO, User::ROLE_JEFE_PATIOS, ...User::rolesAdministrativos()]))->group(function () {
        Route::get('/control-tanques', [ControlTanqueController::class, 'index'])
            ->name('control-tanques.index');

        Route::post('/control-tanques/aforos', [ControlTanqueController::class, 'guardarAforos'])
            ->name('control-tanques.aforos');

        Route::get('/control-tanques/exportar', [ControlTanqueController::class, 'exportar'])
            ->name('control-tanques.exportar');

        Route::get('/control-tanques/pdf', [ControlTanqueController::class, 'pdf'])
            ->name('control-tanques.pdf');
    });

    Route::middleware($administracion)->group(function () {
        Route::get('/compras/create', [CompraController::class, 'create'])
            ->name('compras.create');

        Route::get('/compras/exportar', [CompraController::class, 'exportar'])
            ->name('compras.exportar');

        Route::post('/compras', [CompraController::class, 'store'])
            ->name('compras.store');

        Route::get('/compras/{compra}/edit', [CompraController::class, 'edit'])
            ->name('compras.edit');

        Route::put('/compras/{compra}', [CompraController::class, 'update'])
            ->name('compras.update');

        Route::delete('/compras/{compra}', [CompraController::class, 'destroy'])
            ->name('compras.destroy');

        Route::get('/anticipo-bimestral/create', [AnticipoBimestralController::class, 'create'])
            ->name('anticipo-bimestral.create');

        Route::post('/anticipo-bimestral', [AnticipoBimestralController::class, 'store'])
            ->name('anticipo-bimestral.store');

        Route::get('/informes/anticipo-bimestral', [InformeAnticipoBimestralController::class, 'index'])
            ->name('informes.anticipo-bimestral.index');

        Route::get('/informes/anticipo-bimestral/exportar', [InformeAnticipoBimestralController::class, 'exportar'])
            ->name('informes.anticipo-bimestral.exportar');

        Route::get('/informes/recaudos-cartera', [InformeRecaudosCarteraController::class, 'index'])
            ->name('informes.recaudos-cartera.index');

        Route::get('/informes/recaudos-cartera/exportar', [InformeRecaudosCarteraController::class, 'exportar'])
            ->name('informes.recaudos-cartera.exportar');

        Route::get('/informes/gobernacion-sicom', [InformeGobernacionSicomController::class, 'index'])
            ->name('informes.gobernacion-sicom.index');

        Route::get('/informes/gobernacion-sicom/exportar', [InformeGobernacionSicomController::class, 'exportar'])
            ->name('informes.gobernacion-sicom.exportar');

        Route::get('/informes/saldos', [InformeSaldosController::class, 'index'])
            ->name('informes.saldos.index');

        Route::get('/informes/saldos/exportar', [InformeSaldosController::class, 'exportar'])
            ->name('informes.saldos.exportar');

        Route::get('/compras-lubricantes/create', [CompraLubricanteController::class, 'create'])
            ->name('compras-lubricantes.create');

        Route::post('/compras-lubricantes', [CompraLubricanteController::class, 'store'])
            ->name('compras-lubricantes.store');

        Route::delete('/compras-lubricantes/{compraLubricante}', [CompraLubricanteController::class, 'destroy'])
            ->name('compras-lubricantes.destroy');

        Route::get('/comprobante-contable-compras/create', [ComprobanteContableCompraController::class, 'create'])
            ->name('comprobante-contable-compras.create');

        Route::post('/comprobante-contable-compras', [ComprobanteContableCompraController::class, 'store'])
            ->name('comprobante-contable-compras.store');

        Route::get('/inventarios/lubricantes/create', [InventarioLubricanteController::class, 'create'])
            ->name('inventarios-lubricantes.create');

        Route::get('/inventarios/lubricantes/control', [InventarioLubricanteController::class, 'control'])
            ->name('inventarios-lubricantes.control');

        Route::get('/inventarios/lubricantes/exportar', [InventarioLubricanteController::class, 'exportar'])
            ->name('inventarios-lubricantes.exportar');

        Route::get('/inventarios/lubricantes/control/exportar', [InventarioLubricanteController::class, 'exportarControl'])
            ->name('inventarios-lubricantes.control.exportar');

        Route::get('/inventarios/saldos-iniciales', [InventarioSaldoInicialController::class, 'index'])
            ->name('inventarios-saldos-iniciales.index');

        Route::post('/inventarios/saldos-iniciales', [InventarioSaldoInicialController::class, 'store'])
            ->name('inventarios-saldos-iniciales.store');

        // Ajustes por avería, pérdida, vencimiento, consumo interno o sobrante en conteo.
        Route::get('/inventarios/ajustes', [InventarioAjusteController::class, 'index'])
            ->name('inventarios-ajustes.index');

        Route::post('/inventarios/ajustes', [InventarioAjusteController::class, 'store'])
            ->name('inventarios-ajustes.store');

        Route::delete('/inventarios/ajustes/{ajuste}', [InventarioAjusteController::class, 'destroy'])
            ->name('inventarios-ajustes.destroy');

        Route::post('/control-tanques/saldo-inicial', [ControlTanqueController::class, 'guardarSaldoInicial'])
            ->name('control-tanques.saldo-inicial');

        // CUENTAS DE LOS COMPROBANTES: una pestaña por comprobante; cada una guarda con la ruta de su comprobante.
        Route::get('/informes/cuentas-contables', [InformeCuentasContablesController::class, 'index'])
            ->name('informes.cuentas-contables.index');

        // Cuentas agregadas a compras, ventas y recaudos, y sus movimientos en cada comprobante.
        Route::post('/informes/cuentas-contables/{comprobante}/cuentas', [ComprobanteCuentaAdicionalController::class, 'store'])
            ->whereIn('comprobante', ComprobanteCuentaAdicional::COMPROBANTES)
            ->name('informes.cuentas-adicionales.store');
        Route::put('/informes/cuentas-contables/cuentas/{cuenta}', [ComprobanteCuentaAdicionalController::class, 'update'])
            ->name('informes.cuentas-adicionales.update');
        Route::delete('/informes/cuentas-contables/cuentas/{cuenta}', [ComprobanteCuentaAdicionalController::class, 'destroy'])
            ->name('informes.cuentas-adicionales.destroy');
        Route::post('/informes/movimientos-adicionales', [ComprobanteCuentaAdicionalController::class, 'guardarMovimiento'])
            ->name('informes.movimientos-adicionales.store');
        Route::delete('/informes/movimientos-adicionales/{movimiento}', [ComprobanteCuentaAdicionalController::class, 'eliminarMovimiento'])
            ->name('informes.movimientos-adicionales.destroy');

        Route::get('/informes/comprobante-contable-compras', [InformeComprobanteComprasController::class, 'index'])
            ->name('informes.comprobante-contable-compras.index');

        Route::get('/informes/comprobante-contable-compras/exportar', [InformeComprobanteComprasController::class, 'exportar'])
            ->name('informes.comprobante-contable-compras.exportar');

        Route::post('/informes/comprobante-contable-compras/cuentas', [InformeComprobanteComprasController::class, 'guardarCuentas'])
            ->name('informes.comprobante-contable-compras.cuentas');

        Route::post('/informes/anticipo-bimestral/ajustes', [InformeAnticipoBimestralController::class, 'guardarAjustes'])
            ->name('informes.anticipo-bimestral.ajustes');

        Route::post('/informes/anticipo-bimestral/margenes', [InformeAnticipoBimestralController::class, 'guardarMargen'])
            ->name('informes.anticipo-bimestral.margenes');

        Route::get('/informes/comisiones', [InformeComisionesController::class, 'index'])
            ->name('informes.comisiones.index');

        Route::get('/informes/comisiones/exportar', [InformeComisionesController::class, 'exportar'])
            ->name('informes.comisiones.exportar');

        Route::post('/informes/comisiones/porcentajes', [InformeComisionesController::class, 'guardarPorcentajes'])
            ->name('informes.comisiones.porcentajes');

        Route::get('/informes/control-caja', [InformeControlCajaController::class, 'index'])
            ->name('informes.control-caja.index');

        Route::get('/informes/control-caja/exportar', [InformeControlCajaController::class, 'exportar'])
            ->name('informes.control-caja.exportar');

        Route::get('/informes/comprobante-ventas', [InformeComprobanteVentasController::class, 'index'])
            ->name('informes.comprobante-ventas.index');

        Route::get('/informes/comprobante-ventas/exportar', [InformeComprobanteVentasController::class, 'exportar'])
            ->name('informes.comprobante-ventas.exportar');

        Route::post('/informes/comprobante-ventas/cuentas', [InformeComprobanteVentasController::class, 'guardarCuentas'])
            ->name('informes.comprobante-ventas.cuentas');

        Route::get('/informes/margen-mayorista', [InformeMargenMayoristaController::class, 'index'])
            ->name('informes.margen-mayorista.index');

        Route::get('/informes/margen-mayorista/exportar', [InformeMargenMayoristaController::class, 'exportar'])
            ->name('informes.margen-mayorista.exportar');

        Route::post('/informes/margen-mayorista/parametros', [InformeMargenMayoristaController::class, 'guardarParametros'])
            ->name('informes.margen-mayorista.parametros');

        Route::get('/informes/comprobante-recaudos', [InformeComprobanteRecaudosController::class, 'index'])
            ->name('informes.comprobante-recaudos.index');

        Route::get('/informes/comprobante-recaudos/exportar', [InformeComprobanteRecaudosController::class, 'exportar'])
            ->name('informes.comprobante-recaudos.exportar');

        Route::post('/informes/comprobante-recaudos/cuentas', [InformeComprobanteRecaudosController::class, 'guardarCuentas'])
            ->name('informes.comprobante-recaudos.cuentas');

        Route::get('/informes/cierre', [InformeCierreController::class, 'index'])
            ->name('informes.cierre.index');

        Route::get('/informes/cierre/exportar', [InformeCierreController::class, 'exportar'])
            ->name('informes.cierre.exportar');

        Route::get('/informes/cierre/pdf', [InformeCierreController::class, 'pdf'])
            ->name('informes.cierre.pdf');

        Route::post('/informes/cierre/contrato', [InformeCierreController::class, 'guardarContrato'])
            ->name('informes.cierre.contrato');

        Route::get('/inventarios/acpm/create', [InventarioAcpmController::class, 'create'])
            ->name('inventarios-acpm.create');

        Route::get('/inventarios/acpm/exportar', [InventarioAcpmController::class, 'exportar'])
            ->name('inventarios-acpm.exportar');

        Route::get('/inventarios/gasolina/create', [InventarioGasolinaController::class, 'create'])
            ->name('inventarios-gasolina.create');

        Route::get('/inventarios/gasolina/exportar', [InventarioGasolinaController::class, 'exportar'])
            ->name('inventarios-gasolina.exportar');

        Route::resource('fuel-prices', FuelPriceController::class);

        Route::get('/lubricants/exportar', [LubricantController::class, 'exportar'])
            ->name('lubricants.exportar');

        Route::resource('lubricants', LubricantController::class);

        Route::resource('customers', CustomerController::class);

        Route::resource('bancos', BancoController::class);

        Route::get('/cartera/saldos-iniciales/plantilla', [CarteraSaldoInicialController::class, 'plantilla'])
            ->name('cartera-saldos-iniciales.plantilla');

        Route::post('/cartera/saldos-iniciales/importar', [CarteraSaldoInicialController::class, 'importar'])
            ->name('cartera-saldos-iniciales.importar');

        Route::resource('cartera/saldos-iniciales', CarteraSaldoInicialController::class)
            ->only(['index', 'store', 'edit', 'update', 'destroy'])
            ->parameters(['saldos-iniciales' => 'saldoInicial'])
            ->names('cartera-saldos-iniciales');

        Route::get('/proveedores/exportar', [ProveedorController::class, 'exportar'])
            ->name('proveedores.exportar');

        Route::resource('proveedores', ProveedorController::class)
            ->parameters(['proveedores' => 'proveedor']);

        Route::resource('users', UserController::class);
    });

    // ================= MÓDULO NÓMINA =================
    // Administración y contador. Tablas nomina_*; App\Models\Nomina\Turno es el turno de trabajo
    // de los empleados, distinto de la planilla de turno de la EDS (App\Models\Turno).
    Route::middleware('role:'.implode(',', User::rolesNomina()))
        ->prefix('nomina')
        ->name('nomina.')
        ->group(function () {
            Route::get('/', [NominaDashboardController::class, 'index'])->name('dashboard');

            Route::resource('empleados', EmpleadoController::class);
            Route::resource('parametros-liquidacion', ParametroLiquidacionController::class);
            Route::resource('turnos', NominaTurnoController::class)->except('show');
            Route::post('festivos/generar', [FestivoController::class, 'generar'])->name('festivos.generar');
            Route::resource('festivos', FestivoController::class)->only(['index', 'store', 'destroy']);

            // Planilla de turnos: programación (versión 1) y liquidación de recargos (versión 2).
            Route::get('planillas-turnos/{planillas_turno}/liquidacion', [PlanillaTurnoController::class, 'liquidacion'])->name('planillas-turnos.liquidacion');
            Route::patch('planillas-turnos/{planillas_turno}/cerrar', [PlanillaTurnoController::class, 'cerrar'])->name('planillas-turnos.cerrar');
            Route::patch('planillas-turnos/{planillas_turno}/reabrir', [PlanillaTurnoController::class, 'reabrir'])->name('planillas-turnos.reabrir');
            Route::resource('planillas-turnos', PlanillaTurnoController::class)->except(['create']);

            // Nómina del mes: novedades, liquidación, forma de pago, contabilización y desprendibles.
            Route::get('nominas/acumulada', [LiquidacionNominaController::class, 'acumulada'])->name('nominas.acumulada');
            Route::post('nominas/{nomina}/recargos', [LiquidacionNominaController::class, 'recargos'])->name('nominas.recargos');
            Route::post('nominas/{nomina}/empleados', [LiquidacionNominaController::class, 'sincronizar'])->name('nominas.sincronizar');
            Route::delete('nominas/{nomina}/empleados/{fila}', [LiquidacionNominaController::class, 'quitarEmpleado'])->name('nominas.quitar-empleado');
            Route::patch('nominas/{nomina}/aprobar', [LiquidacionNominaController::class, 'aprobar'])->name('nominas.aprobar');
            Route::patch('nominas/{nomina}/reabrir', [LiquidacionNominaController::class, 'reabrir'])->name('nominas.reabrir');
            Route::patch('nominas/{nomina}/anular', [LiquidacionNominaController::class, 'anular'])->name('nominas.anular');
            Route::patch('nominas/{nomina}/medios-pago', [LiquidacionNominaController::class, 'mediosPago'])->name('nominas.medios-pago');
            Route::put('nominas/{nomina}/forma-pago', [ComprobanteNominaController::class, 'formaDePago'])->name('nominas.forma-pago');
            Route::get('nominas/{nomina}/desprendibles', [LiquidacionNominaController::class, 'desprendibles'])->name('nominas.desprendibles');
            Route::get('nominas/{nomina}/desprendibles/pdf', [LiquidacionNominaController::class, 'desprendiblesPdf'])->name('nominas.desprendibles.pdf');
            Route::resource('nominas', LiquidacionNominaController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

            // Comprobantes contables de nómina: banco con que se paga y cifras ajustadas a la PILA.
            Route::post('comprobantes/{tipo}/{origen}', [ComprobanteNominaController::class, 'guardar'])
                ->whereIn('tipo', array_keys(ComprobantesNominaService::TIPOS))->whereNumber('origen')->name('comprobantes.guardar');
            Route::delete('comprobantes/{tipo}/{origen}', [ComprobanteNominaController::class, 'restablecer'])
                ->whereIn('tipo', array_keys(ComprobantesNominaService::TIPOS))->whereNumber('origen')->name('comprobantes.restablecer');

            Route::redirect('cuentas-contables', '/informes/cuentas-contables?pestana=nomina')->name('cuentas-contables.index');
            Route::put('cuentas-contables', [CuentaContableNominaController::class, 'update'])->name('cuentas-contables.update');

            // Prestaciones sociales: acumulados, certificados, prima, consolidación y liquidación de contratos.
            Route::get('acumulados', [AcumuladoNominaController::class, 'index'])->name('acumulados.index');
            Route::get('acumulados/{empleado}/certificado', [AcumuladoNominaController::class, 'certificado'])->name('acumulados.certificado');
            Route::get('prestaciones/prima', [PrestacionSocialController::class, 'prima'])->name('prestaciones.prima');
            Route::get('prestaciones/consolidacion', [PrestacionSocialController::class, 'consolidacion'])->name('prestaciones.consolidacion');
            Route::post('prestaciones/aplicar', [PrestacionSocialController::class, 'aplicar'])->name('prestaciones.aplicar');
            Route::resource('liquidaciones-contrato', LiquidacionContratoController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'])->parameters(['liquidaciones-contrato' => 'liquidacion']);

            // Formatos: control de vacaciones, dotación y certificación laboral.
            Route::get('vacaciones', [VacacionController::class, 'index'])->name('vacaciones.index');
            Route::get('vacaciones/{empleado}', [VacacionController::class, 'show'])->name('vacaciones.show');
            Route::post('vacaciones/{empleado}', [VacacionController::class, 'store'])->name('vacaciones.store');
            Route::delete('vacaciones/{empleado}/{vacacion}', [VacacionController::class, 'destroy'])->name('vacaciones.destroy');
            Route::get('ausencias', [AusenciaController::class, 'index'])->name('ausencias.index');
            Route::post('ausencias', [AusenciaController::class, 'store'])->name('ausencias.store');
            Route::delete('ausencias/{ausencia}', [AusenciaController::class, 'destroy'])->name('ausencias.destroy');
            Route::get('dotaciones', [DotacionController::class, 'index'])->name('dotaciones.index');
            Route::post('dotaciones', [DotacionController::class, 'store'])->name('dotaciones.store');
            Route::delete('dotaciones/{dotacion}', [DotacionController::class, 'destroy'])->name('dotaciones.destroy');
            Route::get('empleados/{empleado}/certificacion-laboral', [CertificacionLaboralController::class, 'show'])->name('empleados.certificacion');
        });

    // ================= MÓDULO CONTABILIDAD (en construcción) =================
    Route::middleware('role:'.implode(',', User::rolesNomina()))
        ->prefix('contabilidad')
        ->name('contabilidad.')
        ->group(function () {
            Route::get('/', [ContabilidadController::class, 'index'])->name('index');
        });
});

require __DIR__.'/settings.php';
