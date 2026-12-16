<?php

namespace App\Services\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\LiquidacionNominaEmpleado;
use App\Models\Nomina\ParametroLiquidacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nómina del mes según la hoja NOMINA de la plantilla "NOMINA PARA PROGRAMACION":
 * devengados (básico, vacaciones, recargos, auxilio de transporte, cesantías, intereses y
 * prima), deducciones (salud, pensión, anticipos y faltantes), aportes parafiscales,
 * provisiones de prestaciones sociales y forma de pago. Los comprobantes contables están en
 * ComprobantesNominaService.
 */
class NominaLiquidacionService
{
    public function __construct(private PlanillaTurnosService $planillas) {}

    /**
     * Crea la nómina del mes o de una quincena (con los recargos de la planilla de turnos) o una nómina
     * adicional de liquidación de prestaciones sociales, con los empleados vinculados en el periodo.
     */
    public function crear(int $anio, int $mes, string $tipo = LiquidacionNomina::TIPO_MENSUAL, ?int $quincena = null, ?string $descripcion = null): LiquidacionNomina
    {
        $finDelMes = CarbonImmutable::create($anio, $mes, 1)->endOfMonth();
        $parametros = ParametroLiquidacion::vigenteEn($finDelMes);

        if ($parametros === null) {
            throw ValidationException::withMessages([
                'mes' => 'No hay parámetros de liquidación vigentes para '.$finDelMes->locale('es')->translatedFormat('F Y').'. Regístrelos primero.',
            ]);
        }

        return DB::transaction(function () use ($anio, $mes, $parametros, $tipo, $quincena, $descripcion): LiquidacionNomina {
            $liquidacion = LiquidacionNomina::create([
                'anio' => $anio,
                'mes' => $mes,
                'tipo' => $tipo,
                'quincena' => $tipo === LiquidacionNomina::TIPO_QUINCENA ? $quincena : null,
                'descripcion' => $descripcion,
                'parametro_liquidacion_id' => $parametros->id,
                'estado' => LiquidacionNomina::ESTADO_BORRADOR,
            ]);

            $this->sincronizarEmpleados($liquidacion);
            $this->traerRecargos($liquidacion);

            return $liquidacion;
        });
    }

    /**
     * Agrega los empleados vinculados en el mes que aún no están en la nómina.
     *
     * @return int Cuántos se agregaron.
     */
    public function sincronizarEmpleados(LiquidacionNomina $liquidacion): int
    {
        $presentes = $liquidacion->empleados()->pluck('empleado_id');
        $nuevos = Empleado::query()
            ->vinculadosEntre($liquidacion->inicioDelPeriodo()->toDateString(), $liquidacion->finDelPeriodo()->toDateString())
            ->whereNotIn('id', $presentes)
            ->get();

        foreach ($nuevos as $empleado) {
            $fila = $liquidacion->empleados()->make([
                'empleado_id' => $empleado->id,
                'salario_basico' => (float) $empleado->salario_basico,
                'recibe_auxilio_transporte' => $empleado->recibe_auxilio_transporte,
                'aplica_recargos' => $empleado->aplica_recargos,
                // La nómina de prestaciones solo paga prima, cesantías e intereses: sin días de sueldo.
                'dias_trabajados' => $liquidacion->esDeSueldos() ? $this->diasSugeridos($empleado, $liquidacion) : 0,
                'medio_pago' => $this->medioPagoDe($empleado),
            ]);
            $fila->fill($this->calcular($fila, $liquidacion->parametros, $liquidacion->esDeSueldos()))->save();
        }

        return $nuevos->count();
    }

