<?php

namespace App\Models\Nomina;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Novedad de ausencia de un empleado (incapacidad, suspensión, permiso o licencia no remunerados).
 * Sus días no cuentan como tiempo laborado: se descuentan de los días de la nómina, de la prima
 * del semestre, de la consolidación del año y de la liquidación del contrato (con las vacaciones).
 */
class Ausencia extends Model
{
    /**
     * @var array<string, string>
     */
    public const TIPOS = [
        'incapacidad' => 'Incapacidad',
        'suspension' => 'Suspensión',
        'permiso_no_remunerado' => 'Permiso no remunerado',
        'licencia_no_remunerada' => 'Licencia no remunerada',
    ];

    protected $table = 'nomina_ausencias';

    protected $fillable = [
        'empleado_id',
        'tipo',
        'fecha_inicio',
        'fecha_fin',
        'observaciones',
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
    ];

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function dias(): int
    {
        return (int) $this->fecha_inicio->diffInDays($this->fecha_fin) + 1;
    }

    /**
     * Días de la ausencia que caen entre dos fechas (inclusive).
     */
    public function diasEntre(CarbonInterface $desde, CarbonInterface $hasta): int
    {
        $inicio = CarbonImmutable::parse($this->fecha_inicio)->max(CarbonImmutable::parse($desde)->startOfDay());
        $fin = CarbonImmutable::parse($this->fecha_fin)->min(CarbonImmutable::parse($hasta)->startOfDay());

        return $fin->lt($inicio) ? 0 : (int) $inicio->diffInDays($fin) + 1;
    }
}
