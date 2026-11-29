<?php

namespace App\Services\Library;

use App\Models\Admin;
use App\Models\LibraryFile;
use App\Models\LibraryFileVersion;
use App\Models\LibraryFolder;
use App\Models\LibraryTag;
use App\Services\Activity\ActivityLogger;
use App\Services\Library\Storage\LibraryStorageManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * كل عمليات مكتبة الملفات.
 *
 * الصلاحيات بتتراجع على المسار (AdminPermission:library_*) — كل ملف ظاهر
 * لأي حد عنده library_show، فمفيش هنا قواعد وصول لكل ملف.
 *
 * ترتيب الرفع: الملف يترفع للتخزين الأول، وبعدين الصف يتكتب. لو الكتابة
 * فشلت بنمسح اللي اترفع، فمفيش ملفات يتيمة على درايف.
 */
class LibraryService
{
    public function __construct(
        private LibraryStorageManager $storage,
        private ActivityLogger $activity,
    ) {}

    // ========================================================
    //  الفولدرات
    // ========================================================

    public function createFolder(array $data, Admin $admin): LibraryFolder
    {
        $parentId = $this->folderIdOrNull($data['parent_id'] ?? null);
        $name = $this->cleanName($data['name']);

        $this->ensureUniqueFolderName($name, $parentId);

        return LibraryFolder::create([
            'parent_id'   => $parentId,
            'name'        => $name,
            'color'       => $data['color'] ?? null,
            'description' => $data['description'] ?? null,
            'created_by'  => $admin->id,
        ]);
    }

