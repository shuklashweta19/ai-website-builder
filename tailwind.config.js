import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './resources/**/*.vue',
    ],
    theme: {
        extend: {
            colors: {
                fm: {
                    bg: '#F7FAF7',
                    surface: '#FFFFFF',
                    text: '#1F2D2A',
                    muted: '#6B7C77',
                    primary: '#0F766E',
                    'primary-soft': '#CCEBE7',
                    accent: '#F9A8D4',
                    warning: '#F59E0B',
                    danger: '#E11D48',
                },
            },
            fontFamily: {
                sans: ['"Nunito Sans"', ...defaultTheme.fontFamily.sans],
                serif: ['"Cormorant Garamond"', ...defaultTheme.fontFamily.serif],
            },
        },
    },
    plugins: [],
};
