<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liquidación de contratos (primera revisión): días de sanción descontados, días de vacaciones
 * que se deben según el libro de vacaciones y si el salario base se digitó a mano.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nomina_liquidaciones_contrato', function (Blueprint $table) {
            $table->unsignedSmallInteger('dias_sancion')->default(0)->after('dias_contrato');
            $table->decimal('dias_vacaciones', 6, 2)->default(0)->after('dias_sancion');
            $table->boolean('base_manual')->default(false)->after('salario_base');
        });
    }

    public function down(): void
    {
        Schema::table('nomina_liquidaciones_contrato', function (Blueprint $table) {
            $table->dropColumn(['dias_sancion', 'dias_vacaciones', 'base_manual']);
        });
    }
};
