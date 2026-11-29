<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * فولدر في مكتبة الملفات — الشجرة كلها في قاعدة البيانات بس.
 *
 * مفيش soft delete: الفولدر بيتحذف وهو فاضي بس (مفيهوش ملفات ولا فولدرات
 * فرعية)، فمفيش حاجة تضيع. الملفات اللي في السلة وكانت جوّاه بترجع للجذر.
 */
class LibraryFolder extends Model
{
    use LogsActivity;

    protected $fillable = ['parent_id', 'name', 'color', 'description', 'created_by'];

    protected $casts = [
        'parent_id' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(LibraryFile::class, 'folder_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    /**
     * كل الفولدرات (عمودين تلاتة بس) — الشجرة بتتبني منها في PHP.
     * عدد الفولدرات في شركة بالمئات مش أكتر، فاستعلام واحد أرخص من التحميل التدريجي.
     *
     * @return Collection<int, self>
     */
    public static function allLight(): Collection
    {
        return static::query()
            ->select('id', 'parent_id', 'name', 'color', 'description')
            ->orderBy('name')
            ->get()
            ->keyBy('id');
    }

    /**
     * سلسلة الفولدرات من الجذر لحد الفولدر ده (للـ breadcrumb).
     *
     * @param  Collection<int, self>  $all  من allLight()
     * @return array<int, self>
     */
    public function ancestry(Collection $all): array
    {
        $chain = [];
        $current = $all->get($this->id) ?? $this;
        $guard = 0;

        while ($current && $guard++ < 100) {
            array_unshift($chain, $current);
            $current = $current->parent_id ? $all->get($current->parent_id) : null;
        }

        return $chain;
    }

    /**
     * أرقام الفولدر ده وكل اللي تحته.
     *
     * @param  Collection<int, self>  $all
     * @return array<int, int>
     */
    public static function descendantIds(int $id, Collection $all): array
    {
        $byParent = $all->groupBy('parent_id');
        $ids = [$id];
        $queue = [$id];

        while ($queue) {
            $next = array_shift($queue);

            foreach ($byParent->get($next, collect()) as $child) {
                if (! in_array($child->id, $ids, true)) {
                    $ids[] = $child->id;
                    $queue[] = $child->id;
                }
            }
        }

        return $ids;
    }
}
