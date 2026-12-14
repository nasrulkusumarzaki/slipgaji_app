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
                sans: ['Inter Variable', 'Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                canvas: 'var(--color-canvas)',
                surface: 'var(--color-surface)',
                'surface-soft': 'var(--color-surface-soft)',
                ink: 'var(--color-ink)',
                muted: 'var(--color-muted)',
                accent: 'var(--color-accent)',
                line: 'var(--color-line)',
                stone: {
                    50: 'var(--color-canvas)',
                    100: 'var(--color-surface-soft)',
                    200: 'var(--color-line)',
                    300: '#D5D1C8',
                    400: '#77736B',
                    500: 'var(--color-muted)',
                    600: '#555149',
                    700: '#403D37',
                    800: '#282622',
                    900: 'var(--color-ink)',
                },
                teal: {
                    50: 'var(--color-surface-soft)',
                    100: '#E8E5DC',
                    200: '#DAD6CC',
                    300: '#C8C3B8',
                    400: '#A8A398',
                    500: '#77736B',
                    600: '#282622',
                    700: 'var(--color-ink)',
                    800: 'var(--color-ink)',
                    900: '#0F0E0C',
                },
                status: {
                    running: { bg: '#E7EFFA', text: '#24466C' },
                    pending: { bg: '#F5EBDD', text: '#684412' },
                    paid: { bg: '#E7EFE6', text: '#2D5133' },
                },
            },
        },
    },

    plugins: [forms],
};
