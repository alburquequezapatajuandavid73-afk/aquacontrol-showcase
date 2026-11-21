import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Las paletas sky (principal), cyan (acento) y slate (neutros) se leen de variables CSS
 * para que cada plataforma, empresa y sucursal aplique su propia apariencia sin
 * recompilar. Los valores por defecto viven en resources/css/app.css.
 */
const escala = (nombre) => Object.fromEntries(
    [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
        .map((tono) => [tono, `rgb(var(--ac-${nombre}-${tono}) / <alpha-value>)`]),
);

const escalaDe = (prefijo) => Object.fromEntries(
    [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
        .map((tono) => [tono, `rgb(var(--ac-${prefijo}-${tono}) / <alpha-value>)`]),
);

/**
 * Familias de color por defecto de Tailwind que no se usan en el layout base. Se mapean a
 * variables CSS propias (--ac-<familia>-<tono>) para que las vistas que usan bg/text/border de
 * esas familias se adapten al modo oscuro igual que sky/cyan/slate.
 */
const familiasPorDefecto = ['gray', 'zinc', 'neutral', 'stone', 'red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose'];

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            colors: {
                sky: escala('primario'),
                cyan: escala('acento'),
                slate: escala('neutro'),
                menu: 'rgb(var(--ac-menu) / <alpha-value>)',
                ...Object.fromEntries(familiasPorDefecto.map((familia) => [familia, escalaDe(familia)])),
            },
            fontFamily: {
                sans: ['var(--ac-fuente)', 'Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
