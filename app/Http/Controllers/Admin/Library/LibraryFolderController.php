<?php

namespace App\Http\Controllers\Admin\Library;

use App\Http\Controllers\Admin\Library\Concerns\RespondsWithLibraryJson;
use App\Http\Controllers\Controller;
use App\Models\LibraryFolder;
use App\Services\Library\LibraryService;
use Illuminate\Http\Request;

/** إنشاء الفولدرات وتعديلها ونقلها وحذفها (library_folder_manage). */
class LibraryFolderController extends Controller
{
    use RespondsWithLibraryJson;

    public function __construct(
        private LibraryService $library,
    ) {}

    public function store(Request $request)
    {
        $data = $this->validated($request) + $request->validate(['parent_id' => ['nullable', 'integer']]);

        return $this->attempt(fn () => $this->library->createFolder($data, admin()), 'library.messages.folder_created');
    }

    public function update(Request $request, LibraryFolder $folder)
    {
        $data = $this->validated($request);

        return $this->attempt(fn () => $this->library->updateFolder($folder, $data), 'library.messages.folder_updated');
    }

    public function move(Request $request, LibraryFolder $folder)
    {
        $parentId = $request->validate(['parent_id' => ['nullable', 'integer']])['parent_id'] ?? null;

        return $this->attempt(fn () => $this->library->moveFolder($folder, $parentId ? (int) $parentId : null), 'library.messages.folder_moved');
    }

    public function destroy(LibraryFolder $folder)
    {
        return $this->attempt(function () use ($folder) {
            $this->library->deleteFolder($folder);

            return [];
        }, 'library.messages.folder_deleted');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'color'       => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'description' => ['nullable', 'string', 'max:500'],
        ], [], [
            'name'        => __('library.fields.folder_name'),
            'color'       => __('library.fields.color'),
            'description' => __('library.fields.description'),
        ]);
    }
}
