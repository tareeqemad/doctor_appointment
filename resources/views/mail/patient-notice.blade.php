<x-mail::message>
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
You get these emails because you agreed to them with {{ $notice->clinic }}. To stop them, tell the clinic. This link is yours alone: please don't forward this email.
</x-slot:subcopy>

{{ $notice->clinic }}
</x-mail::message>
