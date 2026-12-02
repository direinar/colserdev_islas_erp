<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gastos y retiros en este conteo: cada gasto se elige de la tabla de destinos de los fondos
     * (cuenta, destino, tercero y NIT) y va al comprobante contable de conteo.
     */
    public function up(): void
    {
        Schema::table('conteo_movimientos', function (Blueprint $table) {
            $table->foreignId('conteo_cuenta_id')->nullable()->after('concepto')->constrained('conteo_cuentas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conteo_movimientos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conteo_cuenta_id');
        });
    }
};
