/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./resources/**/*.blade.php",
    "./resources/**/*.js",
    "./resources/**/*.vue",
  ],
  // ใช้จากค่าสีใน app/Models/VideoLevel.php (ป้ายระดับแพลตินัม) ซึ่งอยู่นอก content ด้านบน
  safelist: ['to-slate-400'],
  darkMode: 'class',
  theme: {
    extend: {
      // สีหลังบ้านแนว C — ค่าจริงอยู่ใน resources/css/admin-royal.css (สลับมืด/สว่างเอง)
      colors: {
        tr: Object.fromEntries([
          'page', 'surface', 'raised', 'sunken', 'border', 'line', 'ink', 'muted', 'primary', 'link', 'gold', 'gold-line', 'gold-ink',
          'success', 'success-soft', 'success-fill', 'warning', 'warning-soft', 'warning-fill', 'danger', 'danger-soft', 'danger-fill',
          'info', 'info-soft', 'info-fill', 'neutral-soft', 'violet', 'violet-fill', 'navy', 'field', 'on-primary', 'primary-hover',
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
