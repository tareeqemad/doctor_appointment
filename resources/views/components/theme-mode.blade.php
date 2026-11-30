{{--
    Applies the saved light/dark mode before first paint (no flash). Used by both root views;
    resources/js/theme.js (setThemeMode) saves it under the same key.
--}}
<script>
    try {
        const mode = localStorage.getItem('clinic-theme-mode');
        if (mode === 'dark' || mode === 'light') {
            for (const attr of ['data-theme-mode', 'data-header-styles']) {
                document.documentElement.setAttribute(attr, mode);
            }
        }
    } catch {}
</script>
