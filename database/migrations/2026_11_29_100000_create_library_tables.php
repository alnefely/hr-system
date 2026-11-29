<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مكتبة ملفات الشركة.
 *
 * شجرة الفولدرات في قاعدة البيانات بس — مش متكررة على Google Drive:
 * النقل وإعادة التسمية عملية على الجدول، فورية ومن غير أي طلب لجوجل.
 *
 * كل ملف ليه نسخ (library_file_versions)، وكل نسخة شايلة مكانها في
 * التخزين (storage + storage_id = رقم الملف على درايف أو المسار المحلي).
 *
 * library_drive_connections: صف واحد بحساب جوجل المربوط. التوكن متشفّر.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('library_folders')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('color', 20)->nullable();
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['parent_id', 'name'], 'library_folders_parent_name_idx');
        });

        Schema::create('library_files', function (Blueprint $table) {
            $table->id();
            // null = الجذر. حذف الفولدر بيتم وهو فاضي بس، فالملفات اللي في السلة بترجع للجذر
            $table->foreignId('folder_id')->nullable()->constrained('library_folders')->nullOnDelete();
            // file = ملف مرفوع · link = رابط خارجي (Google Doc / Sheet ...)
            $table->string('type', 10)->default('file');
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->string('extension', 20)->nullable();
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->string('external_url', 2000)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['folder_id', 'deleted_at'], 'library_files_folder_idx');
            $table->index('name', 'library_files_name_idx');
            $table->index('deleted_at', 'library_files_deleted_idx');
        });

        Schema::create('library_file_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('library_files')->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            // google | local — مكان النسخة دي بالظبط
            $table->string('storage', 20);
            $table->string('storage_id', 1000);
            $table->string('original_name', 255);
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['file_id', 'version_no'], 'library_versions_file_no_unique');
            $table->index('sha256', 'library_versions_sha_idx');
        });

        Schema::table('library_files', function (Blueprint $table) {
            $table->foreign('current_version_id', 'library_files_current_version_fk')
                ->references('id')->on('library_file_versions')->nullOnDelete();
        });

        Schema::create('library_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        Schema::create('library_file_tag', function (Blueprint $table) {
            $table->foreignId('file_id')->constrained('library_files')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('library_tags')->cascadeOnDelete();

            $table->primary(['file_id', 'tag_id']);
        });

        Schema::create('library_drive_connections', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->text('refresh_token')->nullable();
            $table->string('root_folder_id')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->string('last_error', 1000)->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('library_files', function (Blueprint $table) {
            $table->dropForeign('library_files_current_version_fk');
        });

        Schema::dropIfExists('library_drive_connections');
        Schema::dropIfExists('library_file_tag');
        Schema::dropIfExists('library_tags');
        Schema::dropIfExists('library_file_versions');
        Schema::dropIfExists('library_files');
        Schema::dropIfExists('library_folders');
    }
};
