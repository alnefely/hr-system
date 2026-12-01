<?php

namespace App\Http\Controllers\Admin\Library;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\LibraryFile;
use App\Models\LibraryFolder;
use App\Models\LibraryTag;
use App\Services\Library\LibraryService;
use App\Services\Library\Storage\LibraryStorageManager;
use Illuminate\Http\Request;

/** الشاشة الرئيسية للمكتبة: الشجرة، محتوى الفولدر، البحث، ولوحة التفاصيل. */
class LibraryController extends Controller
{
    public function __construct(
        private LibraryService $library,
    ) {}

    public function index(Request $request, LibraryStorageManager $storage)
    {
        $filters = $request->only(['q', 'sort', 'dir', 'tag', 'kind']);
        $searching = filled($filters['q'] ?? null) || filled($filters['tag'] ?? null) || filled($filters['kind'] ?? null);

        $all = LibraryFolder::allLight();
        $folder = $request->filled('folder') ? $all->get((int) $request->input('folder')) : null;

        abort_if($request->filled('folder') && ! $folder, 404);

        $tree = $all->groupBy(fn ($f) => (string) ($f->parent_id ?? ''));

        // البحث بيدوّر في المكتبة كلها، فالفولدرات مابتظهرش في النتيجة
        $folders = $searching ? collect() : $tree->get((string) ($folder?->id ?? ''), collect());

        return view('admin.library.index', [
            'folder'      => $folder,
            'breadcrumb'  => $folder ? $folder->ancestry($all) : [],
            'tree'        => $tree,
            'allFolders'  => $all,
            'folders'     => $folders,
            'files'       => $this->library->browse($folder?->id, $filters),
            'filters'     => $filters,
            'searching'   => $searching,
            'tags'        => LibraryTag::query()->orderBy('name')->get(['id', 'name']),
            'folderStats' => $this->folderStats($folders->pluck('id')->all()),
            'storageReady' => $storage->default()->isReady(),
        ]);
    }

    /** النسخ اللي بتظهر في لوحة التفاصيل قبل "عرض الكل". */
    public const VERSIONS_PREVIEW = 10;

    /**
     * لوحة التفاصيل الجانبية (HTML جاهز) — البيانات والنسخ والوسوم والسجل.
     * النسخ: آخر ١٠ بس، و?all_versions=1 بيجيبهم كلهم — ملف بيتعدّل كتير
     * ممكن يوصل لمئات النسخ.
     */
    public function show(Request $request, LibraryFile $file)
    {
        $allVersions = $request->boolean('all_versions');

        $file->loadCount('versions')->load([
            'folder:id,name',
            'tags:id,name',
            'uploader:id,name',
            'editor:id,name',
            // النسخة الحالية لوحدها: ممكن تكون أقدم من آخر ١٠ (لو رجعت لنسخة قديمة)
            'currentVersion:id,version_no',
            'versions' => fn ($q) => $q->unless($allVersions, fn ($q) => $q->limit(self::VERSIONS_PREVIEW)),
            'versions.uploader:id,name',
        ]);

        $activities = admin_can('library_activity')
            ? ActivityLog::query()
                ->where('subject_type', $file->getMorphClass())
                ->where('subject_id', $file->id)
                ->latest('id')
                ->limit(15)
                ->get(['id', 'event', 'causer_name', 'created_at', 'new_values'])
            : collect();

        return view('admin.library.partials.details', [
            'file'       => $file,
            'activities' => $activities,
            'folders'    => LibraryFolder::allLight(),
        ]);
    }

    /**
     * عدد الملفات جوّه كل فولدر ظاهر (مباشرة) — استعلام واحد.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function folderStats(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return LibraryFile::query()
            ->whereIn('folder_id', $ids)
            ->selectRaw('folder_id, COUNT(*) as total')
            ->groupBy('folder_id')
            ->pluck('total', 'folder_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
