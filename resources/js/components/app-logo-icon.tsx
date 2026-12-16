import type { SVGAttributes } from 'react';

/**
 * D1: marca provisional. Dos bloques de edificio con ventanas; se reemplaza cuando haya nombre e
 * identidad definitivos.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path
                fillRule="evenodd"
                clipRule="evenodd"
                d="M4 14 L18 6 V36 H4 Z M8 16 H11 V19 H8 Z M13 14 H15 V17 H13 Z M8 22 H11 V25 H8 Z M13 20 H15 V23 H13 Z M8 28 H11 V31 H8 Z M13 26 H15 V29 H13 Z M20 2 L36 10 V36 H20 Z M24 12 H27 V15 H24 Z M30 14 H33 V17 H30 Z M24 18 H27 V21 H24 Z M30 20 H33 V23 H30 Z M24 24 H27 V27 H24 Z M30 26 H33 V29 H30 Z M25 31 H31 V36 H25 Z"
            />
        </svg>
    );
}
