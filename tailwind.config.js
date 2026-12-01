import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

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
                paper: '#FFFFFF',
                soft: '#F8FAFC',
                ink: '#0F172A',
                muted: '#475569',
                subtle: '#64748B',
                line: '#E2E8F0',
                accent: {
                    DEFAULT: '#254EDB',
                    hover: '#1E40AF',
                    soft: '#EFF6FF',
                    border: '#BFDBFE',
                },
                royal: {
                    DEFAULT: '#254EDB',
                    hover: '#1E40AF',
                    soft: '#EFF6FF',
                    border: '#BFDBFE',
                },
                alert: '#DC2626',
                sand: '#D97706',
            },

            fontFamily: {
                sans: ['"Plus Jakarta Sans"', 'Inter', ...defaultTheme.fontFamily.sans],
                display: ['"Plus Jakarta Sans"', 'Inter', ...defaultTheme.fontFamily.sans],
                mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace'],
            },

            boxShadow: {
                xs: '0 1px 2px 0 rgba(15, 23, 42, 0.04)',
            },

            maxWidth: {
                shell: '1280px',
                portal: '512px',
            },

            letterSpacing: {
                label: '0.08em',
            },
        },
    },

    plugins: [forms],
};
