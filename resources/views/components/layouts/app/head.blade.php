<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title inertia>{{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

<x-theme-mode />

{{-- Choices.js for <SearchSelect> (static, from public/theme/libs); then, built by Vite, the parts of
     Bootstrap we use (grid, utilities, dropdowns, form controls) and our own look over them. --}}
<link href="{{ asset('theme/libs/choices.js/choices.min.css') }}" rel="stylesheet">

@vite(['resources/css/bootstrap.scss', 'resources/css/app.css', 'resources/js/app.js'])
