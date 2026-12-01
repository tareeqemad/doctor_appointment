<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title inertia>{{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

<x-theme-mode />

{{-- Libraries (static, from public/theme/libs): Bootstrap for grid, utilities, dropdowns and form
     controls; Tabler icons; Choices.js for <SearchSelect>. Everything else is resources/css/app.css. --}}
<link href="{{ asset('theme/libs/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('theme/icon-fonts/tabler-icons/tabler-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('theme/libs/choices.js/choices.min.css') }}" rel="stylesheet">

@vite(['resources/css/app.css', 'resources/js/app.js'])