    /**
     * Días a liquidar sobre base 30: el periodo completo (30 el mes, 15 la quincena), o desde el
     * ingreso / hasta el retiro, menos los días de incapacidades, suspensiones y permisos no remunerados.
     */
    public function diasSugeridos(Empleado $empleado, LiquidacionNomina $liquidacion): int
    {
        $inicio = $liquidacion->inicioDelPeriodo();
        $fin = $liquidacion->finDelPeriodo();
        $desde = $empleado->fecha_ingreso && $empleado->fecha_ingreso->gt($inicio) ? CarbonImmutable::parse($empleado->fecha_ingreso) : $inicio;
        $hasta = ! $empleado->activo && $empleado->fecha_retiro && $empleado->fecha_retiro->lt($fin) ? CarbonImmutable::parse($empleado->fecha_retiro) : $fin;

        if ($hasta->lt($desde)) {
            return 0;
        }
        $ausente = $empleado->diasAusente($desde, $hasta);

        if ($desde->equalTo($inicio) && $hasta->equalTo($fin)) {
            return max(0, $liquidacion->diasDelPeriodo() - $ausente);
        }

        // El último día del mes cuenta como el 30; el de la primera quincena es el 15.
        $diaFinal = $hasta->equalTo($fin) ? ($fin->day <= 15 ? 15 : 30) : min(30, $hasta->day);

        return max(0, $diaFinal - min(30, $desde->day) + 1 - $ausente);
    }

    /**
     * Toma de la planilla de turnos del mes las horas nocturnas y festivas (todas en la nómina del mes,
     * o las de los días de la quincena) y las horas extra por exceso de la jornada semanal.
     *
     * @return bool Si existe la planilla del mes.
     */
    public function traerRecargos(LiquidacionNomina $liquidacion): bool
    {
        $planilla = $liquidacion->planillaTurnos();

        if ($planilla === null) {
            return false;
        }

        $resumen = $this->planillas->horasEntre($planilla, $liquidacion->inicioDelPeriodo(), $liquidacion->finDelPeriodo());
        $extras = $this->planillas->horasExtra($planilla, $liquidacion->inicioDelPeriodo(), $liquidacion->finDelPeriodo());

        foreach ($liquidacion->empleados()->get() as $fila) {
            $horas = $resumen[$fila->empleado_id] ?? null;
            $extra = $fila->aplica_recargos ? ($extras[$fila->empleado_id] ?? null) : null;
            $extraNocturna = $extra['horas_extra_nocturna'] ?? 0;
            $fila->fill([
                // La hora extra nocturna ya paga lo nocturno: no se cobra también como recargo.
                'horas_nocturnas' => $fila->aplica_recargos && $horas ? max(0, round($horas['horas_nocturnas'] - $extraNocturna, 2)) : 0,
                'horas_festivas' => $fila->aplica_recargos && $horas ? round($horas['horas_festivas'], 2) : 0,
                'horas_extra_diurna' => $extra['horas_extra_diurna'] ?? 0,
                'horas_extra_nocturna' => $extraNocturna,
            ]);
            $fila->fill($this->calcular($fila, $liquidacion->parametros, $liquidacion->esDeSueldos()))->save();
        }

        return true;
    }

    /**
     * Guarda las novedades digitadas y recalcula cada fila.
     *
     * @param  array<int|string, array<string, mixed>>  $novedades  id de la fila => campos
     */
    public function guardarNovedades(LiquidacionNomina $liquidacion, array $novedades): void
    {
        DB::transaction(function () use ($liquidacion, $novedades): void {
            foreach ($liquidacion->empleados()->get() as $fila) {
                if (isset($novedades[$fila->id])) {
                    $fila->fill(array_intersect_key($novedades[$fila->id], array_flip(LiquidacionNominaEmpleado::NOVEDADES)));
                }
                $fila->fill($this->calcular($fila, $liquidacion->parametros, $liquidacion->esDeSueldos()))->save();
            }
        });
    }

    public function recalcular(LiquidacionNomina $liquidacion): void
    {
        $this->guardarNovedades($liquidacion, []);
    }

