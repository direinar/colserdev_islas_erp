<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila concepto/valor de un conteo: retiros antes del cierre (con nombre), gastos y retiros de moneda.
 */
class ConteoMovimiento extends Model
{
    public const TIPO_RETIRO = 'retiro';

    public const TIPO_GASTO = 'gasto';

    public const TIPO_RETIRO_MONEDA = 'retiro_moneda';

    protected $fillable = ['conteo_id', 'tipo', 'nombre', 'concepto', 'conteo_cuenta_id', 'valor'];

    protected $casts = ['valor' => 'decimal:2'];

    public function conteo()
    {
        return $this->belongsTo(Conteo::class);
    }

    /**
     * Destino de los fondos (cuenta, destino, tercero y NIT) con que va al comprobante: gastos,
     * retiros antes del cierre y retiros de moneda.
     */
    public function cuenta()
    {
        return $this->belongsTo(ConteoCuenta::class, 'conteo_cuenta_id');
    }
}
