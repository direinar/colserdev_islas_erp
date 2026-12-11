<?php

namespace App\Models\Nomina;

use App\Models\Banco;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ajustes de un comprobante contable de nómina: el banco con que se paga y las cifras que se
 * modificaron para cuadrarlo con lo liquidado por el operador (PILA). Solo guarda lo que
 * difiere de lo calculado; sin registro, el comprobante es el calculado.
 */
class ComprobanteNomina extends Model
{
    protected $table = 'nomina_comprobantes';

    protected $fillable = ['tipo', 'referencia', 'banco_id', 'valores', 'user_id'];

    protected $casts = [
        'valores' => 'array',
    ];

    /**
     * @return BelongsTo<Banco, $this>
     */
    public function banco(): BelongsTo
    {
        return $this->belongsTo(Banco::class);
    }
}
