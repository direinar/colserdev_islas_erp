<?php

namespace App\Models\Nomina;

use Carbon\CarbonImmutable;
use Database\Factories\Nomina\LiquidacionNominaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nómina (hoja NOMINA de la plantilla) con una fila por empleado. Cada mes tiene una nómina
 * MENSUAL y puede tener nóminas adicionales de LIQUIDACIÓN DE PRESTACIONES SOCIALES (prima,
 * cesantías, intereses). En BORRADOR (abierta) se digitan las novedades; al cerrarla (APROBADA)
 * queda fija y alimenta los acumulados.
 */
class LiquidacionNomina extends Model
{
    /** @use HasFactory<LiquidacionNominaFactory> */
    use HasFactory;

    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_APROBADA = 'aprobada';

    public const TIPO_MENSUAL = 'mensual';

    public const TIPO_PRESTACIONES = 'prestaciones';

    /**
     * @var array<string, string>
     */
    public const TIPOS = [
        self::TIPO_MENSUAL => 'Nómina del mes',
        self::TIPO_PRESTACIONES => 'Nómina de liquidación de prestaciones sociales',
    ];

    protected $table = 'nomina_liquidaciones';

    protected $fillable = [
        'anio',
        'mes',
        'tipo',
        'descripcion',
        'parametro_liquidacion_id',
        'estado',
        'observaciones',
        'aprobada_por',
        'aprobada_at',
    ];

    protected $casts = [
        'anio' => 'integer',
        'mes' => 'integer',
        'aprobada_at' => 'datetime',
    ];

    /**
     * @return HasMany<LiquidacionNominaEmpleado, $this>
     */
    public function empleados(): HasMany
    {
        return $this->hasMany(LiquidacionNominaEmpleado::class, 'liquidacion_id');
    }

    /**
     * @return BelongsTo<ParametroLiquidacion, $this>
     */
    public function parametros(): BelongsTo
    {
        return $this->belongsTo(ParametroLiquidacion::class, 'parametro_liquidacion_id');
    }

    public function inicioDelMes(): CarbonImmutable
    {
        return CarbonImmutable::create($this->anio, $this->mes, 1);
    }

    public function finDelMes(): CarbonImmutable
    {
        return $this->inicioDelMes()->endOfMonth()->startOfDay();
    }

    public function nombreDelMes(): string
    {
        return mb_strtoupper($this->inicioDelMes()->locale('es')->translatedFormat('F Y'));
    }

    public function esMensual(): bool
    {
        return ($this->tipo ?? self::TIPO_MENSUAL) === self::TIPO_MENSUAL;
    }

    /**
     * NÓMINA DEL MES DE NOVIEMBRE 2026 o NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE NOVIEMBRE 2026.
     */
    public function titulo(): string
    {
        return $this->esMensual()
            ? 'NÓMINA DEL MES DE '.$this->nombreDelMes()
            : 'NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE '.$this->nombreDelMes();
    }

    public function estaAprobada(): bool
    {
        return $this->estado === self::ESTADO_APROBADA;
    }

    public function planillaTurnos(): ?PlanillaTurno
    {
        if (! $this->esMensual()) {
            return null;
        }

        return PlanillaTurno::query()->where('anio', $this->anio)->where('mes', $this->mes)->first();
    }
}
