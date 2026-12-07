<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quitar una nota de la puerta antes de que venza su plazo («ya se revisó la caja», «me equivoqué
 * de persona»).
 *
 * Quitar NO es borrar: deja de salir en la puerta, pero la nota sigue en el histórico del registro
 * con quién la quitó y cuándo. Una nota de seguridad que cualquiera puede hacer desaparecer sin
 * rastro no prueba nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notas', function (Blueprint $tabla) {
            $tabla->timestamp('quitada_en')->nullable();
            $tabla->foreignId('quitada_usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $tabla->string('quitada_usuario_nombre')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notas', function (Blueprint $tabla) {
            $tabla->dropConstrainedForeignId('quitada_usuario_id');
            $tabla->dropColumn(['quitada_en', 'quitada_usuario_nombre']);
        });
    }
};
