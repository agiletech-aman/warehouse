<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\FnsDetectionController;
use App\Http\Controllers\Api\Master\AlertController as MasterAlertController;
use App\Http\Controllers\Api\Master\RegionController as MasterRegionController;
use App\Http\Controllers\Api\Master\WarehouseController as MasterWarehouseController;
use App\Http\Controllers\Api\ReadingController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/warehouse/login', [WarehouseController::class, 'login']);
Route::post('/readings', [ReadingController::class, 'store']);
Route::get('/fns/detections', [FnsDetectionController::class, 'index']);
Route::get('/camera-summary/dashboard', [\App\Http\Controllers\Api\CameraSummaryController::class, 'dashboard']);
Route::get('/fns/detections/ai', [FnsDetectionController::class, 'aiList']);
Route::get('/fns/detections02/ai', [FnsDetectionController::class, 'aiList02']);
Route::get('/fns/detections03/ai', [FnsDetectionController::class, 'aiList03']);
Route::post('/fns/detections', [FnsDetectionController::class, 'store']);
Route::post('/fns/detections02', [FnsDetectionController::class, 'store02']);
Route::post('/fns/detections03', [FnsDetectionController::class, 'store03']);

// Current Normal / Severe / Critical ranges per gas (editable from the dashboard)
Route::get('/level-thresholds', function () {
    return response()->json([
        'success' => true,
        'data' => collect(\App\Models\Reading::levelThresholds())
            ->map(fn ($range, $gas) => [
                'gas' => $gas,
                'normal' => ['min' => 0, 'max' => $range['normal']],
                'severe' => ['above' => $range['normal'], 'max' => $range['severe']],
                'critical' => ['above' => $range['severe']],
            ])
            ->values(),
        'unknown' => 'Reading value missing or not numeric.',
    ]);
});

// Reading filters + severity counts (single API)
Route::get('/readings/summary', [ReadingController::class, 'indexWithSummary']);
Route::get('/regions', [RegionController::class, 'index']);
Route::get('/warehouses', [WarehouseController::class, 'index']);
Route::get('/master/regions', [MasterRegionController::class, 'regions']);
Route::get('/master/warehouses', [MasterWarehouseController::class, 'warehouses']);
Route::get('/devices', [DeviceController::class, 'index']);

// Alerts: active alerts count + all alerts
Route::get('/alerts', [AlertController::class, 'index']);
Route::get('/master-alerts', [MasterAlertController::class, 'alertsApi']);
Route::get('/master-alerts/summary', [MasterAlertController::class, 'summaryApi']);
Route::post('/master-alert-summary', [MasterAlertController::class, 'storeSummaryApi']);
Route::get('/master-alert-summary/dashboard/{warehouseNmsId?}', [MasterAlertController::class, 'dashboardApi'])
    ->where('warehouseNmsId', '[0-9]+');
Route::get('/master-alert-summary/cwc-dashboard', [MasterAlertController::class, 'cwcDashboardApi']);
Route::get('/master-alerts/devices', [MasterAlertController::class, 'devicesApi']);
Route::get('/master-alerts/devices/{warehouseNmsId}', [MasterAlertController::class, 'devicesApi']);
Route::get('/master-alerts/states', [MasterAlertController::class, 'statesApi']);
Route::get('/master-alerts/states/{state}/l
ocations', [MasterWarehouseController::class, 'locationsByState']);
Route::get('/master-alerts/export', [MasterAlertController::class, 'exportExcel']);
Route::get('/master-alerts/regions/{regionId}/warehouses', [MasterWarehouseController::class, 'warehousesByRegion']);
Route::get('/master-alerts/warehouses/{warehouseId}/cities', [MasterWarehouseController::class, 'citiesByWarehouse']);
Route::get('/master-alerts/{id}', [MasterAlertController::class, 'alertDetailsApi']);
