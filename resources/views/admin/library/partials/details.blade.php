{{-- لوحة تفاصيل ملف (بتتحمّل جوّه offcanvas) — الإرسال من partials/script --}}
@php
    $canUpdate = admin_can('library_update');
    $canDownload = admin_can('library_download');
    $currentVersion = $file->currentVersion;
@endphp

<div class="d-flex align-items-start gap-3 mb-4">
    <i class="{{ $file->icon() }} fa-2x mt-1"></i>
    <div class="min-w-0">
        <h5 class="mb-1 text-break">{{ $file->name }}</h5>
        <div class="small text-body-secondary">
            <i class="fa-solid fa-folder me-1"></i>{{ $file->folder?->name ?? __('library.root') }}
            @unless ($file->isLink())
                · {{ $file->humanSize() }}
                @if ($currentVersion)
                    · {{ __('library.version_n', ['n' => $currentVersion->version_no]) }}
                @endif
            @endunless
        </div>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    @if ($file->isLink())
        <a href="{{ $file->external_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-info"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>{{ __('library.open_link') }}</a>
    @else
        @if ($file->isPreviewable())
            <button type="button" class="btn btn-sm btn-primary" data-preview="{{ route('admin.library.files.preview', $file) }}" data-kind="{{ $file->isImage() ? 'image' : 'pdf' }}" data-name="{{ $file->name }}"><i class="fa-solid fa-eye me-1"></i>{{ __('library.preview') }}</button>
        @endif
        @if ($canDownload)
            <a href="{{ route('admin.library.files.download', $file) }}" class="btn btn-sm btn-success"><i class="fa-solid fa-download me-1"></i>{{ __('library.download') }}</a>
        @endif
    @endif
    @if (admin_can('library_delete'))
        <button type="button" class="btn btn-sm btn-label-danger ms-auto" data-file-trash="{{ $file->id }}"><i class="fa-solid fa-trash me-1"></i>{{ __('library.to_trash') }}</button>
    @endif
</div>

{{-- البيانات --}}
<h6 class="text-body-secondary text-uppercase small fw-bold mb-2">{{ __('library.sections.info') }} <x-inputs.tip :text="__('library.help.info')" /></h6>
@if ($canUpdate)
    <form action="{{ route('admin.library.files.update', $file) }}" data-file-edit data-no-confirm class="mb-4">
        <div class="mb-2">
            <label class="form-label small" for="fileName{{ $file->id }}">{{ __('library.fields.name') }}</label>
            <input type="text" name="name" id="fileName{{ $file->id }}" class="form-control form-control-sm" value="{{ $file->name }}" maxlength="250" required>
        </div>
        @if ($file->isLink())
            <div class="mb-2">
                <label class="form-label small" for="fileUrl{{ $file->id }}">{{ __('library.fields.external_url') }}</label>
                <input type="url" name="external_url" id="fileUrl{{ $file->id }}" class="form-control form-control-sm" dir="ltr" value="{{ $file->external_url }}" required>
            </div>
        @endif
        <div class="mb-2">
            <label class="form-label small" for="fileTags{{ $file->id }}">{{ __('library.fields.tags') }} <x-inputs.tip :text="__('library.help.tags')" /></label>
            <input type="text" name="tags" id="fileTags{{ $file->id }}" class="form-control form-control-sm" value="{{ $file->tags->pluck('name')->implode('، ') }}" maxlength="500">
        </div>
        <div class="mb-2">
            <label class="form-label small" for="fileDesc{{ $file->id }}">{{ __('library.fields.description') }}</label>
            <textarea name="description" id="fileDesc{{ $file->id }}" class="form-control form-control-sm" rows="3" maxlength="2000">{{ $file->description }}</textarea>
        </div>
        <button type="submit" class="btn btn-sm btn-primary">{{ __('global.save') }}</button>
    </form>
@else
    <dl class="row small mb-4">
        @if ($file->description)
            <dt class="col-4">{{ __('library.fields.description') }}</dt><dd class="col-8 text-break">{{ $file->description }}</dd>
        @endif
        @if ($file->tags->isNotEmpty())
            <dt class="col-4">{{ __('library.fields.tags') }}</dt>
            <dd class="col-8">@foreach ($file->tags as $tag)<span class="lib-tag me-1">{{ $tag->name }}</span>@endforeach</dd>
        @endif
    </dl>
@endif

