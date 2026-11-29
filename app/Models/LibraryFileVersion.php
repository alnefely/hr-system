<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نسخة من ملف في المكتبة.
 *
 * storage = اسم التخزين اللي النسخة اترفعت عليه (google / local)،
 * storage_id = رقم الملف على درايف أو المسار على الـ disk.
 * كل نسخة بتفتكر مكانها، فتغيير LIBRARY_DRIVER بعدين مابيبوّظش القديم.
 */
class LibraryFileVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'file_id', 'version_no', 'storage', 'storage_id', 'original_name',
        'mime_type', 'size', 'sha256', 'note', 'uploaded_by',
    ];

    protected $casts = [
        'file_id'    => 'integer',
        'version_no' => 'integer',
        'size'       => 'integer',
    ];

    protected $hidden = ['storage_id'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(LibraryFile::class, 'file_id')->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'uploaded_by');
    }
}
