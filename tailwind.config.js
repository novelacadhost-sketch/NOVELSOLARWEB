/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './app/components/**/*.{js,vue,ts}',
    './app/layouts/**/*.vue',
    './app/pages/**/*.vue',
    './app/plugins/**/*.{js,ts}',
    './app/app.vue',
    './app/error.vue',
  ],
  theme: {
    extend: {
      colors: {
        primary: '#1E3A8A',
        secondary: '#EF4444',
        // The storefront navy (WordPress theme --primary). Admin buttons use this.
        brand: { DEFAULT: '#002888', hover: '#1E3A8A' },
      },
    },
  },
  plugins: [require('@tailwindcss/typography')],
}
