<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FnsDetection;
use App\Models\FnsDetection02;
use App\Models\Warehouse;
use App\Support\FnsDetectionRows;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Fire / smoke / rodent counts from the FNS camera detection tables.
 *
 * GET /api/camera-summary/dashboard?from_date=&to_date=&warehouse=&source=all|1|02
 */
class CameraSummaryController extends Controller
{
    private const TYPES = ['fire', 'smoke', 'rodent'];

    private const TABLES = ['1' => FnsDetection::class, '02' => FnsDetection02::class];

    public function dashboard(Request $request): JsonResponse
    {
        $v = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', Rule::when($request->filled('from_date'), ['after_or_equal:from_date'])],
            'warehouse' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', Rule::in(['all', '1', '02'])],
        ]);

        $source = $v['source'] ?? 'all';
        $tables = $source === 'all' ? array_values(self::TABLES) : [self::TABLES[$source]];

        $rows = collect();
        foreach ($tables as $model) {
            $q = $model::query()
                ->select('warehouse_code', 'detection_type', DB::raw('COUNT(*) as c'))
                ->whereIn('detection_type', self::TYPES)
                ->when($v['from_date'] ?? null, fn ($q, $d) => $q->whereDate('detected_at', '>=', $d))
                ->when($v['to_date'] ?? null, fn ($q, $d) => $q->whereDate('detected_at', '<=', $d))
                ->groupBy('warehouse_code', 'detection_type');
            if (! empty($v['warehouse'])) {
                FnsDetectionRows::applyWarehouseFilter($q, trim($v['warehouse']));
            }
            $rows = $rows->concat($q->toBase()->get());
        }

        $norm = fn ($code) => strtoupper(str_replace('-', '', trim((string) $code)));
        $names = Warehouse::query()->get(['warehouse_code', 'warehouse_name'])
            ->mapWithKeys(fn ($w) => [$norm($w->warehouse_code) => $w->warehouse_name])->all();

        $empty = array_fill_keys(self::TYPES, 0) + ['total' => 0];
        $totals = $empty;
        $byWarehouse = [];
        foreach ($rows as $r) {
            $key = $norm($r->warehouse_code) ?: 'UNKNOWN';
            $byWarehouse[$key] ??= ['warehouse_code' => $r->warehouse_code ?: null,
                'warehouse_name' => $names[$key] ?? null] + $empty;
            $byWarehouse[$key][$r->detection_type] += (int) $r->c;
            $byWarehouse[$key]['total'] += (int) $r->c;
            $totals[$r->detection_type] += (int) $r->c;
            $totals['total'] += (int) $r->c;
        }

        return response()->json([
            'success' => true,
            'message' => 'Camera summary fetched successfully.',
            'filters' => ['from_date' => $v['from_date'] ?? null, 'to_date' => $v['to_date'] ?? null,
                'warehouse' => $v['warehouse'] ?? null, 'source' => $source],
            'data' => [
                'totals' => $totals,
                'by_warehouse' => collect($byWarehouse)->sortByDesc('total')->values(),
            ],
        ]);
    }
}
