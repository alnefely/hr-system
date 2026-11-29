<?php

namespace App\Services\Library\Storage;

/**
 * مكان تخزين ملفات المكتبة.
 *
 * التنفيذين: GoogleDriveStorage (السيرفر) و LocalLibraryStorage (التطوير
 * والاختبارات). باقي الكود مايعرفش الملف فين — بيتعامل بالـ id اللي put
 * بترجعه بس.
 */
interface LibraryStorage
{
    /** اسم التخزين اللي بيتحفظ مع كل نسخة (google / local) */
    public function name(): string;

    /** جاهز للرفع والتحميل؟ (درايف: الحساب مربوط) */
    public function isReady(): bool;

    /**
     * رفع ملف من مسار محلي — بيرجع الـ id اللي هيتحفظ في storage_id.
     *
     * @throws \App\Services\Library\LibraryException
     */
    public function put(string $localPath, string $name, ?string $mime): string;

    /**
     * قراءة الملف كـ stream.
     *
     * @return resource
     *
     * @throws \App\Services\Library\LibraryException
     */
    public function readStream(string $id);

    /**
     * حذف نهائي. الملف لو مش موجود أصلاً مايعتبرش خطأ.
     *
     * @throws \App\Services\Library\LibraryException
     */
    public function delete(string $id): void;
}
