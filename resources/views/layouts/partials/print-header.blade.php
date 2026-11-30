{{--
    رأس التقرير المطبوع — بيظهر في الطباعة بس.

    @include('layouts.partials.print-header', [
        'title' => 'عنوان التقرير',
        'meta'  => ['الفترة' => 'من ... إلى ...', 'الفرع' => '...'],
    ])
--}}
<div class="d-none d-print-block mb-4 border-bottom pb-3">
    <div class="d-flex justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            @if (setting('site_logo'))
                <img src="{{ setting('site_logo') }}" alt="" style="width: 48px; height: 48px; object-fit: contain;">
            @endif
            <div>
                <h4 class="fw-bold mb-1">{{ setting('site_name') }}</h4>
                <h5 class="fw-bold text-primary mb-0">{{ $title }}</h5>
            </div>
        </div>
        <div class="small text-end">
            @foreach ($meta ?? [] as $label => $value)
                <div><strong>{{ $label }}:</strong> {{ $value }}</div>
            @endforeach
            <div><strong>{{ __('report.printed_at') }}:</strong> <span dir="ltr">{{ now()->format('Y-m-d H:i') }}</span></div>
        </div>
    </div>
</div>