    public function updateFolder(LibraryFolder $folder, array $data): LibraryFolder
    {
        $name = $this->cleanName($data['name']);

        $this->ensureUniqueFolderName($name, $folder->parent_id, $folder->id);

        $folder->update([
            'name'        => $name,
            'color'       => $data['color'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

        return $folder;
    }

    /** نقل فولدر — مايتنقلش جوّه نفسه ولا جوّه فولدر من اللي تحته */
    public function moveFolder(LibraryFolder $folder, ?int $parentId): LibraryFolder
    {
        $parentId = $this->folderIdOrNull($parentId);

        if ($parentId !== null && in_array($parentId, LibraryFolder::descendantIds($folder->id, LibraryFolder::allLight()), true)) {
            throw new LibraryException(__('library.errors.move_into_itself'));
        }

        if ($parentId === $folder->parent_id) {
            return $folder;
        }

        $this->ensureUniqueFolderName($folder->name, $parentId, $folder->id);

        $folder->update(['parent_id' => $parentId]);

        return $folder;
    }

    /** الحذف للفولدر الفاضي بس — مفيش حاجة تضيع بالغلط */
    public function deleteFolder(LibraryFolder $folder): void
    {
        $hasChildren = LibraryFolder::where('parent_id', $folder->id)->exists();
        $hasFiles = LibraryFile::where('folder_id', $folder->id)->exists();

        if ($hasChildren || $hasFiles) {
            throw new LibraryException(__('library.errors.folder_not_empty'));
        }

        $folder->delete();
    }

    // ========================================================
    //  الرفع والروابط
    // ========================================================

    /**
     * رفع ملفات لفولدر.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array{files: array<int, LibraryFile>, duplicates: array<int, array{name: string, existing: string}>}
     */
    public function upload(array $files, ?int $folderId, Admin $admin, array $tags = [], ?string $description = null): array
    {
        $folderId = $this->folderIdOrNull($folderId);
        $storage = $this->readyStorage();

        $created = [];
        $duplicates = [];

        foreach ($files as $upload) {
            $meta = $this->describe($upload);

            if ($existing = $this->findDuplicate($meta['sha256'])) {
                $duplicates[] = ['name' => $meta['name'], 'existing' => $existing->name];
            }

            $storageId = $storage->put($upload->getRealPath(), $meta['name'], $meta['mime']);

            try {
                $created[] = DB::transaction(function () use ($meta, $folderId, $admin, $storage, $storageId, $tags, $description) {
                    $file = LibraryFile::create([
                        'folder_id'   => $folderId,
                        'type'        => LibraryFile::TYPE_FILE,
                        'name'        => $meta['name'],
                        'description' => $description,
                        'extension'   => $meta['extension'],
                        'mime_type'   => $meta['mime'],
                        'size'        => $meta['size'],
                        'uploaded_by' => $admin->id,
                        'updated_by'  => $admin->id,
                    ]);

                    $version = $this->createVersion($file, 1, $storage->name(), $storageId, $meta, $admin);
                    $file->forceFill(['current_version_id' => $version->id])->saveQuietly();

                    if ($tags) {
                        $this->syncTags($file, $tags);
                    }

                    return $file;
                });
            } catch (\Throwable $e) {
                $this->deleteQuietly($storage->name(), $storageId);

                throw $e;
            }
        }

        return ['files' => $created, 'duplicates' => $duplicates];
    }

    /** رابط خارجي (Google Doc / Sheet ...) — ليه فولدر ووسوم زي أي ملف */
    public function addLink(array $data, Admin $admin): LibraryFile
    {
        return DB::transaction(function () use ($data, $admin) {
            $file = LibraryFile::create([
                'folder_id'    => $this->folderIdOrNull($data['folder_id'] ?? null),
                'type'         => LibraryFile::TYPE_LINK,
                'name'         => $this->cleanName($data['name']),
                'description'  => $data['description'] ?? null,
                'external_url' => $data['external_url'],
                'uploaded_by'  => $admin->id,
                'updated_by'   => $admin->id,
            ]);

            $this->syncTags($file, $data['tags'] ?? []);

            return $file;
        });
    }

    // ========================================================
    //  التعديل والنقل
    // ========================================================

    public function updateFile(LibraryFile $file, array $data, Admin $admin): LibraryFile
    {
        return DB::transaction(function () use ($file, $data, $admin) {
            $attributes = [
                'name'        => $this->cleanName($data['name']),
                'description' => $data['description'] ?? null,
                'updated_by'  => $admin->id,
            ];

            if ($file->isLink() && ! empty($data['external_url'])) {
                $attributes['external_url'] = $data['external_url'];
            }

            $file->update($attributes);
            $this->syncTags($file, $data['tags'] ?? []);

            return $file;
        });
    }

    /** @param  array<int, int>  $ids */
    public function moveFiles(array $ids, ?int $folderId, Admin $admin): int
    {
        $folderId = $this->folderIdOrNull($folderId);
        $moved = 0;

        // واحد واحد (مش update جماعي) عشان كل نقل يتسجّل في سجل الحركات
        foreach (LibraryFile::whereIn('id', $ids)->get() as $file) {
            if ($file->folder_id !== $folderId) {
                $file->update(['folder_id' => $folderId, 'updated_by' => $admin->id]);
                $moved++;
            }
        }

        return $moved;
    }

    // ========================================================
    //  النسخ
    // ========================================================

    public function addVersion(LibraryFile $file, UploadedFile $upload, ?string $note, Admin $admin): LibraryFileVersion
    {
        if ($file->isLink()) {
            throw new LibraryException(__('library.errors.link_has_no_versions'));
        }

        $storage = $this->readyStorage();
        $meta = $this->describe($upload);
        $storageId = $storage->put($upload->getRealPath(), $meta['name'], $meta['mime']);

        try {
            return DB::transaction(function () use ($file, $meta, $storage, $storageId, $note, $admin) {
                $number = (int) LibraryFileVersion::where('file_id', $file->id)->lockForUpdate()->max('version_no') + 1;
                $version = $this->createVersion($file, $number, $storage->name(), $storageId, $meta, $admin, $note);

                $file->update([
                    'current_version_id' => $version->id,
                    'extension'          => $meta['extension'],
                    'mime_type'          => $meta['mime'],
                    'size'               => $meta['size'],
                    'updated_by'         => $admin->id,
                ]);

                return $version;
            });
        } catch (\Throwable $e) {
            $this->deleteQuietly($storage->name(), $storageId);

            throw $e;
        }
    }

    /** الرجوع لنسخة قديمة: بتبقى هي المعروضة، والنسخ كلها بتفضل محفوظة */
    public function useVersion(LibraryFile $file, LibraryFileVersion $version, Admin $admin): void
    {
        if ($version->file_id !== $file->id) {
            throw new LibraryException(__('library.errors.version_mismatch'));
        }

        $file->update([
            'current_version_id' => $version->id,
            'extension'          => $this->extensionOf($version->original_name),
            'mime_type'          => $version->mime_type,
            'size'               => $version->size,
            'updated_by'         => $admin->id,
        ]);
    }

    // ========================================================
    //  السلة
    // ========================================================

    /** @param  array<int, int>  $ids */
    public function trash(array $ids): int
    {
        $count = 0;

        foreach (LibraryFile::whereIn('id', $ids)->get() as $file) {
            $file->delete();
            $count++;
        }

        return $count;
    }

    /** @param  array<int, int>  $ids */
    public function restore(array $ids): int
    {
        $count = 0;

        foreach (LibraryFile::onlyTrashed()->whereIn('id', $ids)->get() as $file) {
            $file->restore();
            $count++;
        }

        return $count;
    }

    /**
     * حذف نهائي من النظام ومن التخزين (كل النسخ).
     *
     * لو حذف أي نسخة من التخزين فشل، الصف بيفضل في السلة عشان نعيد
     * المحاولة — أحسن من صف اتمسح وملف لسه على درايف من غير ما حد يعرف.
     *
     * @param  array<int, int>  $ids
     */
    public function forceDelete(array $ids): int
    {
        $count = 0;

        $files = LibraryFile::onlyTrashed()->whereIn('id', $ids)
            ->with(['versions' => fn ($q) => $q->select('id', 'file_id', 'version_no', 'storage', 'storage_id')])
            ->get();

        foreach ($files as $file) {
            foreach ($file->versions->unique(fn ($v) => $v->storage . '|' . $v->storage_id) as $version) {
                $this->storage->driver($version->storage)->delete($version->storage_id);
            }

            DB::transaction(function () use ($file) {
                $file->forceFill(['current_version_id' => null])->saveQuietly();
                $file->tags()->detach();
                $file->forceDelete();
            });

            $count++;
        }

        return $count;
    }

    /** مسح ملفات السلة الأقدم من المدة المحددة — بيرجع عدد اللي اتمسح */
    public function purgeTrash(int $days): int
    {
        $ids = LibraryFile::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->pluck('id')
            ->all();

        $count = 0;

        foreach (array_chunk($ids, 50) as $chunk) {
            try {
                $count += $this->forceDelete($chunk);
            } catch (LibraryException $e) {
                // التخزين مش متاح دلوقتي — المحاولة الجاية بكرة
                Log::warning('Library purge stopped: ' . $e->getMessage());

                break;
            }
        }

        return $count;
    }

    // ========================================================
    //  القراءة
    // ========================================================

    /**
     * محتوى نسخة (الحالية لو مش محددة) للتحميل أو المعاينة.
     *
     * @return array{stream: resource, name: string, mime: string, size: int}
     */
    public function open(LibraryFile $file, ?LibraryFileVersion $version = null): array
    {
        if ($file->isLink()) {
            throw new LibraryException(__('library.errors.link_has_no_file'));
        }

        $version ??= $file->currentVersion;

        if (! $version || $version->file_id !== $file->id) {
            throw new LibraryException(__('library.errors.file_missing'));
        }

        return [
            'stream' => $this->storage->driver($version->storage)->readStream($version->storage_id),
            'name'   => $this->downloadName($file, $version),
            'mime'   => $version->mime_type ?: 'application/octet-stream',
            'size'   => (int) $version->size,
        ];
    }

    /** تسجيل تحميل في سجل الحركات (مين نزّل إيه وإمتى) */
    public function logDownload(LibraryFile $file, ?LibraryFileVersion $version = null): void
    {
        $this->activity->log($file, 'downloaded', [], array_filter([
            'name'    => $file->name,
            'version' => $version?->version_no,
        ]));
    }

    // ========================================================
    //  الوسوم
    // ========================================================

    /** @param  array<int, string>|string|null  $names */
    public function syncTags(LibraryFile $file, array|string|null $names): void
    {
        $names = is_string($names) ? explode(',', $names) : ($names ?? []);

        $clean = collect($names)
            ->map(fn ($name) => Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $name)), 60, ''))
            ->filter()
            ->unique(fn ($name) => mb_strtolower($name))
            ->take(15)
            ->values();

        $ids = $clean->map(fn (string $name) => LibraryTag::firstOrCreate(['name' => $name])->id)->all();

        $file->tags()->sync($ids);
    }

