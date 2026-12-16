{{--
    Pagos del neto ($pagos: list<array{medio, valor}>, $bancos): uno o varios bancos, el mismo banco en varios
    pagos y/o efectivo; el que va sin valor lleva el resto. Va dentro de un .nm-pagos de un formulario.
--}}
<table class="table table-sm table-borderless mb-1">
    <tbody data-pagos>
        @foreach ($pagos as $pago)
            <tr data-pago>
                <td class="ps-0">
                    <select name="pagos[{{ $loop->index }}][medio]" class="form-select form-select-sm" aria-label="Banco o efectivo del pago {{ $loop->iteration }}">
                        <option value="">— Elegir banco —</option>
                        <option value="{{ \App\Services\Nomina\ComprobantesNominaService::EFECTIVO }}" @selected($pago['medio'] === \App\Services\Nomina\ComprobantesNominaService::EFECTIVO)>Efectivo (caja)</option>
                        @foreach ($bancos as $banco)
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
