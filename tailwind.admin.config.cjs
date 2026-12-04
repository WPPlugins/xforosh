/** @type {import('tailwindcss').Config} */
module.exports = {
    content: {
        relative: true,
        files: [
            "./xcrm.php",
            "./admin/**/*.php",
            "./admin/**/*.js",
            "./admin/src/**/*.{css,js}",
            "./adapters/**/*.php",
        ],
    },

    prefix: "xf-",

    important: "#xcrm-admin-root",

    corePlugins: {
        preflight: false,
    },

    theme: {
        extend: {
            fontFamily: {
                sans: ["IRANSans", "Vazir", "Tahoma", "sans-serif"],
            },

            colors: {
                primary: "#6366F1",
                "primary-hover": "#5558E8",
                "primary-active": "#4547C7",
                "primary-soft": "#EEF0FF",

                secondary: "#667085",
                "secondary-hover": "#475467",
                "secondary-active": "#344054",

                "bg-light": "#F6F8FC",

                "base-light": "#FFFFFF",

                "surface-light": "#FFFFFF",

                "surface-hover-light": "#F9FAFB",

                "main-text-light": "#111827",

                "highlight-text-light": "#667085",

                "muted-text-light": "#98A2B3",

                success: "#10B981",
                "success-soft": "#ECFDF5",

                info: "#0EA5E9",
                "info-soft": "#F0F9FF",

                warn: "#F59E0B",
                "warn-soft": "#FFFBEB",

                error: "#F04438",
                "error-soft": "#FEF2F2",

                purple: "#8B5CF6",
                cyan: "#06B6D4",
                pink: "#EC4899",
                orange: "#F97316",

                border: "var(--xcrm-border, #E7EAF0)",
            },

            boxShadow: {
                "main-shadow": "0 10px 40px rgba(15,23,42,0.06)",
                "card-shadow": "0 1px 3px rgba(15,23,42,0.06)",
                "card-hover": "0 10px 28px rgba(15,23,42,0.08)",
                "primary-shadow": "0 4px 14px rgba(99,102,241,0.18)",
                "glow-primary": "0 0 24px rgba(99,102,241,0.18)",
            },

            borderRadius: {
                "card-xs": "0.375rem",
                "card-sm": "0.5rem",
                "card-md": "0.625rem",
                "card-lg": "0.875rem",
                "card-xl": "1.125rem",
                "card-2xl": "1.25rem",
            },

            screens: {
                xss: "350px",
                xsm: "500px",
            },

            transitionDuration: {
                150: "150ms",
                180: "180ms",
                220: "220ms",
                250: "250ms",
            },

            transitionTimingFunction: {
                "xcrm-standard": "cubic-bezier(0.22, 1, 0.36, 1)",
                "xcrm-smooth": "cubic-bezier(0.4, 0, 0.2, 1)",
            },
        },
    },

    safelist: [],

    plugins: [],
};
