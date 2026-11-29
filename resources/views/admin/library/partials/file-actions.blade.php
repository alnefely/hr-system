{{-- أزرار سريعة للملف: معاينة / تحميل / فتح الرابط / التفاصيل --}}
<div class="d-inline-flex gap-1">
    @if ($file->isLink())
        <a href="{{ $file->external_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-icon btn-label-info" title="{{ __('library.open_link') }}" aria-label="{{ __('library.open_link') }}"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
    @else
        @if ($file->isPreviewable())
            <button type="button" class="btn btn-sm btn-icon btn-label-primary" data-preview="{{ route('admin.library.files.preview', $file) }}" data-kind="{{ $file->isImage() ? 'image' : 'pdf' }}" data-name="{{ $file->name }}" title="{{ __('library.preview') }}" aria-label="{{ __('library.preview') }}"><i class="fa-solid fa-eye"></i></button>
        @endif
        @if (admin_can('library_download'))
            <a href="{{ route('admin.library.files.download', $file) }}" class="btn btn-sm btn-icon btn-label-success" title="{{ __('library.download') }}" aria-label="{{ __('library.download') }}"><i class="fa-solid fa-download"></i></a>
        @endif
    @endif
    <button type="button" class="btn btn-sm btn-icon btn-label-secondary" data-details="{{ $file->id }}" title="{{ __('library.details') }}" aria-label="{{ __('library.details') }}"><i class="fa-solid fa-circle-info"></i></button>
</div>
