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
                    bg: 'var(--bg)',
                    surface: 'var(--surface)',
                    text: 'var(--text)',
                    muted: 'var(--muted)',
                    primary: 'var(--primary)',
                    'primary-soft': 'var(--info-soft)',
                    accent: 'var(--pink)',
                    warning: 'var(--warn)',
                    danger: 'var(--danger)',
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
