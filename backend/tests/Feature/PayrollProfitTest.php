<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class PayrollProfitTest extends TestCase
{
    use DatabaseMigrations;

    private User $admin;

    private User $karyawan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->karyawan = User::factory()->karyawan()->create(['name' => 'Budi']);
    }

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

    public function test_admin_bisa_atur_gaji_dan_owner_melihat_keuntungan_bersih(): void
    {
        $this->putJson('/api/admin/payroll/profiles/' . $this->karyawan->id, [
            'base_salary' => 3100000,
            'insurance_amount' => 310000,
            'overtime_rate' => 20000,
            'deduction_risk' => 50000,
        ], $this->as($this->admin))->assertOk();

        $this->postJson('/api/admin/payroll/records', [
            'user_id' => $this->karyawan->id,
            'date' => '2026-12-23',
            'overtime_hours' => 2,
            'bonus' => 10000,
            'deduction' => 5000,
        ], $this->as($this->admin))->assertOk();

        $this->postJson('/api/admin/operational-expenses', [
            'date' => '2026-12-23',
            'category' => 'utilitas',
            'title' => 'Gas dapur',
            'amount' => 150000,
        ], $this->as($this->admin))->assertCreated();

        $this->postJson('/api/admin/operational-expenses', [
            'date' => '2026-12-23',
            'category' => 'bahan',
            'title' => 'Bahan baku dapur',
            'amount' => 850000,
        ], $this->as($this->admin))->assertCreated();

        $payroll = $this->getJson('/api/admin/payroll?date=2026-12-23', $this->as($this->admin))
            ->assertOk()
            ->json('data');

        $row = collect($payroll['employees'])->firstWhere('user_id', $this->karyawan->id);
        $this->assertSame(100000, $row['base_salary']);
        $this->assertSame(10000, $row['insurance']);
        $this->assertSame(40000, $row['overtime_pay']);
        $this->assertSame(145000, $row['net_salary']);
        $this->assertSame(1000000, $payroll['expense_total']);
        $this->assertSame('bahan', collect($payroll['expenses'])->firstWhere('title', 'Bahan baku dapur')['category']);

        $report = $this->getJson('/api/admin/reports/daily?date=2026-12-23', $this->as($this->admin))
            ->assertOk()
            ->json('data.owner_profit');

        $this->assertSame(145000, $report['net_salary']);
        $this->assertSame(10000, $report['insurance']);
        $this->assertSame(1000000, $report['operational_cost']);
        $this->assertSame(-1155000, $report['net_profit']);

        $slips = $this->get('/api/admin/payroll/export?date=2026-12-23', $this->as($this->admin));
        $slips->assertOk();
        $this->assertStringContainsString('SLIP GAJI KARYAWAN - MEJAKU', $slips->streamedContent());
        $this->assertStringContainsString('Budi', $slips->streamedContent());
        $this->assertStringContainsString('Gaji bersih', $slips->streamedContent());

        $oneSlip = $this->get('/api/admin/payroll/export/' . $this->karyawan->id . '?date=2026-12-23', $this->as($this->admin));
        $oneSlip->assertOk();
        $this->assertStringContainsString('Nama;Budi', $oneSlip->streamedContent());

        $expenses = $this->get('/api/admin/operational-expenses/export?date=2026-12-23', $this->as($this->admin));
        $expenses->assertOk();
        $this->assertStringContainsString('BIAYA OPERASIONAL - MEJAKU', $expenses->streamedContent());
        $this->assertStringContainsString('Bahan baku dapur', $expenses->streamedContent());
    }

    public function test_karyawan_tidak_bisa_membuka_gaji(): void
    {
        $this->getJson('/api/admin/payroll?date=2026-12-23', $this->as($this->karyawan))
            ->assertStatus(403);
        $this->get('/api/admin/payroll/export?date=2026-12-23', $this->as($this->karyawan))
            ->assertStatus(403);
        $this->get('/api/admin/operational-expenses/export?date=2026-12-23', $this->as($this->karyawan))
            ->assertStatus(403);
    }
}
