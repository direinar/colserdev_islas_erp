<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Banco;
use App\Models\Nomina\LiquidacionContrato;
use App\Models\Nomina\LiquidacionNomina;
use App\Services\Nomina\ComprobantesNominaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ajustes de los comprobantes contables de nómina: pagos del neto (uno o varios bancos o efectivo) y cifras modificadas
 * para cuadrarlas con lo liquidado por el operador (PILA).
 */
class ComprobanteNominaController extends Controller
{
    public function __construct(private ComprobantesNominaService $comprobantes) {}

    public function guardar(Request $request, string $tipo, int $origen): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->reglasDePagos(),
            'lineas' => ['nullable', 'array'],
            'lineas.*.clave' => ['required', 'string', 'max:200'],
            'lineas.*.debito' => ['nullable', 'numeric', 'min:0'],
            'lineas.*.credito' => ['nullable', 'numeric', 'min:0'],
        ]);
        $valores = collect($validated['lineas'] ?? [])
            ->mapWithKeys(fn (array $linea): array => [$linea['clave'] => ['debito' => $linea['debito'] ?? 0, 'credito' => $linea['credito'] ?? 0]])
            ->all();

        $pagos = $this->pagosElegidos($validated);
        if ($this->variosSinValor($pagos)) {
            return back()->withErrors(['pagos' => 'Solo un pago puede ir sin valor: es el que lleva el resto del neto.']);
        }

        $this->comprobantes->guardarAjustes($tipo, $this->origen($tipo, $origen), $pagos, $valores, $request->user()->id);

        return back()->with('success', 'Comprobante guardado: '.mb_strtolower(ComprobantesNominaService::TIPOS[$tipo]).'.');
    }

    public function restablecer(string $tipo, int $origen): RedirectResponse
    {
        $this->comprobantes->restablecer($tipo, $this->origen($tipo, $origen));

        return back()->with('success', 'El comprobante volvió a las cifras calculadas.');
    }

    /**
     * Forma de pago de la nómina (pestaña Forma de pago): bancos de la empresa y/o efectivo con su valor.
     * Se puede cambiar aunque la nómina esté cerrada; no en una anulada.
     */
    public function formaDePago(Request $request, LiquidacionNomina $nomina): RedirectResponse
    {
        if ($nomina->estaAnulada()) {
            return back()->with('error', 'La nómina está anulada: no se cambia su forma de pago.');
        }

        $pagos = $this->pagosElegidos($request->validate($this->reglasDePagos()));
        if ($pagos === []) {
            return back()->withErrors(['pagos' => 'Elija al menos un banco o efectivo.']);
        }
        if ($this->variosSinValor($pagos)) {
            return back()->withErrors(['pagos' => 'Solo un pago puede ir sin valor: es el que lleva el resto del neto.']);
        }

        $this->comprobantes->guardarPagos($nomina, $pagos, $request->user()->id);

        return back()->with('success', 'Forma de pago de la nómina guardada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function reglasDePagos(): array
    {
        return [
            'pagos' => ['nullable', 'array'],
            'pagos.*.medio' => ['nullable', 'string', function (string $atributo, mixed $valor, \Closure $falla): void {
                if ($valor !== ComprobantesNominaService::EFECTIVO && ! Banco::query()->whereKey((int) $valor)->exists()) {
                    $falla('Elija un banco o efectivo en cada pago.');
                }
            }],
            'pagos.*.valor' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<array{medio: string, valor: mixed}>
     */
    private function pagosElegidos(array $validated): array
    {
        return array_values(array_filter($validated['pagos'] ?? [], fn (array $pago): bool => ($pago['medio'] ?? '') !== ''));
    }

    /**
     * @param  list<array{medio: string, valor: mixed}>  $pagos
     */
    private function variosSinValor(array $pagos): bool
    {
        return collect($pagos)->filter(fn (array $pago): bool => ($pago['valor'] ?? null) === null)->count() > 1;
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
