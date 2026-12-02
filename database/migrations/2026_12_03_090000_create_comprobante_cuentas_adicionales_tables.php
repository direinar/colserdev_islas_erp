<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas agregadas por el usuario a los comprobantes de compras, ventas y recaudos de cartera
 * (Informes → Contables → Cuentas de los comprobantes), y los movimientos que se registran con
 * ellas en cada comprobante: valor a la cuenta agregada y el mismo valor a la contrapartida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comprobante_cuentas_adicionales', function (Blueprint $table) {
            $table->id();
            $table->string('comprobante', 20);
            $table->string('cuenta', 20);
            $table->string('concepto', 150);
            $table->string('tercero', 120)->nullable();
            $table->string('nit', 30)->nullable();
            $table->timestamps();

            $table->unique(['comprobante', 'cuenta', 'concepto']);
        });

        Schema::create('comprobante_movimientos_adicionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprobante_cuenta_adicional_id')->constrained('comprobante_cuentas_adicionales')->restrictOnDelete();
            $table->date('fecha');
            $table->string('naturaleza', 10);
            $table->string('contrapartida', 60);
            $table->decimal('valor', 15, 2);
            $table->string('detalle', 150)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index('fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobante_movimientos_adicionales');
        Schema::dropIfExists('comprobante_cuentas_adicionales');
    }
};
