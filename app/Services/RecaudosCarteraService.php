<?php

namespace App\Services;

use App\Models\Banco;
use App\Models\ComprobanteRecaudoCuenta;
use App\Models\TurnoRecaudo;
use App\Models\TurnoRecaudoAdmin;
use Illuminate\Support\Collection;

/**
 * Informe de recaudos de cartera (antes "planilla de administración") y su comprobante
 * contable. Sale de las planillas de turno: recaudos por islas (siempre en caja) y
 * recaudos por administración (en el banco o caja elegido).
 *
 * Comprobante: débito a caja por los recaudos por islas y a cada banco por los de
 * administración; crédito a la cartera del cliente partida por partida.
 */
class RecaudosCarteraService
{
    public const CONCEPTO_ISLAS = 'Recaudo por Islas';

    public const CONCEPTO_ADMIN = 'Recaudo por Admón';

    public function __construct(private MovimientosAdicionalesService $adicionales) {}

    /**
     * Informe de recaudos de cartera: los recaudos del periodo y su total.
     *
     * @return array{
     *     recaudos: list<array{planilla: int, fecha: string, cliente: string, nit: string, banco: string, concepto: string, valor: float}>,
     *     total: float
     * }
     */
    public function informe(string $desde, string $hasta): array
    {
        $recaudos = $this->recaudos($desde, $hasta);

        return [
            'recaudos' => $recaudos->all(),
            'total' => (float) $recaudos->sum('valor'),
        ];
    }

    /**
     * Comprobante contable de recaudos de cartera (módulo aparte) con sus cuentas.
     *
     * @return array{
     *     comprobante: array{lineas: list<array{cuenta: string, nombre: string, nit: string, debito: float, credito: float}>, debito: float, credito: float, diferencia: float},
     *     cuentas: Collection<string, ComprobanteRecaudoCuenta>,
     *     bancos: Collection<int, Banco>
     * }
     */
    public function comprobanteRecaudos(string $desde, string $hasta): array
    {
        $cuentas = ComprobanteRecaudoCuenta::query()->get()->keyBy('clave');
        $bancos = Banco::query()->orderBy('name')->get();

        return [
            'comprobante' => $this->comprobante($this->recaudos($desde, $hasta), $cuentas, $bancos, $desde, $hasta),
            'cuentas' => $cuentas,
            'bancos' => $bancos,
        ];
    }

    /**
     * @return Collection<int, array{planilla: int, fecha: string, cliente: string, nit: string, banco: string, concepto: string, valor: float}>
     */
    private function recaudos(string $desde, string $hasta): Collection
    {
        // Un recaudo en $0 no es un recaudo (filas en 0 que quedaron guardadas en planillas).
        $enPeriodo = fn ($query) => $query->where('valor', '!=', 0)->whereHas('turno', fn ($turno) => $turno->noAnulados()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta));

        $islas = $enPeriodo(TurnoRecaudo::query())
            ->with(['turno', 'cliente'])
            ->get()
            ->map(fn (TurnoRecaudo $recaudo): array => [
                'planilla' => (int) $recaudo->turno->numero_turno,
                'fecha' => $recaudo->turno->fecha->format('Y-m-d'),
                'cliente' => (string) ($recaudo->cliente?->name ?? 'SIN CLIENTE'),
                'nit' => (string) $recaudo->cliente?->document,
                'banco' => 'CAJA',
                'concepto' => self::CONCEPTO_ISLAS,
                'valor' => (float) $recaudo->valor,
                'orden' => $recaudo->id,
            ]);

        $administracion = $enPeriodo(TurnoRecaudoAdmin::query())
            ->with(['turno', 'responsable'])
            ->get()
            ->map(fn (TurnoRecaudoAdmin $recaudo): array => [
                'planilla' => (int) $recaudo->turno->numero_turno,
                'fecha' => $recaudo->turno->fecha->format('Y-m-d'),
                'cliente' => (string) ($recaudo->responsable?->name ?? 'SIN CLIENTE'),
                'nit' => (string) $recaudo->responsable?->document,
                'banco' => trim((string) $recaudo->banco) !== '' ? trim((string) $recaudo->banco) : 'SIN BANCO',
                'concepto' => self::CONCEPTO_ADMIN,
                'valor' => (float) $recaudo->valor,
                'orden' => $recaudo->id,
            ]);

