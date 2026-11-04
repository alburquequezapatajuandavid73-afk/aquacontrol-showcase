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
            },
            fontFamily: {
                sans: ['var(--ac-fuente)', 'Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
