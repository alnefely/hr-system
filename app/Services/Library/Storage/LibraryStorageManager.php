<?php

namespace App\Services\Library\Storage;

use App\Services\Library\Drive\GoogleDriveStorage;
use App\Services\Library\LibraryException;

/**
 * اختيار التخزين: الافتراضي للرفع الجديد من config('library.driver')،
 * والقديم بالاسم المحفوظ مع كل نسخة.
 */
class LibraryStorageManager
{
    /** @var array<string, LibraryStorage> */
    private array $resolved = [];

    /** التخزين اللي الرفع الجديد بيروح عليه */
    public function default(): LibraryStorage
    {
        return $this->driver((string) config('library.driver', 'local'));
    }

    public function driver(string $name): LibraryStorage
    {
        return $this->resolved[$name] ??= match ($name) {
            'google' => app(GoogleDriveStorage::class),
            'local'  => app(LocalLibraryStorage::class),
            default  => throw new LibraryException(__('library.errors.unknown_storage', ['name' => $name])),
        };
    }
}