        // Por planilla y fecha; dentro de cada planilla, primero los de islas.
        return $islas->concat($administracion)
            ->sortBy([
                ['fecha', 'asc'],
                ['planilla', 'asc'],
                fn (array $a, array $b): int => [$a['concepto'] !== self::CONCEPTO_ISLAS, $a['orden']] <=> [$b['concepto'] !== self::CONCEPTO_ISLAS, $b['orden']],
            ])
            ->map(function (array $recaudo): array {
                unset($recaudo['orden']);

                return $recaudo;
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $recaudos
     * @param  Collection<string, ComprobanteRecaudoCuenta>  $cuentas
     * @param  Collection<int, Banco>  $bancos
     * @return array{lineas: list<array{cuenta: string, nombre: string, nit: string, debito: float, credito: float}>, debito: float, credito: float, diferencia: float}
     */
    private function comprobante(Collection $recaudos, Collection $cuentas, Collection $bancos, string $desde, string $hasta): array
    {
        $cuentaCartera = (string) $cuentas->get(ComprobanteRecaudoCuenta::CARTERA_CLIENTES)?->cuenta;
        $lineas = [];

        $islas = (float) $recaudos->where('concepto', self::CONCEPTO_ISLAS)->sum('valor');
        if ($islas > 0) {
            $lineas[] = [
                'cuenta' => (string) $cuentas->get(ComprobanteRecaudoCuenta::RECAUDO_ISLAS)?->cuenta,
                'nombre' => 'RECAUDO POR ISLAS',
                'nit' => '',
                'debito' => $islas,
                'credito' => 0.0,
            ];
        }

        // Bancos: cada recaudo por administración en su propia línea, sin sumarlos por banco.
        // Ordenados por banco y, dentro de cada uno, por fecha y planilla.
        $recaudos->where('concepto', self::CONCEPTO_ADMIN)
            ->sortBy([['banco', 'asc'], ['fecha', 'asc'], ['planilla', 'asc']])
            ->each(function (array $recaudo) use (&$lineas, $bancos): void {
                $valor = (float) $recaudo['valor'];
                $cuenta = (string) $bancos->firstWhere('name', $recaudo['banco'])?->cuenta_contable;

                if ($valor <= 0 || $cuenta === '') {
                    return;
                }

                $lineas[] = [
                    'cuenta' => $cuenta,
                    'nombre' => $recaudo['banco'],
                    'nit' => '',
                    'debito' => $valor,
                    'credito' => 0.0,
                ];
            });

        // Cada abono va en forma individual, por cliente y con su NIT (el documento del tercero).
        foreach ($recaudos->sortBy('cliente', SORT_NATURAL | SORT_FLAG_CASE) as $recaudo) {
            if ((float) $recaudo['valor'] <= 0 || $cuentaCartera === '') {
                continue;
            }
            $lineas[] = [
                'cuenta' => $cuentaCartera,
                'nombre' => $recaudo['cliente'],
                'nit' => $recaudo['nit'],
                'debito' => 0.0,
                'credito' => $recaudo['valor'],
            ];
        }

        // Movimientos con las cuentas agregadas: cuenta agregada y contrapartida, cuadradas entre sí.
        foreach ($this->adicionales->lineas('recaudos', $desde, $hasta) as $adicional) {
            $lineas[] = [
                'cuenta' => $adicional['cuenta'],
                'nombre' => $adicional['tercero'] !== '' ? $adicional['tercero'] : $adicional['concepto'],
                'nit' => $adicional['nit'],
                'debito' => $adicional['debito'],
                'credito' => $adicional['credito'],
            ];
        }

        $debito = (float) array_sum(array_column($lineas, 'debito'));
        $credito = (float) array_sum(array_column($lineas, 'credito'));

        return ['lineas' => $lineas, 'debito' => $debito, 'credito' => $credito, 'diferencia' => $credito - $debito];
    }
}
