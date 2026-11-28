<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Consignación en bancos y otras aplicaciones del dinero a consignar del conteo.
 */
class ConteoAplicacion extends Model
{
    protected $table = 'conteo_aplicaciones';

    protected $fillable = ['conteo_id', 'conteo_destino_id', 'conteo_tercero_id', 'conteo_cuenta_id', 'valor'];

    protected $casts = ['valor' => 'decimal:2'];

    public function conteo()
    {
        return $this->belongsTo(Conteo::class);
    }

    public function destino()
    {
        return $this->belongsTo(ConteoDestino::class, 'conteo_destino_id');
    }

    /**
     * Destino de los fondos de la línea (fila de la tabla: cuenta, destino, tercero y NIT).
     */
    public function cuenta()
    {
        return $this->belongsTo(ConteoCuenta::class, 'conteo_cuenta_id');
    }

    /**
     * Destino que se muestra: el de la tabla de destinos de los fondos o, en líneas anteriores al
     * cambio que aún no lo tienen, el destino que se había elegido.
     */
    public function nombreDestino(): string
    {
        return (string) ($this->cuenta?->concepto ?? $this->destino?->nombre);
    }

    public function nombreTercero(): string
    {
        return (string) ($this->cuenta ? $this->cuenta->tercero : $this->tercero?->nombre);
    }

    public function tercero()
    {
        return $this->belongsTo(ConteoTercero::class, 'conteo_tercero_id');
    }
}
