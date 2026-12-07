<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    protected $fillable = [
        'persona_id',
        'movimiento_id',
        'texto',
        'foto_ruta',
        'usuario_id',
        'usuario_nombre',
    ];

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

    public function tieneFoto(): bool
    {
        return $this->foto_ruta !== null && $this->foto_ruta !== '';
    }

    /** Quién la escribió, aunque su cuenta ya no exista. */
    public function autor(): string
    {
        return $this->usuario_nombre ?: 'Sin usuario';
    }
}
