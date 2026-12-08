/**
 * Configuracion de Tailwind para la interfaz en PHP.
 *
 * Conserva la paleta 'primary' exacta que usaba frontend-web, de modo que
 * el diseno migrado mantiene los mismos colores. El contenido apunta a
 * las plantillas de views/ y al JavaScript de assets/, que es donde ahora
 * viven las clases.
 *
 * @type {import('tailwindcss').Config}
 */
module.exports = {
  content: [
    './views/**/*.php',
    './app/Controllers/Web/Logistica*.php',
    './app/Controllers/Web/*LogisticaWebController.php',
    './assets/js/**/*.js',
  ],
  theme: {
    extend: {
      colors: {
        primary: {
          50: '#eff6ff',
          100: '#dbeafe',
          200: '#bfdbfe',
          300: '#93c5fd',
          400: '#60a5fa',
          500: '#3b82f6',
          600: '#2563eb',
          700: '#1d4ed8',
          800: '#1e40af',
          900: '#1e3a8a',
          950: '#172554',
        },
      },
      fontFamily: {
        sans: ['Inter', 'system-ui', 'Avenir', 'Helvetica', 'Arial', 'sans-serif'],
      },
    },
  },
  plugins: [],
}
