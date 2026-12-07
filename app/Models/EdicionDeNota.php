<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un cambio a una nota de la puerta: qué decía antes, quién la cambió y cuándo. */
class EdicionDeNota extends Model
{
    protected $table = 'ediciones_de_nota';

    protected $fillable = ['nota_id', 'texto_anterior', 'fotos_agregadas', 'usuario_id', 'usuario_nombre'];

    public function nota(): BelongsTo
    {
        return $this->belongsTo(Nota::class);
    }

    public function autor(): string
    {
        return $this->usuario_nombre ?: 'Sin usuario';
    }

    /** Si cambió el texto (y no solo se añadieron fotos). */
    public function cambioElTexto(): bool
    {
        return $this->texto_anterior !== $this->nota?->textoTrasEsta($this);
    }
}
