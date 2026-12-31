/** @type {import('tailwindcss').Config} */
module.exports = {
  darkMode: 'class',
  content: [
    './resources/**/*.blade.php',
    './resources/**/*.{js,jsx,ts,tsx,vue}',
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Geist', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        heading: ['Geist', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        mono: ['Geist Mono', 'ui-monospace', 'SFMono-Regular', 'monospace'],
      },
      colors: {
        // Token semantik Academic Minimal v2 (alias lama tetap di bawah)
        canvas: 'rgb(var(--bg-base) / <alpha-value>)',
        surface: 'rgb(var(--bg-surface) / <alpha-value>)',
        raised: 'rgb(var(--bg-panel) / <alpha-value>)',
        line: 'rgb(var(--border) / <alpha-value>)',
        control: 'rgb(var(--control) / <alpha-value>)',
        muted: 'rgb(var(--text-secondary) / <alpha-value>)',
        on: {
          accent: 'rgb(var(--on-accent) / <alpha-value>)',
        },
        student: 'rgb(var(--am-student) / <alpha-value>)',
        lecturer: 'rgb(var(--am-lecturer) / <alpha-value>)',
        success: 'rgb(var(--am-success) / <alpha-value>)',
        warning: 'rgb(var(--am-warning) / <alpha-value>)',
        danger: 'rgb(var(--am-danger) / <alpha-value>)',
        info: 'rgb(var(--am-info) / <alpha-value>)',
        progress: 'rgb(var(--am-progress) / <alpha-value>)',
        // Logbook brand tokens (light + dark via .dark)
        bg: {
          base: 'rgb(var(--bg-base) / <alpha-value>)',
          surface: 'rgb(var(--bg-surface) / <alpha-value>)',
          panel: 'rgb(var(--bg-panel) / <alpha-value>)',
          hover: 'rgb(var(--bg-hover) / <alpha-value>)',
        },
        border: {
          DEFAULT: 'rgb(var(--border) / <alpha-value>)',
          control: 'rgb(var(--border-control) / <alpha-value>)',
        },
        text: {
          primary: 'rgb(var(--text-primary) / <alpha-value>)',
          secondary: 'rgb(var(--text-secondary) / <alpha-value>)',
        },
        brand: {
          DEFAULT: 'rgb(var(--brand) / <alpha-value>)',
          hover: 'rgb(var(--brand-hover) / <alpha-value>)',
          light: 'rgb(var(--brand-light) / <alpha-value>)',
          fill: 'rgb(var(--brand-fill) / <alpha-value>)',
          'fill-hover': 'rgb(var(--brand-fill-hover) / <alpha-value>)',
        },
        accent: {
          blue: 'rgb(var(--accent-blue) / <alpha-value>)',
          orange: 'rgb(var(--accent-orange) / <alpha-value>)',
          teal: 'rgb(var(--accent-teal) / <alpha-value>)',
          purple: 'rgb(var(--accent-purple) / <alpha-value>)',
        },
        sand: {
          DEFAULT: 'rgb(var(--sand) / <alpha-value>)',
          light: 'rgb(var(--sand-light) / <alpha-value>)',
        },
        status: {
          success: 'rgb(var(--status-success) / <alpha-value>)',
          danger: 'rgb(var(--status-danger) / <alpha-value>)',
          info: 'rgb(var(--status-info) / <alpha-value>)',
          pending: 'rgb(var(--status-pending) / <alpha-value>)',
          progress: 'rgb(var(--status-progress) / <alpha-value>)',
        },
      },
      borderRadius: {
        card: '12px',
        control: '8px',
        panel: '12px',
        dialog: '16px',
      },
      spacing: {
        card: '20px',
      },
      fontSize: {
        h1: ['30px', { lineHeight: '41px', fontWeight: '600' }],
        h2: ['17px', { lineHeight: '24px', fontWeight: '600' }],
        stat: ['30px', { lineHeight: '38px', fontWeight: '600' }],
        label: ['14px', { lineHeight: '20px', fontWeight: '500' }],
        body: ['14px', { lineHeight: '20px', fontWeight: '400' }],
        caption: ['12px', { lineHeight: '17px', fontWeight: '400' }],
        page: ['30px', { lineHeight: '41px', fontWeight: '600' }],
        focus: ['28px', { lineHeight: '38px', fontWeight: '600' }],
        section: ['17px', { lineHeight: '24px', fontWeight: '600' }],
        btn: ['13px', { lineHeight: '18px', fontWeight: '600' }],
        data: ['13px', { lineHeight: '18px', fontWeight: '400' }],
        mobile: ['16px', { lineHeight: '24px', fontWeight: '400' }],
      },
    },
  },
  plugins: [],
};
