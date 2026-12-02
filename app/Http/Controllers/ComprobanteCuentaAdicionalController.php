<?php

namespace App\Http\Controllers;

use App\Models\ComprobanteCuentaAdicional;
use App\Models\ComprobanteMovimientoAdicional;
use App\Services\MovimientosAdicionalesService;
use App\Support\NumberParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cuentas agregadas a los comprobantes de compras, ventas y recaudos de cartera (pestañas de
 * Cuentas de los comprobantes) y los movimientos que se registran con ellas en cada comprobante.
 */
class ComprobanteCuentaAdicionalController extends Controller
{
    public function store(Request $request, string $comprobante): RedirectResponse
    {
        ComprobanteCuentaAdicional::create(['comprobante' => $comprobante] + $this->validarCuenta($request, $comprobante));

        return $this->volver($comprobante, 'Cuenta agregada.');
    }

    public function update(Request $request, ComprobanteCuentaAdicional $cuenta): RedirectResponse
    {
        $cuenta->update($this->validarCuenta($request, $cuenta->comprobante, $cuenta));

        return $this->volver($cuenta->comprobante, 'Cuenta guardada.');
    }

    public function destroy(ComprobanteCuentaAdicional $cuenta): RedirectResponse
    {
        if ($cuenta->movimientos()->exists()) {
            return $this->volver($cuenta->comprobante)
                ->withErrors(['cuenta' => 'La cuenta '.$cuenta->cuenta.' - '.$cuenta->concepto.' ya tiene movimientos en el comprobante y no se puede eliminar.']);
        }

        $cuenta->delete();

        return $this->volver($cuenta->comprobante, 'Cuenta eliminada.');
    }

    public function guardarMovimiento(Request $request, MovimientosAdicionalesService $adicionales): RedirectResponse
    {
        $request->validate([
            'comprobante_cuenta_adicional_id' => ['required', 'exists:comprobante_cuentas_adicionales,id'],
        ], ['comprobante_cuenta_adicional_id.required' => 'Seleccione la cuenta agregada.']);
        $cuenta = ComprobanteCuentaAdicional::query()->findOrFail($request->integer('comprobante_cuenta_adicional_id'));

        $validated = $request->validate([
            'fecha' => ['required', 'date'],
            'naturaleza' => ['required', Rule::in([ComprobanteMovimientoAdicional::NATURALEZA_DEBITO, ComprobanteMovimientoAdicional::NATURALEZA_CREDITO])],
            'contrapartida' => ['required', Rule::in(array_keys($adicionales->contrapartidas($cuenta->comprobante))), Rule::notIn(['adicional:'.$cuenta->id])],
            'valor' => ['required', 'string', 'max:30'],
            'detalle' => ['nullable', 'string', 'max:150'],
        ], [
            'contrapartida.required' => 'Seleccione la contrapartida.',
            'contrapartida.not_in' => 'La contrapartida debe ser otra cuenta.',
        ]);
        $valor = NumberParser::money($validated['valor']);

        if ($valor <= 0) {
            return back()->withInput()->withErrors(['valor' => 'El valor debe ser mayor que cero.']);
        }

        ComprobanteMovimientoAdicional::create([
            'comprobante_cuenta_adicional_id' => $cuenta->id,
            'fecha' => $validated['fecha'],
            'naturaleza' => $validated['naturaleza'],
            'contrapartida' => $validated['contrapartida'],
            'valor' => $valor,
            'detalle' => filled($validated['detalle'] ?? null) ? mb_strtoupper(trim($validated['detalle'])) : null,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Movimiento agregado al comprobante.');
    }

    public function eliminarMovimiento(ComprobanteMovimientoAdicional $movimiento): RedirectResponse
    {
        $movimiento->delete();

        return back()->with('success', 'Movimiento eliminado del comprobante.');
    }

    /**
     * @return array{cuenta: string, concepto: string, tercero: ?string, nit: ?string}
     */
    private function validarCuenta(Request $request, string $comprobante, ?ComprobanteCuentaAdicional $cuenta = null): array
    {
        $validated = $request->validate([
            'cuenta' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'concepto' => ['required', 'string', 'max:150', Rule::unique('comprobante_cuentas_adicionales', 'concepto')
                ->where('comprobante', $comprobante)->where('cuenta', $request->input('cuenta'))->ignore($cuenta)],
            'tercero' => ['nullable', 'string', 'max:120'],
            'nit' => ['nullable', 'string', 'max:30'],
        ], [
            'cuenta.regex' => 'El No. de cuenta solo lleva números.',
            'concepto.required' => 'Escriba el concepto.',
            'concepto.unique' => 'Esa cuenta ya tiene ese concepto en el comprobante.',
        ]);

        return [
            'cuenta' => $validated['cuenta'],
            'concepto' => mb_strtoupper(trim($validated['concepto'])),
            'tercero' => filled($validated['tercero'] ?? null) ? mb_strtoupper(trim($validated['tercero'])) : null,
            'nit' => filled($validated['nit'] ?? null) ? trim($validated['nit']) : null,
        ];
    }

    private function volver(string $comprobante, ?string $mensaje = null): RedirectResponse
    {
        $respuesta = redirect()->route('informes.cuentas-contables.index', ['pestana' => $comprobante]);

        return $mensaje ? $respuesta->with('success', $mensaje) : $respuesta;
    }
}
