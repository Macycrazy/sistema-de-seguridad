<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una de las fotos (hasta Nota::MAXIMO_FOTOS) de una nota de la puerta. Vive en el disco privado. */
class FotoDeNota extends Model
{
    protected $table = 'fotos_de_nota';

    protected $fillable = ['nota_id', 'ruta', 'orden'];

    public function nota(): BelongsTo
    {
        return $this->belongsTo(Nota::class);
    }
}
