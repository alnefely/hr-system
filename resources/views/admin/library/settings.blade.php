@extends('layouts.admin.app')
@section('title', __('library.settings'))

@section('content')
<div class="row g-4">
    {{-- الربط بجوجل درايف --}}
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom">
                <h5 class="card-title mb-0"><i class="fa-brands fa-google-drive me-2 text-success"></i>{{ __('library.drive.title') }} <x-inputs.tip :text="__('library.help.drive')" /></h5>
                <a href="{{ route('admin.library.index') }}" class="btn btn-sm btn-label-secondary">
                    <i class="fa-solid fa-arrow-right icon-back me-1" aria-hidden="true"></i> {{ __('library.back') }}
                </a>
            </div>
            <div class="card-body pt-4">
                @if ($driver !== 'google')
                    <div class="alert alert-info">
                        <i class="fa-solid fa-hard-drive me-1"></i>{{ __('library.drive.local_mode') }}
                    </div>
                @endif

                @if (! $configured)
                    <div class="alert alert-warning">
                        <strong>{{ __('library.drive.not_configured') }}</strong>
                        <div class="small mt-1">{{ __('library.drive.env_hint') }}</div>
                        <pre class="small mb-0 mt-2" dir="ltr">LIBRARY_DRIVER=google
GOOGLE_DRIVE_CLIENT_ID=...
GOOGLE_DRIVE_CLIENT_SECRET=...
GOOGLE_DRIVE_REDIRECT_URI={{ $redirectUri }}</pre>
                    </div>
                @endif

                <dl class="row mb-4">
                    <dt class="col-sm-4">{{ __('library.drive.status') }}</dt>
                    <dd class="col-sm-8">
                        @if ($connected)
                            <span class="badge bg-label-success"><i class="fa-solid fa-circle-check me-1"></i>{{ __('library.drive.connected') }}</span>
                        @else
                            <span class="badge bg-label-danger"><i class="fa-solid fa-circle-xmark me-1"></i>{{ __('library.drive.not_connected_short') }}</span>
                        @endif
                    </dd>

                    @if ($connection?->email)
                        <dt class="col-sm-4">{{ __('library.drive.account') }}</dt>
                        <dd class="col-sm-8" dir="ltr">{{ $connection->email }}</dd>
                    @endif

                    @if ($connection?->connected_at)
                        <dt class="col-sm-4">{{ __('library.drive.connected_at') }}</dt>
                        <dd class="col-sm-8">{{ $connection->connected_at->format('Y-m-d H:i') }} · {{ $connection->connector?->name ?? '—' }}</dd>
                    @endif

                    <dt class="col-sm-4">{{ __('library.drive.folder') }}</dt>
                    <dd class="col-sm-8" dir="ltr">{{ config('library.google.root_folder') }}</dd>

                    <dt class="col-sm-4">{{ __('library.drive.redirect') }} <x-inputs.tip :text="__('library.help.redirect')" /></dt>
                    <dd class="col-sm-8"><code dir="ltr" class="text-break">{{ $redirectUri }}</code></dd>
                </dl>

                @if ($connection?->last_error)
                    <div class="alert alert-danger small">
                        <strong>{{ __('library.drive.last_error') }}</strong> ({{ $connection->last_error_at?->format('Y-m-d H:i') }})
                        <div class="mt-1 text-break" dir="ltr">{{ $connection->last_error }}</div>
                    </div>
                @endif

                <div class="d-flex flex-wrap gap-2">
                    @if ($configured)
                        <a href="{{ route('admin.library.drive.connect') }}" class="btn btn-success">
                            <i class="fa-brands fa-google me-1"></i>{{ $connected ? __('library.drive.reconnect') : __('library.drive.connect') }}
                        </a>
                    @endif
                    @if ($connected)
                        <form action="{{ route('admin.library.drive.disconnect') }}" method="POST" data-confirm-text="{{ __('library.drive.confirm_disconnect') }}" data-confirm-class="btn-danger">
                            @csrf
                            <button type="submit" class="btn btn-label-danger"><i class="fa-solid fa-link-slash me-1"></i>{{ __('library.drive.disconnect') }}</button>
                        </form>
                    @endif
                </div>

                <p class="small text-body-secondary mt-3 mb-3">{{ __('library.drive.privacy_note') }}</p>

                <div class="alert alert-warning small mb-0">
                    <strong><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('library.drive.manual_title') }}</strong>
                    <div class="mt-1">{{ __('library.drive.manual_warning', ['folder' => config('library.google.root_folder')]) }}</div>
                    @if (admin_can('dashboard_show'))
                        <a href="{{ route('admin.system-guide') }}#sec-library-drive-rules" class="alert-link d-inline-block mt-1">{{ __('library.drive.manual_more') }}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- الأرقام والحدود --}}
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header border-bottom"><h5 class="card-title mb-0"><i class="fa-solid fa-chart-simple me-2 text-primary"></i>{{ __('library.stats.title') }}</h5></div>
            <div class="card-body pt-4">
                <div class="row g-3 text-center">
                    <div class="col-6"><div class="h4 mb-0">{{ number_format($stats['files']) }}</div><small class="text-body-secondary">{{ __('library.stats.files') }}</small></div>
                    <div class="col-6"><div class="h4 mb-0">{{ number_format($stats['folders']) }}</div><small class="text-body-secondary">{{ __('library.stats.folders') }}</small></div>
                    <div class="col-6"><div class="h4 mb-0">{{ \App\Models\LibraryFile::formatBytes($stats['size']) }}</div><small class="text-body-secondary">{{ __('library.stats.size') }}</small></div>
                    <div class="col-6"><div class="h4 mb-0">{{ number_format($stats['trashed']) }}</div><small class="text-body-secondary">{{ __('library.stats.trashed') }}</small></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header border-bottom"><h5 class="card-title mb-0"><i class="fa-solid fa-sliders me-2 text-primary"></i>{{ __('library.limits.title') }} <x-inputs.tip :text="__('library.help.limits')" /></h5></div>
            <div class="card-body pt-4">
                <dl class="row small mb-0">
                    <dt class="col-6">{{ __('library.limits.max_size') }}</dt><dd class="col-6" dir="ltr">{{ \App\Models\LibraryFile::formatBytes((int) config('library.max_kb') * 1024) }}</dd>
                    <dt class="col-6">{{ __('library.limits.max_files') }}</dt><dd class="col-6">{{ config('library.max_files') }}</dd>
                    <dt class="col-6">{{ __('library.limits.trash_days') }}</dt><dd class="col-6">{{ trans_choice('library.days', (int) config('library.trash_days'), ['count' => (int) config('library.trash_days')]) }}</dd>
                    <dt class="col-12 mt-2">{{ __('library.limits.extensions') }}</dt>
                    <dd class="col-12" dir="ltr">@foreach (config('library.extensions') as $ext)<span class="lib-tag me-1">.{{ $ext }}</span>@endforeach</dd>
                </dl>
            </div>
        </div>
    </div>
</div>
@include('admin.library.partials.styles')
@endsection
