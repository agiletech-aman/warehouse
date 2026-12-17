<?php

namespace App\Workstations\Http\Controllers;

use App\Workstations\Models\{Event, Release, Workstation};
use App\Workstations\Support\{AgentProtocol, WorkstationsExport};
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;

class DashboardController extends Controller
{
    const STATUSES = ['online' => 'Online', 'offline' => 'Offline', 'pending' => 'Pending', 'blocked' => 'Blocked'];

    /** "Last seen" filter: key => [label, min age in seconds, max age in seconds (null = no limit)]. */
    const SEEN = [
        '1h' => ['Within 1 hour', 0, 3600],
        '24h' => ['Within 24 hours', 0, 86400],
        '7d' => ['Within 7 days', 0, 604800],
        'over24h' => ['More than 24 hours ago', 86400, null],
        'over7d' => ['More than 7 days ago', 604800, null],
        'over30d' => ['More than 30 days ago', 2592000, null],
        'never' => ['Never', null, null],
    ];

    private static function seenMatches(Workstation $w, string $seen): bool
    {
        if ($seen === 'never' || !$w->last_seen_at) {
            return $seen === 'never' && !$w->last_seen_at;
        }
        [, $min, $max] = self::SEEN[$seen];
        $age = $w->last_seen_at->diffInSeconds(now(), true);
        return $max !== null ? $age <= $max : $age > $min;
    }

    /** Decorates workstation rows with display state used by every page. */
    public static function decorate($rows)
    {
        $latest = Release::where('is_latest', true)->where('yanked', false)->first();
        $rels = Release::all()->keyBy('id');
        $offlineAfter = (int)config('workstations.offline_after');
        return $rows->map(function (Workstation $w) use ($latest, $rels, $offlineAfter) {
            $target = $w->target_release_id ? ($rels[$w->target_release_id] ?? null) : null;
            $w->vstate = AgentProtocol::versionState($w->current_version, $latest?->toArray(), $target?->toArray(), (bool)$w->auto_update);
            $w->online = $w->last_seen_at && $w->last_seen_at->diffInSeconds(now(), true) < $offlineAfter;
            $w->target_version = $target?->version;
            $w->badge = match (true) {
                $w->status === 'blocked' => 'blocked',
                $w->status === 'pending' => 'pending',
                (bool)$w->online => 'online',
                default => 'offline',
            };
            return $w;
        });
    }

    /** All workstations plus the ones matching the request's filters; shared by the list and its export. */
    private function filtered(Request $r): array
    {
        $all = self::decorate(Workstation::orderBy('warehouse_code')->orderBy('workstation_id')->get());
        // Unknown values are ignored, same as "all".
        $status = collect(self::STATUSES)->keys()->first(fn($k) => $k === $r->query('status'), '');
        $seen = collect(self::SEEN)->keys()->first(fn($k) => $k === $r->query('seen'), '');
        $versions = $all->pluck('current_version')->filter()->unique()
            ->sort(fn($a, $b) => version_compare($b, $a))->values();
        $version = $versions->concat(['outdated'])->first(fn($v) => $v === $r->query('version'), '');
        $q = trim((string)$r->query('q', ''));
        $rows = $all
            ->when($status !== '', fn($c) => $c->where('badge', $status))
            ->when($version === 'outdated', fn($c) => $c->where('vstate', 'outdated'))
            ->when($version !== '' && $version !== 'outdated', fn($c) => $c->filter(fn($w) => $w->current_version === $version))
            ->when($seen !== '', fn($c) => $c->filter(fn($w) => self::seenMatches($w, $seen)))
            ->when($q !== '', fn($c) => $c->filter(fn($w) => str_contains(mb_strtolower(implode(' ', [
                $w->workstation_id, $w->label, $w->hostname, $w->warehouse_code, $w->current_version])), mb_strtolower($q))));
        return compact('all', 'rows', 'q', 'status', 'seen', 'version', 'versions');
    }

    /** Excel file of exactly the rows the list shows for the same filters. */
    public function export(Request $r)
    {
        return Excel::download(new WorkstationsExport($this->filtered($r)['rows']), 'workstations-' . now()->format('Y-m-d-His') . '.xlsx');
    }

    public function index(Request $r)
    {
        ['all' => $all] = $data = $this->filtered($r);
        unset($data['all']);
        return view('workstations::dashboard', $data + [
            'statuses' => self::STATUSES, 'seenOptions' => array_map(fn($o) => $o[0], self::SEEN),
            'pending' => $all->where('status', 'pending'),
            'latest' => Release::where('is_latest', true)->where('yanked', false)->first(),
            'stats' => ['total' => $all->count(), 'online' => $all->where('badge', 'online')->count(),
                'offline' => $all->where('badge', 'offline')->count(), 'outdated' => $all->where('vstate', 'outdated')->count()],
        ]);
    }

    public function approveAll(Request $r)
    {
        $q = Workstation::where('status', 'pending');
        if ($ids = (array)$r->input('ids', [])) {
            $q->whereIn('workstation_id', $ids);
        }
        $ids = $q->pluck('workstation_id');
        Workstation::whereIn('workstation_id', $ids)->update(['status' => 'approved']);
        foreach ($ids as $id) {
            Event::create(['workstation_id' => $id, 'type' => 'admin_approve', 'message' => 'bulk', 'created_at' => now()]);
        }
        return back()->with('ok', $ids->count() . ' workstation(s) approved.');
    }
}