    /**
     * Fórmulas de la hoja NOMINA y del desprendible. Todo se redondea a pesos. En la nómina de
     * prestaciones no hay provisiones (lo que se paga ya estaba provisionado).
     *
     * @return array<string, float>
     */
    public function calcular(LiquidacionNominaEmpleado $fila, ParametroLiquidacion $parametros, bool $mensual = true): array
    {
        $pesos = fn (float $valor): float => round($valor, 0);
        $salarioDia = $fila->salario_basico / 30;

        $basico = $pesos($salarioDia * $fila->dias_trabajados);
        $vacaciones = $pesos($salarioDia * ($fila->dias_vacaciones_disfrutadas + $fila->dias_vacaciones_dinero));
        $recargoNocturno = $fila->aplica_recargos ? $pesos($fila->horas_nocturnas * $parametros->valorHoraRecargoNocturno()) : 0.0;
        $recargoFestivo = $fila->aplica_recargos ? $pesos($fila->horas_festivas * $parametros->valorHoraRecargoFestivo()) : 0.0;
        $extraDiurna = $pesos($fila->horas_extra_diurna * $parametros->valorHoraExtraDiurna());
        $extraNocturna = $pesos($fila->horas_extra_nocturna * $parametros->valorHoraExtraNocturna());
        $baseAportes = $basico + $vacaciones + $recargoNocturno + $recargoFestivo + $extraDiurna + $extraNocturna;
        $auxilio = $fila->recibe_auxilio_transporte ? $pesos((float) $parametros->auxilio_transporte / 30 * $fila->dias_trabajados) : 0.0;
        $devengado = $baseAportes + $auxilio + $fila->cesantias + $fila->intereses_cesantias + $fila->prima;

        $salud = $pesos($baseAportes * (float) $parametros->porcentaje_salud_empleado / 100);
        $pension = $pesos($baseAportes * (float) $parametros->porcentaje_pension_empleado / 100);
        $deducciones = $salud + $pension + $fila->anticipos + $fila->faltantes;

        $aportes = [
            'aporte_pension' => $pesos($baseAportes * (float) $parametros->porcentaje_pension_empleador / 100),
            'aporte_salud' => $pesos($baseAportes * (float) $parametros->porcentaje_salud_empleador / 100),
            'aporte_riesgos' => $pesos($baseAportes * (float) $parametros->porcentaje_riesgos_laborales / 100),
            'aporte_caja' => $pesos($baseAportes * (float) $parametros->porcentaje_caja_compensacion / 100),
        ];
        $provisionCesantias = $mensual ? $pesos($devengado * (float) $parametros->porcentaje_provision_cesantias / 100) : 0.0;
        $provisiones = [
            'provision_cesantias' => $provisionCesantias,
            // La plantilla calcula los intereses sobre la provisión de cesantías.
            'provision_intereses' => $pesos($provisionCesantias * (float) $parametros->porcentaje_provision_intereses_cesantias / 100),
            'provision_vacaciones' => $mensual ? $pesos($devengado * (float) $parametros->porcentaje_provision_vacaciones / 100) : 0.0,
            'provision_prima' => $mensual ? $pesos($devengado * (float) $parametros->porcentaje_provision_prima / 100) : 0.0,
        ];

        return [
            'basico' => $basico,
            'vacaciones' => $vacaciones,
            'recargo_nocturno' => $recargoNocturno,
            'recargo_festivo' => $recargoFestivo,
            'extra_diurna' => $extraDiurna,
            'extra_nocturna' => $extraNocturna,
            'base_aportes' => $baseAportes,
            'auxilio_transporte' => $auxilio,
            'total_devengado' => $devengado,
            'salud' => $salud,
            'pension' => $pension,
            'total_deducciones' => $deducciones,
            'neto_pagar' => $devengado - $deducciones,
            ...$aportes,
            ...$provisiones,
            // La salud no entra al costo total: la asume el empleado (se le descuenta en la nómina).
            'costo_total' => $devengado + array_sum($aportes) - $aportes['aporte_salud'] + array_sum($provisiones),
        ];
    }

