<?php

namespace App\Services\Library\Drive;

/**
 * فشل طلب لجوجل. الرسالة تقنية (للّوج وشاشة الإعدادات) — المستخدم
 * بيشوف رسالة مترجمة من GoogleDriveStorage.
 */
class GoogleDriveException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $authFailed = false,
        public readonly bool $notFound = false,
    ) {
        parent::__construct($message);
    }
}
