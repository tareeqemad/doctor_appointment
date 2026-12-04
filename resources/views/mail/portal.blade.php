{{-- A client's portal email (PortalEmail): an invitation from their clinic, or a sign-in code. Nothing about their care. --}}
<x-mail::layout :title="$brand">
@if ($brandUrl)
<x-slot:header>
<x-mail::header :url="$brandUrl">
{{ $brand }}
</x-mail::header>
</x-slot:header>
@endif

# {{ $heading }}

{{ $body }}

@if ($code)
<x-mail::panel>
<span style="font-size: 28px; font-weight: 700; letter-spacing: 6px;">{{ $code }}</span>
</x-mail::panel>
@endif

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>
@endif

<x-slot:subcopy>
<x-mail::subcopy>
@if ($code)
If you didn't ask for this code, you can ignore this email: nobody can sign in without it.
@else
This link is yours alone: please don't forward this email. If you weren't expecting it, you can ignore it.
@endif
</x-mail::subcopy>
</x-slot:subcopy>

@if ($clinic)
{{ $clinic }}
@endif

@if ($brandUrl)
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brand }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
@endif
</x-mail::layout>
