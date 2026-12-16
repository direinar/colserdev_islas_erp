<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Observaciones «Nómina 3» (16/12/2026):
 * - Novedades de ausencia (incapacidades, suspensiones, permisos y licencias no remunerados): sus días
 *   se descuentan del tiempo laborado en la nómina, la prima, la consolidación y la liquidación.
 * - Horas extra por el exceso de horas de la semana sobre la jornada, en la nómina.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nomina_ausencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->string('observaciones', 500)->nullable();
            $table->timestamps();

            $table->index(['empleado_id', 'fecha_inicio'], 'nomina_ausencias_emp_inicio_idx');
        });

        Schema::table('nomina_liquidacion_empleados', function (Blueprint $table) {
            $table->decimal('horas_extra_diurna', 8, 2)->default(0)->after('horas_festivas');
            $table->decimal('horas_extra_nocturna', 8, 2)->default(0)->after('horas_extra_diurna');
            $table->decimal('extra_diurna', 14, 2)->default(0)->after('recargo_festivo');
            $table->decimal('extra_nocturna', 14, 2)->default(0)->after('extra_diurna');
        });

        Schema::table('nomina_liquidaciones_contrato', function (Blueprint $table) {
            $table->unsignedSmallInteger('dias_ausencia')->default(0)->after('dias_sancion');
        });
    }

    public function down(): void
    {
        Schema::table('nomina_liquidaciones_contrato', function (Blueprint $table) {
            $table->dropColumn('dias_ausencia');
        });

        Schema::table('nomina_liquidacion_empleados', function (Blueprint $table) {
            $table->dropColumn(['horas_extra_diurna', 'horas_extra_nocturna', 'extra_diurna', 'extra_nocturna']);
        });

        Schema::dropIfExists('nomina_ausencias');
    }
};
