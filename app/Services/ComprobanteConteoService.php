<?php

namespace App\Services;

use App\Models\Conteo;
use App\Models\ConteoAplicacion;
use App\Models\ConteoCuenta;
use App\Models\ConteoMovimiento;
use Illuminate\Support\Collection;

/**
 * Comprobante contable del conteo (plantilla "COMPROBANTE DE CONTABILIDAD DE CONTEO"):
 * un débito por cada línea de la consignación en bancos y otras aplicaciones, con la cuenta,
 * el tercero y el NIT de la tabla de cuentas y el concepto "… CON CONTEO No. X", y un crédito
 * fijo a caja por el total consignado.
 */
class ComprobanteConteoService
{
    /**
     * Cuenta de caja que se acredita por el total consignado ("FIJO POR TOTAL CONSIGNADO").
     */
    public const CUENTA_CAJA = '11050501';

    /**
     * @return array{conteo: Conteo, lineas: list<array{aplicacion_id: ?int, cuenta: ?string, concepto: string, tercero: ?string, nit: ?string, debito: float, credito: float, sin_cuenta: bool}>,
     *     debito: float, credito: float, total_consignado: float, sin_cuenta: int}
     */
    public function comprobante(Conteo $conteo): array
    {
        $aplicaciones = $conteo->aplicaciones()->with(['cuenta', 'destino', 'tercero'])->orderBy('id')->get()
            ->filter(fn (ConteoAplicacion $aplicacion): bool => round((float) $aplicacion->valor, 2) != 0.0);
        $lineas = [];

        foreach ($aplicaciones as $aplicacion) {
            $valor = (float) $aplicacion->valor;
            $cuenta = $aplicacion->cuenta;
            $lineas[] = [
                'aplicacion_id' => $aplicacion->id,
                'cuenta' => $cuenta?->cuenta,
                'concepto' => ($cuenta?->concepto ?? mb_strtoupper(trim(($aplicacion->destino?->nombre ?? 'SIN DESTINO').' '.($aplicacion->tercero?->nombre ?? '')))).' CON CONTEO No.'.$conteo->numero,
                'tercero' => $cuenta?->tercero,
                'nit' => $cuenta?->nit,
                'debito' => max($valor, 0.0),
                'credito' => max(-$valor, 0.0),
                'sin_cuenta' => $cuenta === null,
            ];
        }

        $total = (float) $aplicaciones->sum(fn (ConteoAplicacion $aplicacion): float => (float) $aplicacion->valor);

        if ($lineas !== []) {
            $lineas[] = [
                'aplicacion_id' => null,
                'cuenta' => self::CUENTA_CAJA,
                'concepto' => 'CONTEO No.'.$conteo->numero,
                'tercero' => null,
                'nit' => null,
                'debito' => max(-$total, 0.0),
                'credito' => max($total, 0.0),
                'sin_cuenta' => false,
            ];
        }

        // Gastos y retiros en este conteo, los retiros antes de este cierre y los retiros de moneda:
        // débito a la cuenta del concepto y crédito a caja por el mismo valor.
        $movimientos = $conteo->movimientos()->with('cuenta')
            ->whereIn('tipo', [ConteoMovimiento::TIPO_GASTO, ConteoMovimiento::TIPO_RETIRO, ConteoMovimiento::TIPO_RETIRO_MONEDA])
            ->orderByRaw('case tipo when ? then 0 when ? then 1 else 2 end', [ConteoMovimiento::TIPO_GASTO, ConteoMovimiento::TIPO_RETIRO])
            ->orderBy('id')
            ->get()
            ->filter(fn (ConteoMovimiento $movimiento): bool => round((float) $movimiento->valor, 2) != 0.0);

        foreach ($movimientos as $gasto) {
            $valor = (float) $gasto->valor;
            $cuenta = $gasto->cuenta;
            $textoAnterior = implode(' - ', array_filter([$gasto->nombre, $gasto->concepto])) ?: 'SIN CONCEPTO';
            $lineas[] = [
                'aplicacion_id' => null,
                'cuenta' => $cuenta?->cuenta,
                'concepto' => ($cuenta?->concepto ?? mb_strtoupper($textoAnterior)).' CON CONTEO No.'.$conteo->numero,
                'tercero' => $cuenta?->tercero,
                'nit' => $cuenta?->nit,
                'debito' => max($valor, 0.0),
                'credito' => max(-$valor, 0.0),
                'sin_cuenta' => $cuenta === null,
            ];
            $lineas[] = [
                'aplicacion_id' => null,
                'cuenta' => self::CUENTA_CAJA,
                'concepto' => 'CONTEO No.'.$conteo->numero,
                'tercero' => null,
                'nit' => null,
                'debito' => max(-$valor, 0.0),
                'credito' => max($valor, 0.0),
                'sin_cuenta' => false,
            ];
        }

        return [
            'conteo' => $conteo,
            'lineas' => $lineas,
            'debito' => array_sum(array_column($lineas, 'debito')),
            'credito' => array_sum(array_column($lineas, 'credito')),
            'total_consignado' => $total,
            'sin_cuenta' => count(array_filter($lineas, fn (array $linea): bool => $linea['sin_cuenta'])),
        ];
    }

    /**
     * Comprobantes de los conteos con fecha en el periodo.
     *
     * @return array{comprobantes: list<array<string, mixed>>, debito: float, credito: float, sin_cuenta: int}
     */
    public function delPeriodo(string $desde, string $hasta): array
    {
        $comprobantes = Conteo::query()
            ->whereBetween('fecha', [$desde, $hasta])
            ->orderBy('numero')
            ->get()
            ->map(fn (Conteo $conteo): array => $this->comprobante($conteo))
            ->filter(fn (array $comprobante): bool => $comprobante['lineas'] !== [])
            ->values()
            ->all();

        return [
            'comprobantes' => $comprobantes,
            'debito' => array_sum(array_column($comprobantes, 'debito')),
            'credito' => array_sum(array_column($comprobantes, 'credito')),
            'sin_cuenta' => array_sum(array_column($comprobantes, 'sin_cuenta')),
        ];
    }

    /**
     * Tabla de DESTINOS DE LOS FONDOS DEL CONTEO, en orden alfabético por destino.
     *
     * @return Collection<int, ConteoCuenta>
     */
    public function cuentas(): Collection
    {
        return ConteoCuenta::query()->orderBy('concepto')->orderBy('cuenta')->get();
    }
}
