<?php

namespace App\Services\Library;

/**
 * خطأ في المكتبة رسالته جاهزة تتعرض للمستخدم
 * (مثال: "الحساب مش مربوط بجوجل درايف"، "الفولدر مش فاضي").
 */
class LibraryException extends \RuntimeException
{
}
