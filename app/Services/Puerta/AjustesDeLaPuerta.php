<?php

namespace App\Services\Puerta;

use App\Models\Parametro;

/**
 * Qué atajos ofrece la puerta, además de teclear la cédula.
 *
 * Teclear la cédula es lo único que siempre funciona: no depende de que la persona traiga el
 * carnet, ni de la cámara, ni de la luz, ni de estar indexada. Todo lo demás son atajos, y un
 * atajo que no encaja en un puesto —una tableta sin cámara decente, una entrada a contraluz, un
 * carnets que no responde— estorba más que ayuda.
 *
 * Por eso se encienden y se apagan desde el panel, sin desplegar nada: quien está en la puerta
 * necesita poder quitar de en medio lo que le sobra el mismo día que le sobra.
 */
class AjustesDeLaPuerta
{
    private const CEDULA = 'puerta_tecleo_cedula';

    private const ESCANER = 'puerta_escaner_qr';

    private const ROSTRO = 'rostros_en_la_puerta';

    private const HORAS_NOTAS = 'puerta_horas_notas';

    /** Cuántas horas sale una nota en la ficha de la puerta, por omisión: un turno largo. */
    public const HORAS_NOTAS_POR_OMISION = 12;

    /** Lo más que se deja poner: una semana. Más que eso ya no es «reciente» y satura la ficha. */
    public const HORAS_NOTAS_MAXIMO = 168;

    /**
     * Si se ofrece teclear la cédula.
     *
     * Encendido por omisión, y es el que menos debería apagarse: no depende de que la persona
     * traiga el carnet, ni de la cámara, ni de la luz, ni de estar indexada. Se puede quitar en un
     * puesto donde de verdad todo el mundo pase el carnet y el campo solo estorbe, pero nunca
     * dejando la puerta sin ninguna vía —ver «sePuedeApagar».
     */
    public function tecleoDeCedula(): bool
    {
        return $this->valor(self::CEDULA, true);
    }

    public function activarTecleoDeCedula(bool $activo): void
    {
        $this->guardar(self::CEDULA, $activo);
    }

    /**
     * Si se puede apagar esa vía sin dejar la puerta inservible.
     *
     * La regla: tiene que quedar encendida al menos una de las dos FIABLES —teclear la cédula o
     * escanear el carnet—. El reconocimiento facial no cuenta para esto aunque esté encendido: se
     * queda sin servir el día que alguien vacíe el índice, y entonces la puerta no tendría por
     * dónde marcar a nadie.
     */
    public function sePuedeApagar(string $cual): bool
    {
        return match ($cual) {
            'cedula' => $this->escanerDeCarnet(),
            'escaner' => $this->tecleoDeCedula(),
            default => true,
        };
    }

    /**
     * Si se ofrece escanear el carnet con la cámara.
     *
     * Encendido por omisión: es el atajo probado, el que lleva más tiempo funcionando, y sin él la
     * puerta pierde lo que la hace rápida con quien trae su carnet.
     */
    public function escanerDeCarnet(): bool
    {
        return $this->valor(self::ESCANER, true);
    }

    public function activarEscanerDeCarnet(bool $activo): void
    {
        $this->guardar(self::ESCANER, $activo);
    }

    /**
     * Si se ofrece buscar por la cara.
     *
     * Apagado por omisión, al revés que el escáner: el reconocimiento es lo único de todo el
     * sistema que puede equivocarse diciendo el nombre de OTRA persona, así que se enciende cuando
     * alguien haya decidido que se fía, no por venir puesto de fábrica.
     */
    public function reconocimientoFacial(): bool
    {
        return $this->valor(self::ROSTRO, false);
    }

    public function activarReconocimientoFacial(bool $activo): void
    {
        $this->guardar(self::ROSTRO, $activo);
    }

    /**
     * Cuántas horas sigue a la vista una nota en la ficha de la puerta.
     *
     * «Trajo una caja» importa hasta que esa persona sale; una semana después solo estorba. Pasado
     * este plazo la nota deja de salir en la puerta, pero NO se borra: sigue en el histórico del
     * registro, con su foto.
     */
    public function horasDeNotasEnLaPuerta(): int
    {
        $guardado = Parametro::query()->where('clave', self::HORAS_NOTAS)->value('valor');

        return $guardado === null ? self::HORAS_NOTAS_POR_OMISION : max(1, (int) $guardado);
    }

    public function cambiarHorasDeNotas(int $horas): void
    {
        $horas = max(1, min(self::HORAS_NOTAS_MAXIMO, $horas));

        Parametro::updateOrCreate(['clave' => self::HORAS_NOTAS], ['valor' => $horas]);
    }

    private function valor(string $clave, bool $porOmision): bool
    {
        $guardado = Parametro::query()->where('clave', $clave)->value('valor');

        return $guardado === null ? $porOmision : (int) $guardado === 1;
    }

    private function guardar(string $clave, bool $activo): void
    {
        Parametro::updateOrCreate(['clave' => $clave], ['valor' => $activo ? 1 : 0]);
    }
}
