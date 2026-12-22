/**
 * Compartir por WhatsApp sin la API de pago: se abre con el texto listo, la persona elige el grupo o
 * el contacto y toca Enviar. El sistema no sabe si se envió.
 */

/** Más largo que esto, algunos teléfonos cortan el enlace. */
const MAX_LENGTH = 3000;

/** No usa wa.me: su redirección rompe los emojis. */
export function whatsappUrl(text: string): string {
    return `https://api.whatsapp.com/send?text=${encodeURIComponent(text)}`;
}

/** Un texto largo se corta antes del enlace, que siempre va entero. */
export function withLink(text: string, url: string): string {
    const room = MAX_LENGTH - url.length - 2;
    // Por caracteres completos: cortar un emoji al medio rompe el enlace.
    const characters = Array.from(text);
    const shown =
        characters.length > room
            ? `${characters.slice(0, room - 1).join('')}…`
            : text;

    return `${shown}\n\n${url}`;
}

const PLACEHOLDER = /\[([^[\]\n]{1,40})\]/g;

const key = (name: string) => name.trim().toLowerCase();

/** Los datos entre corchetes de un texto, una vez cada uno y en orden. */
export function placeholders(body: string): string[] {
    return [
        ...new Set(
            Array.from(body.matchAll(PLACEHOLDER), (match) => key(match[1])),
        ),
    ];
}

/** Completa lo que tiene valor; lo que falta queda entre corchetes. */
export function fillIn(body: string, values: Record<string, string>): string {
    return body.replace(
        PLACEHOLDER,
        (whole, name: string) => values[key(name)]?.trim() || whole,
    );
}

/** Para un comunicado, que es texto simple: sin los asteriscos de la negrita. */
export function plainText(text: string): string {
    return text.replace(/\*([^*\n]+)\*/g, '$1');
}
