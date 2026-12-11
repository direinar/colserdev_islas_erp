<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Nomina\LiquidacionContrato;
use App\Models\Nomina\LiquidacionNomina;
use App\Services\Nomina\ComprobantesNominaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ajustes de los comprobantes contables de nómina: banco con que se paga y cifras modificadas
 * para cuadrarlas con lo liquidado por el operador (PILA).
 */
class ComprobanteNominaController extends Controller
{
    public function __construct(private ComprobantesNominaService $comprobantes) {}

    public function guardar(Request $request, string $tipo, int $origen): RedirectResponse
    {
        $validated = $request->validate([
            'banco_id' => ['nullable', 'integer', 'exists:bancos,id'],
            'lineas' => ['nullable', 'array'],
            'lineas.*.clave' => ['required', 'string', 'max:200'],
            'lineas.*.debito' => ['nullable', 'numeric', 'min:0'],
            'lineas.*.credito' => ['nullable', 'numeric', 'min:0'],
        ]);
        $valores = collect($validated['lineas'] ?? [])
            ->mapWithKeys(fn (array $linea): array => [$linea['clave'] => ['debito' => $linea['debito'] ?? 0, 'credito' => $linea['credito'] ?? 0]])
            ->all();

        $this->comprobantes->guardarAjustes($tipo, $this->origen($tipo, $origen), $validated['banco_id'] ?? null, $valores, $request->user()->id);

        return back()->with('success', 'Comprobante guardado: '.mb_strtolower(ComprobantesNominaService::TIPOS[$tipo]).'.');
    }

    public function restablecer(string $tipo, int $origen): RedirectResponse
    {
        $this->comprobantes->restablecer($tipo, $this->origen($tipo, $origen));

        return back()->with('success', 'El comprobante volvió a las cifras calculadas.');
    }

    private function origen(string $tipo, int $origen): LiquidacionNomina|LiquidacionContrato|int
    {
        return match ($tipo) {
            'consolidacion' => $origen,
            'liquidacion_contrato' => LiquidacionContrato::query()->findOrFail($origen),
            default => LiquidacionNomina::query()->findOrFail($origen),
        };
    }
}
