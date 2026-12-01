{{--
    Applies the saved preferences before first paint (no flash): light/dark (both root views) and a
    collapsed sidebar (the app). resources/js/shell.js saves them under the same keys.
--}}
<script nonce="{{ Vite::cspNonce() }}">
    try {
        const html = document.documentElement;
        const mode = localStorage.getItem('clinic-theme-mode');
        if (mode === 'dark' || mode === 'light') {
            html.setAttribute('data-theme-mode', mode);
            html.setAttribute('data-bs-theme', mode);
        }
        if (localStorage.getItem('clinic-sidebar') === 'collapsed') {
            html.classList.add('sidebar-collapsed');
        }
    } catch {}
</script>
