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

    private function payAtCashier(User $user, string $orderNumber): void
    {
        $this->patchJson("/api/admin/orders/{$orderNumber}/payment", ['payment_status' => 'paid'], $this->as($user))
            ->assertStatus(200);
    }

    public function test_karyawan_cannot_manage_menu_promo_or_users(): void
    {
        $h = $this->as($this->karyawan1);

        $this->postJson('/api/admin/menu', ['name' => 'X', 'base_price' => 1000], $h)->assertStatus(403);
        $this->putJson('/api/admin/menu/1', ['name' => 'X'], $h)->assertStatus(403);
        $this->deleteJson('/api/admin/menu/1', [], $h)->assertStatus(403);
        $this->getJson('/api/admin/promos', $h)->assertStatus(403);
        $this->postJson('/api/admin/promos', [], $h)->assertStatus(403);
        $this->getJson('/api/admin/users', $h)->assertStatus(403);

        // Halaman lain tetap bisa diakses karyawan.
        $this->getJson('/api/admin/menu', $h)->assertStatus(200);
        $this->getJson('/api/admin/orders', $h)->assertStatus(200);
        $this->getJson('/api/admin/tables', $h)->assertStatus(200);
        $this->getJson('/api/admin/payments', $h)->assertStatus(200);
        $this->getJson('/api/admin/reports/daily', $h)->assertStatus(200);

        $this->getJson('/api/admin/promos', $this->as($this->admin))->assertStatus(200);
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

        // Admin tidak bisa mengunci dirinya sendiri.
        $this->putJson("/api/admin/users/{$this->admin->id}", ['role' => 'karyawan'], $h)->assertStatus(422);
    }

    public function test_shift_handover_keeps_sales_separate_and_reports_add_up(): void
    {
        $k1 = $this->as($this->karyawan1);
        $k2 = $this->as($this->karyawan2);

        // Shift 1 (Budi)
        $this->postJson('/api/admin/shifts/open', ['opening_cash' => 100000], $k1)->assertStatus(201);
        $this->postJson('/api/admin/shifts/open', ['opening_cash' => 0], $k2)->assertStatus(422);

        $o1 = $this->makeOrder();
        $o2 = $this->makeOrder();
        $this->payAtCashier($this->karyawan1, $o1['order_number']);
        $this->payAtCashier($this->karyawan1, $o2['order_number']);
        $shift1Sales = $o1['total'] + $o2['total'];

        $this->getJson('/api/admin/shifts/current', $k2)
            ->assertJsonPath('data.user.name', 'Budi')
            ->assertJsonPath('data.total_sales', $shift1Sales);

        // Hanya pemilik shift / admin yang bisa menutup.
        $this->postJson('/api/admin/shifts/close', ['closing_cash' => 0], $k2)->assertStatus(403);

        // Uang fisik kurang 2.000 dari seharusnya.
        $closed = $this->postJson('/api/admin/shifts/close', [
            'closing_cash' => 100000 + $shift1Sales - 2000,
        ], $k1)->assertStatus(200);
        $closed->assertJsonPath('data.expected_cash', 100000 + $shift1Sales)
            ->assertJsonPath('data.cash_difference', -2000)
            ->assertJsonPath('data.total_sales', $shift1Sales);

        // Shift 2 (Sari) mulai dari 0.
        $this->postJson('/api/admin/shifts/open', ['opening_cash' => 50000], $k2)
            ->assertStatus(201)
            ->assertJsonPath('data.total_sales', 0)
            ->assertJsonPath('data.transaction_count', 0);

        $o3 = $this->makeOrder();
        $this->payAtCashier($this->karyawan2, $o3['order_number']);

        $this->getJson('/api/admin/shifts/current', $k2)->assertJsonPath('data.total_sales', $o3['total']);

        // Laporan harian = gabungan semua shift.
        $daily = $this->getJson('/api/admin/reports/daily', $k2)->assertStatus(200);
        $total = $shift1Sales + $o3['total'];
        $daily->assertJsonPath('data.summary.total_sales', $total)
            ->assertJsonPath('data.summary.transaction_count', 3);

        $shifts = collect($daily->json('data.shifts'));
        $this->assertCount(2, $shifts);
        $this->assertEquals($total, $shifts->sum('total_sales'));
        $this->assertEquals(['Budi', 'Sari'], $shifts->pluck('user_name')->all());

        // Laporan bulanan = rangkuman semua hari.
        $monthly = $this->getJson('/api/admin/reports/monthly', $k2)->assertStatus(200);
        $monthly->assertJsonPath('data.summary.total_sales', $total);
        $this->assertEquals($total, collect($monthly->json('data.days'))->sum('total_sales'));

        $csv = $this->get('/api/admin/reports/daily/export', $k2);
        $csv->assertStatus(200);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());
        $this->assertStringContainsString('Budi', $csv->streamedContent());
    }

    public function test_online_payment_goes_to_active_shift_and_outside_shift_when_none(): void
    {
        $order = $this->makeOrder();
        $this->postJson("/api/payments/{$order['order_number']}", ['method' => 'qris'])->assertStatus(201);
        $this->postJson("/api/payments/{$order['order_number']}/simulate", ['action' => 'pay'])->assertStatus(200);

        $payment = Payment::where('status', 'paid')->first();
        $this->assertNull($payment->shift_id);

        $this->postJson('/api/admin/shifts/open', ['opening_cash' => 0], $this->as($this->karyawan1))->assertStatus(201);

        $order2 = $this->makeOrder();
        $this->postJson("/api/payments/{$order2['order_number']}", ['method' => 'qris'])->assertStatus(201);
        $this->postJson("/api/payments/{$order2['order_number']}/simulate", ['action' => 'pay'])->assertStatus(200);

        $payment2 = Payment::where('status', 'paid')->orderByDesc('id')->first();
        $this->assertNotNull($payment2->shift_id);
        $this->assertNull($payment2->processed_by);

        $shifts = collect($this->getJson('/api/admin/reports/daily', $this->as($this->admin))->json('data.shifts'));
        $this->assertEquals($order['total'], $shifts->firstWhere('label', 'Di luar shift')['total_sales']);
    }

    public function test_cashier_settlement_counts_as_cash_even_if_customer_chose_qris(): void
    {
        $this->postJson('/api/admin/shifts/open', ['opening_cash' => 10000], $this->as($this->karyawan1))->assertStatus(201);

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

    public function test_take_away_order_requires_customer_name(): void
    {
        $this->getJson('/api/tables/TAKEAWAY')->assertStatus(200)->assertJsonPath('data.is_take_away', true);

        $this->postJson('/api/orders', [
            'table_code' => 'TAKEAWAY',
            'items' => [['menu_item_id' => MenuItem::first()->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('customer_name');

        $order = $this->makeOrder(['table_code' => 'TAKEAWAY', 'customer_name' => 'Andi']);
        $this->assertEquals('take_away', $order['delivery_type']);
        $this->assertEquals('Andi', $order['customer_name']);
        $this->assertNull($order['table']);

        $list = $this->getJson('/api/admin/orders?delivery_type=take_away', $this->as($this->karyawan1));
        $this->assertEquals(1, $list->json('meta.total'));
    }
}
