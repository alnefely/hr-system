{{-- نوافذ شاشة المكتبة — الإرسال كله بـ fetch من partials/script (data-no-confirm) --}}

{{-- فولدر جديد / تعديل --}}
<div class="modal fade" id="folderModal" tabindex="-1" aria-labelledby="folderModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="folderForm" data-no-confirm novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="folderModalTitle" data-create="{{ __('library.new_folder') }}" data-edit="{{ __('library.edit_folder') }}">{{ __('library.new_folder') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('global.close') }}"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <input type="hidden" name="parent_id" value="{{ $currentId }}">
                <div class="mb-3">
                    <label for="folderName" class="form-label">{{ __('library.fields.folder_name') }} <span class="text-danger">*</span> <x-inputs.tip :text="__('library.help.folder_name')" /></label>
                    <input type="text" class="form-control" id="folderName" name="name" maxlength="150" required>
                </div>
                <div class="mb-3">
                    <label class="form-label d-block">{{ __('library.fields.color') }}</label>
                    <div class="d-flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('library.fields.color') }}">
                        @foreach (['' => 'var(--bs-warning)', '#7367f0' => '#7367f0', '#28c76f' => '#28c76f', '#00bad1' => '#00bad1', '#ff4c51' => '#ff4c51', '#ff9f43' => '#ff9f43', '#808390' => '#808390'] as $value => $swatch)
                            <label class="m-0" title="{{ $value ?: __('library.default_color') }}">
                                <input type="radio" class="btn-check" name="color" value="{{ $value }}" @checked($value === '')>
                                <span class="btn btn-sm btn-outline-secondary px-2"><i class="fa-solid fa-folder" style="color: {{ $swatch }}"></i></span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label for="folderDescription" class="form-label">{{ __('library.fields.description') }} <small class="text-body-secondary">({{ __('global.optional') }})</small></label>
                    <textarea class="form-control" id="folderDescription" name="description" rows="2" maxlength="500"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('global.cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('global.save') }}</button>
            </div>
        </form>
    </div>
</div>

{{-- نقل ملفات أو فولدر --}}
<div class="modal fade" id="moveModal" tabindex="-1" aria-labelledby="moveModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="moveForm" data-no-confirm>
            <div class="modal-header">
                <h5 class="modal-title" id="moveModalTitle">{{ __('library.move_to') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('global.close') }}"></button>
            </div>
            <div class="modal-body">
                <label for="moveTarget" class="form-label">{{ __('library.target_folder') }}</label>
                <select class="form-select" id="moveTarget" name="target">
                    <option value="">{{ __('library.root') }}</option>
                    @foreach ($folderOptions as $option)
                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('global.cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('library.move') }}</button>
            </div>
        </form>
    </div>
</div>

{{-- إضافة رابط --}}
@if (admin_can('library_upload'))
<div class="modal fade" id="linkModal" tabindex="-1" aria-labelledby="linkModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="linkForm" data-no-confirm novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="linkModalTitle">{{ __('library.add_link') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('global.close') }}"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="folder_id" value="{{ $currentId }}">
                <p class="small text-body-secondary">{{ __('library.help.link') }}</p>
                <div class="mb-3">
                    <label for="linkName" class="form-label">{{ __('library.fields.name') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="linkName" name="name" maxlength="250" required>
                </div>
                <div class="mb-3">
                    <label for="linkUrl" class="form-label">{{ __('library.fields.external_url') }} <span class="text-danger">*</span></label>
                    <input type="url" class="form-control" id="linkUrl" name="external_url" dir="ltr" placeholder="https://docs.google.com/..." required>
                </div>
                <div class="mb-3">
                    <label for="linkTags" class="form-label">{{ __('library.fields.tags') }} <x-inputs.tip :text="__('library.help.tags')" /></label>
                    <input type="text" class="form-control" id="linkTags" name="tags" maxlength="500">
                </div>
                <div>
                    <label for="linkDescription" class="form-label">{{ __('library.fields.description') }} <small class="text-body-secondary">({{ __('global.optional') }})</small></label>
                    <textarea class="form-control" id="linkDescription" name="description" rows="2" maxlength="2000"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('global.cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('global.save') }}</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- المعاينة --}}
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-truncate" id="previewModalTitle">{{ __('library.preview') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('global.close') }}"></button>
            </div>
            <div class="modal-body" id="previewBody"></div>
        </div>
    </div>
</div>
