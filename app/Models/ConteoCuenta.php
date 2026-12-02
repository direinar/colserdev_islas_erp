<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tabla de cuentas, conceptos, terceros y NIT del comprobante contable del conteo.
 */
class ConteoCuenta extends Model
{
    protected $table = 'conteo_cuentas';

    protected $fillable = ['cuenta', 'concepto', 'tercero', 'nit'];

    public function aplicaciones()
    {
        return $this->hasMany(ConteoAplicacion::class, 'conteo_cuenta_id');
    }

    public function movimientos()
    {
        return $this->hasMany(ConteoMovimiento::class, 'conteo_cuenta_id');
    }

    /**
     * Texto de la lista desplegable: DESTINO - TERCERO.
     */
    public function nombreConTercero(): string
    {
        return $this->concepto.($this->tercero ? ' - '.$this->tercero : '');
    }

    public function etiqueta(): string
    {
        return $this->cuenta.' — '.$this->concepto.($this->tercero ? ' ('.$this->tercero.')' : '');
    }
}
