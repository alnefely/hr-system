<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\LibraryDriveConnection;
use App\Models\LibraryFile;
use App\Models\LibraryFileVersion;
use App\Models\LibraryFolder;
use App\Models\Role;
use App\Services\Role\RolePresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * مكتبة ملفات الشركة: الصلاحيات، الفولدرات، الرفع والتحميل، النسخ،
 * السلة، والتخزين على جوجل درايف (بـ Http::fake).
 */
class LibraryTest extends TestCase
{
    use RefreshDatabase;

    private Admin $root;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['library.driver' => 'local']);

        $this->root = $this->adminWith(all_roles(), 'root@lib.test', main: true);
    }

    // ========================================================
    //  الصلاحيات
    // ========================================================

    public function test_routes_require_their_permission(): void
    {
        $viewer = $this->adminWith(['dashboard_show', 'library_show'], 'viewer@lib.test');
        $file = $this->upload('plan.pdf');

        $this->actingAs($viewer, 'admin');

        $this->get(route('admin.library.index'))->assertOk()->assertSee('plan.pdf');
        $this->get(route('admin.library.files.show', $file))->assertOk();

        // عرض بس: مفيش تحميل ولا رفع ولا حذف ولا إعدادات
        $this->get(route('admin.library.files.download', $file))->assertRedirect(route('admin.error_403'));
        $this->postJson(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])
            ->assertRedirect(route('admin.error_403'));
        $this->deleteJson(route('admin.library.files.destroy'), ['ids' => [$file->id]])->assertRedirect(route('admin.error_403'));
        $this->postJson(route('admin.library.folders.store'), ['name' => 'X'])->assertRedirect(route('admin.error_403'));
        $this->get(route('admin.library.settings'))->assertRedirect(route('admin.error_403'));
        $this->get(route('admin.library.trash'))->assertRedirect(route('admin.error_403'));

        $this->assertNull($file->fresh()->deleted_at);

        $outsider = $this->adminWith(['dashboard_show'], 'outsider@lib.test');
        $this->actingAs($outsider, 'admin')->get(route('admin.library.index'))->assertRedirect(route('admin.error_403'));
    }

    /** مدير الفرع بيشوف ملفات الشركة كلها — مفيش عزل بالفرع في المكتبة */
    public function test_branch_manager_sees_every_file(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);

        $branch = Branch::create(['name' => 'Alex', 'code' => 'AX', 'country' => 'Egypt', 'currency' => 'EGP', 'is_active' => true]);
        $job = JobTitle::create(['name' => 'Manager', 'is_active' => true]);
        $employee = Employee::create([
            'branch_id' => $branch->id, 'job_title_id' => $job->id, 'name' => 'Branch Boss', 'employee_code' => 'AX-0001',
            'phone' => '+201000000009', 'status' => 'active', 'basic_salary' => 6000, 'hire_date' => '2024-01-01',
        ]);

        $folder = LibraryFolder::create(['name' => 'HQ plans']);
        $this->upload('hq-plan.pdf', $folder->id);

        $manager = Admin::create([
            'name' => 'Boss', 'email' => 'boss@lib.test', 'password' => bcrypt('x'), 'main' => false,
            'role_id' => Role::where('name', 'مدير فرع')->value('id'), 'employee_id' => $employee->id,
        ]);

        $this->actingAs($manager, 'admin')
            ->get(route('admin.library.index', ['folder' => $folder->id]))
            ->assertOk()
            ->assertSee('hq-plan.pdf');

        $file = LibraryFile::first();
        $this->get(route('admin.library.files.download', $file))->assertOk();
    }

    public function test_presets_follow_the_agreed_distribution(): void
    {
        $presets = RolePresets::all();

        $this->assertNotContains('library_settings', $presets['general_manager']['permissions']);
        $this->assertContains('library_folder_manage', $presets['general_manager']['permissions']);
        $this->assertContains('library_delete', $presets['hr_manager']['permissions']);
        $this->assertEqualsCanonicalizing(['library_show', 'library_download', 'library_upload'],
            array_values(array_filter($presets['accountant']['permissions'], fn ($p) => str_starts_with($p, 'library_'))));
        $this->assertEqualsCanonicalizing(['library_show', 'library_download'],
            array_values(array_filter($presets['branch_manager']['permissions'], fn ($p) => str_starts_with($p, 'library_'))));
        $this->assertSame([], array_values(array_filter($presets['petty_cash_officer']['permissions'], fn ($p) => str_starts_with($p, 'library_'))));
    }

    // ========================================================
    //  الفولدرات
    // ========================================================

    public function test_folder_rules(): void
    {
        $this->actingAs($this->root, 'admin');

        $this->postJson(route('admin.library.folders.store'), ['name' => 'Plans'])->assertOk();
        $plans = LibraryFolder::where('name', 'Plans')->firstOrFail();

        // نفس الاسم في نفس المكان مرفوض (من غير فرق حروف كبيرة وصغيرة)
        $this->postJson(route('admin.library.folders.store'), ['name' => 'plans'])->assertStatus(422);

        $this->postJson(route('admin.library.folders.store'), ['name' => '2027', 'parent_id' => $plans->id])->assertOk();
        $child = LibraryFolder::where('name', '2027')->firstOrFail();
        $this->assertSame($plans->id, $child->parent_id);

        // مايتنقلش جوّه نفسه ولا جوّه اللي تحته
        $this->postJson(route('admin.library.folders.move', $plans), ['parent_id' => $child->id])->assertStatus(422);
        $this->postJson(route('admin.library.folders.move', $plans), ['parent_id' => $plans->id])->assertStatus(422);

        // الفولدر اللي فيه حاجة مايتحذفش
        $this->deleteJson(route('admin.library.folders.destroy', $plans))->assertStatus(422);
        $this->deleteJson(route('admin.library.folders.destroy', $child))->assertOk();
        $this->deleteJson(route('admin.library.folders.destroy', $plans))->assertOk();
        $this->assertSame(0, LibraryFolder::count());

        $this->postJson(route('admin.library.folders.store'), ['name' => 'Bad', 'color' => 'red'])->assertStatus(422);
    }

    // ========================================================
    //  الرفع والتحميل
    // ========================================================

    public function test_upload_download_and_activity(): void
    {
        $folder = LibraryFolder::create(['name' => 'Policies']);
        $this->actingAs($this->root, 'admin');

        $this->post(route('admin.library.files.store'), [
            'folder_id' => $folder->id,
            'files'     => [UploadedFile::fake()->createWithContent('Leave policy.pdf', '%PDF-1.4 policy')],
            'tags'      => 'سياسة، 2027 , HR',
        ], ['Accept' => 'application/json'])->assertOk();

        $file = LibraryFile::with('tags', 'currentVersion')->firstOrFail();
        $this->assertSame('Leave policy.pdf', $file->name);
        $this->assertSame($folder->id, $file->folder_id);
        $this->assertSame('pdf', $file->extension);
        $this->assertEqualsCanonicalizing(['سياسة', '2027', 'HR'], $file->tags->pluck('name')->all());
        $this->assertSame('local', $file->currentVersion->storage);
        Storage::disk('local')->assertExists($file->currentVersion->storage_id);

        $response = $this->get(route('admin.library.files.download', $file))->assertOk();
        $this->assertSame('%PDF-1.4 policy', $response->streamedContent());
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));

        $this->assertTrue(ActivityLog::where('subject_type', $file->getMorphClass())->where('subject_id', $file->id)->where('event', 'downloaded')->exists());

        // البحث بالوسم من أي مكان في المكتبة
        $this->get(route('admin.library.index', ['q' => '2027']))->assertOk()->assertSee('Leave policy.pdf');
    }

    public function test_upload_validation_blocks_bad_files(): void
    {
        $this->actingAs($this->root, 'admin');

        $this->postJson(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->create('run.exe', 5)]])
            ->assertStatus(422);
        // سكربت PHP متسمّي .pdf: النوع الحقيقي بيتقري من المحتوى (finfo) مش من الاسم
        $path = tempnam(sys_get_temp_dir(), 'lib');
        file_put_contents($path, '<?php echo 1; ?>');
        $this->postJson(route('admin.library.files.store'), ['files' => [new UploadedFile($path, 'page.pdf', null, null, true)]])
            ->assertStatus(422);

        config(['library.max_kb' => 10]);
        $this->postJson(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->create('big.pdf', 20, 'application/pdf')]])
            ->assertStatus(422);

        $this->assertSame(0, LibraryFile::count());
    }

    public function test_preview_only_for_pdf_and_images(): void
    {
        $this->actingAs($this->root, 'admin');

        $pdf = $this->upload('a.pdf');
        $doc = $this->upload('b.docx', content: 'PK fake docx');

        $this->get(route('admin.library.files.preview', $pdf))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('admin.library.files.preview', $doc))->assertNotFound();
    }

    public function test_links_can_be_added_and_edited(): void
    {
        $this->actingAs($this->root, 'admin');

        $this->postJson(route('admin.library.links.store'), [
            'name' => 'Marketing plan', 'external_url' => 'javascript:alert(1)',
        ])->assertStatus(422);

        $this->postJson(route('admin.library.links.store'), [
            'name' => 'Marketing plan', 'external_url' => 'https://docs.google.com/document/d/abc', 'tags' => 'خطة',
        ])->assertOk();

        $link = LibraryFile::firstOrFail();
        $this->assertTrue($link->isLink());

        $this->putJson(route('admin.library.files.update', $link), [
            'name' => 'Marketing plan 2027', 'external_url' => 'https://docs.google.com/document/d/xyz', 'tags' => 'خطة, تسويق',
        ])->assertOk();

        $this->assertSame('Marketing plan 2027', $link->fresh()->name);
        $this->assertSame(2, $link->tags()->count());
        $this->get(route('admin.library.files.download', $link))->assertRedirect();
    }

    // ========================================================
    //  النسخ
    // ========================================================

    public function test_versions(): void
    {
        $this->actingAs($this->root, 'admin');
        $file = $this->upload('budget.xlsx', content: 'v1');

        $this->post(route('admin.library.files.versions.store', $file), [
            'file' => UploadedFile::fake()->createWithContent('budget-final.xlsx', 'version two'),
            'note' => 'final numbers',
        ], ['Accept' => 'application/json'])->assertOk();

        $file->refresh();
        $this->assertSame(2, LibraryFileVersion::where('file_id', $file->id)->count());
        $this->assertSame('version two', $this->get(route('admin.library.files.download', $file))->streamedContent());

        $first = LibraryFileVersion::where('file_id', $file->id)->where('version_no', 1)->firstOrFail();
        $this->assertSame('v1', $this->get(route('admin.library.files.download', [$file, 'version' => $first->id]))->streamedContent());

        $this->postJson(route('admin.library.files.versions.use', [$file, $first->id]))->assertOk();
        $this->assertSame($first->id, $file->fresh()->current_version_id);
        $this->assertSame('v1', $this->get(route('admin.library.files.download', $file))->streamedContent());

        // نسخة ملف تاني مرفوضة
        $other = $this->upload('other.pdf');
        $this->postJson(route('admin.library.files.versions.use', [$other, $first->id]))->assertNotFound();
    }

    // ========================================================
    //  النقل والسلة
    // ========================================================

    public function test_move_trash_restore_and_force_delete(): void
    {
        $this->actingAs($this->root, 'admin');
        $folder = LibraryFolder::create(['name' => 'Contracts']);
        $a = $this->upload('a.pdf');
        $b = $this->upload('b.pdf');

        $this->postJson(route('admin.library.files.move'), ['ids' => [$a->id, $b->id], 'folder_id' => $folder->id])->assertOk();
        $this->assertSame(2, LibraryFile::where('folder_id', $folder->id)->count());

        $this->deleteJson(route('admin.library.files.destroy'), ['ids' => [$a->id, $b->id]])->assertOk();
        $this->assertSame(2, LibraryFile::onlyTrashed()->count());
        $this->get(route('admin.library.trash'))->assertOk()->assertSee('a.pdf');

        $this->post(route('admin.library.trash.restore'), ['ids' => [$a->id]])->assertRedirect();
        $this->assertNull($a->fresh()->deleted_at);

        $path = LibraryFileVersion::where('file_id', $b->id)->value('storage_id');
        Storage::disk('local')->assertExists($path);

        $this->delete(route('admin.library.trash.destroy'), ['ids' => [$b->id]])->assertRedirect();
        $this->assertNull(LibraryFile::withTrashed()->find($b->id));
        $this->assertSame(0, LibraryFileVersion::where('file_id', $b->id)->count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_purge_command_removes_old_trash_only(): void
    {
        $old = $this->upload('old.pdf');
        $recent = $this->upload('recent.pdf');

        $old->delete();
        $recent->delete();
        LibraryFile::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(40)]);

        $this->artisan('library:purge-trash')->assertSuccessful();

        $this->assertNull(LibraryFile::withTrashed()->find($old->id));
        $this->assertNotNull(LibraryFile::withTrashed()->find($recent->id));
    }

    public function test_screens_render(): void
    {
        $this->actingAs($this->root, 'admin');
        $folder = LibraryFolder::create(['name' => 'Plans']);
        LibraryFolder::create(['name' => 'Sub', 'parent_id' => $folder->id]);
        $file = $this->upload('x.pdf', $folder->id);
        $file->delete();
        $this->upload('y.pdf', $folder->id);

        $this->get(route('admin.library.index'))->assertOk()->assertSee('Plans');
        $this->get(route('admin.library.index', ['folder' => $folder->id]))->assertOk()->assertSee('Sub')->assertSee('y.pdf')->assertDontSee('x.pdf');
        $this->get(route('admin.library.index', ['folder' => 99999]))->assertNotFound();
        $this->get(route('admin.library.trash'))->assertOk()->assertSee('x.pdf');
        $this->get(route('admin.library.settings'))->assertOk();

        $html = $this->get(route('admin.library.index'))->getContent();
        $this->assertStringContainsString('fa-circle-question', $html);
        $this->assertDoesNotMatchRegularExpression('/\blibrary\.[a-z_]+\.[a-z_]+\b/', $html);
    }

    // ========================================================
    //  جوجل درايف
    // ========================================================

    public function test_google_drive_connect_upload_download_and_delete(): void
    {
        config([
            'library.driver' => 'google',
            'library.google.client_id' => 'client-id',
            'library.google.client_secret' => 'client-secret',
            'library.google.redirect_uri' => 'https://hr.example.com/admin/library/drive/callback',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => 3600, 'scope' => 'https://www.googleapis.com/auth/drive.file']),
            'www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'company@example.com']]),
            'www.googleapis.com/drive/v3/files?fields=id' => Http::response(['id' => 'folder-root']),
            'www.googleapis.com/drive/v3/files?q=*' => Http::response(['files' => []]),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/session/abc']),
            'www.googleapis.com/upload/session/abc' => Http::response(['id' => 'drive-file-1']),
            'www.googleapis.com/drive/v3/files/drive-file-1?alt=media' => Http::response('drive content'),
            'www.googleapis.com/drive/v3/files/drive-file-1' => Http::response('', 204),
        ]);

        $this->actingAs($this->root, 'admin');

        // الربط: الـ state لازم يطابق اللي اتحفظ في الجلسة
        $redirect = $this->get(route('admin.library.drive.connect'))->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', $redirect->headers->get('Location'));
        $this->assertStringContainsString('drive.file', urldecode($redirect->headers->get('Location')));

        $this->get(route('admin.library.drive.callback', ['code' => 'abc', 'state' => 'wrong']))->assertRedirect(route('admin.library.settings'));
        $this->assertNull(LibraryDriveConnection::current());

        // الـ state بيتستخدم مرة واحدة — المحاولة الغلط بتلغيه، فبنبدأ تاني
        $this->get(route('admin.library.drive.connect'));
        $state = session('library_drive_oauth_state');
        $this->get(route('admin.library.drive.callback', ['code' => 'abc', 'state' => $state]))->assertRedirect(route('admin.library.settings'));

        $connection = LibraryDriveConnection::current();
        $this->assertSame('company@example.com', $connection->email);
        $this->assertSame('folder-root', $connection->root_folder_id);
        $this->assertSame('refresh-1', $connection->refresh_token);
        // التوكن متشفّر في قاعدة البيانات
        $this->assertNotSame('refresh-1', \DB::table('library_drive_connections')->value('refresh_token'));

        // الرفع
        $this->post(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->createWithContent('plan.pdf', '%PDF plan')]], ['Accept' => 'application/json'])
            ->assertOk();

        $file = LibraryFile::with('currentVersion')->firstOrFail();
        $this->assertSame('google', $file->currentVersion->storage);
        $this->assertSame('drive-file-1', $file->currentVersion->storage_id);

        // الملف بيترفع جوّه فولدر الشهر (اللي اتعمل جوّه الفولدر الرئيسي)
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'uploadType=resumable')
            && data_get(json_decode($r->body(), true), 'parents.0') === 'folder-root'
            && str_ends_with((string) data_get(json_decode($r->body(), true), 'name'), '-plan.pdf'));

        // التحميل
        $this->assertSame('drive content', $this->get(route('admin.library.files.download', $file))->streamedContent());

        // الحذف النهائي بيمسح من درايف
        $file->delete();
        $this->delete(route('admin.library.trash.destroy'), ['ids' => [$file->id]])->assertRedirect();
        $this->assertNull(LibraryFile::withTrashed()->find($file->id));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/files/drive-file-1'));
    }

    public function test_revoked_drive_access_alerts_settings_admins(): void
    {
        config([
            'library.driver' => 'google',
            'library.google.client_id' => 'client-id',
            'library.google.client_secret' => 'client-secret',
        ]);

        LibraryDriveConnection::create(['email' => 'company@example.com', 'refresh_token' => 'dead', 'root_folder_id' => 'root']);
        Cache::flush();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400),
        ]);

        $this->actingAs($this->root, 'admin');

        $this->postJson(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->createWithContent('a.pdf', '%PDF a')]])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => __('library.drive.auth_failed')]);

        $this->assertSame(0, LibraryFile::count());
        $this->assertNotNull(LibraryDriveConnection::current()->last_error);
        $this->assertTrue(AdminNotification::where('admin_id', $this->root->id)->where('type', 'library_drive_error')->exists());
        $sent = AdminNotification::where('type', 'library_drive_error')->count();

        // عطل تاني في نفس الساعات: مفيش إشعار مكرر
        $this->postJson(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->createWithContent('b.pdf', '%PDF b')]])->assertStatus(422);
        $this->assertSame($sent, AdminNotification::where('type', 'library_drive_error')->count());
    }

    public function test_upload_is_blocked_when_drive_is_not_connected(): void
    {
        config(['library.driver' => 'google', 'library.google.client_id' => 'id', 'library.google.client_secret' => 'secret']);

        $this->actingAs($this->root, 'admin');

        $this->postJson(route('admin.library.files.store'), ['files' => [UploadedFile::fake()->createWithContent('a.pdf', '%PDF a')]])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => __('library.drive.not_connected')]);

        $this->get(route('admin.library.index'))->assertOk()->assertSee(__('library.drive.not_connected'));
    }

    // ========================================================
    //  مساعدات
    // ========================================================

    private function adminWith(array $permissions, string $email, bool $main = false): Admin
    {
        $role = Role::create(['name' => 'Role ' . $email, 'roles' => $permissions]);

        return Admin::create([
            'name' => 'Admin ' . $email, 'email' => $email, 'password' => bcrypt('x'),
            'main' => $main, 'role_id' => $role->id,
        ]);
    }

    /** لوحة التفاصيل بتعرض آخر ١٠ نسخ بس، و"عرض الكل" بيجيبهم كلهم. */
    public function test_details_limit_versions_until_show_all(): void
    {
        $this->actingAs($this->root, 'admin');
        $file = $this->upload('report.pdf', content: 'v1');

        for ($i = 2; $i <= 12; $i++) {
            $this->post(route('admin.library.files.versions.store', $file), [
                'file' => UploadedFile::fake()->createWithContent('report.pdf', "v{$i}"),
            ], ['Accept' => 'application/json'])->assertOk();
        }

        // رجوع لنسخة قديمة: الحالية برا آخر ١٠ ولازم تفضل ظاهرة في العنوان
        $first = LibraryFileVersion::where('file_id', $file->id)->where('version_no', 1)->firstOrFail();
        $this->postJson(route('admin.library.files.versions.use', [$file, $first->id]))->assertOk();

        $preview = $this->get(route('admin.library.files.show', $file))->assertOk();
        $this->assertCount(\App\Http\Controllers\Admin\Library\LibraryController::VERSIONS_PREVIEW, $preview->viewData('file')->versions);
        $preview->assertSee(__('library.show_all_versions', ['count' => 12]));
        $preview->assertSee(__('library.version_n', ['n' => 1]));

        $all = $this->get(route('admin.library.files.show', [$file, 'all_versions' => 1]))->assertOk();
        $this->assertCount(12, $all->viewData('file')->versions);
        $all->assertDontSee(__('library.show_all_versions', ['count' => 12]));
    }

    private function upload(string $name, ?int $folderId = null, string $content = '%PDF-1.4 test'): LibraryFile
    {
        $result = app(\App\Services\Library\LibraryService::class)->upload(
            [UploadedFile::fake()->createWithContent($name, $content)],
            $folderId,
            $this->root,
        );

        return $result['files'][0];
    }
}
