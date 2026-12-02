{{--
    DESTINO DE LOS FONDOS DEL CONTEO (dentro del Cuadre del conteo): en una sola selección se toma la
    fila completa de la tabla de destinos (No. de cuenta, destino, tercero y NIT) y se digita el valor.
--}}
@php
    $pesos = fn ($valor): string => number_format((float) $valor, 0, ',', '.');
    $pesosInput = fn ($valor): string => (float) $valor != 0 ? number_format((float) $valor, 0, ',', '.') : '';
    $cuentasPorId = $cuentas->keyBy('id');

    // Tras un error de validación se muestra lo digitado; si no, lo guardado.
    $filasDestino = collect(old('aplicaciones', $conteo->aplicaciones->map(fn ($aplicacion) => [
        'conteo_cuenta_id' => $aplicacion->conteo_cuenta_id,
        'valor' => $pesosInput($aplicacion->valor),
        // Líneas anteriores al cambio sin destino asignado: se muestra lo que tenían.
        'anterior' => $aplicacion->conteo_cuenta_id ? null : trim(($aplicacion->destino?->nombre ?? '').' · '.($aplicacion->tercero?->nombre ?? ''), ' ·'),
    ])->all()))->values();
    if ($filasDestino->isEmpty()) {
        $filasDestino = collect([['conteo_cuenta_id' => null, 'valor' => '', 'anterior' => null]]);
    }
@endphp

<div class="card" id="aplicaciones">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong>DESTINO DE LOS FONDOS DEL CONTEO</strong>
        <a href="{{ route('conteos.catalogos') }}" class="btn btn-sm btn-outline-secondary">Destinos de los fondos del conteo</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0 conteo-tabla" id="tabla-aplicaciones">
                <thead>
                    <tr>
                        <th style="min-width: 18rem;">DESTINO DE LOS FONDOS</th>
                        <th>No. DE CUENTA</th>
                        <th>TERCERO</th>
                        <th>NIT</th>
                        <th>VALOR</th>
                        @if ($editable)
                            <th class="text-center" style="width: 70px;">ACCIÓN</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($filasDestino as $i => $fila)
                        @php($elegida = $cuentasPorId->get((int) ($fila['conteo_cuenta_id'] ?? 0)))
                        <tr>
                            <td>
                                <select name="aplicaciones[{{ $i }}][conteo_cuenta_id]" class="form-select form-select-sm destino-fondos" @disabled(! $editable)
                                    aria-label="Destino de los fondos">
                                    <option value="" data-cuenta="" data-tercero="" data-nit="">Seleccione el destino…</option>
                                    @foreach ($cuentas as $cuenta)
                                        <option value="{{ $cuenta->id }}" data-cuenta="{{ $cuenta->cuenta }}" data-tercero="{{ $cuenta->tercero }}"
                                            data-nit="{{ $cuenta->nit }}" @selected($elegida?->id === $cuenta->id)>{{ $cuenta->concepto }}{{ $cuenta->tercero ? ' - '.$cuenta->tercero : '' }}</option>
                                    @endforeach
                                </select>
                                @if (! empty($fila['anterior']))
                                    <div class="small text-danger mt-1">Antes: {{ $fila['anterior'] }}. Elija su destino de los fondos.</div>
                                @endif
                            </td>
                            <td class="celda-cuenta">{{ $elegida?->cuenta }}</td>
                            <td class="celda-tercero">{{ $elegida?->tercero }}</td>
                            <td class="celda-nit">{{ $elegida?->nit }}</td>
                            <td><input type="text" name="aplicaciones[{{ $i }}][valor]" class="form-control form-control-sm text-end"
                                    inputmode="decimal" value="{{ $fila['valor'] ?? '' }}" @disabled(! $editable) aria-label="Valor"></td>
                            @if ($editable)
                                <td class="text-center"><button type="button" class="btn btn-sm btn-danger quitar-aplicacion" aria-label="Quitar fila">×</button></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="total">
                        <td colspan="4" class="text-end">TOTAL CONSIGNACIONES Y OTROS</td>
                        <td class="text-end">{{ $pesos($resumen['aplicaciones']) }}</td>
                        @if ($editable)
                            <td></td>
                        @endif
                    </tr>
                    {{-- Lo que quedó sin consignar en el conteo anterior (ya incluye lo de los anteriores a él). --}}
                    @if (round($resumen['no_consignado_anterior']) != 0)
                        @php($conteoAnterior = $conteo->anterior())
                        <tr class="table-warning" id="no-consignado-anterior">
                            <td colspan="4" class="text-end">
                                DIFERENCIAS NO CONSIGNADAS DE CONTEOS ANTERIORES
                                @if ($conteoAnterior)
                                    <span class="small">(viene del
                                        <a href="{{ route('conteos.seccion', [$conteoAnterior, 'gastos']).'#aplicaciones' }}">conteo No. {{ $conteoAnterior->numero }} — {{ $conteoAnterior->fecha->format('d/m/Y') }}</a>)</span>
                                @endif
                            </td>
                            <td @class(['text-end', 'text-danger' => round($resumen['no_consignado_anterior']) < 0])>{{ $pesos($resumen['no_consignado_anterior']) }}</td>
                            @if ($editable)
                                <td></td>
                            @endif
                        </tr>
                    @endif
                    <tr>
                        <td colspan="4" class="text-end">A CONSIGNAR <span class="small">(cuadre del conteo)</span></td>
                        <td class="text-end">{{ $pesos($resumen['a_consignar']) }}</td>
                        @if ($editable)
                            <td></td>
                        @endif
                    </tr>
                    <tr class="total">
                        <td colspan="4" class="text-end">DIFERENCIA NO CONSIGNADA <span class="small fw-normal">(a consignar + diferencias anteriores − total consignaciones)</span></td>
                        <td @class(['text-end', 'text-danger' => round($resumen['no_consignado']) < 0])>{{ $pesos($resumen['no_consignado']) }}</td>
                        @if ($editable)
                            <td></td>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
        @if ($editable)
            <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="agregar-aplicacion">+ AGREGAR FILA</button>
        @endif
    </div>
