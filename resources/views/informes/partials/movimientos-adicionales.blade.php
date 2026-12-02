{{--
    Movimientos con las cuentas agregadas al comprobante ($comprobanteClave: compras, ventas o recaudos).
    Cada movimiento sale en el comprobante como dos líneas: la cuenta agregada y su contrapartida.
--}}
@php
    use App\Models\ComprobanteMovimientoAdicional;
@endphp

<div class="card mt-3 d-print-none" id="movimientos-adicionales">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong>MOVIMIENTOS CON CUENTAS AGREGADAS</strong>
        <a href="{{ route('informes.cuentas-contables.index', ['pestana' => $comprobanteClave]) }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-plus-circle" aria-hidden="true"></i> Agregar cuentas
        </a>
    </div>
    <div class="card-body">
        @if ($cuentasAdicionales->isEmpty())
            <p class="text-muted small mb-0">
                Este comprobante aún no tiene cuentas agregadas. Agréguelas en
                <a href="{{ route('informes.cuentas-contables.index', ['pestana' => $comprobanteClave]) }}">Cuentas de los comprobantes</a>
                y aquí podrá registrar su valor.
            </p>
        @else
            <p class="small text-muted mb-2">El valor va a la cuenta agregada y, por el mismo valor, al lado contrario de la contrapartida: el comprobante sigue cuadrado.</p>
            <form method="POST" action="{{ route('informes.movimientos-adicionales.store') }}" class="row g-2 align-items-end mb-3">
                @csrf
                <div class="col-6 col-md-2">
                    <label for="ma-fecha" class="form-label small mb-1">Fecha</label>
                    <input type="date" name="fecha" id="ma-fecha" class="form-control form-control-sm" value="{{ old('fecha', $hasta) }}" min="{{ $desde }}" required>
                </div>
                <div class="col-12 col-md-3">
                    <label for="ma-cuenta" class="form-label small mb-1">Cuenta agregada</label>
                    <select name="comprobante_cuenta_adicional_id" id="ma-cuenta" class="form-select form-select-sm" required>
                        <option value="">— Seleccione —</option>
                        @foreach ($cuentasAdicionales as $adicional)
                            <option value="{{ $adicional->id }}" @selected((string) old('comprobante_cuenta_adicional_id') === (string) $adicional->id)>{{ $adicional->etiqueta() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label for="ma-naturaleza" class="form-label small mb-1">Va al</label>
                    <select name="naturaleza" id="ma-naturaleza" class="form-select form-select-sm">
                        <option value="{{ ComprobanteMovimientoAdicional::NATURALEZA_DEBITO }}">Débito</option>
                        <option value="{{ ComprobanteMovimientoAdicional::NATURALEZA_CREDITO }}" @selected(old('naturaleza') === ComprobanteMovimientoAdicional::NATURALEZA_CREDITO)>Crédito</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label for="ma-contrapartida" class="form-label small mb-1">Contrapartida</label>
                    <select name="contrapartida" id="ma-contrapartida" class="form-select form-select-sm" required>
                        <option value="">— Seleccione —</option>
                        @foreach ($contrapartidas as $valor => $texto)
                            <option value="{{ $valor }}" @selected(old('contrapartida') === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label for="ma-valor" class="form-label small mb-1">Valor</label>
                    <input type="text" name="valor" id="ma-valor" class="form-control form-control-sm text-end" inputmode="decimal" value="{{ old('valor') }}" required>
                </div>
                <div class="col-6 col-md-1">
                    <label for="ma-detalle" class="form-label small mb-1">Detalle</label>
                    <input type="text" name="detalle" id="ma-detalle" class="form-control form-control-sm" maxlength="150" value="{{ old('detalle') }}" placeholder="Opcional">
                </div>
                <div class="col-12 col-md-1">
                    <button type="submit" class="btn btn-sm btn-primary w-100 text-nowrap">+ AGREGAR</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0">
                    <thead>
                        <tr class="text-center">
                            <th>FECHA</th>
                            <th>CUENTA AGREGADA</th>
                            <th>VA AL</th>
                            <th>CONTRAPARTIDA</th>
                            <th>VALOR</th>
                            <th>DETALLE</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($movimientosAdicionales as $movimiento)
                            <tr>
                                <td class="text-nowrap">{{ $movimiento->fecha->format('d/m/Y') }}</td>
                                <td>{{ $movimiento->cuenta->etiqueta() }}</td>
                                <td class="text-center">{{ $movimiento->naturaleza === ComprobanteMovimientoAdicional::NATURALEZA_DEBITO ? 'Débito' : 'Crédito' }}</td>
                                <td>{{ $contrapartidas[$movimiento->contrapartida] ?? $movimiento->contrapartida }}</td>
                                <td class="text-end">{{ number_format((float) $movimiento->valor, 0, ',', '.') }}</td>
                                <td>{{ $movimiento->detalle }}</td>
                                <td class="text-center">
                                    <form method="POST" action="{{ route('informes.movimientos-adicionales.destroy', $movimiento) }}"
                                        onsubmit="return confirm('¿Eliminar este movimiento del comprobante?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger" aria-label="Eliminar">×</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-2">Sin movimientos en este periodo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
