<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_docs_ui_tersedia(): void
    {
        $this->get('/api/docs')
            ->assertStatus(200)
            ->assertSee('api-reference', false)
            ->assertSee('Pelanggan', false)
            ->assertSee('Khusus Admin', false)
            ->assertSee('Pakai token admin', false)
            ->assertSee('Buat order pending', false)
            ->assertSee('Order dine-in', false)
            ->assertSee('Order Take Away', false);
    }

    public function test_docs_yaml_valid(): void
    {
        $this->get('/api/docs.yaml')
            ->assertStatus(200)
            ->assertSee('openapi: 3.0.3', false);
    }

    public function test_docs_json_meringkas_path(): void
    {
        $res = $this->getJson('/api/docs.json')->assertStatus(200);
        $this->assertSame('3.0.3', $res->json('openapi'));
        $paths = array_keys($res->json('paths') ?? []);
        $this->assertGreaterThanOrEqual(55, count($paths));
        foreach ([
            '/api/admin/shifts/open',
            '/api/admin/shifts/close',
            '/api/admin/reports/daily',
            '/api/admin/reports/monthly',
            '/api/admin/employee-report',
            '/api/admin/users',
        ] as $path) {
            $this->assertContains($path, $paths);
        }
        $this->assertSame('take_away', $res->json('components.schemas.OrderCreateRequest.properties.delivery_type.enum.2'));
        $this->assertSame('Pelanggan', $res->json('x-tagGroups.0.name'));
        $this->assertSame('Statistik', $res->json('paths./api/admin/stats.get.tags.0'));
        $this->assertSame('Admin Menu', $res->json('paths./api/admin/menu.get.tags.0'));
        $this->assertSame('Laporan Keuangan', $res->json('paths./api/admin/reports/daily.get.tags.0'));
        $this->assertSame('Laporan Karyawan', $res->json('paths./api/admin/employee-report.get.tags.0'));
        $this->assertSame('A12', $res->json('paths./api/tables.get.responses.200.content.application/json.example.data.0.code'));
        $this->assertSame('admin123', $res->json('paths./api/admin/auth/login.post.requestBody.content.application/json.examples.admin.value.password'));
        $this->assertSame('nasi-campur-bali-agung', $res->json('paths./api/menu/{slug}.get.parameters.0.schema.example'));
        $this->assertSame('MJK-47300-FZ', $res->json('paths./api/orders/{orderNumber}.get.parameters.0.schema.example'));
        $this->assertSame('admin123', $res->json('components.schemas.LoginRequest.properties.password.example'));
        $this->assertSame('take_away', $res->json('paths./api/orders.post.requestBody.content.application/json.examples.takeAway.value.delivery_type'));
    }
}
