@extends('layouts.admin.app')
@section('title', __('library.title'))

@section('content')
@include('admin.library.partials.styles')
@php
    $can = [
        'upload'   => admin_can('library_upload'),
        'update'   => admin_can('library_update'),
        'folders'  => admin_can('library_folder_manage'),
        'delete'   => admin_can('library_delete'),
        'download' => admin_can('library_download'),
        'trash'    => admin_can('library_trash'),
        'settings' => admin_can('library_settings'),
    ];
    $selectable = $can['update'] || $can['delete'];
    $openIds = array_map(fn ($f) => $f->id, $breadcrumb);
    $currentId = $folder?->id;
    $here = fn (array $extra = []) => route('admin.library.index', array_filter(array_merge(['folder' => $currentId], $filters, $extra), fn ($v) => $v !== null && $v !== ''));

    // كل الفولدرات مرتبة كشجرة لقوائم "نقل إلى"
    $folderOptions = [];
    $walk = function ($parent, int $depth) use (&$walk, &$folderOptions, $tree) {
        foreach ($tree->get((string) ($parent ?? ''), collect()) as $node) {
            $folderOptions[] = ['id' => $node->id, 'label' => str_repeat('— ', $depth) . $node->name];
            $walk($node->id, $depth + 1);
        }
    };
    $walk(null, 0);
@endphp