    /**
     * Suma de cada concepto (columna TOTALES de la hoja NOMINA).
     *
     * @return array<string, float>
     */
    public function totales(LiquidacionNomina $liquidacion): array
    {
        $filas = $liquidacion->relationLoaded('empleados') ? $liquidacion->empleados : $liquidacion->empleados()->get();
        $campos = [...LiquidacionNominaEmpleado::CALCULADOS, 'cesantias', 'intereses_cesantias', 'prima', 'anticipos', 'faltantes', 'horas_nocturnas', 'horas_festivas', 'horas_extra_diurna', 'horas_extra_nocturna'];

        return collect($campos)->mapWithKeys(fn (string $campo): array => [$campo => (float) $filas->sum($campo)])->all();
    }

    /**
     * Forma de pago: total por banco / efectivo, que debe ser igual al neto de la nómina.
     *
     * @return array{medios: list<array{medio: string, empleados: int, total: float}>, total: float, neto: float, diferencia: float}
     */
    public function formaPago(LiquidacionNomina $liquidacion): array
    {
        $filas = $liquidacion->relationLoaded('empleados') ? $liquidacion->empleados : $liquidacion->empleados()->get();
        $medios = $filas->groupBy(fn (LiquidacionNominaEmpleado $fila): string => $fila->medio_pago ?: 'SIN MEDIO DE PAGO')
            ->map(fn (Collection $grupo, string $medio): array => ['medio' => $medio, 'empleados' => $grupo->count(), 'total' => (float) $grupo->sum('neto_pagar')])
            ->sortBy('medio')
            ->values()
            ->all();
        $total = array_sum(array_column($medios, 'total'));
        $neto = (float) $filas->sum('neto_pagar');

        return ['medios' => $medios, 'total' => $total, 'neto' => $neto, 'diferencia' => $neto - $total];
    }

    /**
     * Avisos para revisar antes de cerrar la nómina.
     *
     * @return list<string>
     */
    public function alertas(LiquidacionNomina $liquidacion): array
    {
        $alertas = [];
        $planilla = $liquidacion->planillaTurnos();
        $filas = $liquidacion->empleados()->with('empleado')->get();

        if ($liquidacion->esDeSueldos() && $filas->contains('aplica_recargos', true)) {
            if ($planilla === null) {
                $alertas[] = 'No existe la planilla de turnos de '.$liquidacion->nombreDelMes().': los recargos van en cero salvo que los digite.';
            } elseif (! $planilla->estaCerrada() && $liquidacion->cierraLaPlanilla()) {
                $alertas[] = 'La planilla de turnos de '.$liquidacion->nombreDelMes().' no está cerrada: ciérrela y use «Traer recargos» para tomar las horas definitivas.';
            }
        }

        foreach ($filas as $fila) {
            $nombre = $fila->empleado->nombreParaNomina();
            if ($fila->dias_trabajados + $fila->dias_vacaciones_disfrutadas > $liquidacion->diasDelPeriodo()) {
                $alertas[] = $nombre.': los días trabajados más las vacaciones disfrutadas pasan de '.$liquidacion->diasDelPeriodo().'.';
            }
            if ($fila->neto_pagar < 0) {
                $alertas[] = $nombre.': el neto a pagar es negativo.';
            }
            if (! $fila->medio_pago) {
                $alertas[] = $nombre.': sin medio de pago.';
            }
            if ($liquidacion->esDeSueldos() && ($ausente = $fila->empleado->diasAusente($liquidacion->inicioDelPeriodo(), $liquidacion->finDelPeriodo())) > 0) {
                $alertas[] = $nombre.': '.$ausente.' día(s) de incapacidad, suspensión o permiso no remunerado en el periodo; revise que los días liquidados los descuenten.';
            }
        }

        return $alertas;
    }

    /**
     * Medios de pago para elegir: Efectivo y los bancos de los empleados.
     *
     * @return list<string>
     */
    public function mediosPago(): array
    {
        return Empleado::query()->whereNotNull('banco')->where('banco', '!=', '')->distinct()->orderBy('banco')->pluck('banco')
            ->push('Efectivo')
            ->unique()
            ->values()
            ->all();
    }

    public function medioPagoDe(Empleado $empleado): string
    {
        return $empleado->forma_pago === 'efectivo' || ! $empleado->banco ? 'Efectivo' : $empleado->banco;
    }
}
