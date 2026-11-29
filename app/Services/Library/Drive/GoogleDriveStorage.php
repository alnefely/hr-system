<?php

namespace App\Services\Library\Drive;

use App\Services\Library\LibraryException;
use App\Services\Library\Storage\LibraryStorage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * التخزين على Google Drive.
 *
 * شكل الملفات على درايف:
 *   HR/2026-11/{uuid}-{الاسم الأصلي}
 *
 * الشجرة اللي المستخدم شايفها في النظام مش متكررة هنا — فولدر لكل شهر
 * بس، والاسم الأصلي جوّه اسم الملف عشان يفضل مفهوم لو احتجت ترجعله يدوي.
 */
class GoogleDriveStorage implements LibraryStorage
{
    public const MONTH_CACHE_PREFIX = 'library:drive:month:';

    public function __construct(
        private LibraryDriveService $drive,
    ) {}

    public function name(): string
    {
        return 'google';
    }

    public function isReady(): bool
    {
        return $this->drive->isConnected();
    }

    public function put(string $localPath, string $name, ?string $mime): string
    {
        $driveName = Str::limit(Str::uuid() . '-' . $name, 250, '');

        return $this->call(fn (string $token) => $this->drive->client()->upload(
            $token, $localPath, $driveName, $mime, $this->monthFolder($token)
        ), 'library.errors.upload_failed');
    }

    public function readStream(string $id)
    {
        return $this->call(fn (string $token) => $this->drive->client()->download($token, $id), 'library.errors.download_failed');
    }

    public function delete(string $id): void
    {
        $this->call(function (string $token) use ($id) {
            $this->drive->client()->delete($token, $id);
        }, 'library.errors.delete_failed');
    }

    /** فولدر الشهر الحالي جوّه الفولدر الرئيسي — بيتعمل أول مرة ويتكاش */
    private function monthFolder(string $token): string
    {
        $month = now()->format('Y-m');
        $key = self::MONTH_CACHE_PREFIX . $month;

        $cached = Cache::get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $client = $this->drive->client();
        $root = $this->drive->rootFolderId();

        $id = $client->findFolder($token, $month, $root) ?? $client->createFolder($token, $month, $root);

        Cache::put($key, $id, now()->addDays(40));

        return $id;
    }

    /**
     * تنفيذ طلب بتوكن صالح. لو التوكن المتكاش اترفض (401) بنجيب جديد
     * ونعيد مرة واحدة. أي فشل تاني بيتحوّل لرسالة مفهومة للمستخدم.
     */
    private function call(\Closure $request, string $errorKey): mixed
    {
        $token = $this->drive->accessToken();

        try {
            $result = $request($token);
        } catch (GoogleDriveException $e) {
            if ($e->notFound && $errorKey === 'library.errors.download_failed') {
                throw new LibraryException(__('library.errors.file_missing'));
            }

            if (! $e->authFailed) {
                $this->drive->failed($e);

                throw new LibraryException(__($errorKey));
            }

            $this->drive->forgetAccessToken();

            try {
                $result = $request($this->drive->accessToken());
            } catch (GoogleDriveException $retry) {
                $this->drive->failed($retry);

                throw new LibraryException($retry->authFailed ? __('library.drive.auth_failed') : __($errorKey));
            }
        } catch (LibraryException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->drive->failed(new GoogleDriveException($e->getMessage()));

            throw new LibraryException(__('library.drive.unavailable'));
        }

        $this->drive->healthy();

        return $result;
    }
}
