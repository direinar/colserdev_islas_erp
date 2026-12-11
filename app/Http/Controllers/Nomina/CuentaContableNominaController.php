<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Nomina\CuentaContableNomina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cuentas contables de la nómina (hoja CONTABILIZACION). Se ven en Informes → Contables →
 * Cuentas de los comprobantes (pestaña Nómina).
 */
class CuentaContableNominaController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cuentas' => ['required', 'array'],
            'cuentas.*' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]*$/'],
            'nombres' => ['nullable', 'array'],
            'nombres.*' => ['required', 'string', 'max:120'],
        ], [
            'cuentas.*.regex' => 'Las cuentas contables solo llevan números.',
        ]);

        foreach (CuentaContableNomina::query()->get() as $cuenta) {
            if (array_key_exists($cuenta->id, $validated['cuentas'])) {
                $cuenta->update(array_filter([
                    'cuenta' => $validated['cuentas'][$cuenta->id] ?: null,
                    'nombre' => isset($validated['nombres'][$cuenta->id]) ? trim($validated['nombres'][$cuenta->id]) : null,
                ], fn (?string $valor, string $campo): bool => $campo === 'cuenta' || $valor !== null, ARRAY_FILTER_USE_BOTH));
            }
        }

        return redirect()->route('informes.cuentas-contables.index', ['pestana' => 'nomina'])->with('success', 'Cuentas contables guardadas.');
    }
}
