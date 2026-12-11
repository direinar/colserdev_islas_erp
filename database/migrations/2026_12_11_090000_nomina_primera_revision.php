<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Primera revisión al programa de nómina (documento del 2026-12-11):
 * - Nóminas adicionales en el mes (liquidación de prestaciones sociales): tipo de nómina.
 * - Cuentas de los comprobantes de aportes parafiscales, provisión y consolidación de prestaciones.
 * - Ajustes de las cifras de cada comprobante de nómina (PILA) y banco con que se paga.
 * - Fecha hasta la que se liquidaron prestaciones al empleado (contratos fijos renovados).
 * - La planilla de turnos de un mes con nómina cerrada queda cerrada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nomina_liquidaciones', function (Blueprint $table) {
            $table->string('tipo', 30)->default('mensual')->after('mes');
            $table->string('descripcion', 150)->nullable()->after('tipo');
            $table->index(['anio', 'mes'], 'nomina_liq_anio_mes_idx');
        });
        Schema::table('nomina_liquidaciones', function (Blueprint $table) {
            $table->dropUnique('nomina_liq_anio_mes_unique');
        });

        Schema::table('nomina_cuentas_contables', function (Blueprint $table) {
            $table->string('grupo', 30)->default('nomina')->after('concepto');
        });

        $nuevas = [
            ['efectivo', 'nomina', 'NETO PAGADO EN EFECTIVO', '11050501', 'credito', 11],
            ['aporte_riesgos', 'parafiscales', 'APORTE A RIESGOS PROFESIONALES', '510568', 'debito', 12],
            ['aporte_salud', 'parafiscales', 'APORTE A EPS', '510569', 'debito', 13],
            ['aporte_pension', 'parafiscales', 'APORTE A FONDO DE PENSIONES', '510570', 'debito', 14],
            ['aporte_caja', 'parafiscales', 'APORTE A CAJA DE COMPENSACIÓN', '510572', 'debito', 15],
            ['provision_gasto', 'provisiones', 'PROVISIÓN GENERAL PREST. SOC. (GASTO)', '510599', 'debito', 16],
            ['provision_pasivo', 'provisiones', 'PROVISIÓN PREST. SOC. (PASIVO)', '261025', 'credito', 17],
            ['consolidado_cesantias', 'consolidacion', 'CESANTÍAS CONSOLIDADAS', '251010', 'credito', 18],
            ['consolidado_intereses', 'consolidacion', 'INTERESES S/CESANTÍAS CONSOLIDADOS', '251501', 'credito', 19],
            ['consolidado_vacaciones', 'consolidacion', 'VACACIONES CONSOLIDADAS', '252501', 'credito', 20],
        ];
        foreach ($nuevas as [$concepto, $grupo, $nombre, $cuenta, $naturaleza, $orden]) {
            DB::table('nomina_cuentas_contables')->updateOrInsert(['concepto' => $concepto], [
                'grupo' => $grupo, 'nombre' => $nombre, 'cuenta' => $cuenta, 'naturaleza' => $naturaleza, 'orden' => $orden,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::create('nomina_comprobantes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30);
            $table->string('referencia', 40);
            $table->foreignId('banco_id')->nullable()->constrained('bancos', 'id', 'nomina_comp_banco_fk')->nullOnDelete();
            $table->json('valores')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'nomina_comp_user_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tipo', 'referencia'], 'nomina_comp_tipo_ref_unique');
        });

        Schema::table('nomina_empleados', function (Blueprint $table) {
            $table->date('prestaciones_liquidadas_hasta')->nullable()->after('fecha_vencimiento_contrato');
        });

        // Noviembre quedó con la nómina cerrada y la planilla de turnos en borrador.
        $cerradas = DB::table('nomina_liquidaciones')->where('estado', 'aprobada')->where('tipo', 'mensual')->get(['anio', 'mes']);
        foreach ($cerradas as $nomina) {
            DB::table('nomina_planillas_turnos')->where('anio', $nomina->anio)->where('mes', $nomina->mes)->update(['estado' => 'cerrada']);
        }
    }

    public function down(): void
    {
        Schema::table('nomina_empleados', function (Blueprint $table) {
            $table->dropColumn('prestaciones_liquidadas_hasta');
        });
        Schema::dropIfExists('nomina_comprobantes');
        DB::table('nomina_cuentas_contables')->where('grupo', '!=', 'nomina')->orWhere('concepto', 'efectivo')->delete();
        Schema::table('nomina_cuentas_contables', function (Blueprint $table) {
            $table->dropColumn('grupo');
        });
        Schema::table('nomina_liquidaciones', function (Blueprint $table) {
            $table->unique(['anio', 'mes'], 'nomina_liq_anio_mes_unique');
            $table->dropIndex('nomina_liq_anio_mes_idx');
            $table->dropColumn(['tipo', 'descripcion']);
        });
    }
};
