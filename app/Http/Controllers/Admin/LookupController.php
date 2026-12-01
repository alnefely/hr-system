<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * بحث القوائم المنسدلة اللي بتكبر مع الوقت (Select2 بـ AJAX).
 *
 * قبل كده كل شاشة كانت بتحمّل كل العملاء / كل المشاريع جوّه الـ select
 * مع كل فتح للصفحة — رقم بيكبر للأبد. دلوقتي القائمة بتجيب ٢٠ نتيجة في
 * الصفحة حسب اللي بيتكتب، والـ select2 بيطلب الباقي وهو بيسكرول.
 *
 * الرد بصيغة Select2: {results: [{id, text}], pagination: {more}}
 */
class LookupController extends Controller
{
    public const PER_PAGE = 20;

    /**
     * العملاء — للفاتورة (إضافة / تعديل) وفلتر شاشة المبيعات.
     * ?all=1 بيرجّع الموقوفين كمان (للفلتر: فواتير قديمة لعميل اتوقف).
     */
    public function customers(Request $request): JsonResponse
    {
        abort_unless($this->canAny(['sale_show', 'sale_create', 'sale_update']), 403);

        $term = $this->term($request);

        $page = Customer::query()
            ->unless($request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->when($term !== '', fn ($q) => $this->whereLike($q, ['name', 'phone', 'code', 'company_name'], $term))
            ->orderBy('name')
            ->simplePaginate(self::PER_PAGE, ['id', 'name', 'phone']);

        return $this->respond($page->getCollection()->map(fn (Customer $c) => [
            'id'   => $c->id,
            'text' => self::customerLabel($c),
        ])->all(), $page->hasMorePages());
    }

    /**
     * المشاريع — لفلاتر المهام (القائمة / اللوحة / التقويم / التقارير).
     * بيشمل المنتهية عشان تقدر تفلتر عليها. العزل بالفرع من الـ Global Scope.
     * ?with_none=1 بيضيف "بدون مشروع" أول الصفحة الأولى.
     */
    public function projects(Request $request): JsonResponse
    {
        abort_unless($this->canAny(['task_show', 'task_board', 'task_report']), 403);

        $term = $this->term($request);

        $page = Project::query()
            ->when($term !== '', fn ($q) => $this->whereLike($q, ['name', 'code'], $term))
            ->orderBy('name')
            ->simplePaginate(self::PER_PAGE, ['id', 'name']);

        $results = $page->getCollection()->map(fn (Project $p) => ['id' => $p->id, 'text' => $p->name])->all();

        if ($request->boolean('with_none') && $term === '' && $page->onFirstPage()) {
            array_unshift($results, ['id' => 'none', 'text' => __('task.filters.no_project')]);
        }

        return $this->respond($results, $page->hasMorePages());
    }

    /** نص العميل في القائمة: الاسم (التليفون). */
    public static function customerLabel(Customer $customer): string
    {
        return $customer->name . ($customer->phone ? ' (' . $customer->phone . ')' : '');
    }

    private function term(Request $request): string
    {
        return trim((string) $request->query('q', ''));
    }

    /**
     * بحث LIKE في كذا عمود. "%" و"_" اللي المستخدم بيكتبهم بيتهرّبوا عشان
     * مايبقوش wildcard — بـ ESCAPE '!' صريح لأن SQLite (الاختبارات) مالوش
     * حرف هروب افتراضي زي MySQL.
     */
    private function whereLike($query, array $columns, string $term)
    {
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';

        return $query->where(function ($w) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $w->orWhereRaw($w->getGrammar()->wrap($column) . " LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    private function canAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (admin_can($permission)) {
                return true;
            }
        }

        return false;
    }

    private function respond(array $results, bool $more): JsonResponse
    {
        return response()->json(['results' => $results, 'pagination' => ['more' => $more]]);
    }
}