<div class="row g-4">
    {{-- الشجرة --}}
    <div class="col-lg-3">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between py-3">
                <h6 class="mb-0"><i class="fa-solid fa-sitemap me-2 text-primary"></i>{{ __('library.folders') }} <x-inputs.tip :text="__('library.help.tree')" /></h6>
            </div>
            <div class="card-body pt-0">
                <ul class="lib-tree mb-2">
                    <li>
                        <a href="{{ route('admin.library.index') }}" class="{{ ! $folder && ! $searching ? 'active' : '' }}">
                            <i class="fa-solid fa-house text-primary"></i><span>{{ __('library.root') }}</span>
                        </a>
                    </li>
                </ul>
                @include('admin.library.partials.tree', ['parentId' => null, 'current' => $folder])

                <hr>
                <div class="d-grid gap-2">
                    @if ($can['trash'])
                        <a href="{{ route('admin.library.trash') }}" class="btn btn-sm btn-label-danger"><i class="fa-solid fa-trash me-1"></i>{{ __('library.trash') }}</a>
                    @endif
                    @if ($can['settings'])
                        <a href="{{ route('admin.library.settings') }}" class="btn btn-sm btn-label-secondary"><i class="fa-solid fa-gear me-1"></i>{{ __('library.settings') }}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- المحتوى --}}
    <div class="col-lg-9">
        @if (! $storageReady && $can['upload'])
            <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
                <i class="fa-brands fa-google-drive"></i>
                <div class="flex-grow-1">{{ __('library.drive.not_connected') }}</div>
                @if ($can['settings'])
                    <a href="{{ route('admin.library.settings') }}" class="btn btn-sm btn-warning">{{ __('library.drive.go_connect') }}</a>
                @endif
            </div>
        @endif

        <div class="card lib-drop" id="libDrop">
            @if ($can['upload'] && $storageReady)
                <div class="lib-drop-overlay"><i class="fa-solid fa-cloud-arrow-up me-2"></i>{{ __('library.drop_here') }}</div>
            @endif

            <div class="card-header border-bottom">
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
                    {{-- المسار --}}
                    <nav aria-label="breadcrumb" class="mb-0">
                        <ol class="breadcrumb mb-0">
                            <li class="breadcrumb-item"><a href="{{ route('admin.library.index') }}"><i class="fa-solid fa-house"></i> {{ __('library.root') }}</a></li>
                            @foreach ($breadcrumb as $crumb)
                                @if ($loop->last && ! $searching)
                                    <li class="breadcrumb-item active" aria-current="page">{{ $crumb->name }}</li>
                                @else
                                    <li class="breadcrumb-item"><a href="{{ route('admin.library.index', ['folder' => $crumb->id]) }}">{{ $crumb->name }}</a></li>
                                @endif
                            @endforeach
                            @if ($searching)
                                <li class="breadcrumb-item active">{{ __('library.search_results') }}</li>
                            @endif
                        </ol>
                    </nav>

                    <div class="d-flex flex-wrap gap-2">
                        @if ($can['folders'] && ! $searching)
                            <button type="button" class="btn btn-label-primary" data-folder-create><i class="fa-solid fa-folder-plus me-1"></i>{{ __('library.new_folder') }}</button>
                        @endif
                        @if ($can['upload'] && ! $searching)
                            <button type="button" class="btn btn-label-info" data-bs-toggle="modal" data-bs-target="#linkModal"><i class="fa-solid fa-link me-1"></i>{{ __('library.add_link') }}</button>
                            <button type="button" class="btn btn-primary" id="libUploadBtn" @disabled(! $storageReady)>
                                <i class="fa-solid fa-cloud-arrow-up me-1"></i>{{ __('library.upload') }}
                            </button>
                            <input type="file" id="libUploadInput" class="d-none" multiple accept="{{ collect(config('library.extensions'))->map(fn ($e) => '.' . $e)->implode(',') }}">
                        @endif
                        <div class="btn-group" role="group" aria-label="{{ __('library.view_mode') }}">
                            <button type="button" class="btn btn-label-secondary" data-view="list" title="{{ __('library.view_list') }}"><i class="fa-solid fa-list"></i></button>
                            <button type="button" class="btn btn-label-secondary" data-view="grid" title="{{ __('library.view_grid') }}"><i class="fa-solid fa-grip"></i></button>
                        </div>
                    </div>
                </div>

                {{-- البحث (بيدوّر في المكتبة كلها) والفلاتر في سطر لوحدهم. Select2 بياخد عرض الأب كله،
                     فكل قائمة جوّه div بعرض ثابت والبحث ياخد الباقي --}}
                <form action="{{ route('admin.library.index') }}" method="GET" class="lib-filters d-flex flex-wrap gap-2 align-items-center" data-no-confirm>
                    <div class="input-group lib-search">
                        <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('library.search_placeholder') }}" aria-label="{{ __('library.search_placeholder') }}">
                        <span class="input-group-text"><x-inputs.tip :text="__('library.help.search')" /></span>
                    </div>
                    <div class="lib-filter">
                        <select name="kind" class="form-select" onchange="this.form.submit()" aria-label="{{ __('library.fields.kind') }}">
                            <option value="">{{ __('library.kinds.all') }}</option>
                            @foreach (['pdf', 'word', 'excel', 'slides', 'image', 'zip', 'link'] as $kind)
                                <option value="{{ $kind }}" @selected(($filters['kind'] ?? '') === $kind)>{{ __('library.kinds.' . $kind) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($tags->isNotEmpty())
                        <div class="lib-filter">
                            <select name="tag" class="form-select" onchange="this.form.submit()" aria-label="{{ __('library.fields.tags') }}">
                                <option value="">{{ __('library.all_tags') }}</option>
                                @foreach ($tags as $tag)
                                    <option value="{{ $tag->id }}" @selected((string) ($filters['tag'] ?? '') === (string) $tag->id)>{{ $tag->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @if ($searching)
                        <a href="{{ route('admin.library.index', ['folder' => $currentId]) }}" class="btn btn-label-secondary"
                           data-bs-toggle="tooltip" title="{{ __('global.reset') }}" aria-label="{{ __('global.reset') }}">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    @endif
                </form>

                <div class="lib-uploads mt-3 d-none" id="libUploads"></div>
            </div>

            <div class="card-body pt-4">
                {{-- الفولدرات --}}
                @if ($folders->isNotEmpty())
                    <h6 class="text-body-secondary mb-3">{{ __('library.folders') }} <span class="badge bg-label-secondary">{{ $folders->count() }}</span></h6>
                    <div class="row g-3 mb-4">
                        @foreach ($folders as $sub)
                            <div class="col-sm-6 col-xl-4">
                                <div class="lib-folder">
                                    <i class="fa-solid fa-folder icon" style="color: {{ $sub->color ?: 'var(--bs-warning)' }}"></i>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.library.index', ['folder' => $sub->id]) }}" class="name d-block stretched-link" title="{{ $sub->name }}">{{ $sub->name }}</a>
                                        <small class="text-body-secondary">{{ trans_choice('library.files_count', $folderStats[$sub->id] ?? 0, ['count' => $folderStats[$sub->id] ?? 0]) }}</small>
                                    </div>
                                    @if ($can['folders'])
                                        <div class="dropdown actions">
                                            <button class="btn btn-sm btn-icon btn-text-secondary rounded-pill" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('global.actions') }}"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><button type="button" class="dropdown-item" data-folder-edit="{{ json_encode(['id' => $sub->id, 'name' => $sub->name, 'color' => $sub->color, 'description' => $sub->description]) }}"><i class="fa-solid fa-pen fa-fw me-1"></i>{{ __('library.rename') }}</button></li>
                                                <li><button type="button" class="dropdown-item" data-folder-move="{{ $sub->id }}"><i class="fa-solid fa-arrows-up-down-left-right fa-fw me-1"></i>{{ __('library.move') }}</button></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><button type="button" class="dropdown-item text-danger" data-folder-delete="{{ $sub->id }}" data-name="{{ $sub->name }}"><i class="fa-solid fa-trash fa-fw me-1"></i>{{ __('global.delete') }}</button></li>
                                            </ul>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- الملفات --}}
                @if ($files->isNotEmpty())
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h6 class="text-body-secondary mb-0">{{ __('library.files') }} <span class="badge bg-label-secondary">{{ $files->total() }}</span></h6>
                        <div class="d-flex align-items-center gap-2">
                            <label for="libSort" class="small text-body-secondary mb-0">{{ __('library.sort_by') }}</label>
                            <select id="libSort" class="form-select form-select-sm w-auto" onchange="window.location = this.value">
                                @foreach (['name|asc' => 'name_asc', 'name|desc' => 'name_desc', 'updated_at|desc' => 'newest', 'updated_at|asc' => 'oldest', 'size|desc' => 'largest', 'size|asc' => 'smallest'] as $value => $label)
                                    @php [$s, $d] = explode('|', $value); @endphp
                                    <option value="{{ $here(['sort' => $s, 'dir' => $d, 'page' => null]) }}" @selected(($filters['sort'] ?? 'name') === $s && ($filters['dir'] ?? 'asc') === $d)>{{ __('library.sorts.' . $label) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if ($selectable)
                        <div class="lib-bulk alert alert-primary d-none align-items-center flex-wrap gap-2 py-2" id="libBulk">
                            <strong class="me-2"><span id="libBulkCount">0</span> {{ __('library.selected') }}</strong>
                            @if ($can['update'])
                                <button type="button" class="btn btn-sm btn-primary" data-bulk-move><i class="fa-solid fa-arrows-up-down-left-right me-1"></i>{{ __('library.move') }}</button>
                            @endif
                            @if ($can['delete'])
                                <button type="button" class="btn btn-sm btn-danger" data-bulk-delete><i class="fa-solid fa-trash me-1"></i>{{ __('library.to_trash') }}</button>
                            @endif
                            <button type="button" class="btn btn-sm btn-label-secondary ms-auto" data-bulk-clear>{{ __('global.cancel') }}</button>
                        </div>
                    @endif

                    {{-- عرض القائمة --}}
                    <div class="table-responsive lib-view" data-mode="list">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    @if ($selectable)
                                        <th style="width: 2rem;"><input type="checkbox" class="form-check-input" id="libCheckAll" aria-label="{{ __('global.select_all') }}"></th>
                                    @endif
                                    <th>{{ __('library.fields.name') }}</th>
                                    @if ($searching)
                                        <th>{{ __('library.fields.folder') }}</th>
                                    @endif
                                    <th>{{ __('library.fields.size') }}</th>
                                    <th>{{ __('library.fields.updated_at') }}</th>
                                    <th>{{ __('library.fields.uploaded_by') }}</th>
                                    <th class="text-end">{{ __('global.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($files as $file)
                                    <tr>
                                        @if ($selectable)
                                            <td><input type="checkbox" class="form-check-input lib-check" value="{{ $file->id }}" aria-label="{{ $file->name }}"></td>
                                        @endif
                                        <td>
                                            <div class="d-flex align-items-start gap-2">
                                                <i class="{{ $file->icon() }} fa-lg mt-1"></i>
                                                <div>
                                                    <span class="lib-file-name" data-details="{{ $file->id }}" role="button" tabindex="0">{{ $file->name }}</span>
                                                    @if ($file->tags->isNotEmpty())
                                                        <div>@foreach ($file->tags as $tag)<span class="lib-tag me-1">{{ $tag->name }}</span>@endforeach</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        @if ($searching)
                                            <td>
                                                <a href="{{ route('admin.library.index', ['folder' => $file->folder_id]) }}" class="text-body-secondary small">
                                                    <i class="fa-solid fa-folder me-1"></i>{{ $file->folder?->name ?? __('library.root') }}
                                                </a>
                                            </td>
                                        @endif
                                        <td class="text-nowrap small">{{ $file->isLink() ? __('library.link') : $file->humanSize() }}</td>
                                        <td class="text-nowrap small" title="{{ $file->updated_at?->format('Y-m-d H:i') }}">{{ $file->updated_at?->format('Y-m-d') }}</td>
                                        <td class="small">{{ $file->uploader?->name ?? '—' }}</td>
                                        <td class="text-end text-nowrap">
                                            @include('admin.library.partials.file-actions', ['file' => $file])
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- عرض الشبكة --}}
                    <div class="row g-3 lib-view d-none" data-mode="grid">
                        @foreach ($files as $file)
                            <div class="col-6 col-md-4 col-xl-3">
                                <div class="lib-tile">
                                    @if ($selectable)
                                        <div class="form-check"><input type="checkbox" class="form-check-input lib-check" value="{{ $file->id }}" aria-label="{{ $file->name }}"></div>
                                    @endif
                                    <div class="icon"><i class="{{ $file->icon() }}"></i></div>
                                    <span class="lib-file-name" data-details="{{ $file->id }}" role="button" tabindex="0" title="{{ $file->name }}">{{ $file->name }}</span>
                                    <div class="small text-body-secondary mt-1">{{ $file->isLink() ? __('library.link') : $file->humanSize() }} · {{ $file->updated_at?->format('Y-m-d') }}</div>
                                    <div class="mt-2">@include('admin.library.partials.file-actions', ['file' => $file])</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-4 d-flex justify-content-center">{{ $files->links() }}</div>
                @endif

                @if ($files->isEmpty() && $folders->isEmpty())
                    <div class="lib-empty">
                        <i class="fa-solid {{ $searching ? 'fa-magnifying-glass' : 'fa-folder-open' }} d-block"></i>
                        <h5>{{ $searching ? __('library.empty_search') : __('library.empty_folder') }}</h5>
                        @if (! $searching && $can['upload'] && $storageReady)
                            <p class="mb-0">{{ __('library.empty_hint') }}</p>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- قواعد درايف: الرفع والتعديل من هنا بس، ومفيش مزامنة من درايف --}}
        @if (config('library.driver') === 'google')
            <div class="alert alert-warning d-flex gap-2 small mt-4 mb-0" role="alert">
                <i class="fa-brands fa-google-drive mt-1"></i>
                <div>
                    <strong>{{ __('library.drive.manual_title') }}</strong>
                    <div class="mt-1">{{ __('library.drive.manual_warning', ['folder' => config('library.google.root_folder')]) }}</div>
                    @if (admin_can('dashboard_show'))
                        <a href="{{ route('admin.system-guide') }}#sec-library-drive-rules" class="alert-link d-inline-block mt-1">{{ __('library.drive.manual_more') }}</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>

@include('admin.library.partials.modals', ['folderOptions' => $folderOptions, 'currentId' => $currentId])

{{-- لوحة التفاصيل --}}
<div class="offcanvas offcanvas-end" tabindex="-1" id="libDetails" aria-labelledby="libDetailsTitle" style="width: min(32rem, 100vw);">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title" id="libDetailsTitle">{{ __('library.details') }}</h5>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="{{ __('global.close') }}"></button>
    </div>
    <div class="offcanvas-body" id="libDetailsBody">
        <div class="text-center py-5"><span class="spinner-border text-primary" role="status"></span></div>
    </div>
</div>

@include('admin.library.partials.script', ['currentId' => $currentId, 'can' => $can])
@endsection
