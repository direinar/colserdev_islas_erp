<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Observaciones a nómina (14/12/2026):
 * - Nóminas por quincena (1 o 2) y anulación de nóminas con su motivo.
 * - Comprobantes: el neto se paga con varios bancos, varios pagos del mismo banco o efectivo.
 * - Empleados: fecha de la última renovación del contrato (no cambia la fecha de ingreso).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nomina_liquidaciones', function (Blueprint $table) {
            $table->unsignedTinyInteger('quincena')->nullable()->after('tipo');
            $table->string('anulada_por')->nullable()->after('aprobada_at');
            $table->timestamp('anulada_at')->nullable()->after('anulada_por');
            $table->string('motivo_anulacion', 500)->nullable()->after('anulada_at');
        });

        Schema::table('nomina_comprobantes', function (Blueprint $table) {
            $table->json('pagos')->nullable()->after('banco_id');
        });

        Schema::table('nomina_empleados', function (Blueprint $table) {
            $table->date('fecha_ultima_renovacion')->nullable()->after('tipo_contrato');
        });
    }

    public function down(): void
    {
        Schema::table('nomina_empleados', function (Blueprint $table) {
            $table->dropColumn('fecha_ultima_renovacion');
        });

        Schema::table('nomina_comprobantes', function (Blueprint $table) {
            $table->dropColumn('pagos');
        });

        Schema::table('nomina_liquidaciones', function (Blueprint $table) {
            $table->dropColumn(['quincena', 'anulada_por', 'anulada_at', 'motivo_anulacion']);
        });
    }
};
