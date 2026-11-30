<footer class="footer app-footer mt-auto">
    <div class="container-fluid px-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            &copy; {{ now()->year }} <span class="fw-semibold">{{ config('app.name') }}</span>. All rights reserved.
        </div>

        <div class="d-flex flex-wrap align-items-center gap-4">
            {{-- TODO: wire to a real health check (e.g. /up + queue + integrations) --}}
            <span class="footer-status">All systems operational</span>
            <nav class="footer-links d-flex gap-3" aria-label="Footer">
                <a href="#">Help center</a>
                <a href="#">Privacy</a>
                <a href="#">Terms</a>
            </nav>
        </div>
    </div>
</footer>
