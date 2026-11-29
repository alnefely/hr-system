<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * حساب Google Drive المربوط بالمكتبة — صف واحد بس.
 *
 * refresh_token متشفّر بمفتاح التطبيق (APP_KEY). إلغاء الربط بيمسح
 * التوكن بس ويسيب root_folder_id: لو اتربط نفس الحساب تاني، المكتبة
 * بترجع تشوف نفس الفولدر وملفاته.
 */
class LibraryDriveConnection extends Model
{
    protected $fillable = [
        'email', 'refresh_token', 'root_folder_id', 'connected_by',
        'connected_at', 'last_error', 'last_error_at',
    ];

    protected $casts = [
        'refresh_token' => 'encrypted',
        'connected_at'  => 'datetime',
        'last_error_at' => 'datetime',
    ];

    protected $hidden = ['refresh_token'];

    public static function current(): ?self
    {
        return static::query()->orderBy('id')->first();
    }

    public function isConnected(): bool
    {
        return filled($this->refresh_token) && filled($this->root_folder_id);
    }

    public function connector(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'connected_by');
    }
}
