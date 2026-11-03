import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Biru Adidas (#0057B8) sebagai warna utama UI.
                brand: {
                    50: '#eff6fd',
                    100: '#d9eafb',
                    200: '#b9d8f7',
                    300: '#8abdf1',
                    400: '#549ae8',
                    500: '#2e7bdb',
                    600: '#0057b8',
                    700: '#004a9c',
                    800: '#003c7f',
                    900: '#003268',
                    950: '#00203f',
                },
            },
        },
    },

    plugins: [forms],
};
