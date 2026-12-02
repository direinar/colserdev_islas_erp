<?php

namespace App\Services;

use App\Models\Banco;
use App\Models\ComprobanteCompraCuenta;
use App\Models\ComprobanteCuentaAdicional;
use App\Models\ComprobanteMovimientoAdicional;
use App\Models\ComprobanteRecaudoCuenta;
use App\Models\ComprobanteVentaCuenta;
use Illuminate\Database\Eloquent\Collection;

/**
 * Cuentas agregadas a los comprobantes de compras, ventas y recaudos de cartera, y sus
 * movimientos: cada movimiento da dos líneas que cuadran entre sí (la cuenta agregada y su
 * contrapartida por el mismo valor, en lados contrarios).
 */
class MovimientosAdicionalesService
{
    /**
     * Modelo de las cuentas fijas de cada comprobante.
     *
     * @var array<string, class-string>
     */
    private const CUENTAS_FIJAS = [
        'compras' => ComprobanteCompraCuenta::class,
        'ventas' => ComprobanteVentaCuenta::class,
        'recaudos' => ComprobanteRecaudoCuenta::class,
    ];

    /**
     * Contrapartidas que se pueden elegir: valor => texto. Cuentas fijas del comprobante
     * ("fija:clave"), las agregadas ("adicional:id") y, en recaudos, los bancos ("banco:id").
     *
     * @return array<string, string>
     */
    public function contrapartidas(string $comprobante): array
    {
        $opciones = [];

        foreach (self::CUENTAS_FIJAS[$comprobante]::query()->orderBy('id')->get() as $fija) {
            $opciones['fija:'.$fija->clave] = trim($fija->cuenta.' - '.$fija->descripcion, ' -');
        }

        foreach (ComprobanteCuentaAdicional::query()->delComprobante($comprobante)->get() as $adicional) {
            $opciones['adicional:'.$adicional->id] = $adicional->etiqueta();
        }

        if ($comprobante === 'recaudos') {
            foreach (Banco::query()->whereNotNull('cuenta_contable')->orderBy('name')->get() as $banco) {
                $opciones['banco:'.$banco->id] = $banco->cuenta_contable.' - '.$banco->name;
            }
        }

        return $opciones;
    }

    /**
     * Movimientos del comprobante en el periodo, con su cuenta agregada.
     *
     * @return Collection<int, ComprobanteMovimientoAdicional>
     */
    public function movimientos(string $comprobante, string $desde, string $hasta): Collection
    {
        return ComprobanteMovimientoAdicional::query()
            ->with('cuenta')
            ->whereHas('cuenta', fn ($cuenta) => $cuenta->where('comprobante', $comprobante))
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();
    }

    /**
     * Líneas del comprobante: por cada movimiento, la cuenta agregada y su contrapartida.
     *
     * @return list<array{fecha: string, cuenta: string, concepto: string, tercero: string, nit: string, debito: float, credito: float}>
     */
    public function lineas(string $comprobante, string $desde, string $hasta): array
    {
        $lineas = [];

        foreach ($this->movimientos($comprobante, $desde, $hasta) as $movimiento) {
            $valor = round((float) $movimiento->valor, 0);
            $cuenta = $movimiento->cuenta;
            $esDebito = $movimiento->naturaleza === ComprobanteMovimientoAdicional::NATURALEZA_DEBITO;
            $concepto = $cuenta->concepto.(filled($movimiento->detalle) ? ' - '.$movimiento->detalle : '');
            $contrapartida = $this->resolverContrapartida($comprobante, $movimiento->contrapartida);
            $base = ['fecha' => $movimiento->fecha->format('Y-m-d'), 'concepto' => $concepto];

            $lineas[] = $base + [
                'cuenta' => $cuenta->cuenta,
                'tercero' => (string) $cuenta->tercero,
                'nit' => (string) $cuenta->nit,
                'debito' => $esDebito ? $valor : 0.0,
                'credito' => $esDebito ? 0.0 : $valor,
            ];
            $lineas[] = $base + [
                'cuenta' => $contrapartida['cuenta'],
                'tercero' => $contrapartida['tercero'] ?? (string) $cuenta->tercero,
                'nit' => $contrapartida['nit'] ?? (string) $cuenta->nit,
                'debito' => $esDebito ? 0.0 : $valor,
                'credito' => $esDebito ? $valor : 0.0,
            ];
        }

        return $lineas;
    }

    /**
     * Datos de la tarjeta de movimientos en la vista de cada comprobante.
     *
     * @return array{movimientosAdicionales: Collection<int, ComprobanteMovimientoAdicional>, cuentasAdicionales: Collection<int, ComprobanteCuentaAdicional>, contrapartidas: array<string, string>}
     */
    public function paraVista(string $comprobante, string $desde, string $hasta): array
    {
        return [
            'movimientosAdicionales' => $this->movimientos($comprobante, $desde, $hasta),
            'cuentasAdicionales' => ComprobanteCuentaAdicional::query()->delComprobante($comprobante)->get(),
            'contrapartidas' => $this->contrapartidas($comprobante),
        ];
    }

    /**
     * @return array{cuenta: string, tercero?: string, nit?: string}
     */
    private function resolverContrapartida(string $comprobante, string $contrapartida): array
    {
        [$tipo, $referencia] = array_pad(explode(':', $contrapartida, 2), 2, '');

        if ($tipo === 'adicional') {
            $adicional = ComprobanteCuentaAdicional::query()->find((int) $referencia);

            return ['cuenta' => (string) $adicional?->cuenta, 'tercero' => (string) $adicional?->tercero, 'nit' => (string) $adicional?->nit];
        }

        if ($tipo === 'banco') {
            return ['cuenta' => (string) Banco::query()->find((int) $referencia)?->cuenta_contable];
        }

        return ['cuenta' => (string) self::CUENTAS_FIJAS[$comprobante]::query()->where('clave', $referencia)->value('cuenta')];
    }
}
