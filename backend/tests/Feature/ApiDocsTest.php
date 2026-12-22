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
            ->assertSee('Khusus Admin', false);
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
    }
}
