{{-- زر تعديل رصيد الإجازات في جدول الأرصدة. البيانات بتتقري في الـ modal من data-* --}}
<button type="button" class="btn btn-sm btn-outline-primary waves-effect edit-balance-btn"
    data-id="{{ $bal->id }}"
    data-name="{{ $bal->employee?->name }}"
    data-annual="{{ $bal->annual_balance }}"
    data-used-annual="{{ $bal->used_annual }}"
    data-casual="{{ $bal->casual_balance }}"
    data-used-casual="{{ $bal->used_casual }}"
    data-sick="{{ $bal->sick_balance }}"
    data-used-sick="{{ $bal->used_sick }}">
    <i class="fa-solid fa-pen-to-square me-1"></i> تعديل الرصيد
</button>
