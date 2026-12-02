{{-- From the clinic's own mailbox ($brandUrl null): its words alone, like an email it wrote. From Vistora: Vistora's header and footer. --}}
<x-mail::layout :title="$brand">
@if ($brandUrl)
<x-slot:header>
<x-mail::header :url="$brandUrl">
{{ $brand }}
</x-mail::header>
</x-slot:header>
@endif

# {{ $notice->subject }}

{{ $notice->sentence() }}

@if ($notice->actionUrl)
<x-mail::button :url="$notice->actionUrl">
{{ $notice->actionLabel }}
</x-mail::button>
@endif

@if ($notice->appointment)
The attached calendar entry adds it to your calendar (or updates it there).
@endif

<x-slot:subcopy>
<x-mail::subcopy>
You get these emails because you agreed to them with {{ $notice->clinic }}. To stop them, tell the clinic. This link is yours alone: please don't forward this email.
</x-mail::subcopy>
</x-slot:subcopy>

{{ $notice->clinic }}

@if ($brandUrl)
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brand }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
@endif
</x-mail::layout>
