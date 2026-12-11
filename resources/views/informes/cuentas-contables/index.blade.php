@extends('layouts.app')

@section('title', 'Cuentas de los comprobantes')

@php
    use App\Models\ComprobanteCompraCuenta;
    use App\Models\Nomina\CuentaContableNomina;
    use App\Services\CuentasComprobantesService;

    $iconos = ['compras' => 'cart', 'ventas' => 'cash-coin', 'recaudos' => 'wallet2', 'bancos' => 'bank', 'conteo' => 'cash-stack', 'nomina' => 'person-vcard'];
    $pendientesPorPestana = collect($pendientes)->countBy(fn (array $pendiente): string => $pendiente[0]);
    $candado = '<i class="bi bi-lock-fill text-muted ms-1" title="Concepto fijo del comprobante: se cambia su cuenta, no se elimina" aria-label="Concepto fijo"></i>';
@endphp

@section('content')
    <style>
        .cc-cuentas th { background: #eeece1; text-align: center; white-space: nowrap; }
        .cc-cuentas td { vertical-align: middle; }
        .cc-cuentas .cc-col-cuenta { width: 11rem; }
        .cc-cuentas .cc-col-nit { width: 9rem; }
        .cc-cuentas .cc-sin-cuenta { background: #fff3cd; }
        .cc-tabs .nav-link { font-weight: 600; }
        .cc-tabs .badge { font-size: .7rem; }
    </style>

    <x-page-header title="Cuentas de los comprobantes" icon="journal-text"
        subtitle="Las cuentas contables de todos los comprobantes en un solo lugar: compras, ventas, recaudos de cartera, bancos y cajas, conteo y nómina." />

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- Lo que falta configurar, en un solo lugar. --}}
    @if ($pendientes)
        <div class="alert alert-warning" id="cuentas-pendientes">
            <strong><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Falta configurar ({{ count($pendientes) }}):</strong>
            <ul class="mb-0">
                @foreach ($pendientes as [$clave, $texto])
                    <li><a href="{{ route('informes.cuentas-contables.index', ['pestana' => $clave]) }}">{{ $texto }}</a></li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="alert alert-success py-2" id="cuentas-completas">
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Todas las cuentas de los comprobantes están configuradas.
        </div>
    @endif

    <ul class="nav nav-tabs cc-tabs mb-3">
        @foreach ($pestanas as $clave => [$nombre])
            <li class="nav-item">
                <a href="{{ route('informes.cuentas-contables.index', ['pestana' => $clave]) }}" @class(['nav-link', 'active' => $pestana === $clave])>
                    <i class="bi bi-{{ $iconos[$clave] }}" aria-hidden="true"></i> {{ $nombre }}
                    @if ($pendientesPorPestana->get($clave))
                        <span class="badge text-bg-danger">{{ $pendientesPorPestana->get($clave) }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <p class="text-muted mb-0">{{ $pestanas[$pestana][1] }}</p>
                <input type="search" class="form-control form-control-sm" style="max-width: 18rem;" id="buscar-cuenta"
                    placeholder="Buscar cuenta, concepto o tercero…" aria-label="Buscar">
            </div>

            @if (in_array($pestana, ['compras', 'ventas', 'recaudos'], true))
                {{-- Conceptos fijos del comprobante: se cambia la cuenta (y en compras, el proveedor de combustibles). --}}
                @php
                    $rutaGuardar = ['compras' => 'informes.comprobante-contable-compras.cuentas', 'ventas' => 'informes.comprobante-ventas.cuentas', 'recaudos' => 'informes.comprobante-recaudos.cuentas'][$pestana];
                    $rutaInforme = ['compras' => 'informes.comprobante-contable-compras.index', 'ventas' => 'informes.comprobante-ventas.index', 'recaudos' => 'informes.comprobante-recaudos.index'][$pestana];
                @endphp
                <h2 class="h6 fw-bold mb-2">CUENTAS FIJAS DEL COMPROBANTE</h2>
                <form method="POST" action="{{ route($rutaGuardar) }}">
                    @csrf
                    <input type="hidden" name="volver" value="cuentas">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0 cc-cuentas" id="tabla-cuentas">
                            <thead>
                                <tr><th class="cc-col-cuenta">No. DE CUENTA</th><th>CONCEPTO</th><th>TERCERO</th><th class="cc-col-nit">NIT</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($datos[$pestana] as $cuenta)
                                    <tr @class(['cc-sin-cuenta' => trim((string) $cuenta->cuenta) === ''])>
                                        <td><input type="text" name="cuentas[{{ $cuenta->clave }}][cuenta]" class="form-control form-control-sm" inputmode="numeric"
                                                value="{{ $cuenta->cuenta }}" required maxlength="30" aria-label="No. de cuenta de {{ $cuenta->descripcion }}"></td>
                                        <td>{{ $cuenta->descripcion }} {!! $candado !!}</td>
                                        @if ($pestana === 'compras' && $cuenta->clave === ComprobanteCompraCuenta::PROVEEDOR_COMBUSTIBLES)
                                            <td>
                                                <select name="proveedor_combustibles_id" class="form-select form-select-sm" aria-label="Proveedor de combustibles">
                                                    <option value="">— Seleccione el proveedor —</option>
                                                    @foreach ($proveedores as $proveedor)
                                                        <option value="{{ $proveedor->id }}" @selected($proveedor->id === $cuenta->proveedor_id)>{{ $proveedor->name }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>{{ $cuenta->proveedor?->document }}</td>
                                        @else
                                            <td class="small text-muted">{{ $pestana === 'compras' ? (CuentasComprobantesService::TERCERO_COMPRAS[$cuenta->clave] ?? 'Según cada movimiento') : 'Según cada movimiento' }}</td>
                                            <td class="small text-muted">—</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                        <span class="small text-muted">{!! $candado !!} Conceptos fijos del comprobante: se cambia su cuenta, no se eliminan. El tercero lo toma el sistema de cada movimiento.</span>
                        <span class="d-flex gap-2">
                            <a href="{{ route($rutaInforme) }}" class="btn btn-outline-secondary"><i class="bi bi-journal-text" aria-hidden="true"></i> Ver comprobante</a>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Guardar cuentas</button>
                        </span>
                    </div>
                </form>

                {{-- Cuentas agregadas: se eligen en el comprobante para registrar movimientos con ellas. --}}
                <hr class="my-4">
                <h2 class="h6 fw-bold mb-2" id="cuentas-agregadas">CUENTAS AGREGADAS</h2>
                <form method="POST" action="{{ route('informes.cuentas-adicionales.store', $pestana) }}" class="row g-2 mb-3">
                    @csrf
                    <div class="col-6 col-md-2"><input type="text" name="cuenta" class="form-control form-control-sm" inputmode="numeric" maxlength="20" required placeholder="No. de cuenta" aria-label="No. de cuenta"></div>
                    <div class="col-6 col-md-4"><input type="text" name="concepto" class="form-control form-control-sm" maxlength="150" required placeholder="Concepto" aria-label="Concepto"></div>
                    <div class="col-6 col-md-3"><input type="text" name="tercero" class="form-control form-control-sm" maxlength="120" placeholder="Tercero" aria-label="Tercero"></div>
                    <div class="col-4 col-md-2"><input type="text" name="nit" class="form-control form-control-sm" maxlength="30" placeholder="NIT" aria-label="NIT"></div>
                    <div class="col-2 col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100 text-nowrap">+ AGREGAR</button></div>
                </form>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0 cc-cuentas">
                        <thead>
                            <tr><th class="cc-col-cuenta">No. DE CUENTA</th><th>CONCEPTO</th><th>TERCERO</th><th class="cc-col-nit">NIT</th><th>USOS</th><th style="width:9rem;"></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($datos['adicionales']->get($pestana, collect()) as $adicional)
                                <tr>
                                    <td><input type="text" name="cuenta" form="adicional-{{ $adicional->id }}" class="form-control form-control-sm" value="{{ $adicional->cuenta }}" maxlength="20" required aria-label="No. de cuenta"></td>
                                    <td><input type="text" name="concepto" form="adicional-{{ $adicional->id }}" class="form-control form-control-sm" value="{{ $adicional->concepto }}" maxlength="150" required aria-label="Concepto"></td>
                                    <td><input type="text" name="tercero" form="adicional-{{ $adicional->id }}" class="form-control form-control-sm" value="{{ $adicional->tercero }}" maxlength="120" aria-label="Tercero"></td>
                                    <td><input type="text" name="nit" form="adicional-{{ $adicional->id }}" class="form-control form-control-sm" value="{{ $adicional->nit }}" maxlength="30" aria-label="NIT"></td>
                                    <td class="text-center small">{{ $adicional->movimientos_count ?: '—' }}</td>
                                    <td class="text-center text-nowrap">
                                        <form method="POST" action="{{ route('informes.cuentas-adicionales.update', $adicional) }}" id="adicional-{{ $adicional->id }}" class="d-inline">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Guardar</button>
                                        </form>
                                        @if ($adicional->movimientos_count === 0)
                                            <form method="POST" action="{{ route('informes.cuentas-adicionales.destroy', $adicional) }}" class="d-inline"
                                                onsubmit="return confirm('¿Eliminar esta cuenta del comprobante?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger" aria-label="Eliminar">×</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">Sin cuentas agregadas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mt-2 mb-0">
                    Para que una cuenta agregada salga en el comprobante, regístrele el valor en
                    <a href="{{ route($rutaInforme) }}#movimientos-adicionales">el comprobante</a> (tarjeta MOVIMIENTOS CON CUENTAS AGREGADAS),
                    con su contrapartida. Una cuenta con movimientos no se elimina.
                </p>

                @if ($pestana === 'compras')
                    {{-- Convenio de mayorista: % y margen por galón; el resultado va a DESCUENTOS COMPRAS. --}}
                    @php($porcentajeTexto = fn ($valor): string => rtrim(rtrim(number_format((float) $valor, 4, ',', '.'), '0'), ','))
                    <hr class="my-4">
                    <h2 class="h6 fw-bold mb-2" id="margen-mayorista">MARGEN MAYORISTA (DESCUENTOS COMPRAS)</h2>
                    <p class="small text-muted mb-2">Galones comprados × % mayorista × margen por galón. Cada factura se liquida con los valores vigentes en su fecha. El % se escribe como fracción: 0,3 = 30 %.</p>
                    <form method="POST" action="{{ route('informes.margen-mayorista.parametros') }}" class="row g-2 mb-3">
                        @csrf
                        <input type="hidden" name="volver" value="cuentas">
                        <div class="col-6 col-md-3"><input type="date" name="vigente_desde" class="form-control form-control-sm" required aria-label="Vigente desde"></div>
                        <div class="col-6 col-md-3"><input type="text" name="porcentaje" class="form-control form-control-sm text-end" inputmode="decimal" maxlength="20" required placeholder="% mayorista (0,3)" aria-label="% mayorista"></div>
                        <div class="col-6 col-md-3"><input type="text" name="margen" class="form-control form-control-sm text-end" inputmode="decimal" maxlength="20" required placeholder="Margen por galón (585,71)" aria-label="Margen por galón"></div>
                        <div class="col-6 col-md-3"><button type="submit" class="btn btn-sm btn-primary w-100 text-nowrap">+ AGREGAR VIGENCIA</button></div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0 cc-cuentas">
                            <thead>
                                <tr><th>VIGENTE DESDE</th><th>% MAYORISTA</th><th>MARGEN POR GALÓN</th><th style="width:9rem;"></th></tr>
                            </thead>
                            <tbody>
                                @forelse ($datos['margen'] as $parametro)
                                    <tr>
                                        <td class="text-center">{{ $parametro->vigente_desde->format('d/m/Y') }}</td>
                                        <td><input type="text" name="porcentaje" form="margen-{{ $parametro->id }}" class="form-control form-control-sm text-end" inputmode="decimal"
                                                value="{{ $porcentajeTexto($parametro->porcentaje) }}" maxlength="20" required aria-label="% mayorista"></td>
                                        <td><input type="text" name="margen" form="margen-{{ $parametro->id }}" class="form-control form-control-sm text-end" inputmode="decimal"
                                                value="{{ number_format((float) $parametro->margen, 2, ',', '') }}" maxlength="20" required aria-label="Margen por galón"></td>
                                        <td class="text-center">
                                            <form method="POST" action="{{ route('informes.margen-mayorista.parametros') }}" id="margen-{{ $parametro->id }}">
                                                @csrf
                                                <input type="hidden" name="volver" value="cuentas">
                                                <input type="hidden" name="vigente_desde" value="{{ $parametro->vigente_desde->format('Y-m-d') }}">
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Guardar</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-3">Sin margen registrado.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            @elseif ($pestana === 'bancos')
                <form method="POST" action="{{ route('informes.comprobante-recaudos.cuentas') }}">
                    @csrf
                    <input type="hidden" name="volver" value="cuentas">
                    <input type="hidden" name="pestana" value="bancos">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0 cc-cuentas" id="tabla-cuentas">
                            <thead>
                                <tr><th class="cc-col-cuenta">No. DE CUENTA</th><th>BANCO O CAJA</th><th>USO</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($datos['bancos'] as $banco)
                                    <tr @class(['cc-sin-cuenta' => trim((string) $banco->cuenta_contable) === ''])>
                                        <td><input type="text" name="bancos[{{ $banco->id }}]" class="form-control form-control-sm" inputmode="numeric"
                                                value="{{ $banco->cuenta_contable }}" maxlength="30" aria-label="No. de cuenta de {{ $banco->name }}"></td>
                                        <td>{{ $banco->name }}</td>
                                        <td class="small text-muted">Débito del comprobante de recaudos de cartera</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-3">No hay bancos registrados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                        <span class="small text-muted">Los bancos y cajas se crean en Inventario → Catálogos → Bancos recaudadores.</span>
                        <span class="d-flex gap-2">
                            <a href="{{ route('bancos.index') }}" class="btn btn-outline-secondary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Crear banco o caja</a>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Guardar cuentas</button>
                        </span>
                    </div>
                </form>
            @elseif ($pestana === 'conteo')
                {{-- Destinos de los fondos del conteo: se pueden agregar. --}}
                <form method="POST" action="{{ route('conteos.cuentas.store') }}" class="row g-2 mb-3" data-sin-aviso>
                    @csrf
                    <div class="col-6 col-md-2"><input type="text" name="cuenta" class="form-control form-control-sm" inputmode="numeric" maxlength="20" required placeholder="No. de cuenta" aria-label="No. de cuenta"></div>
                    <div class="col-6 col-md-4"><input type="text" name="concepto" class="form-control form-control-sm" maxlength="150" required placeholder="Destino de los fondos" aria-label="Destino de los fondos"></div>
                    <div class="col-6 col-md-3"><input type="text" name="tercero" class="form-control form-control-sm" maxlength="120" placeholder="Tercero" aria-label="Tercero"></div>
                    <div class="col-4 col-md-2"><input type="text" name="nit" class="form-control form-control-sm" maxlength="30" placeholder="NIT" aria-label="NIT"></div>
                    <div class="col-2 col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100 text-nowrap">+ AGREGAR</button></div>
                </form>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0 cc-cuentas" id="tabla-cuentas">
                        <thead>
                            <tr><th class="cc-col-cuenta">No. DE CUENTA</th><th>CONCEPTO (DESTINO DE LOS FONDOS)</th><th>TERCERO</th><th class="cc-col-nit">NIT</th><th>USOS</th><th style="width:9rem;"></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($datos['conteo'] as $cuenta)
                                @php($usos = $cuenta->aplicaciones_count + $cuenta->movimientos_count)
                                <tr>
                                    <td><input type="text" name="cuenta" form="cuenta-{{ $cuenta->id }}" class="form-control form-control-sm" value="{{ $cuenta->cuenta }}" maxlength="20" required aria-label="No. de cuenta"></td>
                                    <td><input type="text" name="concepto" form="cuenta-{{ $cuenta->id }}" class="form-control form-control-sm" value="{{ $cuenta->concepto }}" maxlength="150" required aria-label="Destino de los fondos"></td>
                                    <td><input type="text" name="tercero" form="cuenta-{{ $cuenta->id }}" class="form-control form-control-sm" value="{{ $cuenta->tercero }}" maxlength="120" aria-label="Tercero"></td>
                                    <td><input type="text" name="nit" form="cuenta-{{ $cuenta->id }}" class="form-control form-control-sm" value="{{ $cuenta->nit }}" maxlength="30" aria-label="NIT"></td>
                                    <td class="text-center small">{{ $usos ?: '—' }}</td>
                                    <td class="text-center text-nowrap">
                                        <form method="POST" action="{{ route('conteos.cuentas.update', $cuenta) }}" id="cuenta-{{ $cuenta->id }}" class="d-inline" data-sin-aviso>
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Guardar</button>
                                        </form>
                                        @if ($usos === 0)
                                            <form method="POST" action="{{ route('conteos.cuentas.destroy', $cuenta) }}" class="d-inline" data-sin-aviso
                                                onsubmit="return confirm('¿Eliminar este destino de la tabla?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger" aria-label="Eliminar">×</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">Sin destinos registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                    <span class="small text-muted">En orden alfabético. Se usan en el destino de los fondos, los gastos y los retiros del conteo; un destino ya usado no se elimina. La caja (11050501) se acredita sola.</span>
                    <a href="{{ route('informes.comprobante-conteo.index') }}" class="btn btn-outline-secondary"><i class="bi bi-journal-text" aria-hidden="true"></i> Ver comprobante</a>
                </div>
            @elseif ($pestana === 'nomina')
                <form method="POST" action="{{ route('nomina.cuentas-contables.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0 cc-cuentas" id="tabla-cuentas">
                            <thead>
                                <tr><th class="cc-col-cuenta">No. DE CUENTA</th><th>CONCEPTO</th><th>NATURALEZA</th><th>TERCERO</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($datos['nomina']->groupBy(fn ($cuenta) => $cuenta->grupo ?: 'nomina')->sortBy(fn ($cuentas, $grupo) => array_search($grupo, array_keys(CuentaContableNomina::GRUPOS), true)) as $grupo => $cuentasDelGrupo)
                                    <tr class="table-light"><th colspan="4" class="small text-uppercase">{{ CuentaContableNomina::GRUPOS[$grupo] ?? $grupo }}</th></tr>
                                    @foreach ($cuentasDelGrupo as $cuenta)
                                    <tr @class(['cc-sin-cuenta' => trim((string) $cuenta->cuenta) === ''])>
                                        <td><input type="text" name="cuentas[{{ $cuenta->id }}]" class="form-control form-control-sm" inputmode="numeric"
                                                value="{{ $cuenta->cuenta }}" maxlength="20" aria-label="No. de cuenta de {{ $cuenta->nombre }}"></td>
                                        <td><div class="d-flex align-items-center gap-1">
                                            <input type="text" name="nombres[{{ $cuenta->id }}]" class="form-control form-control-sm" value="{{ $cuenta->nombre }}"
                                                maxlength="120" required aria-label="Concepto de la cuenta {{ $cuenta->cuenta }}"> {!! $candado !!}
                                        </div></td>
                                        <td class="text-center">
                                            <span class="badge {{ $cuenta->naturaleza === CuentaContableNomina::NATURALEZA_DEBITO ? 'text-bg-primary' : 'text-bg-secondary' }}">
                                                {{ $cuenta->naturaleza === CuentaContableNomina::NATURALEZA_DEBITO ? 'Débito' : 'Crédito' }}
                                            </span>
                                        </td>
                                        <td class="small text-muted">{{ in_array($grupo, ['provisiones'], true) ? 'General' : ($grupo === 'parafiscales' ? 'Cada entidad' : 'Cada empleado') }}</td>
                                    </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                        <span class="small text-muted">{!! $candado !!} Conceptos fijos de los comprobantes de nómina: se cambia su cuenta y su nombre, no se eliminan.</span>
                        <span class="d-flex gap-2">
                            <a href="{{ route('nomina.nominas.index') }}" class="btn btn-outline-secondary"><i class="bi bi-cash-coin" aria-hidden="true"></i> Ver nóminas</a>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Guardar cuentas</button>
                        </span>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <script>
        // Buscador: oculta las filas que no contienen el texto (también lo digitado en los campos).
        document.getElementById('buscar-cuenta')?.addEventListener('input', function () {
            const texto = this.value.trim().toLowerCase();
            document.querySelectorAll('.cc-cuentas tbody tr').forEach(function (fila) {
                const contenido = (fila.textContent + ' ' + Array.from(fila.querySelectorAll('input, select')).map(campo => campo.value + ' ' + (campo.selectedOptions?.[0]?.text || '')).join(' ')).toLowerCase();
                fila.hidden = texto !== '' && ! contenido.includes(texto);
            });
        });
    </script>
@endsection
