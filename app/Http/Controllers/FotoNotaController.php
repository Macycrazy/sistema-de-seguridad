<?php

namespace App\Http\Controllers;

use App\Models\Nota;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega la foto de una nota. Igual que las de las personas: no hay carpeta pública, solo esta
 * ruta, y aquí va el permiso.
 */
class FotoNotaController extends Controller
{
    public function __invoke(Nota $nota): StreamedResponse
    {
        Gate::authorize('ver-notas');

        abort_unless($nota->tieneFoto() && Storage::disk('local')->exists($nota->foto_ruta), 404);

        return Storage::disk('local')->response($nota->foto_ruta, headers: [
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
