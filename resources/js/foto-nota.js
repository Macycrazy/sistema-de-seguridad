/**
 * La foto de una nota de la puerta: se saca con la cámara del teléfono y se achica ANTES de subirla.
 *
 * Una foto de teléfono pesa 3–5 MB y la del recuadro necesita mucho menos para ver qué traía la
 * persona. Achicada sube en un momento —con cola en la puerta eso importa— y no llena el disco.
 *
 * Si el navegador no puede achicarla (un formato raro, poca memoria), se sube tal cual: perder la
 * foto sería peor que subirla grande. El servidor la revisa igual.
 *
 * Se usa con x-data="fotoDeNota($wire)" y un <input type="file" x-on:change="elegir($event)">.
 */
const LADO_MAXIMO = 1600;
const CALIDAD = 0.85;

export function fotoDeNota(wire) {
    return {
        subiendo: false,
        progreso: 0,
        error: '',

        async elegir(evento) {
            const archivo = evento.target.files?.[0];
            evento.target.value = '';
            if (!archivo) return;

            this.error = '';
            this.subiendo = true;
            this.progreso = 0;

            let paraSubir = archivo;
            try {
                paraSubir = (await achicar(archivo)) || archivo;
            } catch (e) {
                paraSubir = archivo;
            }

            wire.upload(
                'notaFoto',
                paraSubir,
                () => { this.subiendo = false; },
                () => {
                    this.subiendo = false;
                    this.error = 'No se pudo subir la foto. Prueba otra vez.';
                },
                (e) => { this.progreso = e.detail.progress; },
            );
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
