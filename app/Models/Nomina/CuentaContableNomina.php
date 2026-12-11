<?php

namespace App\Models\Nomina;

use Illuminate\Database\Eloquent\Model;

/**
 * Cuenta contable de cada concepto de los comprobantes de nómina (hoja CONTABILIZACION y
 * comprobantes de aportes parafiscales, provisión y consolidación de prestaciones sociales).
 */
class CuentaContableNomina extends Model
{
    public const NATURALEZA_DEBITO = 'debito';

    public const NATURALEZA_CREDITO = 'credito';

    /**
     * Grupos de cuentas (en qué comprobantes se usan).
     *
     * @var array<string, string>
     */
    public const GRUPOS = [
        'nomina' => 'Nómina del mes, prestaciones y liquidación de contratos',
        'parafiscales' => 'Aportes parafiscales',
        'provisiones' => 'Provisión y reversa de prestaciones sociales',
        'consolidacion' => 'Consolidación de prestaciones sociales',
    ];

    protected $table = 'nomina_cuentas_contables';

    protected $fillable = [
        'concepto',
        'grupo',
        'nombre',
        'cuenta',
        'naturaleza',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];
}
