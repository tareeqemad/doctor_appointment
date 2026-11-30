{{--
    Page title + breadcrumbs. Breadcrumbs: ['Patients' => route('patients.index'), 'John Smith' => null]
    Optional slot: action buttons shown on the right.
--}}
@props(['title', 'subtitle' => null, 'breadcrumbs' => []])

<div class="breadcrumb-header justify-content-between align-items-center">
    <div class="left-content">
        <h1 class="main-content-title mb-1">{{ $title }}</h1>
        @if ($subtitle)
            <p class="page-subtitle mb-2">{{ $subtitle }}</p>
        @endif
        @if ($breadcrumbs)
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                @foreach ($breadcrumbs as $label => $url)
                    @if ($url)
                        <li class="breadcrumb-item"><a href="{{ $url }}">{{ $label }}</a></li>
                    @else
                        <li class="breadcrumb-item active" aria-current="page">{{ $label }}</li>
                    @endif
                @endforeach
            </ol>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="d-flex gap-2 flex-wrap">{{ $slot }}</div>
    @endif
</div>
