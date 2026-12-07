<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El historial de cambios de una nota de la puerta.
 *
 * Una nota se puede editar —corregir el texto, añadir fotos—, pero lo que decía antes no se
 * pierde: cada cambio deja aquí el texto anterior, quién lo cambió y cuándo. Sin esto, editar una
 * nota de seguridad sería reescribir la prueba.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ediciones_de_nota', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('nota_id')->constrained('notas')->cascadeOnDelete();
            $tabla->text('texto_anterior');
            $tabla->unsignedTinyInteger('fotos_agregadas')->default(0);
            $tabla->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $tabla->string('usuario_nombre')->nullable();
            $tabla->timestamps();

            $tabla->index(['nota_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ediciones_de_nota');
    }
};
