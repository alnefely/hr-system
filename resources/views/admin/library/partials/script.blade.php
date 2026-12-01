{{--
    سلوك شاشة المكتبة. كل العمليات بـ fetch وبعدها الصفحة بتتحدّث — الرسالة
    بتتحفظ flash في السيرفر فبتظهر بعد التحديث بنفس شكل باقي الشاشات.
--}}
@push('js')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const T = @json(__('library.js'));
    const routes = {
        folders: @json(route('admin.library.folders.store')),
        files: @json(route('admin.library.files.store')),
        links: @json(route('admin.library.links.store')),
        move: @json(route('admin.library.files.move')),
        destroy: @json(route('admin.library.files.destroy')),
        base: @json(url('admin/library')),
    };
    const currentFolder = @json($currentId);
    const maxBytes = {{ (int) config('library.max_kb') * 1024 }};
    const maxFiles = {{ (int) config('library.max_files') }};
    const allowed = @json(config('library.extensions'));

    // ------------------------------------------------------------------
    //  مساعدات
    // ------------------------------------------------------------------
    function request(url, method, body) {
        const isForm = body instanceof FormData;
        if (method !== 'GET' && method !== 'POST') {
            if (!isForm) { body = Object.assign({}, body, { _method: method }); }
            else { body.append('_method', method); }
            method = 'POST';
        }
        return fetch(url, {
            method,
            headers: Object.assign({ 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, isForm ? {} : { 'Content-Type': 'application/json' }),
            body: isForm ? body : JSON.stringify(body || {}),
        }).then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { throw new Error(firstError(data) || T.failed); }
            return data;
        });
    }

    function firstError(data) {
        if (data && data.errors) { const k = Object.keys(data.errors)[0]; return data.errors[k][0]; }
        return data && data.message;
    }

    function fail(message) { sweetAlert2('error', message || T.failed, 'danger'); }

    function confirmBox(text, danger) {
        return Swal.fire({
            title: T.confirm_title, text, icon: 'warning', showCancelButton: true,
            confirmButtonText: T.confirm_yes, cancelButtonText: T.cancel,
            customClass: { confirmButton: 'btn ' + (danger ? 'btn-danger' : 'btn-primary') + ' me-2', cancelButton: 'btn btn-label-secondary' },
            buttonsStyling: false,
        }).then((r) => r.isConfirmed);
    }

    const reload = () => window.location.reload();
    const modal = (id) => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));

    // ------------------------------------------------------------------
    //  شكل العرض (قائمة / شبكة) — بيتفتكر لكل مستخدم في المتصفح
    // ------------------------------------------------------------------
    function setView(mode) {
        document.querySelectorAll('.lib-view').forEach((el) => el.classList.toggle('d-none', el.dataset.mode !== mode));
        document.querySelectorAll('[data-view]').forEach((b) => b.classList.toggle('active', b.dataset.view === mode));
        try { localStorage.setItem('library.view', mode); } catch (e) {}
    }
    let savedView = 'list';
    try { savedView = localStorage.getItem('library.view') || 'list'; } catch (e) {}
    setView(savedView === 'grid' ? 'grid' : 'list');
    document.querySelectorAll('[data-view]').forEach((b) => b.addEventListener('click', () => setView(b.dataset.view)));

    // ------------------------------------------------------------------
    //  الاختيار المتعدد
    // ------------------------------------------------------------------
    const bulk = document.getElementById('libBulk');
    function selectedIds() {
        return [...new Set([...document.querySelectorAll('.lib-check:checked')].map((c) => parseInt(c.value, 10)))];
    }
    function syncChecks(source) {
        // نفس الملف ظاهر في القائمة والشبكة — الاتنين يمشوا مع بعض
        if (source) document.querySelectorAll('.lib-check[value="' + source.value + '"]').forEach((c) => (c.checked = source.checked));
        const ids = selectedIds();
        if (bulk) {
            bulk.classList.toggle('d-none', ids.length === 0);
            bulk.classList.toggle('d-flex', ids.length > 0);
            document.getElementById('libBulkCount').textContent = ids.length;
        }
    }
    document.querySelectorAll('.lib-check').forEach((c) => c.addEventListener('change', () => syncChecks(c)));
    document.getElementById('libCheckAll')?.addEventListener('change', function () {
        document.querySelectorAll('.lib-check').forEach((c) => (c.checked = this.checked));
        syncChecks();
    });
    document.querySelector('[data-bulk-clear]')?.addEventListener('click', () => {
        document.querySelectorAll('.lib-check, #libCheckAll').forEach((c) => (c.checked = false));
        syncChecks();
    });
    document.querySelector('[data-bulk-delete]')?.addEventListener('click', async () => {
        const ids = selectedIds();
        if (!ids.length || !(await confirmBox(T.confirm_trash.replace(':count', ids.length), true))) return;
        request(routes.destroy, 'DELETE', { ids }).then(reload).catch((e) => fail(e.message));
    });

    // ------------------------------------------------------------------
    //  النقل (ملفات أو فولدر)
    // ------------------------------------------------------------------
    let moving = null;
    const moveTarget = document.getElementById('moveTarget');
    function openMove(target) {
        moving = target;
        [...moveTarget.options].forEach((o) => {
            // الفولدر مايتنقلش جوّه نفسه (السيرفر بيمنع اللي تحته كمان)
            o.disabled = target.type === 'folder' && o.value === String(target.id);
        });
        moveTarget.value = currentFolder ? String(currentFolder) : '';
        modal('moveModal').show();
    }
    document.querySelector('[data-bulk-move]')?.addEventListener('click', () => {
        const ids = selectedIds();
        if (ids.length) openMove({ type: 'files', ids });
    });
    document.querySelectorAll('[data-folder-move]').forEach((b) => b.addEventListener('click', () => openMove({ type: 'folder', id: parseInt(b.dataset.folderMove, 10) })));
    document.getElementById('moveForm')?.addEventListener('submit', (e) => {
        e.preventDefault();
        if (!moving) return;
        const target = moveTarget.value ? parseInt(moveTarget.value, 10) : null;
        const call = moving.type === 'folder'
            ? request(routes.base + '/folders/' + moving.id + '/move', 'POST', { parent_id: target })
            : request(routes.move, 'POST', { ids: moving.ids, folder_id: target });
        call.then(reload).catch((err) => fail(err.message));
    });

    // ------------------------------------------------------------------
    //  الفولدرات
    // ------------------------------------------------------------------
    const folderForm = document.getElementById('folderForm');
    function openFolder(data) {
        folderForm.reset();
        folderForm.elements.id.value = data ? data.id : '';
        folderForm.elements.name.value = data ? data.name : '';
        folderForm.elements.description.value = data ? (data.description || '') : '';
        const color = (data && data.color) || '';
        folderForm.querySelectorAll('input[name="color"]').forEach((r) => (r.checked = r.value === color));
        const title = document.getElementById('folderModalTitle');
        title.textContent = data ? title.dataset.edit : title.dataset.create;
        modal('folderModal').show();
        setTimeout(() => folderForm.elements.name.focus(), 300);
    }
    document.querySelector('[data-folder-create]')?.addEventListener('click', () => openFolder(null));
    document.querySelectorAll('[data-folder-edit]').forEach((b) => b.addEventListener('click', () => openFolder(JSON.parse(b.dataset.folderEdit))));
    folderForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        const f = folderForm.elements;
        const body = { name: f.name.value, description: f.description.value, color: (folderForm.querySelector('input[name="color"]:checked') || {}).value || null };
        const call = f.id.value
            ? request(routes.base + '/folders/' + f.id.value, 'PUT', body)
            : request(routes.folders, 'POST', Object.assign(body, { parent_id: f.parent_id.value || null }));
        call.then(reload).catch((err) => fail(err.message));
    });
    document.querySelectorAll('[data-folder-delete]').forEach((b) => b.addEventListener('click', async () => {
        if (!(await confirmBox(T.confirm_folder_delete.replace(':name', b.dataset.name), true))) return;
        request(routes.base + '/folders/' + b.dataset.folderDelete, 'DELETE', {}).then(reload).catch((e) => fail(e.message));
    }));

    // ------------------------------------------------------------------
    //  الروابط
    // ------------------------------------------------------------------
    document.getElementById('linkForm')?.addEventListener('submit', function (e) {
        e.preventDefault();
        request(routes.links, 'POST', Object.fromEntries(new FormData(this))).then(reload).catch((err) => fail(err.message));
    });

    // ------------------------------------------------------------------
    //  الرفع (زرار + سحب وإفلات) — كل ملف لوحده عشان شريط التقدم
    // ------------------------------------------------------------------
    const uploadInput = document.getElementById('libUploadInput');
    const uploads = document.getElementById('libUploads');
    document.getElementById('libUploadBtn')?.addEventListener('click', () => uploadInput.click());
    uploadInput?.addEventListener('change', () => { startUploads([...uploadInput.files]); uploadInput.value = ''; });

    const drop = document.getElementById('libDrop');
    if (drop && drop.querySelector('.lib-drop-overlay')) {
        let depth = 0;
        drop.addEventListener('dragenter', (e) => { if (hasFiles(e)) { e.preventDefault(); depth++; drop.classList.add('dragging'); } });
        drop.addEventListener('dragover', (e) => { if (hasFiles(e)) e.preventDefault(); });
        drop.addEventListener('dragleave', () => { if (--depth <= 0) { depth = 0; drop.classList.remove('dragging'); } });
        drop.addEventListener('drop', (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault(); depth = 0; drop.classList.remove('dragging');
            startUploads([...e.dataTransfer.files]);
        });
    }
    function hasFiles(e) { return e.dataTransfer && [...e.dataTransfer.types].includes('Files'); }

    function startUploads(files) {
        if (!files.length) return;
        if (files.length > maxFiles) { fail(T.too_many.replace(':max', maxFiles)); return; }

        const rejected = files.filter((f) => !allowed.includes((f.name.split('.').pop() || '').toLowerCase()) || f.size > maxBytes);
        if (rejected.length) {
            fail(T.rejected.replace(':names', rejected.map((f) => f.name).join('، ')).replace(':size', Math.round(maxBytes / 1048576)));
            files = files.filter((f) => !rejected.includes(f));
            if (!files.length) return;
        }

        uploads.classList.remove('d-none');
        let failed = 0;
        const run = files.reduce((chain, file) => chain.then(() => uploadOne(file).catch(() => { failed++; })), Promise.resolve());
        run.then(() => { if (failed < files.length) setTimeout(reload, 400); });
    }

    function uploadOne(file) {
        const row = document.createElement('div');
        row.className = 'mb-2';
        row.innerHTML = '<div class="d-flex justify-content-between small mb-1"><span class="text-truncate me-2"></span><span class="pct">0%</span></div><div class="progress"><div class="progress-bar" role="progressbar" style="width:0%"></div></div>';
        row.querySelector('.text-truncate').textContent = file.name;
        uploads.appendChild(row);
        const bar = row.querySelector('.progress-bar');
        const pct = row.querySelector('.pct');

        return new Promise((resolve, reject) => {
            const data = new FormData();
            data.append('files[]', file);
            if (currentFolder) data.append('folder_id', currentFolder);

            const xhr = new XMLHttpRequest();
            xhr.open('POST', routes.files);
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.upload.onprogress = (e) => {
                if (!e.lengthComputable) return;
                // آخر ١٠٪ = السيرفر بيرفع لدرايف
                const p = Math.round((e.loaded / e.total) * 90);
                bar.style.width = p + '%'; pct.textContent = p + '%';
            };
            xhr.onload = () => {
                let res = {};
                try { res = JSON.parse(xhr.responseText); } catch (e) {}
                if (xhr.status >= 200 && xhr.status < 300) {
                    bar.style.width = '100%'; bar.classList.add('bg-success'); pct.textContent = '✓';
                    resolve(res);
                } else {
                    bar.style.width = '100%'; bar.classList.add('bg-danger'); pct.textContent = '✗';
                    const msg = firstError(res) || T.failed;
                    row.insertAdjacentHTML('beforeend', '<div class="small text-danger mt-1"></div>');
                    row.lastElementChild.textContent = msg;
                    reject(new Error(msg));
                }
            };
            xhr.onerror = () => { bar.classList.add('bg-danger'); pct.textContent = '✗'; reject(new Error(T.failed)); };
            xhr.send(data);
        });
    }

    // ------------------------------------------------------------------
    //  المعاينة
    // ------------------------------------------------------------------
    function openPreview(url, kind, name) {
        const body = document.getElementById('previewBody');
        body.innerHTML = '';
        if (kind === 'image') {
            const img = document.createElement('img');
            img.className = 'lib-preview-img'; img.src = url; img.alt = name;
            body.appendChild(img);
        } else {
            const frame = document.createElement('iframe');
            frame.className = 'lib-preview-frame'; frame.src = url; frame.title = name;
            body.appendChild(frame);
        }
        document.getElementById('previewModalTitle').textContent = name;
        modal('previewModal').show();
    }
    document.getElementById('previewModal')?.addEventListener('hidden.bs.modal', () => { document.getElementById('previewBody').innerHTML = ''; });

    // ------------------------------------------------------------------
    //  لوحة التفاصيل
    // ------------------------------------------------------------------
    const detailsEl = document.getElementById('libDetails');
    const detailsBody = document.getElementById('libDetailsBody');
    function openDetails(id, allVersions) {
        detailsBody.innerHTML = '<div class="text-center py-5"><span class="spinner-border text-primary" role="status"></span></div>';
        bootstrap.Offcanvas.getOrCreateInstance(detailsEl).show();
        fetch(routes.base + '/files/' + id + (allVersions ? '?all_versions=1' : ''), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => { if (!r.ok) throw new Error(T.failed); return r.text(); })
            .then((html) => {
                detailsBody.innerHTML = html;
                detailsBody.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
            })
            .catch((e) => { detailsBody.innerHTML = '<div class="alert alert-danger"></div>'; detailsBody.firstChild.textContent = e.message; });
    }

    // أحداث على مستوى الصفحة (تشمل المحتوى اللي بيتحمّل في لوحة التفاصيل)
    document.addEventListener('click', async (e) => {
        const details = e.target.closest('[data-details]');
        if (details) { openDetails(details.dataset.details, details.hasAttribute('data-all-versions')); return; }

        const preview = e.target.closest('[data-preview]');
        if (preview) { openPreview(preview.dataset.preview, preview.dataset.kind, preview.dataset.name); return; }

        const trash = e.target.closest('[data-file-trash]');
        if (trash) {
            if (!(await confirmBox(T.confirm_trash.replace(':count', 1), true))) return;
            request(routes.destroy, 'DELETE', { ids: [parseInt(trash.dataset.fileTrash, 10)] }).then(reload).catch((err) => fail(err.message));
            return;
        }

        const use = e.target.closest('[data-version-use]');
        if (use) {
            if (!(await confirmBox(T.confirm_use_version.replace(':n', use.dataset.number), false))) return;
            request(use.dataset.versionUse, 'POST', {}).then(reload).catch((err) => fail(err.message));
        }
    });

    document.addEventListener('keydown', (e) => {
        const el = e.target.closest && e.target.closest('.lib-file-name[data-details]');
        if (el && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openDetails(el.dataset.details); }
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form.matches('[data-file-edit]')) {
            e.preventDefault();
            request(form.action, 'PUT', Object.fromEntries(new FormData(form))).then(reload).catch((err) => fail(err.message));
        }
        if (form.matches('[data-version-form]')) {
            e.preventDefault();
            const input = form.querySelector('input[type="file"]');
            const file = input.files[0];
            if (!file) return;
            if (file.size > maxBytes) { fail(T.rejected.replace(':names', file.name).replace(':size', Math.round(maxBytes / 1048576))); return; }
            const btn = form.querySelector('[type="submit"]');
            btn.disabled = true; btn.querySelector('.spinner-border')?.classList.remove('d-none');
            request(form.action, 'POST', new FormData(form)).then(reload).catch((err) => {
                btn.disabled = false; btn.querySelector('.spinner-border')?.classList.add('d-none');
                fail(err.message);
            });
        }
    }, true);
})();
</script>
@endpush
