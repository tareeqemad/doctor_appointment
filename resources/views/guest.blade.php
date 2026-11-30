{{--
    Inertia root view for pages without the app shell (sign-in).
    No theme assets: the page is styled entirely by its Vue component and resources/css/app.css.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title inertia>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link href="{{ asset('theme/icon-fonts/tabler-icons/tabler-icons.min.css') }}" rel="stylesheet">
    <script>
        try {
            if (localStorage.getItem('clinic-login-scene') === 'day') {
                document.documentElement.dataset.scene = 'day';
            }
        } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="guest-body">
    @inertia
</body>
</html>
