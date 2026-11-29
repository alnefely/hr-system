<?php

namespace App\Services\Library\Drive;

use App\Enums\NotificationType;
use App\Models\Admin;
use App\Models\LibraryDriveConnection;
use App\Services\Library\LibraryException;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * ربط حساب Google Drive بالمكتبة: الربط، الإلغاء، التوكن، ومتابعة الأعطال.
 *
 * الحساب واحد للشركة كلها، والموظفين مابيدخلوش عليه أبداً — كل الوصول
 * من خلال النظام وصلاحياته.
 */
class LibraryDriveService
{
    private const TOKEN_CACHE = 'library:drive:access_token';

    /** أقل مدة بين إشعارين عن نفس العطل */
    private const ALERT_EVERY_HOURS = 6;

    public function __construct(
        private GoogleDriveClient $client,
    ) {}

    public function client(): GoogleDriveClient
    {
        return $this->client;
    }

    public function connection(): ?LibraryDriveConnection
    {
        return LibraryDriveConnection::current();
    }

    public function isConnected(): bool
    {
        return $this->client->isConfigured() && (bool) $this->connection()?->isConnected();
    }

    /**
     * إكمال الربط بعد ما جوجل يرجّع الكود.
     *
     * الفولدر الرئيسي: لو كان في فولدر من ربط قديم ولسه موجود بنكمّل عليه،
     * وإلا بنعمل واحد جديد.
     */
    public function complete(string $code, Admin $admin): LibraryDriveConnection
    {
        try {
            $tokens = $this->client->exchangeCode($code);
        } catch (\Throwable $e) {
            Log::warning('Library Drive connect failed: ' . $e->getMessage());

            throw new LibraryException(__('library.drive.connect_failed'));
        }

        if (blank($tokens['refresh_token'])) {
            throw new LibraryException(__('library.drive.no_refresh_token'));
        }

        if (! str_contains($tokens['scope'], 'drive.file') && ! str_contains($tokens['scope'], 'auth/drive')) {
            throw new LibraryException(__('library.drive.scope_missing'));
        }

        $access = $tokens['access_token'];
        $connection = $this->connection() ?? new LibraryDriveConnection;

        try {
            $email = $this->client->accountEmail($access);

            $rootId = $connection->root_folder_id && $this->client->exists($access, $connection->root_folder_id)
                ? $connection->root_folder_id
                : $this->client->createFolder($access, config('library.google.root_folder', 'HR'));
        } catch (\Throwable $e) {
            Log::warning('Library Drive setup failed: ' . $e->getMessage());

            throw new LibraryException(__('library.drive.connect_failed'));
        }

        $connection->fill([
            'email'          => $email,
            'refresh_token'  => $tokens['refresh_token'],
            'root_folder_id' => $rootId,
            'connected_by'   => $admin->id,
            'connected_at'   => now(),
            'last_error'     => null,
            'last_error_at'  => null,
        ])->save();

        Cache::put(self::TOKEN_CACHE, $access, now()->addSeconds(max(60, $tokens['expires_in'] - 120)));
        Cache::forget(GoogleDriveStorage::MONTH_CACHE_PREFIX . now()->format('Y-m'));

        return $connection;
    }

    /** إلغاء الربط — الملفات بتفضل على درايف، والفولدر الرئيسي محفوظ لو اتربط تاني */
    public function disconnect(): void
    {
        $connection = $this->connection();

        if ($connection?->refresh_token) {
            $this->client->revoke($connection->refresh_token);
        }

        $connection?->forceFill(['refresh_token' => null, 'last_error' => null, 'last_error_at' => null])->save();

        Cache::forget(self::TOKEN_CACHE);
    }

    /** access token صالح (متكاش لحد قبل انتهائه بدقيقتين) */
    public function accessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $connection = $this->connection();

        if (! $this->client->isConfigured() || ! $connection?->isConnected()) {
            throw new LibraryException(__('library.drive.not_connected'));
        }

        try {
            $token = $this->client->refreshAccessToken($connection->refresh_token);
        } catch (GoogleDriveException $e) {
            $this->failed($e);

            throw new LibraryException($e->authFailed ? __('library.drive.auth_failed') : __('library.drive.unavailable'));
        }

        Cache::put(self::TOKEN_CACHE, $token['access_token'], now()->addSeconds(max(60, $token['expires_in'] - 120)));

        return $token['access_token'];
    }

    /** التوكن المتكاش اترفض (401) — نمسحه عشان الطلب الجاي يجيب واحد جديد */
    public function forgetAccessToken(): void
    {
        Cache::forget(self::TOKEN_CACHE);
    }

    public function rootFolderId(): string
    {
        $root = $this->connection()?->root_folder_id;

        if (! $root) {
            throw new LibraryException(__('library.drive.not_connected'));
        }

        return $root;
    }

    /**
     * تسجيل عطل وإشعار المسؤولين (مرة كل ٦ ساعات على الأكتر لنفس العطل).
     *
     * إشعار بس لو المشكلة في الصلاحية (الحساب اتفصل) — الأعطال المؤقتة
     * (شبكة، جوجل واقع) بتتسجّل في شاشة الإعدادات واللوج من غير إزعاج.
     */
    public function failed(GoogleDriveException $e): void
    {
        Log::error('Library Drive: ' . $e->getMessage());

        $connection = $this->connection();

        if (! $connection) {
            return;
        }

        $shouldAlert = $e->authFailed
            && (! $connection->last_error_at || $connection->last_error_at->lt(now()->subHours(self::ALERT_EVERY_HOURS)));

        $connection->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000), 'last_error_at' => now()])->save();

        if ($shouldAlert) {
            app(NotificationService::class)->notifyEligible(
                NotificationType::LibraryDriveError,
                __('library.drive.alert_title'),
                __('library.drive.alert_body'),
                route('admin.library.settings'),
            );
        }
    }

    /** طلب نجح — نشيل آخر خطأ من شاشة الإعدادات */
    public function healthy(): void
    {
        $connection = $this->connection();

        if ($connection?->last_error) {
            $connection->forceFill(['last_error' => null, 'last_error_at' => null])->save();
        }
    }
}
