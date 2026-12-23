<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class ShiftRoleReportTest extends TestCase
{
    use DatabaseMigrations;

    private User $admin;

    private User $karyawan1;

    private User $karyawan2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\DemoDataSeeder']);
        $this->admin = User::factory()->create();
        $this->karyawan1 = User::factory()->karyawan()->create(['name' => 'Budi']);
        $this->karyawan2 = User::factory()->karyawan()->create(['name' => 'Sari']);
    }

    /**
     * Guard JWT dan singleton `tymon.jwt` menyimpan user/token dari request
     * sebelumnya dalam satu test; reset agar setiap request membaca headernya
     * sendiri seperti request HTTP sungguhan.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['tymon.jwt']->unsetToken();
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function as(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    private function makeOrder(array $extra = []): array
    {
        $res = $this->postJson('/api/orders', $extra + [
            'table_code' => 'A12',
            'items' => [['menu_item_id' => MenuItem::first()->id, 'quantity' => 1]],
        ]);
        $res->assertStatus(201);

        return $res->json('data');
    }

    private function openShift(User $user, int $cash = 0): void
    {
        $this->postJson('/api/admin/shifts/open', ['opening_cash' => $cash], $this->as($user))->assertStatus(201);
    }

    private function payAtCashier(User $user, string $orderNumber): void
    {
        $this->patchJson("/api/admin/orders/{$orderNumber}/payment", ['payment_status' => 'paid'], $this->as($user))
            ->assertStatus(200);
    }

    public function test_karyawan_must_open_shift_before_using_dashboard(): void
    {
        $h = $this->as($this->karyawan1);

        $this->getJson('/api/admin/orders', $h)->assertStatus(403)->assertJson(['code' => 'SHIFT_REQUIRED']);
        $this->getJson('/api/admin/menu', $h)->assertStatus(403)->assertJson(['code' => 'SHIFT_REQUIRED']);
        $this->getJson('/api/admin/stats', $h)->assertStatus(403);
        $this->getJson('/api/admin/shifts/current', $h)->assertStatus(200);
        $this->getJson('/api/admin/auth/me', $h)->assertStatus(200);

        $this->openShift($this->karyawan1);

        $this->getJson('/api/admin/orders', $h)->assertStatus(200);
        $this->getJson('/api/admin/menu', $h)->assertStatus(200);
        $this->getJson('/api/admin/employee-report', $h)->assertStatus(200);

        // Karyawan lain tertahan selama shift masih dipegang Budi.
        $this->getJson('/api/admin/orders', $this->as($this->karyawan2))
            ->assertStatus(403)
            ->assertJson(['code' => 'SHIFT_REQUIRED']);

        // Admin tidak perlu shift.
        $this->getJson('/api/admin/orders', $this->as($this->admin))->assertStatus(200);
    }

    public function test_admin_only_features_reject_karyawan(): void
    {
        $this->openShift($this->karyawan1);
        $h = $this->as($this->karyawan1);

        $this->postJson('/api/admin/menu', ['name' => 'X', 'base_price' => 1000], $h)->assertStatus(403);
        $this->putJson('/api/admin/menu/1', ['name' => 'X'], $h)->assertStatus(403);
        $this->getJson('/api/admin/promos', $h)->assertStatus(403);
        $this->getJson('/api/admin/users', $h)->assertStatus(403);
        $this->getJson('/api/admin/reports/daily', $h)->assertStatus(403);
        $this->getJson('/api/admin/reports/monthly', $h)->assertStatus(403);

        $this->getJson('/api/admin/reports/daily', $this->as($this->admin))->assertStatus(200);
    }

    public function test_admin_manages_karyawan_and_inactive_account_cannot_login(): void
    {
        $h = $this->as($this->admin);

        $created = $this->postJson('/api/admin/users', [
            'name' => 'Karyawan Baru',
            'email' => 'baru@mejaku.local',
            'password' => 'rahasia123',
        ], $h)->assertStatus(201)->assertJsonPath('data.role', 'karyawan');

        $this->postJson('/api/admin/auth/login', ['email' => 'baru@mejaku.local', 'password' => 'rahasia123'])
            ->assertStatus(200)
            ->assertJsonPath('data.user.role', 'karyawan');

        $this->putJson('/api/admin/users/' . $created->json('data.id'), ['is_active' => false], $h)->assertStatus(200);

        $this->postJson('/api/admin/auth/login', ['email' => 'baru@mejaku.local', 'password' => 'rahasia123'])
            ->assertStatus(401);

        $this->putJson("/api/admin/users/{$this->admin->id}", ['role' => 'karyawan'], $h)->assertStatus(422);
    }

    public function test_each_karyawan_only_sees_own_shift_orders_and_reports(): void
    {
        $k1 = $this->as($this->karyawan1);
        $k2 = $this->as($this->karyawan2);

        // Shift 1 (Budi): o1 lunas & selesai, o2 lunas tapi masih disiapkan,
        // satu lagi belum bayar.
        $this->openShift($this->karyawan1, 100000);
        $o1 = $this->makeOrder();
        $o2 = $this->makeOrder();
        $unpaid = $this->makeOrder();
        $this->payAtCashier($this->karyawan1, $o1['order_number']);
        $this->payAtCashier($this->karyawan1, $o2['order_number']);
        $this->patchJson("/api/admin/orders/{$o1['order_number']}/preparation", ['preparation_status' => 'completed'], $k1)
            ->assertStatus(200);
        $shift1Sales = $o1['total'] + $o2['total'];

        $this->assertEquals(3, $this->getJson('/api/admin/orders', $k1)->json('meta.total'));

        // Kas keluar 5.000 untuk beli es batu.
        $this->postJson('/api/admin/shifts/cash-movements', ['type' => 'out', 'amount' => 5000, 'reason' => 'Beli es batu'], $k1)
            ->assertStatus(201)
            ->assertJsonPath('data.expected_cash', 100000 + $shift1Sales - 5000);

        // Ada selisih tanpa alasan -> ditolak; dengan alasan -> tersimpan.
        $closingCash = 100000 + $shift1Sales - 5000 - 2000;
        $this->postJson('/api/admin/shifts/close', ['closing_cash' => $closingCash], $k1)
            ->assertStatus(422)
            ->assertJsonValidationErrors('difference_reason');
        $this->postJson('/api/admin/shifts/close', [
            'closing_cash' => $closingCash,
            'difference_reason' => 'Kembalian salah hitung',
        ], $k1)->assertStatus(200)
            ->assertJsonPath('data.cash_difference', -2000)
            ->assertJsonPath('data.difference_reason', 'Kembalian salah hitung')
            ->assertJsonPath('data.cash_out', 5000);

        // Shift 2 (Sari) mulai dari Rp 0. Hanya pesanan yang belum tuntas
        // (o2 masih disiapkan, satu belum bayar) yang diteruskan; o1 yang sudah
        // selesai tidak terlihat oleh Sari.
        $this->openShift($this->karyawan2, 50000);
        $this->getJson('/api/admin/shifts/current', $k2)
            ->assertJsonPath('data.total_sales', 0)
            ->assertJsonPath('data.carried_in_count', 2);

        $list = $this->getJson('/api/admin/orders?sort=oldest', $k2)->json('data');
        $this->assertEquals([$o2['order_number'], $unpaid['order_number']], collect($list)->pluck('order_number')->all());
        $this->getJson("/api/admin/orders/{$o1['order_number']}", $k2)->assertStatus(404);

        $this->payAtCashier($this->karyawan2, $unpaid['order_number']);
        $this->getJson('/api/admin/shifts/current', $k2)->assertJsonPath('data.total_sales', $unpaid['total']);

        // Laporan karyawan terpisah.
        $rep1 = $this->getJson('/api/admin/employee-report', $k2)->json('data');
        $this->assertEquals('Sari', $rep1['user']['name']);
        $this->assertCount(1, $rep1['shifts']);
        $this->assertEquals($unpaid['total'], $rep1['summary']['total_sales']);

        $budiReport = $this->getJson("/api/admin/employee-report?user_id={$this->karyawan1->id}", $this->as($this->admin))->json('data');
        $this->assertEquals($shift1Sales, $budiReport['summary']['total_sales']);
        $this->assertEquals(-2000, $budiReport['summary']['total_difference']);
        $this->getJson("/api/admin/shifts/{$budiReport['shifts'][0]['id']}", $k2)->assertStatus(404);

        // Karyawan tidak bisa mengintip laporan karyawan lain lewat user_id.
        $this->assertEquals('Sari', $this->getJson("/api/admin/employee-report?user_id={$this->karyawan1->id}", $k2)->json('data.user.name'));

        // Laporan keuangan admin = gabungan semua shift.
        $daily = $this->getJson('/api/admin/reports/daily', $this->as($this->admin))->assertStatus(200)->json('data');
        $total = $shift1Sales + $unpaid['total'];
        $this->assertEquals($total, $daily['summary']['total_sales']);
        $this->assertEquals(3, $daily['summary']['transaction_count']);
        $this->assertCount(2, $daily['cash_drawer']['shifts']);
        $this->assertEquals(150000, $daily['cash_drawer']['totals']['opening_cash']);
        $this->assertEquals(5000, $daily['cash_drawer']['totals']['cash_out']);
        $this->assertEquals(-2000, $daily['cash_drawer']['totals']['cash_difference']);
        $this->assertEquals(['Budi', 'Sari'], collect($daily['cash_drawer']['shifts'])->pluck('user.name')->all());
        $this->assertNotEmpty($daily['by_category']);
        $this->assertNotEmpty($daily['by_hour']);

        $monthly = $this->getJson('/api/admin/reports/monthly', $this->as($this->admin))->json('data');
        $this->assertEquals($total, $monthly['summary']['total_sales']);
        $this->assertEquals($total, collect($monthly['days'])->sum('total_sales'));

        $csv = $this->get('/api/admin/reports/daily/export', $this->as($this->admin));
        $csv->assertStatus(200);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());
        $this->assertStringContainsString('Kembalian salah hitung', $csv->streamedContent());
    }

    public function test_cancellation_is_recorded_with_reason(): void
    {
        $this->openShift($this->karyawan1);
        $order = $this->makeOrder();

        $this->postJson("/api/admin/orders/{$order['order_number']}/cancel", ['reason' => 'Pelanggan batal'], $this->as($this->karyawan1))
            ->assertStatus(200);

        $daily = $this->getJson('/api/admin/reports/daily', $this->as($this->admin))->json('data');
        $this->assertEquals(1, $daily['summary']['cancelled_count']);
        $this->assertEquals('Budi', $daily['cancellations'][0]['cancelled_by']);
        $this->assertEquals('Pelanggan batal', $daily['cancellations'][0]['reason']);
    }

    public function test_online_payment_goes_to_active_shift_and_outside_shift_when_none(): void
    {
        $order = $this->makeOrder();
        $this->postJson("/api/payments/{$order['order_number']}", ['method' => 'qris'])->assertStatus(201);
        $this->postJson("/api/payments/{$order['order_number']}/simulate", ['action' => 'pay'])->assertStatus(200);
        $this->assertNull(Payment::where('status', 'paid')->first()->shift_id);

        $this->openShift($this->karyawan1);

        $order2 = $this->makeOrder();
        $this->postJson("/api/payments/{$order2['order_number']}", ['method' => 'qris'])->assertStatus(201);
        $this->postJson("/api/payments/{$order2['order_number']}/simulate", ['action' => 'pay'])->assertStatus(200);

        $payment2 = Payment::where('status', 'paid')->orderByDesc('id')->first();
        $this->assertNotNull($payment2->shift_id);
        $this->assertNull($payment2->processed_by);

        $daily = $this->getJson('/api/admin/reports/daily', $this->as($this->admin))->json('data');
        $this->assertEquals($order['total'], $daily['cash_drawer']['outside_shift']['total_sales']);
    }

    public function test_cashier_settlement_counts_as_cash_even_if_customer_chose_qris(): void
    {
        $this->openShift($this->karyawan1, 10000);

        $order = $this->makeOrder();
        $this->postJson("/api/payments/{$order['order_number']}", ['method' => 'qris'])->assertStatus(201);
        $this->payAtCashier($this->karyawan1, $order['order_number']);

        $payment = Payment::where('status', 'paid')->first();
        $this->assertEquals('cashier', $payment->method);
        $this->assertEquals($this->karyawan1->id, $payment->processed_by);

        $this->getJson('/api/admin/shifts/current', $this->as($this->karyawan1))
            ->assertJsonPath('data.cash_sales', $order['total'])
            ->assertJsonPath('data.expected_cash', 10000 + $order['total']);
    }

    public function test_laporan_harian_menampilkan_shift_aktif_yang_dibuka_kemarin(): void
    {
        $this->openShift($this->karyawan1, 50000);
        $shift = \App\Models\Shift::where('status', 'open')->first();
        $shift->update(['opened_at' => now()->subDay()]);

        $daily = $this->getJson('/api/admin/reports/daily', $this->as($this->admin))
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $daily['cash_drawer']['shifts']);
        $this->assertSame($shift->id, $daily['cash_drawer']['shifts'][0]['id']);
        $this->assertSame('open', $daily['cash_drawer']['shifts'][0]['status']);
        $this->assertSame(50000, $daily['cash_drawer']['totals']['opening_cash']);
        $this->assertSame(1, $daily['cash_drawer']['totals']['open_shift_count']);
    }

    public function test_take_away_order_requires_customer_name(): void
    {
        $this->getJson('/api/tables/TAKEAWAY')->assertStatus(200)->assertJsonPath('data.is_take_away', true);

        $this->postJson('/api/orders', [
            'table_code' => 'TAKEAWAY',
            'items' => [['menu_item_id' => MenuItem::first()->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('customer_name');

        $this->openShift($this->karyawan1);
        $order = $this->makeOrder(['table_code' => 'TAKEAWAY', 'customer_name' => 'Andi']);
        $this->assertEquals('take_away', $order['delivery_type']);
        $this->assertEquals('Andi', $order['customer_name']);
        $this->assertNull($order['table']);

        $list = $this->getJson('/api/admin/orders?delivery_type=take_away', $this->as($this->karyawan1));
        $this->assertEquals(1, $list->json('meta.total'));
    }
}
