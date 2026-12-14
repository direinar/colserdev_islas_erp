<?php

namespace App\Models\Nomina;

use Carbon\CarbonImmutable;
use Database\Factories\Nomina\LiquidacionNominaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nómina (hoja NOMINA de la plantilla) con una fila por empleado. Los sueldos de un mes se pagan
 * con una nómina MENSUAL o con dos de QUINCENA (1 a 15 y 16 a fin de mes); además puede haber
 * nóminas adicionales de LIQUIDACIÓN DE PRESTACIONES SOCIALES (prima, cesantías, intereses).
 * En BORRADOR (abierta) se digitan las novedades; al cerrarla (APROBADA) queda fija y alimenta
 * los acumulados. Para corregirla se reabre; ANULADA no cuenta para nada y no se modifica.
 */
class LiquidacionNomina extends Model
{
    /** @use HasFactory<LiquidacionNominaFactory> */
    use HasFactory;

    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_APROBADA = 'aprobada';

    public const ESTADO_ANULADA = 'anulada';

    public const TIPO_MENSUAL = 'mensual';

    public const TIPO_QUINCENA = 'quincena';

    public const TIPO_PRESTACIONES = 'prestaciones';

    /**
     * @var array<string, string>
     */
    public const TIPOS = [
        self::TIPO_MENSUAL => 'Nómina del mes',
        self::TIPO_QUINCENA => 'Nómina de quincena',
        self::TIPO_PRESTACIONES => 'Nómina de liquidación de prestaciones sociales',
    ];

    protected $table = 'nomina_liquidaciones';

    protected $fillable = [
        'anio',
        'mes',
        'tipo',
        'quincena',
        'descripcion',
        'parametro_liquidacion_id',
        'estado',
        'observaciones',
        'aprobada_por',
        'aprobada_at',
        'anulada_por',
        'anulada_at',
        'motivo_anulacion',
    ];

    protected $casts = [
        'anio' => 'integer',
        'mes' => 'integer',
        'quincena' => 'integer',
        'aprobada_at' => 'datetime',
        'anulada_at' => 'datetime',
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

    public function scopeVigentes(Builder $query): Builder
    {
        return $query->where('estado', '!=', self::ESTADO_ANULADA);
    }

    public function inicioDelMes(): CarbonImmutable
    {
        return CarbonImmutable::create($this->anio, $this->mes, 1);
    }

    public function finDelMes(): CarbonImmutable
    {
        return $this->inicioDelMes()->endOfMonth()->startOfDay();
    }

    /**
     * Primer día que liquida: el 1 del mes, o el 16 en la segunda quincena.
     */
    public function inicioDelPeriodo(): CarbonImmutable
    {
        return $this->esQuincena() && $this->quincena === 2 ? $this->inicioDelMes()->setDay(16) : $this->inicioDelMes();
    }

    /**
     * Último día que liquida: fin de mes, o el 15 en la primera quincena.
     */
    public function finDelPeriodo(): CarbonImmutable
    {
        return $this->esQuincena() && $this->quincena === 1 ? $this->inicioDelMes()->setDay(15) : $this->finDelMes();
    }

    /**
     * Días del periodo en base 30 (30 el mes, 15 cada quincena).
     */
    public function diasDelPeriodo(): int
    {
        return $this->esQuincena() ? 15 : 30;
    }

    public function nombreDelMes(): string
    {
        return mb_strtoupper($this->inicioDelMes()->locale('es')->translatedFormat('F Y'));
    }

    public function esMensual(): bool
    {
        return ($this->tipo ?? self::TIPO_MENSUAL) === self::TIPO_MENSUAL;
    }

    public function esQuincena(): bool
    {
        return $this->tipo === self::TIPO_QUINCENA;
    }

    /**
     * Nómina de sueldos (del mes o de quincena): días, recargos, aportes y provisiones.
     */
    public function esDeSueldos(): bool
    {
        return $this->esMensual() || $this->esQuincena();
    }

    /**
     * NÓMINA DEL MES DE NOVIEMBRE 2026, NÓMINA DE LA PRIMERA QUINCENA DE NOVIEMBRE 2026 o
     * NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE NOVIEMBRE 2026.
     */
    public function titulo(): string
    {
        return match (true) {
            $this->esMensual() => 'NÓMINA DEL MES DE '.$this->nombreDelMes(),
            $this->esQuincena() => 'NÓMINA DE LA '.($this->quincena === 2 ? 'SEGUNDA' : 'PRIMERA').' QUINCENA DE '.$this->nombreDelMes(),
            default => 'NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE '.$this->nombreDelMes(),
        };
    }

    public function estaAprobada(): bool
    {
        return $this->estado === self::ESTADO_APROBADA;
    }

    public function estaAnulada(): bool
    {
        return $this->estado === self::ESTADO_ANULADA;
    }

    public function esEditable(): bool
    {
        return $this->estado === self::ESTADO_BORRADOR;
    }

    /**
     * Al cerrar esta nómina se cierra la planilla de turnos: la del mes o la de la segunda quincena.
     */
    public function cierraLaPlanilla(): bool
    {
        return $this->esMensual() || ($this->esQuincena() && $this->quincena === 2);
    }

    public function planillaTurnos(): ?PlanillaTurno
    {
        if (! $this->esDeSueldos()) {
            return null;
        }

        return PlanillaTurno::query()->where('anio', $this->anio)->where('mes', $this->mes)->first();
    }
}
