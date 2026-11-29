<?php

namespace App\Http\Controllers\Admin\Library;

use App\Http\Controllers\Admin\Library\Concerns\RespondsWithLibraryJson;
use App\Http\Controllers\Controller;
use App\Models\LibraryFile;
use App\Services\Library\LibraryService;
use Illuminate\Http\Request;

/** سلة محذوفات المكتبة: استرجاع وحذف نهائي (من النظام ومن التخزين). */
class LibraryTrashController extends Controller
{
    use RespondsWithLibraryJson;

    public function __construct(
        private LibraryService $library,
    ) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->input('q', ''));

        $files = LibraryFile::onlyTrashed()
            ->with(['folder:id,name', 'uploader:id,name'])
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%' . addcslashes($q, '%_\\') . '%'))
            ->latest('deleted_at')
            ->paginate(50)
            ->withQueryString();

        return view('admin.library.trash', [
            'files'     => $files,
            'q'         => $q,
            'trashDays' => (int) config('library.trash_days', 30),
        ]);
    }

    public function restore()
    {
        $ids = $this->ids();

        return $this->attempt(fn () => ['count' => $this->library->restore($ids)], 'library.messages.restored');
    }

    public function destroy()
    {
        $ids = $this->ids();

        return $this->attempt(fn () => ['count' => $this->library->forceDelete($ids)], 'library.messages.force_deleted');
    }
}
