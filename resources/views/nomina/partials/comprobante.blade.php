{{--
    Comprobante contable de nómina ($comprobante = ComprobantesNominaService::generar()). Las cifras se
    pueden modificar para cuadrarlas con lo liquidado por el operador (PILA); la línea del banco cuadra
    el comprobante sola. $editable = false lo muestra solo para consulta.
--}}
@php
    $editable ??= true;
    $formulario = 'comprobante-'.$comprobante['tipo'].'-'.$comprobante['origen'];
    $cifra = fn (float $valor): string => round($valor, 2) == 0.0 ? '' : number_format($valor, 0, ',', '.');
    $cuadrado = round($comprobante['debito'] - $comprobante['credito'], 2) == 0.0;
@endphp

<div class="card mb-3 nm-comprobante" id="{{ $formulario }}">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong>{{ $comprobante['titulo'] }}</strong>
        <span class="d-flex flex-wrap align-items-center gap-2">
            @if ($comprobante['ajustado'])
                <span class="badge text-bg-warning">Cifras ajustadas</span>
            @endif
            <span class="badge {{ $cuadrado ? 'text-bg-success' : 'text-bg-danger' }}">{{ $cuadrado ? 'Sumas iguales' : 'Descuadre' }}</span>
        </span>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('nomina.comprobantes.guardar', [$comprobante['tipo'], $comprobante['origen']]) }}" id="form-{{ $formulario }}">
            @csrf
            @if (collect($comprobante['lineas'])->contains('banco', true) && $editable)
                {{-- Pagos del neto: uno o varios bancos, el mismo banco en varios pagos y/o efectivo. --}}
                <div class="mb-2 d-print-none nm-pagos" style="max-width: 40rem;">
                    <div class="form-label small mb-1">Pagos del neto (bancos o efectivo). Deje sin valor el pago que lleva el resto.</div>
                    <table class="table table-sm table-borderless mb-1">
                        <tbody data-pagos>
                            @foreach ($comprobante['pagos'] as $pago)
                                <tr data-pago>
                                    <td class="ps-0">
                                        <select name="pagos[{{ $loop->index }}][medio]" class="form-select form-select-sm" aria-label="Banco o efectivo del pago {{ $loop->iteration }}">
                                            <option value="">— Elegir banco —</option>
                                            <option value="{{ \App\Services\Nomina\ComprobantesNominaService::EFECTIVO }}" @selected($pago['medio'] === \App\Services\Nomina\ComprobantesNominaService::EFECTIVO)>Efectivo (caja)</option>
                                            @foreach ($comprobante['bancos'] as $banco)
                                                <option value="{{ $banco->id }}" @selected((string) $pago['medio'] === (string) $banco->id)>{{ $banco->name }}{{ $banco->cuenta_contable ? ' · '.$banco->cuenta_contable : ' · sin cuenta' }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td style="width: 11rem;">
                                        <input type="number" name="pagos[{{ $loop->index }}][valor]" value="{{ $pago['valor'] !== null ? round($pago['valor']) : '' }}" min="0" step="1"
                                            class="form-control form-control-sm text-end" placeholder="El resto" aria-label="Valor del pago {{ $loop->iteration }}">
                                    </td>
                                    <td class="pe-0" style="width: 2.5rem;">
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-quitar-pago title="Quitar pago" aria-label="Quitar pago"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-agregar-pago><i class="bi bi-plus" aria-hidden="true"></i> Agregar pago</button>
                </div>
            @endif
            <div class="table-responsive">
                <table class="table table-bordered table-sm nm-tabla mb-2">
                    <thead class="table-primary">
                        <tr><th>CUENTA</th><th>CONCEPTO</th><th>TERCERO</th><th>IDENTIFICACIÓN</th><th class="num" style="width:9rem;">DÉBITO</th><th class="num" style="width:9rem;">CRÉDITO</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($comprobante['lineas'] as $linea)
                            @php($nombre = 'lineas['.$loop->index.']')
                            <tr @class(['table-warning' => $linea['ajustado']])>
                                <td>{!! $linea['cuenta'] ? e($linea['cuenta']) : '<span class="text-danger small">Sin cuenta</span>' !!}</td>
                                <td>{{ $linea['concepto'] }}
                                    @if ($linea['ajustado'])
                                        <div class="small text-muted">Calculado: {{ $cifra($linea['calculado']['debito'] ?: $linea['calculado']['credito']) ?: '0' }}</div>
                                    @endif
                                </td>
                                <td>{{ $linea['tercero'] }}</td>
                                <td>{{ $linea['identificacion'] }}</td>
                                @if ($linea['banco'] || ! $editable)
                                    <td class="num">{{ $cifra($linea['debito']) }}</td>
                                    <td class="num">{{ $cifra($linea['credito']) }}</td>
                                @else
                                    <input type="hidden" name="{{ $nombre }}[clave]" value="{{ $linea['clave'] }}">
                                    @foreach (['debito', 'credito'] as $lado)
                                        <td>
                                            @if ($linea['calculado'][$lado] != 0 || $linea[$lado] != 0)
                                                <input type="number" name="{{ $nombre }}[{{ $lado }}]" value="{{ round($linea[$lado]) }}" min="0" step="1"
                                                    class="form-control form-control-sm text-end" aria-label="{{ $lado === 'debito' ? 'Débito' : 'Crédito' }} de {{ $linea['concepto'] }}">
                                            @else
                                                <input type="hidden" name="{{ $nombre }}[{{ $lado }}]" value="0">
                                            @endif
                                        </td>
                                    @endforeach
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Sin movimientos.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fila-total"><td colspan="4">SUMAS IGUALES</td><td class="num">{{ number_format($comprobante['debito'], 0, ',', '.') }}</td><td class="num">{{ number_format($comprobante['credito'], 0, ',', '.') }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </form>
        @if ($editable)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 d-print-none">
                <span class="small text-muted">Modifique las cifras para cuadrarlas con la liquidación del operador (PILA) y guarde. Los pagos del neto (bancos o efectivo) cuadran el comprobante.
                    Las cuentas y los conceptos se cambian en <a href="{{ route('informes.cuentas-contables.index', ['pestana' => 'nomina']) }}">Cuentas de los comprobantes</a>.</span>
                <span class="d-flex gap-2">
                    @if ($comprobante['ajustado'])
                        <form method="POST" action="{{ route('nomina.comprobantes.restablecer', [$comprobante['tipo'], $comprobante['origen']]) }}" data-sin-aviso
                            onsubmit="return confirm('¿Volver a las cifras calculadas?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Volver a lo calculado</button>
                        </form>
                    @endif
                    <button type="submit" form="form-{{ $formulario }}" class="btn btn-sm btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Guardar comprobante</button>
                </span>
            </div>
        @endif
    </div>
</div>

@once
    <script>
        // Pagos del neto en los comprobantes: agregar (copia del último, sin valor) y quitar filas.
        document.addEventListener('click', (evento) => {
            const agregar = evento.target.closest('[data-agregar-pago]');
            const quitar = evento.target.closest('[data-quitar-pago]');

            if (agregar) {
                const cuerpo = agregar.closest('.nm-pagos').querySelector('[data-pagos]');
                const nueva = cuerpo.querySelector('[data-pago]:last-child').cloneNode(true);
                const indice = Date.now();
                nueva.querySelectorAll('[name]').forEach((campo) => {
                    campo.name = campo.name.replace(/pagos\[\d+\]/, `pagos[${indice}]`);
                    campo.value = '';
                });
                cuerpo.appendChild(nueva);
            }

            if (quitar) {
                const cuerpo = quitar.closest('[data-pagos]');
                if (cuerpo.querySelectorAll('[data-pago]').length > 1) {
                    quitar.closest('[data-pago]').remove();
                } else {
                    quitar.closest('[data-pago]').querySelectorAll('[name]').forEach((campo) => { campo.value = ''; });
                }
            }
        });
    </script>
@endonce
