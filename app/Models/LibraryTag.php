<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** وسم للبحث في مكتبة الملفات (خطة، 2027، عقد إيجار...). */
class LibraryTag extends Model
{
    protected $fillable = ['name'];

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(LibraryFile::class, 'library_file_tag', 'tag_id', 'file_id');
    }
}
