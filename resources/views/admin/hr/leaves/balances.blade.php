@extends('layouts.admin.app')
@section('title', __('leave.balances_title'))

@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom flex-wrap gap-2">
        <h5 class="card-title mb-0">
            <i class="fa-solid fa-scale-balanced text-primary me-2"></i> {{ __('leave.balances_title') }} لعام {{ $year }}
        </h5>
        <div class="d-flex gap-2 align-items-center">
            <form action="{{ route('admin.leaves.balances') }}" method="GET" class="d-flex gap-2 align-items-center">
                <select name="year" class="form-select form-select-sm select2" onchange="this.form.submit()">
                    @for($y = date('Y') + 1; $y >= date('Y') - 3; $y--)
                        <option value="{{ $y }}" @selected($y == $year)>{{ $y }}</option>
                    @endfor
                </select>
            </form>
            <a href="{{ route('admin.leaves.index') }}" class="btn btn-label-secondary waves-effect">
                <i class="fa-solid fa-arrow-right icon-back me-1" aria-hidden="true"></i> {{ __('leave.title') }}
            </a>
        </div>
    </div>

    <div class="card-body pt-4">
        @php
            // الترتيب على أعمدة الجدول الفعلية؛ "المتبقي" محسوب فمالوش ترتيب ولا بحث
            $columns = [
                ['data' => 'employee_html', 'name' => 'employee.name'],
                ['data' => 'annual_html', 'name' => 'annual_balance', 'searchable' => false],
                ['data' => 'remaining_annual_html', 'name' => 'remaining_annual', 'orderable' => false, 'searchable' => false],
                ['data' => 'casual_html', 'name' => 'casual_balance', 'searchable' => false],
                ['data' => 'remaining_casual_html', 'name' => 'remaining_casual', 'orderable' => false, 'searchable' => false],
                ['data' => 'sick_html', 'name' => 'sick_balance', 'searchable' => false],
                ['data' => 'remaining_sick_html', 'name' => 'remaining_sick', 'orderable' => false, 'searchable' => false],
            ];
            $headers = [
                __('leave.fields.employee'),
                'الإجازات السنوية (المستحق / المستهلك)',
                'المتبقي سنوي',
                'الإجازات العارضة (المستحق / المستهلك)',
                'المتبقي عارضة',
                'الإجازات المرضية (المستحق / المستهلك)',
                'المتبقي مرضي',
            ];
            if (admin_can('leave_balance_manage')) {
                $columns[] = ['data' => 'actions', 'name' => 'actions', 'orderable' => false, 'searchable' => false];
                $headers[] = __('global.actions');
            }
        @endphp

        <x-dataTable.table
            :columns="$headers"
            :fields="$columns"
            :order="[[0, 'ASC']]"
            :url="route('admin.leaves.balances', ['year' => $year])"
        />
    </div>
</div>

{{-- Edit Balance Modal --}}
@if(admin_can('leave_balance_manage'))
    <div class="modal fade" id="editBalanceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="editBalanceForm" action="" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square text-primary me-2"></i> تعديل رصيد الإجازات: <span id="modal_employee_name" class="text-primary"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body pt-3">
                        <div class="alert alert-info py-2 px-3 mb-3 small d-flex align-items-center">
                            <i class="fa-solid fa-circle-info me-2 fs-6"></i>
                            <div>الرصيد المستهلك يُحسب تلقائياً وبدقة من سجل طلبات الإجازات المعتمدة، ويُتاح هنا فقط تعديل الرصيد السنوي المستحق.</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">الرصيد السنوي المستحق <span class="text-danger">*</span> <x-inputs.tip :text="__('leave.hints.entitled')" /></label>
                                <input type="number" step="0.5" min="0" name="annual_balance" id="modal_annual_balance" class="form-control" required dir="ltr" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted">السنوي المستهلك (محسوب آلياً) <x-inputs.tip :text="__('leave.hints.used')" /></label>
                                <input type="text" id="modal_used_annual" class="form-control bg-transparent text-muted" readonly dir="ltr" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">الرصيد العارض المستحق <span class="text-danger">*</span> <x-inputs.tip :text="__('leave.hints.entitled')" /></label>
                                <input type="number" step="0.5" min="0" name="casual_balance" id="modal_casual_balance" class="form-control" required dir="ltr" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted">العارض المستهلك (محسوب آلياً) <x-inputs.tip :text="__('leave.hints.used')" /></label>
                                <input type="text" id="modal_used_casual" class="form-control bg-transparent text-muted" readonly dir="ltr" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">الرصيد المرضي المستحق <span class="text-danger">*</span> <x-inputs.tip :text="__('leave.hints.entitled')" /></label>
                                <input type="number" step="0.5" min="0" name="sick_balance" id="modal_sick_balance" class="form-control" required dir="ltr" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted">المرضي المستهلك (محسوب آلياً) <x-inputs.tip :text="__('leave.hints.used')" /></label>
                                <input type="text" id="modal_used_sick" class="form-control bg-transparent text-muted" readonly dir="ltr" />
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-label-secondary waves-effect" data-bs-dismiss="modal">{{ __('global.cancel') }}</button>
                        <button type="submit" class="btn btn-primary waves-effect waves-light"><i class="fa-solid fa-check me-1"></i> {{ __('global.save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
@endsection

@push('js')
<script>
document.addEventListener('DOMContentLoaded', function() {
    $(document).on('click', '.edit-balance-btn', function() {
        let btn = $(this);
        let id = btn.data('id');
        let baseUrl = "{{ url('admin/leaves/balances') }}";
        $('#editBalanceForm').attr('action', baseUrl + '/' + id);
        $('#modal_employee_name').text(btn.data('name'));
        $('#modal_annual_balance').val(btn.data('annual'));
        $('#modal_used_annual').val(btn.data('used-annual'));
        $('#modal_casual_balance').val(btn.data('casual'));
        $('#modal_used_casual').val(btn.data('used-casual'));
        $('#modal_sick_balance').val(btn.data('sick'));
        $('#modal_used_sick').val(btn.data('used-sick'));
        $('#editBalanceModal').modal('show');
    });
});
</script>
@endpush
