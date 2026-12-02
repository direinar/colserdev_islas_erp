{{--
    GASTOS Y RETIROS EN ESTE CONTEO: el concepto se elige de la misma lista del destino de los fondos
    (DESTINO - TERCERO). Cada gasto va al comprobante contable de conteo: débito a su cuenta y
    crédito a caja por el mismo valor.
--}}
@php
    $pesosInput = fn ($valor): string => (float) $valor != 0 ? number_format((float) $valor, 0, ',', '.') : '';
    $gastos = $conteo->movimientos->where('tipo', \App\Models\ConteoMovimiento::TIPO_GASTO)->values();

    // Tras un error de validación se muestra lo digitado; si no, lo guardado.
    $filasGasto = collect(old('filas', $gastos->map(fn ($gasto) => [
        'conteo_cuenta_id' => $gasto->conteo_cuenta_id,
        'valor' => $pesosInput($gasto->valor),
        // Gastos anteriores al cambio, digitados como texto: se muestra lo que decían.
        'anterior' => $gasto->conteo_cuenta_id ? null : $gasto->concepto,
    ])->all()))->values();
    if ($filasGasto->isEmpty()) {
        $filasGasto = collect([['conteo_cuenta_id' => null, 'valor' => '', 'anterior' => null]]);
    }
@endphp

<div class="table-responsive">
    <table class="table table-bordered table-sm mb-0 conteo-tabla" id="tabla-gastos">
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
            @foreach ($filasGasto as $i => $fila)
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
                        <td class="text-center"><button type="button" class="btn btn-sm btn-danger quitar-gasto" aria-label="Quitar fila">×</button></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="total">
                <td class="text-end">TOTAL GASTOS</td>
                <td class="text-end">{{ number_format((float) $resumen['gastos'], 0, ',', '.') }}</td>
                @if ($editable)
                    <td></td>
                @endif
            </tr>
        </tfoot>
    </table>
</div>

@if ($editable)
    <div class="mt-2">
        <button type="button" class="btn btn-sm btn-outline-primary" id="agregar-gasto">+ AGREGAR FILA</button>
    </div>

    <script>
        (function() {
            const cuerpo = document.querySelector('#tabla-gastos tbody');
            let siguiente = cuerpo.querySelectorAll('tr').length;

            document.getElementById('agregar-gasto').addEventListener('click', function() {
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
                const quitar = event.target.closest('.quitar-gasto');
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