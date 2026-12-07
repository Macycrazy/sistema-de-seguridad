/**
 * La foto de una nota de la puerta: se saca con la cámara del teléfono y se achica ANTES de subirla.
 *
 * Una foto de teléfono pesa 3–5 MB y la del recuadro necesita mucho menos para ver qué traía la
 * persona. Achicada sube en un momento —con cola en la puerta eso importa— y no llena el disco.
 *
 * Si el navegador no puede achicarla (un formato raro, poca memoria), se sube tal cual: perder la
 * foto sería peor que subirla grande. El servidor la revisa igual.
 *
 * Se usa con x-data="fotoDeNota($wire)" y un <input type="file" x-on:change="elegir($event, cuantasCaben)">.
 */
const LADO_MAXIMO = 1600;
const CALIDAD = 0.85;

export function fotoDeNota(wire) {
    return {
        subiendo: false,
        progreso: 0,
        // «Subiendo 2 de 3»: con varias fotos elegidas en la galería, que se vea que avanza.
        actual: 0,
        total: 0,
        error: '',

        /**
         * Sube las fotos elegidas de una en una, cada una achicada. «caben» es cuántas admite aún
         * la nota: si se eligen más, las sobrantes se dejan fuera y se dice.
         */
        async elegir(evento, caben) {
            const archivos = Array.from(evento.target.files || []);
            evento.target.value = '';
            if (archivos.length === 0) return;

            this.error = '';
            const aSubir = archivos.slice(0, Math.max(0, caben));

            if (aSubir.length < archivos.length) {
                this.error = `Solo caben ${caben} más: se tomaron las primeras.`;
            }

            this.subiendo = true;
            this.total = aSubir.length;

            for (let i = 0; i < aSubir.length; i++) {
                this.actual = i + 1;
                this.progreso = 0;

                let paraSubir = aSubir[i];
                try {
                    paraSubir = (await achicar(aSubir[i])) || aSubir[i];
                } catch (e) {
                    paraSubir = aSubir[i];
                }

                const bien = await new Promise((listo) => {
                    wire.upload(
                        'fotoNueva',
                        paraSubir,
                        () => listo(true),
                        () => listo(false),
                        (e) => { this.progreso = e.detail.progress; },
                    );
                });

                if (!bien) {
                    this.error = 'No se pudo subir una foto. Prueba otra vez.';
                    break;
                }
            }

            this.subiendo = false;
        },
    };
}

/** Devuelve la foto en JPEG con su lado mayor a LADO_MAXIMO, o null si ya era pequeña. */
async function achicar(archivo) {
    if (!archivo.type.startsWith('image/')) return null;

    const imagen = await createImageBitmap(archivo, { imageOrientation: 'from-image' });
    const escala = Math.min(1, LADO_MAXIMO / Math.max(imagen.width, imagen.height));

    if (escala === 1 && archivo.size < 1.5 * 1024 * 1024) {
        imagen.close?.();
        return null;
    }

    const lienzo = document.createElement('canvas');
    lienzo.width = Math.round(imagen.width * escala);
    lienzo.height = Math.round(imagen.height * escala);
    lienzo.getContext('2d').drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
    imagen.close?.();

    const blob = await new Promise((listo) => lienzo.toBlob(listo, 'image/jpeg', CALIDAD));
    if (!blob) return null;

    return new File([blob], 'nota.jpg', { type: 'image/jpeg' });
}