    // ========================================================
    //  مساعدات
    // ========================================================

    private function readyStorage(): \App\Services\Library\Storage\LibraryStorage
    {
        $storage = $this->storage->default();

        if (! $storage->isReady()) {
            throw new LibraryException(__('library.drive.not_connected'));
        }

        return $storage;
    }

    /** @return array{name: string, extension: ?string, mime: ?string, size: int, sha256: ?string} */
    private function describe(UploadedFile $upload): array
    {
        $name = $this->cleanName($upload->getClientOriginalName(), 'file');

        return [
            'name'      => $name,
            'extension' => $this->extensionOf($name),
            'mime'      => $upload->getMimeType() ?: $upload->getClientMimeType(),
            'size'      => (int) $upload->getSize(),
            'sha256'    => @hash_file('sha256', $upload->getRealPath()) ?: null,
        ];
    }

    /** ملف شغال (مش في السلة) نسخته الحالية بنفس المحتوى */
    private function findDuplicate(?string $sha): ?LibraryFile
    {
        if (! $sha) {
            return null;
        }

        return LibraryFile::query()
            ->select('library_files.id', 'library_files.name')
            ->join('library_file_versions as v', 'v.id', '=', 'library_files.current_version_id')
            ->where('v.sha256', $sha)
            ->first();
    }

