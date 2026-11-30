@props(['title' => null])

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

{{-- Apply the saved light/dark mode before first paint to avoid a flash --}}
<script>
    try {
        const mode = localStorage.getItem('clinic-theme-mode');
        if (mode === 'dark') {
            for (const attr of ['data-theme-mode', 'data-header-styles']) {
                document.documentElement.setAttribute(attr, 'dark');
            }
        }
    } catch {}
</script>

{{-- Theme (static, from public/theme) --}}
<link href="{{ asset('theme/libs/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('theme/css/styles.min.css') }}" rel="stylesheet">
<link href="{{ asset('theme/icon-fonts/tabler-icons/tabler-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('theme/icon-fonts/feather/feather.css') }}" rel="stylesheet">
<link href="{{ asset('theme/icon-fonts/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
<link href="{{ asset('theme/libs/node-waves/waves.min.css') }}" rel="stylesheet">
<link href="{{ asset('theme/libs/simplebar/simplebar.min.css') }}" rel="stylesheet">

{{-- Our code (Vite) --}}
@vite(['resources/css/app.css', 'resources/js/app.js'])
