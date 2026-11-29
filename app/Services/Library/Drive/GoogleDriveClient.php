<?php

namespace App\Services\Library\Drive;

use GuzzleHttp\Psr7\StreamWrapper;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * طلبات Google OAuth و Drive API v3 — HTTP مباشر من غير SDK.
 *
 * مكتبة google/apiclient الرسمية بتنزّل آلاف الملفات لخدمات جوجل كلها،
 * وإحنا محتاجين ٨ طلبات بس. كده أخف، وأسهل في الاختبار بـ Http::fake.
 *
 * الكلاس ده مالوش علاقة بقاعدة البيانات: بياخد التوكن ويرجّع النتيجة.
 * التوكنات وحفظ الحساب في GoogleDriveStorage و LibraryDriveService.
 */
class GoogleDriveClient
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const API = 'https://www.googleapis.com/drive/v3';

    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    private const FOLDER_MIME = 'application/vnd.google-apps.folder';

    public function isConfigured(): bool
    {
        return filled(config('library.google.client_id')) && filled(config('library.google.client_secret'));
    }

    public function redirectUri(): string
    {
        return config('library.google.redirect_uri') ?: route('admin.library.drive.callback');
    }

    /** رابط صفحة موافقة جوجل. prompt=consent عشان جوجل يرجّع refresh_token كل مرة */
    public function authUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id'              => config('library.google.client_id'),
            'redirect_uri'           => $this->redirectUri(),
            'response_type'          => 'code',
            'scope'                  => config('library.google.scope'),
            'access_type'            => 'offline',
            'prompt'                 => 'consent',
            'include_granted_scopes' => 'true',
            'state'                  => $state,
        ]);
    }

    /**
     * تبديل الكود اللي راجع من جوجل بتوكنات.
     *
     * @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: string}
     */
    public function exchangeCode(string $code): array
    {
        $response = Http::asForm()->timeout(30)->post(self::TOKEN_URL, [
            'code'          => $code,
            'client_id'     => config('library.google.client_id'),
            'client_secret' => config('library.google.client_secret'),
            'redirect_uri'  => $this->redirectUri(),
            'grant_type'    => 'authorization_code',
        ]);

        $this->ensureOk($response, 'token');

        return [
            'access_token'  => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_in'    => (int) $response->json('expires_in', 3600),
            'scope'         => (string) $response->json('scope', ''),
        ];
    }

    /**
     * access token جديد من الـ refresh token.
     *
     * @return array{access_token: string, expires_in: int}
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $response = Http::asForm()->timeout(30)->post(self::TOKEN_URL, [
            'refresh_token' => $refreshToken,
            'client_id'     => config('library.google.client_id'),
            'client_secret' => config('library.google.client_secret'),
            'grant_type'    => 'refresh_token',
        ]);

        $this->ensureOk($response, 'refresh');

        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_in'   => (int) $response->json('expires_in', 3600),
        ];
    }

    public function revoke(string $token): void
    {
        // فشل الإلغاء عند جوجل مش مشكلة: التوكن بيتمسح عندنا في الحالتين
        rescue(fn () => Http::asForm()->timeout(15)->post(self::REVOKE_URL, ['token' => $token]), report: false);
    }

    /** إيميل الحساب المربوط — about.get شغالة بصلاحية drive.file */
    public function accountEmail(string $token): ?string
    {
        $response = $this->api($token)->get(self::API . '/about', ['fields' => 'user(emailAddress)']);

        $this->ensureOk($response, 'about');

        return $response->json('user.emailAddress');
    }

    public function createFolder(string $token, string $name, ?string $parentId = null): string
    {
        $response = $this->api($token)->post(self::API . '/files?fields=id', array_filter([
            'name'     => $name,
            'mimeType' => self::FOLDER_MIME,
            'parents'  => $parentId ? [$parentId] : null,
        ]));

        $this->ensureOk($response, 'create_folder');

        return (string) $response->json('id');
    }

    /** فولدر بالاسم ده جوّه الأب (من اللي التطبيق عملهم بس) */
    public function findFolder(string $token, string $name, string $parentId): ?string
    {
        $query = sprintf(
            "name = '%s' and '%s' in parents and mimeType = '%s' and trashed = false",
            addcslashes($name, "'\\"),
            addcslashes($parentId, "'\\"),
            self::FOLDER_MIME,
        );

        $response = $this->api($token)->get(self::API . '/files', [
            'q'        => $query,
            'fields'   => 'files(id)',
            'pageSize' => 1,
            'spaces'   => 'drive',
        ]);

        $this->ensureOk($response, 'find_folder');

        return $response->json('files.0.id');
    }

    /** الملف/الفولدر موجود ومش في سلة درايف؟ */
    public function exists(string $token, string $id): bool
    {
        $response = $this->api($token)->get(self::API . '/files/' . rawurlencode($id), ['fields' => 'id,trashed']);

        if ($response->status() === 404) {
            return false;
        }

        $this->ensureOk($response, 'get');

        return ! $response->json('trashed', false);
    }

    /**
     * رفع ملف (resumable upload): طلب بيفتح الجلسة، وطلب بيبعت المحتوى
     * كـ stream من غير ما يتحمّل كله في الذاكرة.
     */
    public function upload(string $token, string $localPath, string $name, ?string $mime, string $parentId): string
    {
        $mime = $mime ?: 'application/octet-stream';
        $size = (int) @filesize($localPath);

        $session = $this->api($token)
            ->withHeaders([
                'X-Upload-Content-Type'   => $mime,
                'X-Upload-Content-Length' => (string) $size,
            ])
            ->post(self::UPLOAD . '?uploadType=resumable&fields=id', [
                'name'    => $name,
                'parents' => [$parentId],
            ]);

        $this->ensureOk($session, 'upload_start');

        $location = $session->header('Location');

        if (! $location) {
            throw new GoogleDriveException('Drive did not return an upload session.');
        }

        $handle = @fopen($localPath, 'rb');

        if ($handle === false) {
            throw new GoogleDriveException('Cannot read the uploaded file.');
        }

        try {
            $response = Http::withToken($token)
                ->timeout(config('library.google.timeout', 120))
                ->withBody(Utils::streamFor($handle), $mime)
                ->put($location);
        } finally {
            is_resource($handle) && fclose($handle);
        }

        $this->ensureOk($response, 'upload');

        $id = (string) $response->json('id');

        if ($id === '') {
            throw new GoogleDriveException('Drive did not return a file id.');
        }

        return $id;
    }

    /**
     * محتوى الملف كـ stream (alt=media) — بيتبعت للمستخدم أول بأول.
     *
     * @return resource
     */
    public function download(string $token, string $id)
    {
        $response = $this->api($token)
            ->withOptions(['stream' => true])
            ->get(self::API . '/files/' . rawurlencode($id), ['alt' => 'media']);

        if ($response->status() === 404) {
            throw new GoogleDriveException('File not found on Drive.', notFound: true);
        }

        $this->ensureOk($response, 'download');

        return StreamWrapper::getResource($response->toPsrResponse()->getBody());
    }

    /** حذف نهائي — الملف لو مش موجود (404) مايعتبرش خطأ */
    public function delete(string $token, string $id): void
    {
        $response = $this->api($token)->delete(self::API . '/files/' . rawurlencode($id));

        if ($response->status() === 404) {
            return;
        }

        $this->ensureOk($response, 'delete');
    }

    private function api(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->timeout(config('library.google.timeout', 120))
            ->retry(2, 500, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException, throw: false);
    }

    private function ensureOk(?Response $response, string $action): void
    {
        if ($response === null) {
            throw new GoogleDriveException("Google request failed ({$action}).");
        }

        if ($response->successful()) {
            return;
        }

        $error = $response->json('error');
        $message = is_array($error) ? ($error['message'] ?? json_encode($error)) : (string) ($error ?: $response->body());

        // invalid_grant = التوكن اتلغى أو انتهى (الحساب شال صلاحية التطبيق، أو اتغيرت كلمة السر)
        $authFailed = $response->status() === 401 || $error === 'invalid_grant' || $error === 'unauthorized_client';

        throw new GoogleDriveException(
            sprintf('Google %s failed [%d]: %s', $action, $response->status(), mb_substr($message, 0, 300)),
            authFailed: $authFailed,
            notFound: $response->status() === 404,
        );
    }
}
