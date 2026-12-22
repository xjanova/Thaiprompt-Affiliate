/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./resources/**/*.blade.php",
    "./resources/**/*.js",
    "./resources/**/*.vue",
  ],
  darkMode: 'class',
  theme: {
    extend: {
      // สีหลังบ้านแนว C — ค่าจริงอยู่ใน resources/css/admin-royal.css (สลับมืด/สว่างเอง)
      colors: {
        tr: Object.fromEntries([
          'page', 'surface', 'raised', 'sunken', 'border', 'line', 'ink', 'muted', 'primary', 'link', 'gold', 'gold-line', 'gold-ink',
          'success', 'success-soft', 'warning', 'warning-soft', 'danger', 'danger-soft', 'info', 'info-soft', 'neutral-soft',
        ].map((name) => [name, `var(--tr-${name})`])),
      },
      fontFamily: {
        sans: ['Kanit', 'sans-serif'],
      },
      animation: {
        'float': 'float 3s ease-in-out infinite',
        'spin-slow': 'spin 3s linear infinite',
        'swing': 'swing 2s ease-in-out infinite',
      },
      keyframes: {
        float: {
          '0%, 100%': { transform: 'translateY(0)' },
          '50%': { transform: 'translateY(-10px)' },
        },
        swing: {
          '0%, 100%': { transform: 'rotate(-10deg)' },
          '50%': { transform: 'rotate(10deg)' },
        },
      },
    },
  },
  plugins: [
    require('@tailwindcss/forms'),
  ],
}
