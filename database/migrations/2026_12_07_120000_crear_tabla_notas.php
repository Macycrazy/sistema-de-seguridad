<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Las notas que el vigilante deja sobre una persona: «trajo una caja», «se le revisó el bolso».
 *
 * Es un apunte de la puerta, con foto si hizo falta sacarla, y no un dato de la ficha: no cambia
 * quién es la persona, cuenta algo que pasó con ella. Por eso va en su propia tabla y es de solo
 * añadir —no se edita ni se borra desde la pantalla, igual que el registro—.
 *
 * - persona_id: restrict, como en movimientos. Una persona con notas no se borra por accidente.
 * - movimiento_id: el asiento con el que se dejó, si se dejó al marcar. Null si se anotó sin marcar,
 *   y se pone a null si la depuración borra ese asiento: la nota no se pierde por eso.
 * - usuario_nombre: copia del nombre de quien la escribió. Las cuentas se pueden borrar, y una nota
 *   de seguridad sin autor no vale nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('persona_id')->constrained('personas')->restrictOnDelete();
            $tabla->foreignId('movimiento_id')->nullable()->constrained('movimientos')->nullOnDelete();
            $tabla->text('texto');
            $tabla->string('foto_ruta')->nullable();
            $tabla->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $tabla->string('usuario_nombre')->nullable();
            $tabla->timestamps();

            $tabla->index(['persona_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas');
    }
};
