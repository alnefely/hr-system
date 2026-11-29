@extends('layouts.admin.app')
@section('title', __('library.trash'))

@section('content')
@include('admin.library.partials.styles')
@php
    $canRestore = admin_can('library_restore');
    $canForce = admin_can('library_force_delete');
@endphp

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom">
        <h4 class="card-title mb-0 text-danger"><i class="fa-solid fa-trash me-2"></i>{{ __('library.trash') }} <x-inputs.tip :text="__('library.help.trash', ['days' => $trashDays])" /></h4>
        <div class="d-flex gap-2 flex-wrap">
            <form action="{{ route('admin.library.trash') }}" method="GET" class="d-flex gap-2" data-no-confirm>
                <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('library.search_placeholder') }}" aria-label="{{ __('global.search') }}">
            </form>
            <a href="{{ route('admin.library.index') }}" class="btn btn-label-secondary">
                <i class="fa-solid fa-arrow-right icon-back me-1" aria-hidden="true"></i> {{ __('library.back') }}
            </a>
        </div>
    </div>

    <div class="card-body pt-4">
        <div class="alert alert-info small"><i class="fa-solid fa-circle-info me-1"></i>{{ __('library.trash_note', ['days' => $trashDays]) }}</div>

        @if ($files->isEmpty())
            <div class="lib-empty">
                <i class="fa-solid fa-trash-can d-block"></i>
                <h5>{{ __('library.trash_empty') }}</h5>
            </div>
        @else
            {{-- الأزرار الجماعية بتبعت الفورمين دول بالـ ids المختارة (تأكيد تلقائي من confirm-submit) --}}
            <form id="trashRestore" action="{{ route('admin.library.trash.restore') }}" method="POST" data-confirm-text="{{ __('library.confirm_restore') }}">@csrf</form>
            <form id="trashDestroy" action="{{ route('admin.library.trash.destroy') }}" method="POST" data-confirm-text="{{ __('library.confirm_force_delete') }}" data-confirm-class="btn-danger">@csrf @method('DELETE')</form>

            <div class="d-flex flex-wrap gap-2 mb-3">
                @if ($canRestore)
                    <button type="submit" form="trashRestore" class="btn btn-sm btn-success" data-needs-selection disabled><i class="fa-solid fa-rotate-left me-1"></i>{{ __('library.restore_selected') }}</button>
                @endif
                @if ($canForce)
                    <button type="submit" form="trashDestroy" class="btn btn-sm btn-danger" data-needs-selection disabled><i class="fa-solid fa-trash-can me-1"></i>{{ __('library.force_delete_selected') }}</button>
                @endif
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th style="width: 2rem;"><input type="checkbox" class="form-check-input" id="trashAll" aria-label="{{ __('global.select_all') }}"></th>
                            <th>{{ __('library.fields.name') }}</th>
                            <th>{{ __('library.fields.folder') }}</th>
                            <th>{{ __('library.fields.size') }}</th>
                            <th>{{ __('library.fields.deleted_at') }}</th>
                            <th>{{ __('library.fields.purge_at') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($files as $file)
                            <tr>
                                <td><input type="checkbox" class="form-check-input trash-check" value="{{ $file->id }}" aria-label="{{ $file->name }}"></td>
                                <td><i class="{{ $file->icon() }} me-2"></i>{{ $file->name }}</td>
                                <td class="small">{{ $file->folder?->name ?? __('library.root') }}</td>
                                <td class="small text-nowrap">{{ $file->isLink() ? __('library.link') : $file->humanSize() }}</td>
                                <td class="small text-nowrap">{{ $file->deleted_at?->format('Y-m-d H:i') }}</td>
                                <td class="small text-nowrap text-danger">{{ $file->deleted_at?->copy()->addDays($trashDays)->format('Y-m-d') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4 d-flex justify-content-center">{{ $files->links() }}</div>
        @endif
    </div>
</div>

@push('js')
<script>
(function () {
    const checks = () => [...document.querySelectorAll('.trash-check')];
    function sync() {
        const ids = checks().filter((c) => c.checked).map((c) => c.value);
        document.querySelectorAll('[data-needs-selection]').forEach((b) => (b.disabled = ids.length === 0));
        ['trashRestore', 'trashDestroy'].forEach((id) => {
            const form = document.getElementById(id);
            if (!form) return;
            form.querySelectorAll('input[name="ids[]"]').forEach((i) => i.remove());
            ids.forEach((v) => form.insertAdjacentHTML('beforeend', '<input type="hidden" name="ids[]" value="' + parseInt(v, 10) + '">'));
        });
    }
    checks().forEach((c) => c.addEventListener('change', sync));
    document.getElementById('trashAll')?.addEventListener('change', function () { checks().forEach((c) => (c.checked = this.checked)); sync(); });
})();
</script>
@endpush
@endsection
