<?php

namespace App\Http\Controllers\Admin\Library\Concerns;

use App\Services\Library\LibraryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * عمليات شاشة المكتبة بتتبعت بـ fetch: النجاح بيرجع JSON والرسالة بتتحفظ
 * flash فتظهر بعد ما الصفحة تتحدّث. الفشل المتوقع (LibraryException)
 * بيرجع 422 برسالة مفهومة.
 *
 * طلب عادي (من غير JS) بيرجع للصفحة اللي قبلها بنفس الرسالة.
 */
trait RespondsWithLibraryJson
{
    protected function attempt(\Closure $action, string $successKey, array $replace = []): JsonResponse|RedirectResponse
    {
        try {
            $result = $action();
        } catch (LibraryException $e) {
            return request()->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withInput()->with('error', $e->getMessage());
        }

        $message = __($successKey, is_array($result) ? array_merge($replace, $result) : $replace);
        $warning = is_array($result) ? ($result['warning'] ?? null) : null;

        session()->flash('success', $message);

        if ($warning) {
            session()->flash('warning', $warning);
        }

        return request()->expectsJson()
            ? response()->json(['message' => $message, 'warning' => $warning])
            : back()->with('success', $message);
    }

    /** @return array<int, int> */
    protected function ids(): array
    {
        $ids = request()->validate([
            'ids'   => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ])['ids'];

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
