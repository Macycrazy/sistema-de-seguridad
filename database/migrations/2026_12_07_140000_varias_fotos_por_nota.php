<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hasta cuatro fotos por nota (la caja, lo que hay dentro, la etiqueta…), en vez de una.
 *
 * Las fotos pasan a su propia tabla. Las notas que ya tenían foto se mudan aquí con orden 1, y
 * la columna vieja se quita: dos sitios donde mirar la foto de una nota terminan diciendo cosas
 * distintas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fotos_de_nota', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('nota_id')->constrained('notas')->cascadeOnDelete();
            $tabla->string('ruta');
            $tabla->unsignedTinyInteger('orden')->default(1);
            $tabla->timestamps();

            $tabla->index(['nota_id', 'orden']);
        });

        $ahora = now();

        DB::table('notas')->whereNotNull('foto_ruta')->where('foto_ruta', '!=', '')->orderBy('id')
            ->each(function ($nota) use ($ahora) {
                DB::table('fotos_de_nota')->insert([
                    'nota_id' => $nota->id,
                    'ruta' => $nota->foto_ruta,
                    'orden' => 1,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            });

        Schema::table('notas', function (Blueprint $tabla) {
            $tabla->dropColumn('foto_ruta');
        });
    }

    public function down(): void
    {
        Schema::table('notas', function (Blueprint $tabla) {
            $tabla->string('foto_ruta')->nullable();
        });

        // De vuelta cabe una sola: se queda la primera.
        DB::table('fotos_de_nota')->where('orden', 1)->orderBy('id')->each(function ($foto) {
            DB::table('notas')->where('id', $foto->nota_id)->update(['foto_ruta' => $foto->ruta]);
        });

        Schema::dropIfExists('fotos_de_nota');
    }
};
