<?php

namespace App\Console\Commands;

use App\Services\Library\LibraryService;
use Illuminate\Console\Command;

/**
 * حذف نهائي لملفات سلة المكتبة الأقدم من المدة المحددة — من النظام ومن
 * التخزين (جوجل درايف) بكل نسخها.
 *
 * لو التخزين مش متاح (الحساب مش مربوط مثلاً) الأمر بيقف من غير ما يمسح
 * أي صف، والمحاولة الجاية بكرة.
 */
class PurgeLibraryTrashCommand extends Command
{
    protected $signature = 'library:purge-trash {--days= : الأيام قبل الحذف النهائي (الافتراضي من config/library.php)}';

    protected $description = 'Permanently delete library files that stayed in the trash longer than the retention period';

    public function handle(LibraryService $library): int
    {
        $days = (int) ($this->option('days') ?: config('library.trash_days', 30));

        if ($days < 1) {
            $this->error('--days must be at least 1.');

            return self::INVALID;
        }

        $count = $library->purgeTrash($days);

        $this->info("Purged {$count} file(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
