{{--
    Tabla de movimientos del conteo cuyo concepto se elige de la misma lista del destino de los fondos
    (DESTINO - TERCERO): GASTOS Y RETIROS EN ESTE CONTEO, RETIROS ANTES DE ESTE CIERRE y RETIROS DE
    MONEDA. Todos van al comprobante contable de conteo.
    Parámetros: $tipo (ConteoMovimiento::TIPO_GASTO | TIPO_RETIRO | TIPO_RETIRO_MONEDA), $id (prefijo de los ids),
    $totalEtiqueta y $total.
--}}
@php
    $pesosInput = fn ($valor): string => (float) $valor != 0 ? number_format((float) $valor, 0, ',', '.') : '';
    $movimientosTabla = $conteo->movimientos->where('tipo', $tipo)->values();

    // Tras un error de validación se muestra lo digitado; si no, lo guardado.
    $filasTabla = collect(old('filas', $movimientosTabla->map(fn ($movimiento) => [
        'conteo_cuenta_id' => $movimiento->conteo_cuenta_id,
        'valor' => $pesosInput($movimiento->valor),
        // Filas anteriores al cambio, digitadas como texto: se muestra lo que decían.
        'anterior' => $movimiento->conteo_cuenta_id ? null : trim(($movimiento->nombre ? $movimiento->nombre.' · ' : '').$movimiento->concepto, ' ·'),
    ])->all()))->values();
    if ($filasTabla->isEmpty()) {
        $filasTabla = collect([['conteo_cuenta_id' => null, 'valor' => '', 'anterior' => null]]);
    }
@endphp

<div class="table-responsive">
    <table class="table table-bordered table-sm mb-0 conteo-tabla" id="tabla-{{ $id }}">
        <thead>
            <tr>
                <th>CONCEPTO</th>
                <th style="width: 30%;">VALOR</th>
                @if ($editable)
                    <th class="text-center" style="width: 70px;">ACCIÓN</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($filasTabla as $i => $fila)
                <tr>
                    <td>
                        <select name="filas[{{ $i }}][conteo_cuenta_id]" class="form-select form-select-sm" @disabled(! $editable) aria-label="Concepto">
                            <option value="">Seleccione el concepto…</option>
                            @foreach ($cuentas as $cuenta)
                                <option value="{{ $cuenta->id }}" @selected((int) ($fila['conteo_cuenta_id'] ?? 0) === $cuenta->id)>{{ $cuenta->nombreConTercero() }}</option>
                            @endforeach
                        </select>
                        @if (! empty($fila['anterior']))
                            <div class="small text-danger mt-1">Antes: {{ $fila['anterior'] }}. Elija su concepto.</div>
                        @endif
                    </td>
                    <td><input type="text" name="filas[{{ $i }}][valor]" class="form-control form-control-sm text-end"
                            inputmode="decimal" value="{{ $fila['valor'] ?? '' }}" @disabled(! $editable) aria-label="Valor"></td>
                    @if ($editable)
                        <td class="text-center"><button type="button" class="btn btn-sm btn-danger quitar-{{ $id }}" aria-label="Quitar fila">×</button></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="total">
                <td class="text-end">{{ $totalEtiqueta }}</td>
                <td class="text-end">{{ number_format((float) $total, 0, ',', '.') }}</td>
                @if ($editable)
                    <td></td>
                @endif
            </tr>
        </tfoot>
    </table>
</div>

@if ($editable)
    <div class="mt-2">
        <button type="button" class="btn btn-sm btn-outline-primary" id="agregar-{{ $id }}">+ AGREGAR FILA</button>
    </div>

    <script>
        (function() {
            const cuerpo = document.querySelector('#tabla-{{ $id }} tbody');
            let siguiente = cuerpo.querySelectorAll('tr').length;

            document.getElementById('agregar-{{ $id }}').addEventListener('click', function() {
                const nueva = cuerpo.querySelector('tr').cloneNode(true);
                nueva.querySelectorAll('input, select').forEach(campo => {
                    campo.name = campo.name.replace(/filas\[\d+\]/, 'filas[' + siguiente + ']');
                    campo.value = '';
                    delete campo.dataset.decInit;
                });
                nueva.querySelectorAll('.text-danger').forEach(aviso => aviso.remove());
                siguiente++;
                cuerpo.appendChild(nueva);
                window.initDecimalFormatters?.();
            });

            cuerpo.addEventListener('click', function(event) {
                const quitar = event.target.closest('.quitar-{{ $id }}');
                if (!quitar) return;
                if (cuerpo.querySelectorAll('tr').length > 1) {
                    quitar.closest('tr').remove();
                } else {
                    quitar.closest('tr').querySelectorAll('input, select').forEach(campo => campo.value = '');
                }
            });
        })();
    </script>
@endif