<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cuenta agregada a un comprobante (compras, ventas o recaudos): No. de cuenta, concepto,
 * tercero y NIT. Se elige en el comprobante para registrar movimientos con ella.
 */
class ComprobanteCuentaAdicional extends Model
{
    public const COMPROBANTES = ['compras', 'ventas', 'recaudos'];

    protected $table = 'comprobante_cuentas_adicionales';

    protected $fillable = ['comprobante', 'cuenta', 'concepto', 'tercero', 'nit'];

    public function movimientos(): HasMany
    {
        return $this->hasMany(ComprobanteMovimientoAdicional::class, 'comprobante_cuenta_adicional_id');
    }

    /**
     * @param  Builder<ComprobanteCuentaAdicional>  $query
     */
    public function scopeDelComprobante(Builder $query, string $comprobante): void
    {
        $query->where('comprobante', $comprobante)->orderBy('concepto')->orderBy('cuenta');
    }

    /**
     * Texto de la lista desplegable: CUENTA - CONCEPTO - TERCERO.
     */
    public function etiqueta(): string
    {
        return $this->cuenta.' - '.$this->concepto.($this->tercero ? ' - '.$this->tercero : '');
    }
}
