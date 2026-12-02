<?php

namespace App\Services;

use App\Models\Banco;
use App\Models\ComprobanteCompraCuenta;
use App\Models\ComprobanteCuentaAdicional;
use App\Models\ComprobanteRecaudoCuenta;
use App\Models\ComprobanteVentaCuenta;
use App\Models\ConteoCuenta;
use App\Models\MargenMayorista;
use App\Models\Nomina\CuentaContableNomina;

/**
 * Cuentas de los comprobantes (Informes → Contables): reúne en un solo lugar las cuentas de los
 * comprobantes de compras, ventas, recaudos de cartera, bancos y cajas, conteo y nómina, y los
 * avisos de lo que falta configurar. Cada comprobante sigue guardando en su propia tabla.
 */
class CuentasComprobantesService
{
    /**
     * Pestañas de la pantalla: clave => [nombre, descripción].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PESTANAS = [
        'compras' => ['Compras', 'Cuentas del comprobante contable de compras de combustible y canastilla.'],
        'ventas' => ['Ventas', 'Cuentas del comprobante contable de ventas (control de caja).'],
        'recaudos' => ['Recaudos de cartera', 'Cuentas del comprobante contable de recaudos de cartera.'],
        'bancos' => ['Bancos y cajas', 'Cuenta de cada banco o caja recaudador: va al débito del comprobante de recaudos.'],
        'conteo' => ['Conteo', 'Destinos de los fondos del conteo: se eligen en el conteo y de ellos sale su comprobante contable.'],
        'nomina' => ['Nómina', 'Cuentas de la contabilización de la nómina del mes.'],
    ];

    /**
     * Tercero de los conceptos de compras: el sistema lo toma de cada movimiento, salvo el
     * proveedor de combustibles, que se elige aquí.
     *
     * @var array<string, string>
     */
    public const TERCERO_COMPRAS = [
        ComprobanteCompraCuenta::INVENTARIO_COMBUSTIBLES => 'Proveedor de combustibles',
        ComprobanteCompraCuenta::INVENTARIO_CANASTILLA => 'Proveedor de cada compra',
        ComprobanteCompraCuenta::IVA_CANASTILLA => 'Proveedor de cada compra',
        ComprobanteCompraCuenta::PROVEEDOR_CANASTILLA => 'Proveedor de cada compra',
        ComprobanteCompraCuenta::DESCUENTOS_COMPRAS => 'Proveedor de cada compra',
    ];

    /**
     * Datos de cada pestaña.
     *
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        return [
            'compras' => ComprobanteCompraCuenta::query()->with('proveedor')->orderBy('id')->get(),
            'ventas' => ComprobanteVentaCuenta::query()->orderBy('id')->get(),
            'recaudos' => ComprobanteRecaudoCuenta::query()->orderBy('id')->get(),
            'bancos' => Banco::query()->orderBy('name')->get(),
            'conteo' => ConteoCuenta::query()->withCount(['aplicaciones', 'movimientos'])->orderBy('concepto')->orderBy('cuenta')->get(),
            'nomina' => CuentaContableNomina::query()->orderBy('orden')->get(),
            // Cuentas agregadas por el usuario a compras, ventas y recaudos, por comprobante.
            'adicionales' => ComprobanteCuentaAdicional::query()->withCount('movimientos')->orderBy('concepto')->orderBy('cuenta')->get()->groupBy('comprobante'),
            // Convenio de mayorista: el margen del periodo va a DESCUENTOS COMPRAS.
            'margen' => MargenMayorista::query()->orderBy('vigente_desde')->get(),
        ];
    }

    /**
     * Lo que falta configurar, para mostrarlo al entrar: [pestaña, texto].
     *
     * @return list<array{0: string, 1: string}>
     */
    public function pendientes(): array
    {
        $pendientes = [];

        foreach ([
            'compras' => ComprobanteCompraCuenta::query()->get(),
            'ventas' => ComprobanteVentaCuenta::query()->get(),
            'recaudos' => ComprobanteRecaudoCuenta::query()->get(),
        ] as $pestana => $cuentas) {
            foreach ($cuentas->filter(fn ($cuenta): bool => trim((string) $cuenta->cuenta) === '') as $cuenta) {
                $pendientes[] = [$pestana, self::PESTANAS[$pestana][0].': '.$cuenta->descripcion.' sin cuenta.'];
            }
        }

        if (! ComprobanteCompraCuenta::query()->where('clave', ComprobanteCompraCuenta::PROVEEDOR_COMBUSTIBLES)->value('proveedor_id')) {
            $pendientes[] = ['compras', 'Compras: falta elegir el proveedor de combustibles (tercero de las compras de combustible).'];
        }

        if (! MargenMayorista::query()->exists()) {
            $pendientes[] = ['compras', 'Compras: falta el % y el margen por galón del convenio de mayorista (descuentos compras).'];
        }

        foreach (Banco::query()->orderBy('name')->get()->filter(fn (Banco $banco): bool => trim((string) $banco->cuenta_contable) === '') as $banco) {
            $pendientes[] = ['bancos', 'Bancos y cajas: '.$banco->name.' sin cuenta.'];
        }

        foreach (CuentaContableNomina::query()->orderBy('orden')->get()->filter(fn (CuentaContableNomina $cuenta): bool => trim((string) $cuenta->cuenta) === '') as $cuenta) {
            $pendientes[] = ['nomina', 'Nómina: '.$cuenta->nombre.' sin cuenta.'];
        }

        return $pendientes;
    }
}
