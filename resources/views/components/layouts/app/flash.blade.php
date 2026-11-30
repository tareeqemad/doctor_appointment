{{-- Session flash messages: redirect()->with('success' | 'error' | 'warning', '...') --}}
@foreach (['success' => 'ti-circle-check', 'error' => 'ti-alert-circle', 'warning' => 'ti-alert-triangle'] as $type => $icon)
    @if (session($type))
        <div class="alert alert-{{ $type === 'error' ? 'danger' : $type }} alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="ti {{ $icon }} fs-18"></i>
            <span>{{ session($type) }}</span>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
@endforeach
