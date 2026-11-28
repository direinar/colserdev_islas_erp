<?php

namespace App\Http\Controllers;

use App\Models\ConteoCuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * DESTINOS DE LOS FONDOS DEL CONTEO: tabla de No. de cuenta, destino, tercero y NIT, en orden
 * alfabético por destino. Cada fila se elige completa en el destino de los fondos del conteo y
 * de ella sale la línea del comprobante contable. Un destino ya usado en un conteo no se elimina.
 */
class ConteoCatalogoController extends Controller
{
    public function index(): View
    {
        return view('conteos.catalogos', [
            'cuentas' => ConteoCuenta::query()->withCount('aplicaciones')->orderBy('concepto')->orderBy('cuenta')->get(),
        ]);
    }

    public function guardarCuenta(Request $request, ?ConteoCuenta $cuenta = null): RedirectResponse
    {
        $validated = $request->validate([
            'cuenta' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'concepto' => ['required', 'string', 'max:150', Rule::unique('conteo_cuentas', 'concepto')->where('cuenta', $request->input('cuenta'))->ignore($cuenta)],
            'tercero' => ['nullable', 'string', 'max:120'],
            'nit' => ['nullable', 'string', 'max:30'],
        ], [
            'cuenta.regex' => 'El No. de cuenta solo lleva números.',
            'concepto.required' => 'Escriba el destino de los fondos.',
            'concepto.unique' => 'Esa cuenta ya tiene ese destino en la tabla.',
        ]);
        $validated['concepto'] = mb_strtoupper(trim($validated['concepto']));
        $validated['tercero'] = filled($validated['tercero'] ?? null) ? mb_strtoupper(trim($validated['tercero'])) : null;

        $cuenta ? $cuenta->update($validated) : ConteoCuenta::create($validated);

        return redirect()->route('conteos.catalogos')->with('success', 'Destino de los fondos guardado.');
    }

    public function eliminarCuenta(ConteoCuenta $cuenta): RedirectResponse
    {
        if ($cuenta->aplicaciones()->exists()) {
            return redirect()->route('conteos.catalogos')
                ->withErrors(['catalogo' => 'El destino '.$cuenta->concepto.' ('.$cuenta->cuenta.') ya se usó en un conteo y no se puede eliminar.']);
        }

        $cuenta->delete();

        return redirect()->route('conteos.catalogos')->with('success', 'Destino de los fondos eliminado.');
    }
}
