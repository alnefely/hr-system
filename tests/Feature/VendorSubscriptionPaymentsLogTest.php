<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Role;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Models\VendorSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * سجل دفعات الاشتراك في صفحة التفاصيل: طريقة الدفع بالعربي، تقسيم
 * الصفحات، فلتر الفترة، الطباعة، تصدير Excel، وعدد استعلامات ثابت.
 */
class VendorSubscriptionPaymentsLogTest extends TestCase
{
    use RefreshDatabase;

    protected VendorSubscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();

        $role  = Role::create(['name' => 'Full', 'roles' => all_roles()]);
        $admin = Admin::create([
            'name' => 'Root', 'email' => 'root@vendor.test',
            'password' => bcrypt('x'), 'main' => true, 'role_id' => $role->id,
        ]);
        $this->actingAs($admin, 'admin');

        $vendor = Vendor::create(['code' => 'V-TEST', 'name' => 'محمد علي صاحب المقر']);

        $this->subscription = VendorSubscription::create([
            'title'         => 'ايجار المكان',
            'vendor_id'     => $vendor->id,
            'type'          => 'subscription',
            'billing_cycle' => 'monthly',
            'cost'          => 25650,
            'currency'      => 'EGP',
            'start_date'    => '2026-01-01',
            'status'        => 'active',
        ]);
    }

    /** دفعة شهرية لكل شهر من يناير لعدد الشهور المطلوب. */
    private function payMonths(int $months, string $method = 'bank_transfer'): void
    {
        for ($m = 1; $m <= $months; $m++) {
            VendorPayment::create([
                'vendor_subscription_id' => $this->subscription->id,
                'amount'                 => 1000,
                'payment_date'           => sprintf('2026-%02d-01', $m),
                'payment_method'         => $method,
            ]);
        }
    }

    private function showUrl(array $query = []): string
    {
        return route('admin.vendor-subscriptions.show', [$this->subscription->id] + $query);
    }

    public function test_payment_method_is_shown_translated(): void
    {
        $this->payMonths(1);

        $this->get($this->showUrl())
            ->assertOk()
            ->assertSee(__('vendor_subscription.payment_methods.bank_transfer'))
            ->assertDontSee('>bank_transfer<', false);
    }

    public function test_payments_are_paginated(): void
    {
        $this->payMonths(12);
        VendorPayment::create([
            'vendor_subscription_id' => $this->subscription->id,
            'amount' => 1000, 'payment_date' => '2025-12-01', 'payment_method' => 'cash',
        ]);
        VendorPayment::create([
            'vendor_subscription_id' => $this->subscription->id,
            'amount' => 1000, 'payment_date' => '2025-11-01', 'payment_method' => 'cash',
        ]);
        VendorPayment::create([
            'vendor_subscription_id' => $this->subscription->id,
            'amount' => 1000, 'payment_date' => '2025-10-01', 'payment_method' => 'cash',
        ]);
        VendorPayment::create([
            'vendor_subscription_id' => $this->subscription->id,
            'amount' => 1000, 'payment_date' => '2025-09-01', 'payment_method' => 'cash',
        ]);

        $response = $this->get($this->showUrl());

        $payments = $response->viewData('payments');
        $this->assertCount(15, $payments->items());
        $this->assertEquals(16, $payments->total());
        // الإجمالي على كل الدفعات مش الصفحة بس
        $this->assertEquals(16000, (float) $response->viewData('summary')->payments_total);
    }

    public function test_period_filter_limits_rows_and_total(): void
    {
        $this->payMonths(6);

        $response = $this->get($this->showUrl(['date_from' => '2026-02-01', 'date_to' => '2026-04-30']));

        $this->assertEquals(3, $response->viewData('payments')->total());
        $this->assertEquals(3000, (float) $response->viewData('summary')->payments_total);
    }

    public function test_reversed_period_is_swapped(): void
    {
        $this->payMonths(6);

        $response = $this->get($this->showUrl(['date_from' => '2026-04-30', 'date_to' => '2026-02-01']));

        $this->assertEquals(3, $response->viewData('payments')->total());
    }

    public function test_print_shows_all_rows_of_the_period(): void
    {
        $this->payMonths(12);
        for ($i = 0; $i < 8; $i++) {
            VendorPayment::create([
                'vendor_subscription_id' => $this->subscription->id,
                'amount' => 1000, 'payment_date' => '2025-06-01', 'payment_method' => 'cash',
            ]);
        }

        $response = $this->get($this->showUrl(['print' => 1]));

        $response->assertOk();
        $this->assertCount(20, $response->viewData('payments'), 'الطباعة لازم تطبع كل الفترة مش صفحة واحدة');
    }

    public function test_excel_export_downloads_period_payments(): void
    {
        $this->payMonths(3);

        $response = $this->get($this->showUrl(['export' => 'excel', 'date_from' => '2026-01-01', 'date_to' => '2026-02-28']));

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            $response->headers->get('content-type')
        );
        $this->assertStringContainsString('subscription_' . $this->subscription->id . '_payments_', $response->headers->get('content-disposition'));
    }

    /** عدد الاستعلامات مايزيدش مع زيادة الدفعات — مفيش N+1. */
    public function test_query_count_does_not_grow_with_payments(): void
    {
        $this->payMonths(2);
        // أول طلب بيسخّن كاش الإعدادات — مانحسبوش
        $this->get($this->showUrl())->assertOk();
        $few =$this->countQueries(fn () => $this->get($this->showUrl())->assertOk());

        $this->payMonths(12);
        $many = $this->countQueries(fn () => $this->get($this->showUrl())->assertOk());

        $this->assertSame($few, $many, "الاستعلامات زادت من {$few} لـ {$many} مع زيادة الدفعات");
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
