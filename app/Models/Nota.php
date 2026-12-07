<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lo que la puerta anotó sobre una persona: «trajo una caja», con la foto si se sacó.
 *
 * De solo añadir: no hay pantalla que la edite ni la borre. Ver la migración crear_tabla_notas.
 */
class Nota extends Model
{
    protected $table = 'notas';

    /** Lo más largo que se deja escribir. Es un apunte de la puerta, no un informe. */
    public const MAXIMO_TEXTO = 1000;

    /** Carpeta de las fotos de las notas, en el disco «local» (privado), como las de las personas. */
    public const CARPETA_FOTOS = 'notas';

    /** Cuántas fotos admite una nota: la caja, lo que hay dentro, la etiqueta… y no más. */
    public const MAXIMO_FOTOS = 4;

    protected $fillable = [
        'persona_id',
        'movimiento_id',
        'texto',
        'usuario_id',
        'usuario_nombre',
        'quitada_en',
        'quitada_usuario_id',
        'quitada_usuario_nombre',
    ];

    protected function casts(): array
    {
        return ['quitada_en' => 'datetime'];
    }

    /** Si alguien la quitó de la puerta antes de tiempo. Sigue en el histórico igual. */
    public function estaQuitada(): bool
    {
        return $this->quitada_en !== null;
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(Movimiento::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /** Sus fotos, en el orden en que se pusieron. */
    public function fotos(): HasMany
    {
        return $this->hasMany(FotoDeNota::class)->orderBy('orden')->orderBy('id');
    }

    /** Sus cambios, el más antiguo primero. Ver la migración crear_tabla_ediciones_de_nota. */
    public function ediciones(): HasMany
    {
        return $this->hasMany(EdicionDeNota::class)->orderBy('created_at')->orderBy('id');
    }

    public function fueEditada(): bool
    {
        return $this->ediciones->isNotEmpty();
    }

    /**
     * Lo que decía la nota justo DESPUÉS de esa edición: el texto anterior de la siguiente, o el
     * de ahora si fue la última. Sirve para enseñar cada cambio como «antes / después».
     */
    public function textoTrasEsta(EdicionDeNota $edicion): string
    {
        $siguiente = $this->ediciones->first(
            fn (EdicionDeNota $otra) => $otra->created_at > $edicion->created_at
                || ($otra->created_at == $edicion->created_at && $otra->id > $edicion->id),
        );

        return $siguiente?->texto_anterior ?? $this->texto;
    }

    public function tieneFoto(): bool
    {
        return $this->fotos->isNotEmpty();
    }

    /**
     * Cuánto le queda en la ficha de la puerta, en palabras: «3 h 20 min», «45 min», «menos de 1 min».
     *
     * Se le enseña al vigilante para que sepa hasta cuándo la va a tener a la vista: pasado ese
     * tiempo deja de salir en la puerta (sigue en el histórico del registro).
     */
    public function tiempoEnLaPuerta(int $horas): string
    {
        // Hacia arriba: con 3 h 19 min 59 s por delante, lo honrado es decir «3 h 20 min».
        $segundos = now()->diffInSeconds($this->created_at->copy()->addHours($horas), false);
        $minutos = (int) ceil($segundos / 60);

        if ($minutos < 1) {
            return 'menos de 1 min';
        }

        $h = intdiv($minutos, 60);
        $m = $minutos % 60;

        return match (true) {
            $h === 0 => "{$m} min",
            $m === 0 => "{$h} h",
            default => "{$h} h {$m} min",
        };
    }

    /** Quién la escribió, aunque su cuenta ya no exista. */
    public function autor(): string
    {
        return $this->usuario_nombre ?: 'Sin usuario';
    }
}
