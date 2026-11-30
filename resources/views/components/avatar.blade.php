{{--
    User avatar: the user's photo when they have one, otherwise the default illustration.
    <x-avatar :user="auth()->user()" size="sm" />

    size → sm (2.25rem) | md (2.75rem) | lg (4rem)
--}}
@props(['user' => null, 'size' => 'sm'])

@php
    // TODO: return the uploaded photo URL once users can set one (profile module).
    $src = $user?->avatar_url ?? asset('images/avatar-default.svg');
@endphp

<img src="{{ $src }}" alt="{{ $user?->name ?? 'User' }}" {{ $attributes->class(['app-avatar', "app-avatar-{$size}"]) }}>
