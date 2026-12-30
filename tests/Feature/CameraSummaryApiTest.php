<?php

namespace Tests\Feature;

use App\Models\FnsDetection;
use App\Models\FnsDetection02;
use App\Models\FnsDetection03;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CameraSummaryApiTest extends TestCase
{
    use RefreshDatabase;

    private function det(string $model, string $type, string $wh, $at): void
    {
        $model::create(['id' => (string) Str::uuid(), 'camera_ip' => '10.0.0.1', 'camera_name' => 'Cam',
            'warehouse_code' => $wh, 'detection_type' => $type, 'confidence' => 0.9, 'detected_at' => $at]);
    }

    public function test_counts_only_last_24_hours_by_warehouse_from_both_tables(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $this->det(FnsDetection::class, 'fire', 'WH1', now()->subHour());
        $this->det(FnsDetection::class, 'smoke', 'WH1', now()->subHours(23));
        $this->det(FnsDetection02::class, 'fire', 'WH2', now()->subMinutes(5));
        $this->det(FnsDetection03::class, 'rodent', 'WH3', now()->subMinutes(3));
        $this->det(FnsDetection::class, 'person', 'WH1', now()->subHour());      // not counted
        $this->det(FnsDetection::class, 'fire', 'WH1', now()->subHours(25));     // older than 24h

        $this->getJson('/api/camera-summary/dashboard?from_date=2020-01-01')->assertOk()   // date params ignored
            ->assertJsonPath('filters.from_date', '2026-12-03 12:00:00')->assertJsonPath('filters.to_date', '2026-12-04 12:00:00')
            ->assertJsonPath('data.totals.fire', 2)->assertJsonPath('data.totals.smoke', 1)
            ->assertJsonPath('data.totals.rodent', 1)->assertJsonPath('data.totals.total', 4)
            ->assertJsonPath('data.by_warehouse.0.warehouse_code', 'WH1')->assertJsonPath('data.by_warehouse.0.total', 2);

        $this->getJson('/api/camera-summary/dashboard?source=02')->assertOk()->assertJsonPath('data.totals.total', 1);
        $this->getJson('/api/camera-summary/dashboard?source=03')->assertOk()->assertJsonPath('data.totals.rodent', 1);
        $this->getJson('/api/camera-summary/dashboard?warehouse=WH2')->assertOk()->assertJsonPath('data.totals.fire', 1);
        $this->getJson('/api/camera-summary/dashboard?source=x')->assertStatus(422);
    }
}
