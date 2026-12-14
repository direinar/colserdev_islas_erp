<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustes a la planilla de turnos (14/12/2026):
 * - Un empleado puede tener varios turnos el mismo día, siempre que sus horarios no se crucen
 *   (eso lo valida PlanillaTurnosService): la llave única pasa a incluir el turno.
 * - Cada planilla guarda los horarios del catálogo que se llamaron a ella (filas de "Por turno").
 */
return new class extends Migration
{
    public function up(): void
    {
        // Primero el índice nuevo: el anterior también respalda la llave foránea de planilla_turno_id.
        Schema::table('nomina_asignaciones_turno', function (Blueprint $table) {
            $table->unique(['planilla_turno_id', 'empleado_id', 'fecha', 'turno_id'], 'nomina_asig_planilla_emp_fecha_turno_unique');
        });
        Schema::table('nomina_asignaciones_turno', function (Blueprint $table) {
            $table->dropUnique('nomina_asignacion_planilla_empleado_fecha_unique');
        });

        Schema::table('nomina_planillas_turnos', function (Blueprint $table) {
            $table->json('horarios')->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('nomina_planillas_turnos', function (Blueprint $table) {
            $table->dropColumn('horarios');
        });

        Schema::table('nomina_asignaciones_turno', function (Blueprint $table) {
            $table->unique(['planilla_turno_id', 'empleado_id', 'fecha'], 'nomina_asignacion_planilla_empleado_fecha_unique');
        });
        Schema::table('nomina_asignaciones_turno', function (Blueprint $table) {
            $table->dropUnique('nomina_asig_planilla_emp_fecha_turno_unique');
        });
    }
};
