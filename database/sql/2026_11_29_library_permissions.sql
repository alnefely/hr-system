-- ============================================================================
--  مكتبة الملفات — صلاحيات الأدوار الموجودة على السيرفر الحالي
-- ============================================================================
--  الجداول الجديدة بتتعمل بالـ migration العادي:
--      php artisan migrate --force
--
--  الملف ده للأدوار اللي موجودة فعلاً (جدول roles مش بيتعدّل بالـ migration):
--  بيضيف صلاحيات library_* بنفس توزيع RolePresets.
--
--  آمن لو اتشغّل أكتر من مرة: كل UPDATE بيتخطى الدور لو الصلاحية عنده أصلاً.
--  الأدوار اللي اسمها اتغيّر من شاشة الأدوار مش هتتأثر — ضيف لها الصلاحيات
--  من الشاشة يدوي.
--
--  بعد التنفيذ امسح كاش الصلاحيات:
--      php artisan cache:clear
-- ============================================================================

-- الصلاحية الكاملة (main = 1): كل صلاحيات المكتبة
UPDATE roles
SET roles = JSON_MERGE_PRESERVE(COALESCE(roles, JSON_ARRAY()), JSON_ARRAY(
    'library_show', 'library_download', 'library_upload', 'library_update', 'library_folder_manage',
    'library_delete', 'library_trash', 'library_restore', 'library_force_delete', 'library_activity', 'library_settings'
))
WHERE main = 1
  AND NOT JSON_CONTAINS(COALESCE(roles, JSON_ARRAY()), '"library_show"');

-- المدير العام: الكل ما عدا الحذف النهائي وربط جوجل درايف
UPDATE roles
SET roles = JSON_MERGE_PRESERVE(COALESCE(roles, JSON_ARRAY()), JSON_ARRAY(
    'library_show', 'library_download', 'library_upload', 'library_update', 'library_folder_manage',
    'library_delete', 'library_trash', 'library_restore', 'library_activity'
))
WHERE name = 'المدير العام'
  AND NOT JSON_CONTAINS(COALESCE(roles, JSON_ARRAY()), '"library_show"');

-- مدير الموارد البشرية: من العرض لحد السلة والاسترجاع والسجل
UPDATE roles
SET roles = JSON_MERGE_PRESERVE(COALESCE(roles, JSON_ARRAY()), JSON_ARRAY(
    'library_show', 'library_download', 'library_upload', 'library_update', 'library_folder_manage',
    'library_delete', 'library_trash', 'library_restore', 'library_activity'
))
WHERE name = 'مدير الموارد البشرية'
  AND NOT JSON_CONTAINS(COALESCE(roles, JSON_ARRAY()), '"library_show"');

-- المحاسب: عرض وتحميل ورفع
UPDATE roles
SET roles = JSON_MERGE_PRESERVE(COALESCE(roles, JSON_ARRAY()), JSON_ARRAY(
    'library_show', 'library_download', 'library_upload'
))
WHERE name = 'المحاسب'
  AND NOT JSON_CONTAINS(COALESCE(roles, JSON_ARRAY()), '"library_show"');

-- مدير فرع / أخصائي موارد بشرية / مسؤول المبيعات: عرض وتحميل
UPDATE roles
SET roles = JSON_MERGE_PRESERVE(COALESCE(roles, JSON_ARRAY()), JSON_ARRAY(
    'library_show', 'library_download'
))
WHERE name IN ('مدير فرع', 'أخصائي موارد بشرية', 'مسؤول المبيعات')
  AND NOT JSON_CONTAINS(COALESCE(roles, JSON_ARRAY()), '"library_show"');

-- مراجع / مدقق: اطلاع بس (عرض + سجل الحركات)
UPDATE roles
SET roles = JSON_MERGE_PRESERVE(COALESCE(roles, JSON_ARRAY()), JSON_ARRAY(
    'library_show', 'library_activity'
))
WHERE name = 'مراجع / مدقق'
  AND NOT JSON_CONTAINS(COALESCE(roles, JSON_ARRAY()), '"library_show"');

-- مسؤول العهدة: مالوش صلاحيات على المكتبة

-- ============================================================================
--  التأكد
-- ============================================================================
-- SELECT id, name, JSON_CONTAINS(roles, '"library_show"') AS has_library FROM roles;

-- ============================================================================
--  التراجع (لو احتجت تشيل صلاحيات المكتبة من كل الأدوار) — شغّل السطر
--  الواحد كذا مرة لحد ما مايأثرش على أي صف (كل مرة بتشيل نسخة واحدة)
-- ============================================================================
-- UPDATE roles SET roles = JSON_REMOVE(roles, JSON_UNQUOTE(JSON_SEARCH(roles, 'one', 'library_%')))
-- WHERE JSON_SEARCH(roles, 'one', 'library_%') IS NOT NULL;
