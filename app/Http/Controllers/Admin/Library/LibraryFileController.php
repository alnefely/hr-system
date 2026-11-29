<?php

namespace App\Http\Controllers\Admin\Library;

use App\Http\Controllers\Admin\Library\Concerns\RespondsWithLibraryJson;
use App\Http\Controllers\Controller;
use App\Models\LibraryFile;
use App\Models\LibraryFileVersion;
use App\Services\Library\LibraryException;
use App\Services\Library\LibraryService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** رفع الملفات والروابط، التعديل والنقل، النسخ، الحذف للسلة، والتحميل والمعاينة. */
class LibraryFileController extends Controller
{
    use RespondsWithLibraryJson;

    /**
     * أنواع مش مسموحة حتى لو الامتداد مسموح (ملف تنفيذي متسمّي .pdf مثلاً).
     * بنقرا النوع الحقيقي من محتوى الملف مش من اسمه.
     */
    private const BLOCKED_MIMES = [
        'application/x-dosexec', 'application/x-msdownload', 'application/x-executable',
        'application/x-sharedlib', 'application/x-mach-binary', 'application/x-elf',
        'text/x-php', 'application/x-php', 'application/x-httpd-php', 'text/x-shellscript',
        'application/x-sh', 'text/html', 'application/javascript', 'text/javascript',
    ];

    public function __construct(
        private LibraryService $library,
    ) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'folder_id'   => ['nullable', 'integer'],
            'files'       => ['required', 'array', 'min:1', 'max:' . config('library.max_files', 20)],
            'files.*'     => $this->fileRules(),
            'tags'        => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [], $this->attributes());

        return $this->attempt(function () use ($request, $data) {
            $result = $this->library->upload(
                $request->file('files', []),
                isset($data['folder_id']) ? (int) $data['folder_id'] : null,
                admin(),
                $this->tagList($data['tags'] ?? null),
                $data['description'] ?? null,
            );

            $warning = $result['duplicates']
                ? __('library.messages.duplicates', ['names' => collect($result['duplicates'])->map(fn ($d) => "{$d['name']} ← {$d['existing']}")->implode('، ')])
                : null;

            return ['count' => count($result['files']), 'warning' => $warning];
        }, 'library.messages.uploaded');
    }

    public function storeLink(Request $request)
    {
        $data = $request->validate([
            'folder_id'    => ['nullable', 'integer'],
            'name'         => ['required', 'string', 'max:250'],
            'external_url' => ['required', 'string', 'max:2000', 'url:http,https'],
            'tags'         => ['nullable', 'string', 'max:500'],
            'description'  => ['nullable', 'string', 'max:2000'],
        ], [], $this->attributes());

        $data['tags'] = $this->tagList($data['tags'] ?? null);

        return $this->attempt(fn () => $this->library->addLink($data, admin()), 'library.messages.link_added');
    }

    public function update(Request $request, LibraryFile $file)
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:250'],
            'description'  => ['nullable', 'string', 'max:2000'],
            'tags'         => ['nullable', 'string', 'max:500'],
            'external_url' => [$file->isLink() ? 'required' : 'nullable', 'string', 'max:2000', 'url:http,https'],
        ], [], $this->attributes());

        $data['tags'] = $this->tagList($data['tags'] ?? null);

        return $this->attempt(fn () => $this->library->updateFile($file, $data, admin()), 'library.messages.updated');
    }

    public function move(Request $request)
    {
        $ids = $this->ids();
        $folderId = $request->validate(['folder_id' => ['nullable', 'integer']])['folder_id'] ?? null;

        return $this->attempt(
            fn () => ['count' => $this->library->moveFiles($ids, $folderId ? (int) $folderId : null, admin())],
            'library.messages.moved'
        );
    }

    public function destroy()
    {
        $ids = $this->ids();

        return $this->attempt(fn () => ['count' => $this->library->trash($ids)], 'library.messages.trashed');
    }

    public function storeVersion(Request $request, LibraryFile $file)
    {
        $data = $request->validate([
            'file' => $this->fileRules(),
            'note' => ['nullable', 'string', 'max:500'],
        ], [], $this->attributes());

        return $this->attempt(
            fn () => ['number' => $this->library->addVersion($file, $request->file('file'), $data['note'] ?? null, admin())->version_no],
            'library.messages.version_added'
        );
    }

    public function useVersion(LibraryFile $file, int $version)
    {
        $version = LibraryFileVersion::where('file_id', $file->id)->findOrFail($version);

        return $this->attempt(function () use ($file, $version) {
            $this->library->useVersion($file, $version, admin());

            return ['number' => $version->version_no];
        }, 'library.messages.version_used');
    }

    /** تحميل — النسخة الحالية أو نسخة محددة (?version=) */
    public function download(Request $request, LibraryFile $file)
    {
        $version = $request->filled('version')
            ? LibraryFileVersion::where('file_id', $file->id)->findOrFail((int) $request->input('version'))
            : null;

        try {
            $content = $this->library->open($file, $version);
        } catch (LibraryException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->library->logDownload($file, $version);

        return $this->stream($content, 'attachment', 'application/octet-stream');
    }

    /** معاينة جوّه الصفحة — PDF والصور بس، وغير كده بيرجع 404 */
    public function preview(LibraryFile $file)
    {
        abort_unless($file->isPreviewable(), 404);

        try {
            $content = $this->library->open($file);
        } catch (LibraryException $e) {
            abort(404, $e->getMessage());
        }

        return $this->stream($content, 'inline', $file->mime_type);
    }

    /** @param  array{stream: resource, name: string, mime: string, size: int}  $content */
    private function stream(array $content, string $disposition, string $contentType): StreamedResponse
    {
        $stream = $content['stream'];

        $response = new StreamedResponse(function () use ($stream) {
            fpassthru($stream);
            is_resource($stream) && fclose($stream);
        }, 200, array_filter([
            'Content-Type'           => $contentType,
            'Content-Length'         => $content['size'] > 0 ? (string) $content['size'] : null,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=600',
            // الصور: مفيش أي سكربت يشتغل من الملف. الـ PDF من غيرها لأن sandbox
            // بيمنع عارض PDF بتاع المتصفح يفتح جوّه الـ iframe
            'Content-Security-Policy' => str_starts_with($contentType, 'image/') ? "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'" : null,
        ]));

        $fallback = Str::ascii($content['name']) ?: 'file';
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $fallback) ?: 'file';

        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($disposition, $content['name'], $fallback));

        return $response;
    }

    private function fileRules(): array
    {
        return [
            'required',
            'file',
            'max:' . config('library.max_kb', 51200),
            'extensions:' . implode(',', config('library.extensions', [])),
            function (string $attribute, $value, \Closure $fail) {
                if ($value instanceof \Illuminate\Http\UploadedFile && in_array($value->getMimeType(), self::BLOCKED_MIMES, true)) {
                    $fail(__('library.errors.blocked_type'));
                }
            },
        ];
    }

    /** "خطة, 2027 ,عقد" → ['خطة', '2027', 'عقد'] */
    private function tagList(?string $tags): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,،]+/u', (string) $tags) ?: [])));
    }

    private function attributes(): array
    {
        return [
            'files'        => __('library.fields.files'),
            'files.*'      => __('library.fields.file'),
            'file'         => __('library.fields.file'),
            'name'         => __('library.fields.name'),
            'external_url' => __('library.fields.external_url'),
            'tags'         => __('library.fields.tags'),
            'description'  => __('library.fields.description'),
            'note'         => __('library.fields.version_note'),
        ];
    }
}
