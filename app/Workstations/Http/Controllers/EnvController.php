<?php

namespace App\Workstations\Http\Controllers;

use App\Workstations\Models\{EnvEntry, Workstation};
use App\Workstations\Support\AgentProtocol;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class EnvController extends Controller
{
    public function index(Request $r)
    {
        $scope = $r->query('scope') === 'warehouse' ? 'warehouse' : 'global';
        $ref = $scope === 'global' ? '' : (string)$r->query('ref', '');
        $codes = Workstation::whereNotNull('warehouse_code')->distinct()->orderBy('warehouse_code')->pluck('warehouse_code');
        return view('workstations::env', [
            'scope' => $scope, 'ref' => $ref, 'codes' => $codes,
            'entries' => ($scope === 'global' || $ref !== '')
                ? EnvEntry::where('scope', $scope)->where('scope_ref', $ref)->orderBy('key')->get() : collect(),
            'locked' => AgentProtocol::ENV_LOCKED, 'ints' => AgentProtocol::ENV_INT, 'floats' => AgentProtocol::ENV_FLOAT,
        ]);
    }

    public function save(Request $r)
    {
        $scope = (string)$r->input('scope');
        $ref = $scope === 'global' ? '' : (string)$r->input('ref', '');
        if (!in_array($scope, ['global', 'warehouse', 'workstation'], true) || ($scope !== 'global' && $ref === '')) {
            return back()->with('error', 'Choose a warehouse / workstation first.');
        }
        if ($r->input('action') === 'bulk') {
            return $this->bulk($r, $scope, $ref);
        }
        $key = strtoupper(trim((string)$r->input('key')));
        $where = ['scope' => $scope, 'scope_ref' => $ref, 'key' => $key];

        if ($r->input('action') === 'delete') {
            EnvEntry::where($where)->delete();
            return back()->with('ok', "$key removed. Workstations will update on their next check-in.");
        }
        $val = trim((string)$r->input('value'));
        if ($err = AgentProtocol::validateEnvEntry($key, $val)) {
            return back()->withErrors(['value' => $err, 'row' => $r->input('row', 'new')])->withInput();
        }
        EnvEntry::updateOrCreate($where, ['value' => $val]);
        return back()->with('ok', "$key = $val saved. Workstations will pick it up on their next check-in.");
    }

    /** Import many KEY=VALUE lines at once (pasted text and/or an uploaded .env file). */
    private function bulk(Request $r, string $scope, string $ref)
    {
        $r->validate(['envfile' => 'nullable|file|max:512']);
        $text = (string)$r->input('bulk', '');
        if ($f = $r->file('envfile')) {
            $text .= "\n" . (string)file_get_contents($f->getRealPath());
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text); // strip UTF-8 BOM

        $saved = [];
        $skipped = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $i => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            $line = preg_replace('/^export\s+/i', '', $line);
            if (!str_contains($line, '=')) {
                $skipped[] = 'Line ' . ($i + 1) . ' "' . mb_strimwidth($line, 0, 40, '…') . '" — not KEY=VALUE';
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            $key = strtoupper(trim($key));
            $val = self::unquote(trim($val));
            if ($err = AgentProtocol::validateEnvEntry($key, $val)) {
                $skipped[] = "$key — $err";
                continue;
            }
            EnvEntry::updateOrCreate(['scope' => $scope, 'scope_ref' => $ref, 'key' => $key], ['value' => $val]);
            $saved[$key] = true; // last occurrence wins, count once
        }

        if (!$saved && !$skipped) {
            return back()->with('error', 'Nothing to import — paste KEY=VALUE lines or choose a .env file.');
        }
        $resp = back();
        if ($saved) {
            $resp = $resp->with('ok', count($saved) . ' setting(s) saved: ' . implode(', ', array_keys($saved)) . '. Workstations will pick them up on their next check-in.');
        }
        if ($skipped) {
            $resp = $resp->with('skipped', $skipped);
        }
        return $resp;
    }

    /** "value" / 'value' → value; unquoted values lose a trailing " # comment". */
    private static function unquote(string $v): string
    {
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'")) {
            $q = $v[0];
            $end = strpos($v, $q, 1);
            if ($end !== false) {
                $inner = substr($v, 1, $end - 1);
                return $q === '"' ? str_replace(['\\"', '\\\\'], ['"', '\\'], $inner) : $inner;
            }
        }
        return trim(preg_replace('/\s+#.*$/', '', $v));
    }
}