</div>

@if ($editable)
    <script>
        (function() {
            const cuerpo = document.querySelector('#tabla-aplicaciones tbody');
            let siguiente = cuerpo.querySelectorAll('tr').length;

            // Al elegir el destino se muestran su No. de cuenta, tercero y NIT (la fila completa de la tabla).
            const mostrarDatos = (select) => {
                const opcion = select.selectedOptions[0];
                const fila = select.closest('tr');
                fila.querySelector('.celda-cuenta').textContent = opcion?.dataset.cuenta || '';
                fila.querySelector('.celda-tercero').textContent = opcion?.dataset.tercero || '';
                fila.querySelector('.celda-nit').textContent = opcion?.dataset.nit || '';
            };

            cuerpo.addEventListener('change', function(event) {
                if (event.target.matches('.destino-fondos')) mostrarDatos(event.target);
            });

            document.getElementById('agregar-aplicacion').addEventListener('click', function() {
                const nueva = cuerpo.querySelector('tr').cloneNode(true);
                nueva.querySelectorAll('input, select').forEach(campo => {
                    campo.name = campo.name.replace(/aplicaciones\[\d+\]/, 'aplicaciones[' + siguiente + ']');
                    campo.value = '';
                    delete campo.dataset.decInit;
                });
                nueva.querySelectorAll('.text-danger').forEach(aviso => aviso.remove());
                siguiente++;
                cuerpo.appendChild(nueva);
                mostrarDatos(nueva.querySelector('.destino-fondos'));
                window.initDecimalFormatters?.();
            });

            cuerpo.addEventListener('click', function(event) {
                const quitar = event.target.closest('.quitar-aplicacion');
                if (!quitar) return;
                if (cuerpo.querySelectorAll('tr').length > 1) {
                    quitar.closest('tr').remove();
                } else {
                    const fila = quitar.closest('tr');
                    fila.querySelectorAll('input, select').forEach(campo => campo.value = '');
                    mostrarDatos(fila.querySelector('.destino-fondos'));
                }
            });
        })();
    </script>
@endif
