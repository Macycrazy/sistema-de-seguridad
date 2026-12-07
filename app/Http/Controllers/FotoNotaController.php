<?php

namespace App\Http\Controllers;

use App\Models\FotoDeNota;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega una foto de una nota. Igual que las de las personas: no hay carpeta pública, solo esta
 * ruta, y aquí va el permiso.
 */
class FotoNotaController extends Controller
{
    public function __invoke(FotoDeNota $foto): StreamedResponse
    {
        Gate::authorize('ver-notas');

        abort_unless(Storage::disk('local')->exists($foto->ruta), 404);

        return Storage::disk('local')->response($foto->ruta, headers: [
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
