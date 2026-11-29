<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ملف (أو رابط خارجي) في مكتبة الملفات.
 *
 * الملف نفسه مش هنا: كل نسخة في library_file_versions شايلة مكانها في
 * التخزين، و current_version_id بيشاور على النسخة المعروضة دلوقتي.
 * مفيش رابط مباشر — التحميل والمعاينة بيعدّوا على مسار بيتحقق من الصلاحية.
 */
class LibraryFile extends Model
{
    use LogsActivity, SoftDeletes;

    public const TYPE_FILE = 'file';

    public const TYPE_LINK = 'link';

    protected $fillable = [
        'folder_id', 'type', 'name', 'description', 'extension', 'mime_type', 'size',
        'current_version_id', 'external_url', 'uploaded_by', 'updated_by',
    ];

    protected $casts = [
        'folder_id'          => 'integer',
        'size'               => 'integer',
        'current_version_id' => 'integer',
    ];

    /** حقول مالهاش لازمة في سجل الحركات */
    protected array $activityHidden = ['updated_by'];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(LibraryFolder::class, 'folder_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LibraryFileVersion::class, 'file_id')->orderByDesc('version_no');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(LibraryFileVersion::class, 'current_version_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(LibraryTag::class, 'library_file_tag', 'file_id', 'tag_id')->orderBy('name');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'uploaded_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function isLink(): bool
    {
        return $this->type === self::TYPE_LINK;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/') && $this->mime_type !== 'image/svg+xml';
    }

    /** ليه معاينة جوّه الصفحة؟ (PDF وصور) */
    public function isPreviewable(): bool
    {
        return ! $this->isLink() && in_array($this->mime_type, config('library.previewable', []), true);
    }

    /** أيقونة Font Awesome حسب نوع الملف */
    public function icon(): string
    {
        if ($this->isLink()) {
            return 'fa-solid fa-link text-info';
        }

        return match (true) {
            $this->extension === 'pdf'                                        => 'fa-solid fa-file-pdf text-danger',
            in_array($this->extension, ['doc', 'docx', 'odt', 'rtf'], true)   => 'fa-solid fa-file-word text-primary',
            in_array($this->extension, ['xls', 'xlsx', 'ods', 'csv'], true)   => 'fa-solid fa-file-excel text-success',
            in_array($this->extension, ['ppt', 'pptx', 'odp'], true)          => 'fa-solid fa-file-powerpoint text-warning',
            in_array($this->extension, ['zip', 'rar', '7z'], true)            => 'fa-solid fa-file-zipper text-secondary',
            str_starts_with((string) $this->mime_type, 'image/')              => 'fa-solid fa-file-image text-info',
            in_array($this->extension, ['txt', 'md'], true)                   => 'fa-solid fa-file-lines text-body-secondary',
            default                                                           => 'fa-solid fa-file text-body-secondary',
        };
    }

    /** الحجم بشكل مقروء (1.2 MB) */
    public function humanSize(): string
    {
        return self::formatBytes((int) $this->size);
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / (1024 ** $power), $power > 1 ? 1 : 0) . ' ' . $units[$power];
    }
}