    private function createVersion(LibraryFile $file, int $number, string $storage, string $storageId, array $meta, Admin $admin, ?string $note = null): LibraryFileVersion
    {
        return LibraryFileVersion::create([
            'file_id'       => $file->id,
            'version_no'    => $number,
            'storage'       => $storage,
            'storage_id'    => $storageId,
            'original_name' => $meta['name'],
            'mime_type'     => $meta['mime'],
            'size'          => $meta['size'],
            'sha256'        => $meta['sha256'],
            'note'          => $note,
            'uploaded_by'   => $admin->id,
        ]);
    }

    private function deleteQuietly(string $storage, string $id): void
    {
        try {
            $this->storage->driver($storage)->delete($id);
        } catch (\Throwable $e) {
            Log::warning("Library: could not remove orphan {$storage}:{$id} — " . $e->getMessage());
        }
    }

    /** اسم التحميل: اسم الملف في المكتبة، ولو اتشال منه الامتداد بنرجّعه */
    private function downloadName(LibraryFile $file, LibraryFileVersion $version): string
    {
        $extension = $this->extensionOf($version->original_name);
        $name = $file->name;

        if ($extension && $this->extensionOf($name) !== $extension) {
            $name .= '.' . $extension;
        }

        return $name;
    }

    private function extensionOf(string $name): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return $extension !== '' ? Str::limit($extension, 20, '') : null;
    }

    /** الاسم للعرض: من غير مسار ولا حروف تحكم */
    private function cleanName(?string $name, string $fallback = ''): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', basename((string) $name)));

        return Str::limit($name !== '' ? $name : $fallback, 250, '');
    }

    private function folderIdOrNull(mixed $id): ?int
    {
        if ($id === null || $id === '' || (int) $id === 0) {
            return null;
        }

        if (! LibraryFolder::whereKey((int) $id)->exists()) {
            throw new LibraryException(__('library.errors.folder_missing'));
        }

        return (int) $id;
    }

    private function ensureUniqueFolderName(string $name, ?int $parentId, ?int $exceptId = null): void
    {
        if ($name === '') {
            throw new LibraryException(__('library.errors.name_required'));
        }

        $exists = LibraryFolder::query()
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw new LibraryException(__('library.errors.folder_exists'));
        }
    }

    /**
     * الملفات في فولدر (أو نتيجة بحث في المكتبة كلها).
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function browse(?int $folderId, array $filters)
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $sort = in_array($filters['sort'] ?? null, ['name', 'updated_at', 'size'], true) ? $filters['sort'] : 'name';
        $dir = ($filters['dir'] ?? null) === 'desc' ? 'desc' : 'asc';

        return LibraryFile::query()
            ->with(['tags:id,name', 'uploader:id,name', 'folder:id,name'])
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';

                $query->where(fn ($w) => $w
                    ->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', $like)));
            }, fn ($query) => $folderId === null ? $query->whereNull('folder_id') : $query->where('folder_id', $folderId))
            ->when(! empty($filters['tag']), fn ($query) => $query->whereHas('tags', fn ($t) => $t->where('library_tags.id', (int) $filters['tag'])))
            ->when(! empty($filters['kind']), fn ($query) => $this->filterKind($query, (string) $filters['kind']))
            ->orderBy($sort, $dir)
            ->orderBy('id')
            ->paginate(config('library.per_page', 60))
            ->withQueryString();
    }

    private function filterKind($query, string $kind): void
    {
        $groups = [
            'pdf'    => ['pdf'],
            'word'   => ['doc', 'docx', 'odt', 'rtf'],
            'excel'  => ['xls', 'xlsx', 'ods', 'csv'],
            'slides' => ['ppt', 'pptx', 'odp'],
            'image'  => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
            'zip'    => ['zip', 'rar', '7z'],
        ];

        if ($kind === 'link') {
            $query->where('type', LibraryFile::TYPE_LINK);
        } elseif (isset($groups[$kind])) {
            $query->whereIn('extension', $groups[$kind]);
        }
    }

    /**
     * إحصائيات بسيطة لشاشة الإعدادات.
     *
     * @return array{files: int, folders: int, size: int, trashed: int}
     */
    public function stats(): array
    {
        return [
            'files'   => LibraryFile::count(),
            'folders' => LibraryFolder::count(),
            'size'    => (int) LibraryFileVersion::sum('size'),
            'trashed' => LibraryFile::onlyTrashed()->count(),
        ];
    }

    /**
     * الفولدرات كشجرة (أبناء كل فولدر مرتبين بالاسم).
     *
     * @return Collection<int|string, Collection<int, LibraryFolder>>  مفتاحها parent_id ('' = الجذر)
     */
    public function tree(): Collection
    {
        return LibraryFolder::allLight()->groupBy(fn ($f) => (string) ($f->parent_id ?? ''));
    }
}
