<?php

namespace App\Http\Controllers;

use App\Models\FnsDetection;
use App\Models\FnsDetection02;
use App\Models\FnsDetection03;
use App\Support\FnsDetectionHistory;
use App\Support\FnsDetectionRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FnsDetectionController extends Controller
{
    public function index(): View
    {
        return view('fns-detections.index', ['detectionTypes' => FnsDetectionRows::detectionTypes(FnsDetection::class)]);
    }

    public function index02(): View
    {
        return view('fns-detections.index02', ['detectionTypes' => FnsDetectionRows::detectionTypes(FnsDetection02::class)]);
    }

    public function index03(): View
    {
        return view('fns-detections.index03', ['detectionTypes' => FnsDetectionRows::detectionTypes(FnsDetection03::class)]);
    }

    public function data(Request $request): JsonResponse
    {
        return $this->dataTable($request, FnsDetection::class);
    }

    public function data02(Request $request): JsonResponse
    {
        return $this->dataTable($request, FnsDetection02::class);
    }

    public function data03(Request $request): JsonResponse
    {
        return $this->dataTable($request, FnsDetection03::class, false);
    }

    public function copySelectedTo03(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        $detections = FnsDetection02::query()->whereIn('id', $validated['ids'])->get();

        if ($detections->count() !== count($validated['ids'])) {
            throw ValidationException::withMessages([
                'ids' => 'One or more selected detections are no longer available in FNS 02.',
            ]);
        }

        $copiedSnapshots = collect();

        try {
            DB::transaction(function () use ($detections, $copiedSnapshots): void {
                foreach ($detections as $detection) {
                    $snapshotPath = $this->duplicateSnapshotFor03($detection->snapshot_path);

                    if ($snapshotPath !== null && $snapshotPath !== $detection->snapshot_path) {
                        $copiedSnapshots->push($snapshotPath);
                    }

                    FnsDetection03::create([
                        'id' => (string) Str::uuid(),
                        'camera_ip' => $detection->camera_ip,
                        'camera_name' => $detection->camera_name,
                        'warehouse_code' => $detection->warehouse_code,
                        'godown' => $detection->godown,
                        'compartment' => $detection->compartment,
                        'detection_type' => $detection->detection_type,
                        'confidence' => $detection->confidence,
                        'snapshot_path' => $snapshotPath,
                        'bounding_box' => $detection->bounding_box,
                        'detected_at' => $detection->detected_at,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            $this->deleteSnapshots($copiedSnapshots);
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'copied' => $detections->count(),
            'message' => $detections->count() . ' detection(s) copied to FNS 03. Originals remain in FNS 02.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportCsv($request, FnsDetection::class, 'fns-detections');
    }

    public function export02(Request $request): StreamedResponse
    {
        return $this->exportCsv($request, FnsDetection02::class, 'fns-detections-02');
    }

    public function export03(Request $request): StreamedResponse
    {
        return $this->exportCsv($request, FnsDetection03::class, 'fns-detections-03', false);
    }

    public function locations(): View
    {
        return view('fns-detections.locations', [
            'title' => 'FNS Detection Locations',
            'dataUrl' => route('fns-detections.locations.data'),
            'backUrl' => route('fns-detections.index'),
        ]);
    }

    public function locations02(): View
    {
        return view('fns-detections.locations', [
            'title' => 'FNS Detection Locations (02)',
            'dataUrl' => route('fns-detections02.locations.data'),
            'backUrl' => route('fns-detections02.index'),
        ]);
    }

    public function locations03(): View
    {
        return view('fns-detections.locations', [
            'title' => 'FNS Detection Locations (03)',
            'dataUrl' => route('fns-detections03.locations.data'),
            'backUrl' => route('fns-detections03.index'),
        ]);
    }

    public function locationsData(): JsonResponse
    {
        return $this->locationSummary(FnsDetection::class, 'fns-detections.locations.destroy');
    }

    public function locationsData02(): JsonResponse
    {
        return $this->locationSummary(FnsDetection02::class, 'fns-detections02.locations.destroy');
    }

    public function locationsData03(): JsonResponse
    {
        return $this->locationSummary(FnsDetection03::class, 'fns-detections03.locations.destroy', false);
    }

    public function destroyLocation(string $location): RedirectResponse
    {
        return $this->deleteLocation(FnsDetection::class, $location);
    }

    public function destroyLocation02(string $location): RedirectResponse
    {
        return $this->deleteLocation(FnsDetection02::class, $location);
    }

    public function destroyLocation03(string $location): RedirectResponse
    {
        return $this->deleteLocation(FnsDetection03::class, $location, false);
    }

    /**
     * Every warehouse that has sent detections, all its godowns / compartments counted together.
     *
     * @param  class-string<FnsDetection|FnsDetection02|FnsDetection03>  $model
     */
    private function locationSummary(string $model, string $destroyRoute, bool $includeHistory = true): JsonResponse
    {
        $groups = $this->localLocationGroups($model);

        if ($includeHistory) {
            $groups = $groups->concat(FnsDetectionHistory::externalLocationGroups($model));
        }

        $locations = FnsDetectionRows::locations($groups)->map(fn (array $location) => $location + [
            'delete_url' => route($destroyRoute, ['location' => $location['key']]),
        ]);

        return response()->json([
            'data' => $locations,
        ]);
    }

    /**
     * Delete every stored detection (and its snapshot file) for one warehouse.
     * History API alerts cannot be deleted at the source, so that location is hidden instead.
     *
     * @param  class-string<FnsDetection|FnsDetection02|FnsDetection03>  $model
     */
    private function deleteLocation(string $model, string $location, bool $includeHistory = true): RedirectResponse
    {
        $external = $includeHistory ? FnsDetectionHistory::externalLocationGroups($model) : collect();

        $resolved = FnsDetectionRows::resolveLocations($this->localLocationGroups($model)->concat($external))
            ->where('key', $location);
        $groups = $resolved->where('source', 'local');
        $externalGroups = $resolved->where('source', 'external');

        if ($resolved->isEmpty()) {
            return redirect()->back()->with('error', 'Location not found.');
        }

        [$deleted, $snapshots] = $groups->isEmpty() ? [0, collect()] : DB::transaction(function () use ($model, $groups) {
            $query = $model::query()->where(function (Builder $query) use ($groups) {
                foreach ($groups as $group) {
                    $query->orWhere(function (Builder $query) use ($group) {
                        foreach (['camera_ip', 'camera_name', 'warehouse_code', 'godown', 'compartment'] as $field) {
                            $group[$field] === null
                                ? $query->whereNull($field)
                                : $query->where($field, $group[$field]);
                        }
                    });
                }
            });

            $snapshots = (clone $query)->whereNotNull('snapshot_path')->pluck('snapshot_path');

            return [$query->delete(), $snapshots];
        });

        $this->deleteSnapshots($snapshots);

        if ($externalGroups->isNotEmpty()) {
            FnsDetectionHistory::hideLocations($externalGroups, $model);
            $deleted += (int) $externalGroups->sum('total');
        }

        $first = $resolved->first();

        return redirect()->back()->with('success', $deleted . ' detection(s) deleted for '
            . $first['warehouse_name'] . '.');
    }

    /**
     * @param  class-string<FnsDetection|FnsDetection02|FnsDetection03>  $model
     * @return Collection<int, array<string, mixed>>
     */
    private function localLocationGroups(string $model): Collection
    {
        return $model::query()
            ->selectRaw('camera_ip, camera_name, warehouse_code, godown, compartment, COUNT(*) as total, MAX(detected_at) as last_detected_at')
            ->groupBy('camera_ip', 'camera_name', 'warehouse_code', 'godown', 'compartment')
            ->get()
            ->map(fn ($group) => $group->getAttributes() + ['source' => 'local']);
    }

    /**
     * Remove snapshot files stored on the public disk; legacy external URLs are left alone.
     *
     * @param  Collection<int, string>  $snapshots
     */
    private function deleteSnapshots(Collection $snapshots): void
    {
        $paths = $snapshots
            ->map(fn (string $path) => trim($path))
            ->reject(fn (string $path) => $path === '' || Str::startsWith(strtolower($path), ['http://', 'https://']))
            ->map(fn (string $path) => ltrim($path, '/'))
            ->map(fn (string $path) => Str::startsWith($path, 'storage/') ? Str::after($path, 'storage/') : $path)
            ->unique()
            ->values()
            ->all();

        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }
    }

    private function duplicateSnapshotFor03(?string $snapshotPath): ?string
    {
        $snapshotPath = trim((string) $snapshotPath);

        if ($snapshotPath === '') {
            return null;
        }

        if (Str::startsWith(strtolower($snapshotPath), ['http://', 'https://'])) {
            return $snapshotPath;
        }

        $sourcePath = ltrim($snapshotPath, '/');

        if (Str::startsWith($sourcePath, 'storage/')) {
            $sourcePath = Str::after($sourcePath, 'storage/');
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($sourcePath)) {
            throw new \RuntimeException('A selected detection snapshot could not be found and was not copied.');
        }

        $extension = pathinfo($sourcePath, PATHINFO_EXTENSION);
        $targetPath = 'snapshots/fns-detections-03/' . Str::uuid() . ($extension !== '' ? '.' . $extension : '');

        if (! $disk->copy($sourcePath, $targetPath)) {
            throw new \RuntimeException('A selected detection snapshot could not be copied to FNS 03.');
        }

        return $targetPath;
    }

    /**
     * @param  class-string<FnsDetection|FnsDetection02|FnsDetection03>  $model
     */
    private function dataTable(Request $request, string $model, bool $includeHistory = true): JsonResponse
    {
        $draw = (int) $request->query('draw', 1);
        $start = max((int) $request->query('start', 0), 0);
        $length = (int) $request->query('length', 10);

        if ($length < 1 || $length > 100) {
            $length = 10;
        }

        $filters = $this->filters($request);
        $query = $model::query()->filter($filters);

        if ($includeHistory) {
            $slice = FnsDetectionHistory::slice($query, $filters, $start, $length);
            $recordsTotal = $model::query()->count() + FnsDetectionHistory::externalTotal($model);
            $recordsFiltered = $slice['total'];
            $items = $slice['items'];
        } else {
            $recordsTotal = $model::query()->count();
            $recordsFiltered = (clone $query)->count();
            $items = (clone $query)
                ->latest('detected_at')
                ->latest('id')
                ->skip($start)
                ->take($length)
                ->get();
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => FnsDetectionRows::format($items),
        ]);
    }

    /**
     * Stream every detection matching the page's filters; the history API makes this too large to hold in memory.
     *
     * @param  class-string<FnsDetection|FnsDetection02|FnsDetection03>  $model
     */
    private function exportCsv(Request $request, string $model, string $fileName, bool $includeHistory = true): StreamedResponse
    {
        $filters = $this->filters($request);

        return response()->streamDownload(function () use ($model, $filters, $includeHistory) {
            @set_time_limit(0);

            $stream = fopen('php://output', 'w');
            // BOM so Excel reads the file as UTF-8.
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Name', 'Camera IP', 'Warehouse', 'Godown / Compartment', 'Detection', 'Confidence (%)', 'Snapshot URL', 'Bounding Box', 'Detected At']);

            $writeChunk = function (Collection $detections) use ($stream): void {
                foreach (FnsDetectionRows::format($detections, false, false) as $row) {
                    fputcsv($stream, array_map($this->csvCell(...), [
                        $row['name'],
                        $row['camera_ip'],
                        $row['warehouse_name'],
                        $row['location'],
                        $row['detection_type'],
                        $row['confidence'],
                        $row['snapshot_url'] ? url($row['snapshot_url']) : '-',
                        $row['bounding_box'],
                        $row['detected_at'],
                    ]));
                }
            };

            if ($includeHistory) {
                foreach (FnsDetectionHistory::chunks($model::query()->filter($filters), $filters) as $detections) {
                    $writeChunk($detections);
                }
            } else {
                $model::query()
                    ->filter($filters)
                    ->orderBy('detected_at')
                    ->orderBy('id')
                    ->chunk(500, $writeChunk);
            }

            fclose($stream);
        }, $fileName . '-' . now()->format('Y-m-d-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Camera names and similar values come from outside, so stop Excel running them as formulas.
     */
    private function csvCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '-' && preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * Filters from the query string. DataTables sends search[value]; the export link sends a plain search.
     *
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        $text = fn (mixed $value) => is_string($value) ? trim($value) : '';
        $date = function (mixed $value) use ($text) {
            $value = $text($value);
            $parsed = \DateTime::createFromFormat('!Y-m-d', $value);

            return $parsed && $parsed->format('Y-m-d') === $value ? $value : '';
        };
        $search = $request->query('search');

        return [
            'search' => $text(is_array($search) ? ($search['value'] ?? '') : $search),
            'detection_type' => $text($request->query('detection_type')),
            'warehouse' => $text($request->query('warehouse')),
            'from_date' => $date($request->query('from_date')),
            'to_date' => $date($request->query('to_date')),
        ];
    }
}
