{{--
    تنسيقات مكتبة الملفات — الألوان من متغيرات Bootstrap فبتشتغل في
    الوضع الليلي من غير قواعد إضافية.
--}}
@once
@push('css')
<style>
    /* شريط البحث والفلاتر: البحث بيتمدد، والقوائم بعرض ثابت */
    .lib-filters .lib-search { flex: 1 1 16rem; }
    /* الثيم بيرسم .input-group::before (طبقة شفافة فوق المجموعة كلها لإطار
       الـ focus) فكانت بتغطي أيقونة الشرح ومابتوصلهاش الماوس */
    .lib-filters .lib-search .input-group-text:last-child { padding-inline: .75rem; position: relative; z-index: 5; }
    .lib-filters .lib-search .input-group-text:last-child i { margin: 0 !important; }
    .lib-filters .lib-filter { flex: 0 0 11rem; }
    @media (max-width: 575.98px) {
        .lib-filters .lib-search { flex-basis: 100%; }
        .lib-filters .lib-filter { flex: 1 1 9rem; }
    }
    .lib-tree { list-style: none; padding: 0; margin: 0; }
    .lib-tree .lib-tree { padding-inline-start: 1rem; }
    .lib-tree a { display: flex; align-items: center; gap: .5rem; padding: .35rem .5rem; border-radius: .375rem; color: var(--bs-body-color); text-decoration: none; overflow: hidden; }
    .lib-tree a span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lib-tree a:hover { background: var(--bs-secondary-bg); }
    .lib-tree a.active { background: rgba(var(--bs-primary-rgb), .12); color: var(--bs-primary); font-weight: 600; }
    .lib-folder { position: relative; display: flex; align-items: center; gap: .75rem; padding: .75rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; transition: box-shadow .15s ease, border-color .15s ease; height: 100%; }
    .lib-folder:hover { border-color: var(--bs-primary); box-shadow: var(--bs-box-shadow-sm); }
    .lib-folder .icon { font-size: 1.75rem; }
    .lib-folder .name { font-weight: 600; color: var(--bs-heading-color); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lib-folder .actions { position: relative; z-index: 2; margin-inline-start: auto; }
    .lib-file-name { cursor: pointer; color: var(--bs-heading-color); font-weight: 500; word-break: break-word; }
    .lib-file-name:hover { color: var(--bs-primary); }
    .lib-tag { display: inline-block; font-size: .6875rem; padding: .1rem .45rem; border-radius: .25rem; background: var(--bs-secondary-bg); color: var(--bs-secondary-color); margin: .1rem 0; }
    .lib-tile { position: relative; border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: 1rem .75rem; text-align: center; height: 100%; transition: box-shadow .15s ease, border-color .15s ease; }
    .lib-tile:hover { border-color: var(--bs-primary); box-shadow: var(--bs-box-shadow-sm); }
    .lib-tile .icon { font-size: 2.5rem; margin-bottom: .5rem; }
    .lib-tile .form-check { position: absolute; top: .5rem; inset-inline-start: .5rem; z-index: 2; }
    .lib-tile .lib-file-name { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: .875rem; }
    .lib-drop { position: relative; }
    .lib-drop-overlay { display: none; position: absolute; inset: 0; z-index: 5; border: 2px dashed var(--bs-primary); border-radius: .5rem; background: rgba(var(--bs-primary-rgb), .08); align-items: center; justify-content: center; font-size: 1.25rem; color: var(--bs-primary); font-weight: 600; }
    .lib-drop.dragging .lib-drop-overlay { display: flex; }
    .lib-bulk { position: sticky; top: 4.5rem; z-index: 4; }
    .lib-uploads .progress { height: .4rem; }
    .lib-preview-frame { width: 100%; height: 75vh; border: 0; border-radius: .375rem; background: var(--bs-secondary-bg); }
    .lib-preview-img { max-width: 100%; max-height: 75vh; display: block; margin: 0 auto; border-radius: .375rem; }
    .lib-versions .current { border-inline-start: 3px solid var(--bs-success); }
    .lib-empty { padding: 3rem 1rem; text-align: center; color: var(--bs-secondary-color); }
    .lib-empty i { font-size: 3rem; opacity: .5; margin-bottom: 1rem; }
    @media (max-width: 991.98px) { .lib-bulk { top: 4rem; } }
</style>
@endpush
@endonce
