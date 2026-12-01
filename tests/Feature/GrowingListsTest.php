<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LookupController;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\Project;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesChannel;
use App\Services\Projects\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * القوائم اللي بتكبر مع الوقت مابتتحمّلش كلها مرة واحدة:
 * العملاء والمشاريع بالبحث (AJAX + صفحات)، وأرصدة الإجازات جدول server-side.
 */
class GrowingListsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'Full', 'roles' => all_roles()]);
        $this->admin = Admin::create([
            'name' => 'Root', 'email' => 'root@lists.test',
            'password' => bcrypt('x'), 'main' => true, 'role_id' => $role->id,
        ]);
        $this->actingAs($this->admin, 'admin');

        $this->branch = Branch::create(['name' => 'HQ', 'code' => 'GL', 'country' => 'Egypt', 'currency' => 'EGP', 'is_active' => true]);
    }

    private function customer(string $name, ?string $phone = null, bool $active = true): Customer
    {
        static $n = 0;

        return Customer::create(['code' => 'C-GL-' . (++$n), 'name' => $name, 'phone' => $phone, 'is_active' => $active]);
    }

    private function adminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'Limited ' . uniqid(), 'roles' => $permissions]);

        return Admin::create([
            'name' => 'Limited', 'email' => uniqid() . '@lists.test',
            'password' => bcrypt('x'), 'main' => false, 'role_id' => $role->id,
        ]);
    }

    // ========================================================
    //  العملاء
    // ========================================================

    public function test_customer_lookup_searches_by_name_or_phone(): void
    {
        $this->customer('شركة النور', '01011112222');
        $this->customer('مؤسسة الأمل', '01233334444');

        $this->getJson(route('admin.lookup.customers', ['q' => 'النور']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.text', 'شركة النور (01011112222)');

        $this->getJson(route('admin.lookup.customers', ['q' => '0123333']))
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.text', 'مؤسسة الأمل (01233334444)');
    }

    public function test_customer_lookup_is_paginated(): void
    {
        for ($i = 1; $i <= LookupController::PER_PAGE + 5; $i++) {
            $this->customer(sprintf('عميل %02d', $i));
        }

        $this->getJson(route('admin.lookup.customers'))
            ->assertJsonCount(LookupController::PER_PAGE, 'results')
            ->assertJsonPath('pagination.more', true);

        $this->getJson(route('admin.lookup.customers', ['page' => 2]))
            ->assertJsonCount(5, 'results')
            ->assertJsonPath('pagination.more', false);
    }

    /** الفورم بيعرض النشطين بس، والفلتر (all=1) بيشمل الموقوفين. */
    public function test_inactive_customers_only_in_filter_lookup(): void
    {
        $this->customer('عميل نشط');
        $this->customer('عميل موقوف', active: false);

        $this->getJson(route('admin.lookup.customers'))->assertJsonCount(1, 'results');
        $this->getJson(route('admin.lookup.customers', ['all' => 1]))->assertJsonCount(2, 'results');
    }

    /** "%" بيتدوّر عليه كحرف عادي مش wildcard يرجّع كل العملاء. */
    public function test_customer_lookup_escapes_like_wildcards(): void
    {
        $this->customer('خصم 50% للعميل');
        $this->customer('عميل عادي');

        $this->getJson(route('admin.lookup.customers', ['q' => '%']))->assertJsonCount(1, 'results');
    }

    public function test_customer_lookup_requires_a_sales_permission(): void
    {
        $this->customer('عميل');

        $this->actingAs($this->adminWith(['dashboard_show']), 'admin')
            ->getJson(route('admin.lookup.customers'))
            ->assertForbidden();

        $this->actingAs($this->adminWith(['sale_create']), 'admin')
            ->getJson(route('admin.lookup.customers'))
            ->assertOk();
    }

    /** شاشات المبيعات مابقتش بتحمّل كل العملاء — المختار بس. */
    public function test_sale_forms_render_only_the_selected_customer(): void
    {
        $picked = $this->customer('العميل المختار', '01099998888');
        $this->customer('عميل تاني مايظهرش');

        $this->get(route('admin.sales.create'))
            ->assertOk()
            ->assertViewMissing('customers')
            ->assertDontSee('عميل تاني مايظهرش')
            ->assertSee(route('admin.lookup.customers'), false);

        $this->get(route('admin.sales.index', ['customer_id' => $picked->id]))
            ->assertOk()
            ->assertSee('العميل المختار')
            ->assertDontSee('عميل تاني مايظهرش');

        $channel = SalesChannel::create(['name' => 'Direct', 'code' => 'GL-DIR', 'is_active' => true]);
        $sale = Sale::create([
            'invoice_number' => 'INV-GL-1', 'customer_id' => $picked->id, 'branch_id' => $this->branch->id,
            'sales_channel_id' => $channel->id, 'sale_date' => '2026-12-01', 'currency' => 'EGP',
            'subtotal' => 100, 'total_amount' => 100, 'paid_amount' => 0, 'payment_status' => 'unpaid',
            'created_by' => $this->admin->id,
        ]);

        // العميل اتوقف بعد الفاتورة — التعديل لازم يفضل عارض اسمه وتليفونه
        $picked->update(['is_active' => false]);

        $this->get(route('admin.sales.edit', $sale))
            ->assertOk()
            ->assertSee('العميل المختار (01099998888)')
            ->assertDontSee('عميل تاني مايظهرش');
    }

    // ========================================================
    //  المشاريع
    // ========================================================

    private function project(string $name): Project
    {
        $lead = Employee::first() ?? Employee::create([
            'branch_id' => $this->branch->id, 'job_title_id' => JobTitle::create(['name' => 'Staff', 'is_active' => true])->id,
            'name' => 'Lead', 'employee_code' => 'E-GL-1', 'phone' => '01000000099', 'status' => 'active',
            'basic_salary' => 3000, 'hire_date' => '2024-01-01',
        ]);

        return app(ProjectService::class)->create([
            'name' => $name, 'branch_id' => $this->branch->id, 'manager_id' => $lead->id,
        ], $this->admin);
    }

    public function test_project_lookup_searches_and_offers_no_project(): void
    {
        $this->project('موقع الشركة');
        $this->project('تطبيق الموبايل');

        $this->getJson(route('admin.lookup.projects', ['q' => 'موقع']))
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.text', 'موقع الشركة');

        // "بدون مشروع" أول الصفحة الأولى بس، ومن غير بحث
        $this->getJson(route('admin.lookup.projects', ['with_none' => 1]))
            ->assertJsonCount(3, 'results')
            ->assertJsonPath('results.0.id', 'none');
        $this->getJson(route('admin.lookup.projects', ['with_none' => 1, 'q' => 'موقع']))
            ->assertJsonCount(1, 'results');
    }

    public function test_task_filters_render_only_the_selected_project(): void
    {
        $picked = $this->project('المشروع المختار');
        $this->project('مشروع تاني مايظهرش');

        foreach (['admin.tasks.index', 'admin.tasks.board', 'admin.tasks.calendar', 'admin.tasks.reports'] as $route) {
            $this->get(route($route, ['project_id' => $picked->id]))
                ->assertOk()
                ->assertSee('المشروع المختار')
                ->assertDontSee('مشروع تاني مايظهرش')
                ->assertSee(route('admin.lookup.projects'), false);
        }
    }

    public function test_project_lookup_requires_a_task_permission(): void
    {
        $this->actingAs($this->adminWith(['dashboard_show']), 'admin')
            ->getJson(route('admin.lookup.projects'))
            ->assertForbidden();
    }

    // ========================================================
    //  أرصدة الإجازات
    // ========================================================

    public function test_leave_balances_are_a_paginated_server_side_table(): void
    {
        $title = JobTitle::create(['name' => 'Staff', 'is_active' => true]);
        for ($i = 1; $i <= 12; $i++) {
            Employee::create([
                'branch_id' => $this->branch->id, 'job_title_id' => $title->id, 'name' => sprintf('موظف %02d', $i),
                'employee_code' => 'E-LB-' . $i, 'phone' => sprintf('010000001%02d', $i), 'status' => 'active',
                'basic_salary' => 3000, 'hire_date' => '2024-01-01',
            ]);
        }

        // فتح الصفحة بيعمل الأرصدة الافتراضية، ومابيعرضش صفوف (الجدول AJAX)
        $this->get(route('admin.leaves.balances', ['year' => 2026]))
            ->assertOk()
            ->assertDontSee('موظف 01');

        $json = $this->getJson(route('admin.leaves.balances', [
            'year' => 2026, 'draw' => 1, 'start' => 0, 'length' => 10,
            'columns' => [['data' => 'employee_html', 'name' => 'employee.name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']]],
            'order' => [['column' => 0, 'dir' => 'asc']],
        ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();

        $this->assertSame(12, $json['recordsTotal']);
        $this->assertCount(10, $json['data']);
        $this->assertStringContainsString('موظف 01', $json['data'][0]['employee_html']);
        $this->assertStringContainsString('edit-balance-btn', $json['data'][0]['actions']);
    }
}
