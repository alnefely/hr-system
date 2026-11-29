<?php

/*
|--------------------------------------------------------------------------
| مكتبة ملفات الشركة
|--------------------------------------------------------------------------
| الخطط والسياسات والعقود والنماذج... في فولدرات، وكل الملفات ظاهرة لأي
| مشرف عنده library_show (مفيش عزل بالفرع).
|
| الشجرة والبيانات والصلاحيات في قاعدة البيانات، والملف نفسه في التخزين:
|   google = Google Drive (السيرفر الحقيقي) — بيتربط من شاشة إعدادات المكتبة
|   local  = disk خاص على السيرفر (جهاز التطوير والاختبارات)
|
| كل نسخة من الملف بتحفظ اسم التخزين اللي اترفعت عليه، فتغيير الإعداد
| ده بعدين مابيبوّظش الملفات القديمة.
*/

return [

    'driver' => env('LIBRARY_DRIVER', 'local'),

    'local' => [
        // disk خاص (مش public): الملفات بتتنزل من مسار بيتحقق من الصلاحية
        'disk'   => env('LIBRARY_LOCAL_DISK', 'local'),
        'prefix' => 'library',
    ],

    'google' => [
        'client_id'     => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        // فاضي = مسار الـ callback على الدومين الحالي
        'redirect_uri'  => env('GOOGLE_DRIVE_REDIRECT_URI'),
        // drive.file: التطبيق يشوف الملفات اللي هو رفعها بس — مش باقي الحساب
        'scope'         => 'https://www.googleapis.com/auth/drive.file',
        // الفولدر اللي النظام بيعمله على درايف أول ما الحساب يتربط
        'root_folder'   => env('GOOGLE_DRIVE_ROOT_FOLDER', 'HR'),
        'timeout'       => (int) env('GOOGLE_DRIVE_TIMEOUT', 120),
    ],

    // أقصى حجم للملف الواحد بالكيلوبايت (50MB)
    'max_kb' => (int) env('LIBRARY_MAX_KB', 51200),

    // أقصى عدد ملفات في الرفعة الواحدة
    'max_files' => 20,

    'extensions' => [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp',
        'txt', 'csv', 'rtf', 'md',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg',
        'zip', 'rar', '7z',
    ],

    // الملفات اللي ليها معاينة جوّه الصفحة
    'previewable' => [
        'application/pdf',
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    ],

    // الملفات في السلة بتتمسح نهائياً بعد المدة دي (library:purge-trash)
    'trash_days' => (int) env('LIBRARY_TRASH_DAYS', 30),

    // عدد الملفات في الصفحة
    'per_page' => 60,
];