<dl class="row small mb-4">
    <dt class="col-4">{{ __('library.fields.uploaded_by') }}</dt><dd class="col-8">{{ $file->uploader?->name ?? '—' }} · {{ $file->created_at?->format('Y-m-d H:i') }}</dd>
    <dt class="col-4">{{ __('library.fields.updated_at') }}</dt><dd class="col-8">{{ $file->editor?->name ?? '—' }} · {{ $file->updated_at?->format('Y-m-d H:i') }}</dd>
</dl>

{{-- النسخ --}}
@unless ($file->isLink())
    <h6 class="text-body-secondary text-uppercase small fw-bold mb-2">{{ __('library.sections.versions') }} <x-inputs.tip :text="__('library.help.versions')" /></h6>

    @if ($canUpdate)
        <form action="{{ route('admin.library.files.versions.store', $file) }}" data-version-form data-no-confirm class="border rounded p-2 mb-3" enctype="multipart/form-data">
            <input type="file" name="file" class="form-control form-control-sm mb-2" required aria-label="{{ __('library.new_version') }}">
            <input type="text" name="note" class="form-control form-control-sm mb-2" maxlength="500" placeholder="{{ __('library.version_note_placeholder') }}" aria-label="{{ __('library.fields.version_note') }}">
            <button type="submit" class="btn btn-sm btn-label-primary">
                <span class="spinner-border spinner-border-sm me-1 d-none" role="status"></span>
                <i class="fa-solid fa-code-branch me-1"></i>{{ __('library.new_version') }}
            </button>
        </form>
    @endif

    <ul class="list-group lib-versions mb-4">
        @foreach ($file->versions as $version)
            @php $isCurrent = $version->id === $file->current_version_id; @endphp
            <li class="list-group-item {{ $isCurrent ? 'current' : '' }}">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold">
                            {{ __('library.version_n', ['n' => $version->version_no]) }}
                            @if ($isCurrent)<span class="badge bg-label-success ms-1">{{ __('library.current') }}</span>@endif
                        </div>
                        <div class="small text-body-secondary">{{ $version->uploader?->name ?? '—' }} · {{ $version->created_at?->format('Y-m-d H:i') }} · {{ \App\Models\LibraryFile::formatBytes((int) $version->size) }}</div>
                        @if ($version->note)<div class="small text-break">{{ $version->note }}</div>@endif
                    </div>
                    <div class="d-flex gap-1">
                        @if ($canDownload)
                            <a href="{{ route('admin.library.files.download', [$file, 'version' => $version->id]) }}" class="btn btn-sm btn-icon btn-label-success" title="{{ __('library.download') }}" aria-label="{{ __('library.download') }}"><i class="fa-solid fa-download"></i></a>
                        @endif
                        @if ($canUpdate && ! $isCurrent)
                            <button type="button" class="btn btn-sm btn-icon btn-label-primary" data-version-use="{{ route('admin.library.files.versions.use', [$file, $version->id]) }}" data-number="{{ $version->version_no }}" title="{{ __('library.use_version') }}" aria-label="{{ __('library.use_version') }}"><i class="fa-solid fa-rotate-left"></i></button>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
    @if ($file->versions_count > $file->versions->count())
        <button type="button" class="btn btn-sm btn-label-secondary w-100 mb-4 mt-n2" data-details="{{ $file->id }}" data-all-versions>
            <i class="fa-solid fa-clock-rotate-left me-1"></i> {{ __('library.show_all_versions', ['count' => $file->versions_count]) }}
        </button>
    @endif
@endunless

{{-- السجل --}}
@if (admin_can('library_activity'))
    <h6 class="text-body-secondary text-uppercase small fw-bold mb-2">{{ __('library.sections.activity') }} <x-inputs.tip :text="__('library.help.activity')" /></h6>
    @if ($activities->isEmpty())
        <p class="small text-body-secondary">{{ __('library.no_activity') }}</p>
    @else
        <ul class="list-unstyled small mb-0">
            @foreach ($activities as $log)
                <li class="d-flex gap-2 mb-2">
                    <span class="badge {{ activity_event_badge($log->event) }} flex-shrink-0">{{ __('activity.events.' . $log->event) }}</span>
                    <span class="text-body-secondary">{{ $log->causer_name ?? '—' }} · {{ $log->created_at?->format('Y-m-d H:i') }}</span>
                </li>
            @endforeach
        </ul>
    @endif
@endif
