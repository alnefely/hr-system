<?php

namespace App\Services\Library\Storage;

use App\Services\Library\LibraryException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * تخزين محلي على disk خاص (الافتراضي: storage/app/private/library).
 * للتطوير والاختبارات — أو للسيرفر لو حبيت تستغنى عن درايف.
 */
class LocalLibraryStorage implements LibraryStorage
{
    public function name(): string
    {
        return 'local';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function put(string $localPath, string $name, ?string $mime): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = trim(config('library.local.prefix', 'library'), '/') . '/' . now()->format('Y-m') . '/' . Str::uuid() . '.' . $extension;

        $stream = @fopen($localPath, 'rb');

        if ($stream === false || ! $this->disk()->writeStream($path, $stream)) {
            is_resource($stream) && fclose($stream);

            throw new LibraryException(__('library.errors.upload_failed'));
        }

        is_resource($stream) && fclose($stream);

        return $path;
    }

    public function readStream(string $id)
    {
        $stream = $this->disk()->readStream($id);

        if (! $stream) {
            throw new LibraryException(__('library.errors.file_missing'));
        }

        return $stream;
    }

    public function delete(string $id): void
    {
        $this->disk()->delete($id);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('library.local.disk', 'local'));
    }
}
