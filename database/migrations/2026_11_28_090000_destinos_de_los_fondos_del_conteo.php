<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Arreglos al módulo de conteo (plantilla "ARREGLOS A MODULO DE CONTEO NOV 21"): cada línea de
     * la consignación pasa a ser un DESTINO DE LOS FONDOS DEL CONTEO (una fila de conteo_cuentas con
     * cuenta, destino, tercero y NIT). Las líneas que ya existían sin cuenta toman la que les
     * corresponde cuando su destino y tercero la determinan sin ambigüedad; las demás quedan para
     * elegir en el conteo.
     */
    public function up(): void
    {
        DB::table('conteo_cuentas')->where('cuenta', '23050501')->where('concepto', 'ABONO A CUENTA')
            ->update(['concepto' => 'ABONO A CUENTA MAYORISTA', 'updated_at' => now()]);

        $cuenta = fn (string $numero): ?int => DB::table('conteo_cuentas')->where('cuenta', $numero)->value('id');
        $destino = fn (string $nombre): ?int => DB::table('conteo_destinos')->where('nombre', $nombre)->value('id');
        $tercero = fn (string $nombre): ?int => DB::table('conteo_terceros')->where('nombre', $nombre)->value('id');

        // [destino, tercero (null = cualquiera), cuenta]
        $equivalencias = [
            ['Abono a Mayorista', null, '23050501'],
            ['Abono a Crédito - INTERESES', null, '530520'],
            ['Consigna en Cuenta ByH De:', 'DAVIVIENDA CTA CTE', '11100502'],
            ['Consigna en Cuenta ByH De:', 'BANCO BBVA CTA CTE', '11100507'],
            ['Consigna en Cuenta ByH De:', 'BANCOLOMBIA AHORROS', '11100510'],
        ];

        foreach ($equivalencias as [$nombreDestino, $nombreTercero, $numeroCuenta]) {
            $idDestino = $destino($nombreDestino);
            $idCuenta = $cuenta($numeroCuenta);
            if ($idDestino === null || $idCuenta === null) {
                continue;
            }

            DB::table('conteo_aplicaciones')
                ->whereNull('conteo_cuenta_id')
                ->where('conteo_destino_id', $idDestino)
                ->when($nombreTercero, fn ($query) => $query->where('conteo_tercero_id', $tercero($nombreTercero)))
                ->update(['conteo_cuenta_id' => $idCuenta]);
        }
    }

    public function down(): void
    {
        DB::table('conteo_cuentas')->where('cuenta', '23050501')->where('concepto', 'ABONO A CUENTA MAYORISTA')
            ->update(['concepto' => 'ABONO A CUENTA']);
    }
};
