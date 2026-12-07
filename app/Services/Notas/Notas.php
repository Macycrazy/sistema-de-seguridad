<?php

namespace App\Services\Notas;

use App\Models\Movimiento;
use App\Models\Nota;
use App\Models\Persona;
use App\Services\Auditoria\Auditoria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Las notas de la puerta sobre una persona.
 *
 * El caso que las trajo: alguien llega con una caja, el vigilante le pide la cédula y le saca una
 * foto. Eso tiene que quedar guardado —quién, cuándo, qué traía y quién lo anotó— y tiene que verlo
 * el que esté en la puerta cuando esa persona salga.
 *
 * Solo se añaden. Una nota de seguridad que se puede cambiar después no prueba nada.
 */
class Notas
{
    /**
     * Deja una nota sobre la persona, con sus fotos si las hay (hasta Nota::MAXIMO_FOTOS).
     *
     * @param  array<int, UploadedFile>  $fotos
     *
     * @throws ValidationException si el texto viene vacío, es demasiado largo o sobran fotos.
     */
    public function anotar(Persona $persona, string $texto, array $fotos = [], ?Movimiento $movimiento = null): Nota
    {
        $fotos = array_values(array_filter($fotos));

        if (count($fotos) > Nota::MAXIMO_FOTOS) {
            throw ValidationException::withMessages([
                'notaFotos' => 'Una nota lleva como mucho '.Nota::MAXIMO_FOTOS.' fotos.',
            ]);
        }

        $texto = trim($texto);

        if ($texto === '') {
            throw ValidationException::withMessages([
                'notaTexto' => 'Describe la situación o el objeto: la foto sola no dice por qué se sacó.',
            ]);
        }

        if (mb_strlen($texto) > Nota::MAXIMO_TEXTO) {
            throw ValidationException::withMessages([
                'notaTexto' => 'La nota no puede pasar de '.Nota::MAXIMO_TEXTO.' caracteres.',
            ]);
        }

        // Las fotos se escriben ANTES de las filas, y si algo falla se borran todas: así no queda
        // ni una nota que apunta a fotos que no están, ni fotos sueltas que no son de nadie.
        $rutas = [];

        try {
            foreach ($fotos as $foto) {
                $rutas[] = $this->guardarFoto($foto, $persona);
            }

            $nota = DB::transaction(function () use ($persona, $movimiento, $texto, $rutas) {
                $nota = Nota::create([
                    'persona_id' => $persona->id,
                    'movimiento_id' => $movimiento?->id,
                    'texto' => $texto,
                    'usuario_id' => auth()->id(),
                    'usuario_nombre' => auth()->user()?->nombre ?? auth()->user()?->usuario,
                ]);

                foreach ($rutas as $i => $ruta) {
                    $nota->fotos()->create(['ruta' => $ruta, 'orden' => $i + 1]);
                }

                return $nota;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($rutas);

            throw $e;
        }

        $cuantas = count($rutas);

        app(Auditoria::class)->anota(
            Auditoria::ANOTO_NOTA,
            $persona->cedulaCompleta(),
            Str::limit($texto, 120).match (true) {
                $cuantas === 0 => '',
                $cuantas === 1 => ' · con 1 foto',
                default => " · con {$cuantas} fotos",
            },
        );

        return $nota->load('fotos');
    }

    /**
     * Las notas de una persona, la más nueva primero.
     *
     * @return Collection<int, Nota>
     */
    public function de(Persona|int $persona, ?int $limite = null): Collection
    {
        $id = $persona instanceof Persona ? $persona->id : $persona;

        return Nota::query()
            ->with('fotos')
            ->where('persona_id', $id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->when($limite, fn ($q) => $q->limit($limite))
            ->get();
    }

    /**
     * Las notas de las últimas horas: las que se enseñan en la puerta. Las más viejas siguen en
     * el histórico del registro, no se borran.
     *
     * @return Collection<int, Nota>
     */
    public function recientesDe(Persona|int $persona, int $horas): Collection
    {
        $id = $persona instanceof Persona ? $persona->id : $persona;

        return Nota::query()
            ->with('fotos')
            ->where('persona_id', $id)
            ->where('created_at', '>=', now()->subHours($horas))
            ->whereNull('quitada_en')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Quita la nota de la puerta: deja de salir en la ficha, pero NO se borra. En el histórico del
     * registro sigue entera, con quién la quitó y cuándo.
     */
    public function quitarDeLaPuerta(Nota $nota): void
    {
        if ($nota->estaQuitada()) {
            return;
        }

        $nota->forceFill([
            'quitada_en' => now(),
            'quitada_usuario_id' => auth()->id(),
            'quitada_usuario_nombre' => auth()->user()?->nombre ?? auth()->user()?->usuario,
        ])->save();

        app(Auditoria::class)->anota(
            Auditoria::QUITO_NOTA,
            $nota->persona?->cedulaCompleta(),
            Str::limit($nota->texto, 120),
        );
    }

    public function cuantasDe(Persona|int $persona): int
    {
        $id = $persona instanceof Persona ? $persona->id : $persona;

        return Nota::where('persona_id', $id)->count();
    }

    /**
     * La extensión sale del CONTENIDO del archivo, no del nombre que trae: un «caja.jpg» que por
     * dentro es otra cosa no se guarda como imagen. Lo que no es imagen ya lo frena la validación.
     */
    private function guardarFoto(UploadedFile $foto, Persona $persona): string
    {
        $extension = match ($foto->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw ValidationException::withMessages([
                'notaFotos' => 'Las fotos tienen que ser JPG, PNG o WebP.',
            ]),
        };

        $nombre = $persona->id.'-'.now()->format('Ymd-His').'-'.Str::random(6).'.'.$extension;

        return $foto->storeAs(Nota::CARPETA_FOTOS, $nombre, 'local');
    }
}
