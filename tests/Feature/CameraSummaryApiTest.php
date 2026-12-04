<?php

namespace Tests\Feature;

use App\Models\FnsDetection;
use App\Models\FnsDetection02;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CameraSummaryApiTest extends TestCase
{
    use RefreshDatabase;

    private function det(string $model, string $type, string $wh, string $at = '2026-12-01 10:00:00'): void
    {
        $model::create(['id' => (string) Str::uuid(), 'camera_ip' => '10.0.0.1', 'camera_name' => 'Cam',
            'warehouse_code' => $wh, 'detection_type' => $type, 'confidence' => 0.9, 'detected_at' => $at]);
    }

    public function test_counts_fire_smoke_by_warehouse_from_both_tables(): void
    {
        $this->det(FnsDetection::class, 'fire', 'WH1');
        $this->det(FnsDetection::class, 'smoke', 'WH1');
        $this->det(FnsDetection02::class, 'fire', 'WH2');
        $this->det(FnsDetection::class, 'person', 'WH1');            // not counted
        $this->det(FnsDetection::class, 'fire', 'WH1', '2026-11-01 10:00:00');

        $this->getJson('/api/camera-summary/dashboard')->assertOk()
            ->assertJsonPath('data.totals.fire', 3)->assertJsonPath('data.totals.smoke', 1)
            ->assertJsonPath('data.totals.rodent', 0)->assertJsonPath('data.totals.total', 4)
            ->assertJsonPath('data.by_warehouse.0.warehouse_code', 'WH1')->assertJsonPath('data.by_warehouse.0.total', 3);

        $this->getJson('/api/camera-summary/dashboard?from_date=2026-12-01')->assertOk()->assertJsonPath('data.totals.total', 3);
        $this->getJson('/api/camera-summary/dashboard?source=02')->assertOk()->assertJsonPath('data.totals.total', 1);
        $this->getJson('/api/camera-summary/dashboard?warehouse=WH2')->assertOk()->assertJsonPath('data.totals.fire', 1);
        $this->getJson('/api/camera-summary/dashboard?source=x')->assertStatus(422);
    }
}
