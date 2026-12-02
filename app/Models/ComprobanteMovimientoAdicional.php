<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Movimiento con una cuenta agregada en un comprobante: el valor va al débito o al crédito de
 * la cuenta agregada y, por el mismo valor, al lado contrario de la contrapartida (una cuenta
 * fija del comprobante "fija:clave" u otra cuenta agregada "adicional:id").
 */
class ComprobanteMovimientoAdicional extends Model
{
    public const NATURALEZA_DEBITO = 'debito';

    public const NATURALEZA_CREDITO = 'credito';

    protected $table = 'comprobante_movimientos_adicionales';

    protected $fillable = ['comprobante_cuenta_adicional_id', 'fecha', 'naturaleza', 'contrapartida', 'valor', 'detalle', 'user_id'];

    protected $casts = [
        'fecha' => 'date',
        'valor' => 'decimal:2',
    ];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(ComprobanteCuentaAdicional::class, 'comprobante_cuenta_adicional_id');
    }
}
