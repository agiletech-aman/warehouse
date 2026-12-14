@extends('workstations::layout')
@section('title', 'Settings')
@php $errRow = $errors->first('row'); @endphp
@section('content')
<h1>Settings (.env)</h1>
<p class="sub">Values set here are pushed to the workstations' <span class="mono">.env</span> automatically. Order: <b>Global</b> → <b>Warehouse</b> → <b>Workstation</b> (later ones win).</p>

@if(session('skipped'))
  <div class="banner" role="alert" style="display:block">
    <b>⚠ {{ count(session('skipped')) }} line(s) were not imported:</b>
    <ul style="margin:6px 0 0 18px;padding:0">@foreach(session('skipped') as $s)<li class="mono" style="font-size:13px">{{ $s }}</li>@endforeach</ul>
  </div>
@endif

<div class="card">
  <form class="row" method="get">
    <a class="btn {{ $scope === 'global' ? 'primary' : '' }}" href="{{ route('wsm.env') }}">🌐 Global (all workstations)</a>
    <span class="muted">or warehouse:</span>
    <input type="hidden" name="scope" value="warehouse">
    <select name="ref" onchange="this.form.submit()">
      <option value="">— choose a warehouse —</option>
      @foreach($codes as $c)<option value="{{ $c }}" @selected($scope === 'warehouse' && $ref === $c)>{{ $c }}</option>@endforeach
    </select>
  </form>
</div>

<div class="card">
  @if($scope === 'warehouse' && $ref === '')
    <div class="empty"><b>Choose a warehouse</b>Select a warehouse above. @if($codes->isEmpty()) No workstation has a warehouse set yet. @endif</div>
  @else
    <h2>{{ $scope === 'global' ? 'Global settings' : "Settings for warehouse $ref" }}</h2>
    <div style="overflow-x:auto">
    <table>
      <thead><tr><th style="width:35%">Key</th><th>Value</th><th style="width:1%"></th></tr></thead>
      <tbody>
      @forelse($entries as $e)
        <tr>
          <td class="mono">{{ $e->key }}
            @if(in_array($e->key, $ints))<span class="tag grey">number</span>@elseif(in_array($e->key, $floats))<span class="tag grey">decimal</span>@endif</td>
          <td>
            <form method="post" action="{{ route('wsm.env.save') }}" class="row" style="flex-wrap:nowrap">
              @csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="ref" value="{{ $ref }}">
              <input type="hidden" name="key" value="{{ $e->key }}"><input type="hidden" name="row" value="{{ $e->key }}">
              <input type="text" name="value" class="mono" style="flex:1"
                value="{{ $errRow === $e->key ? old('value') : $e->value }}">
              <button class="btn sm">Save</button>
            </form>
            @if($errRow === $e->key)<div class="err-inline">{{ $errors->first('value') }}</div>@endif
          </td>
          <td><form method="post" action="{{ route('wsm.env.save') }}" data-confirm="Remove {{ $e->key }}?">
            @csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="ref" value="{{ $ref }}">
            <input type="hidden" name="key" value="{{ $e->key }}"><input type="hidden" name="action" value="delete">
            <button class="btn sm danger" title="Remove">✕</button></form></td>
        </tr>
      @empty
        <tr><td colspan="3"><div class="empty" style="padding:20px"><b>No settings yet</b>Add the first key below, e.g. <span class="mono">POLL_INTERVAL = 30</span>.</div></td></tr>
      @endforelse
      </tbody>
    </table>
    </div>

    <h2 style="margin-top:20px">New setting</h2>
    <form method="post" action="{{ route('wsm.env.save') }}" class="row">
      @csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="ref" value="{{ $ref }}"><input type="hidden" name="row" value="new">
      <input type="text" name="key" list="known" class="mono" placeholder="KEY_NAME" value="{{ $errRow === 'new' ? old('key') : '' }}" style="text-transform:uppercase;flex:1;min-width:180px" required>
      <input type="text" name="value" class="mono" placeholder="value" value="{{ $errRow === 'new' ? old('value') : '' }}" style="flex:2;min-width:180px">
      <button class="btn primary">+ Add</button>
    </form>
    @if($errRow === 'new')<div class="err-inline">{{ $errors->first('value') }}</div>@endif

    <h2 style="margin-top:20px">Paste or upload .env</h2>
    <p class="muted" style="margin-top:0">Paste several <span class="mono">KEY=VALUE</span> lines (straight from a .env file) or choose a .env file. Comments and blank lines are ignored; keys that can't be set here are skipped and listed.</p>
    <form method="post" action="{{ route('wsm.env.save') }}" enctype="multipart/form-data">
      @csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="ref" value="{{ $ref }}"><input type="hidden" name="action" value="bulk">
      <textarea name="bulk" id="bulk" class="mono" rows="6" style="width:100%;box-sizing:border-box" placeholder="POLL_INTERVAL=30&#10;API_TIMEOUT=10&#10;# comments are ignored">{{ old('bulk') }}</textarea>
      <div class="row" style="margin-top:8px">
        <input type="file" id="envfile" accept=".env,.txt,text/plain,*/*">
      </div>

      <div id="preview" style="display:none;margin-top:14px">
        <h2 style="margin:0 0 8px">Preview <span class="muted" id="pv-count" style="font-weight:400;font-size:14px"></span></h2>
        <div style="overflow-x:auto">
        <table>
          <thead><tr><th style="width:35%">Key</th><th>Value</th><th style="width:1%"></th></tr></thead>
          <tbody id="pv-rows"></tbody>
        </table>
        </div>
        <div class="row" style="margin-top:10px">
          <button type="button" class="btn sm" id="pv-addrow">+ Row</button>
          <button type="button" class="btn sm" id="pv-clear">Clear</button>
          <span style="flex:1"></span>
          <button class="btn primary" id="pv-submit">⬆ Import all</button>
        </div>
      </div>
    </form>
    <script>
    (() => {
      const LOCKED = @json(array_values($locked)), INTS = @json(array_values($ints)), FLOATS = @json(array_values($floats));
      const ta = document.getElementById('bulk'), file = document.getElementById('envfile');
      const box = document.getElementById('preview'), body = document.getElementById('pv-rows');
      const form = ta.form;

      function unquote(v) {
        if (v.length >= 2 && (v[0] === '"' || v[0] === "'")) {
          const end = v.indexOf(v[0], 1);
          if (end > 0) { const s = v.slice(1, end); return v[0] === '"' ? s.replace(/\\"/g, '"').replace(/\\\\/g, '\\') : s; }
        }
        return v.replace(/\s+#.*$/, '').trim();
      }
      function parse(text) {
        const out = [];
        text.replace(/^\uFEFF/, '').split(/\r\n|\r|\n/).forEach(l => {
          l = l.trim();
          if (!l || l.startsWith('#')) return;
          l = l.replace(/^export\s+/i, '');
          const i = l.indexOf('=');
          if (i < 0) out.push({key: l, value: '', bad: 'not KEY=VALUE'});
          else out.push({key: l.slice(0, i).trim().toUpperCase(), value: unquote(l.slice(i + 1).trim())});
        });
        return out;
      }
      function problem(k, v) {
        if (!/^[A-Z][A-Z0-9_]{0,63}$/.test(k)) return 'invalid key name (A–Z, 0–9, _)';
        if (LOCKED.includes(k)) return 'locked — can only be set on the workstation';
        if (INTS.includes(k) && !/^-?\d+$/.test(v.trim())) return 'must be a whole number';
        if (FLOATS.includes(k) && (v.trim() === '' || isNaN(v))) return 'must be a number';
        return null;
      }
      const esc = s => s.replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
      function addRow(r) {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td><input type="text" class="mono k" value="${esc(r.key)}" style="width:100%;text-transform:uppercase"><div class="err-inline"></div></td>
          <td><input type="text" class="mono v" value="${esc(r.value)}" style="width:100%"></td>
          <td><button type="button" class="btn sm danger" title="Remove">✕</button></td>`;
        tr.querySelector('button').onclick = () => { tr.remove(); refresh(); };
        tr.querySelectorAll('input').forEach(i => i.oninput = refresh);
        body.appendChild(tr);
      }
      function rows() {
        return [...body.rows].map(tr => ({tr, key: tr.querySelector('.k').value.trim().toUpperCase(), value: tr.querySelector('.v').value}));
      }
      function refresh() {
        const all = rows(); let ok = 0;
        const last = {}; all.forEach((r, i) => { if (r.key) last[r.key] = i; });
        all.forEach((r, i) => {
          let p = problem(r.key, r.value);
          if (!p && last[r.key] !== i) p = 'duplicate — the later row wins';
          r.tr.querySelector('.err-inline').textContent = p ? '⚠ ' + p + (p.startsWith('duplicate') ? '' : ' (will be skipped)') : '';
          r.tr.style.background = p ? 'var(--warn-bg)' : '';
          if (!p) ok++;
        });
        box.style.display = all.length ? '' : 'none';
        document.getElementById('pv-count').textContent = `— ${ok} will be saved, ${all.length - ok} skipped`;
        document.getElementById('pv-submit').disabled = ok === 0;
      }
      function load(text) {
        parse(text).forEach(addRow);
        ta.value = '';
        refresh();
        box.scrollIntoView({block: 'nearest'});
      }

      ta.addEventListener('paste', e => {
        e.preventDefault();
        load((e.clipboardData || window.clipboardData).getData('text'));
      });
      ta.addEventListener('blur', () => { if (ta.value.trim()) load(ta.value); });
      file.addEventListener('change', () => {
        const f = file.files[0]; if (!f) return;
        if (f.size > 512 * 1024) { alert('File is larger than 512 KB.'); file.value = ''; return; }
        f.text().then(t => { load(t); file.value = ''; });
      });
      document.getElementById('pv-addrow').onclick = () => { addRow({key: '', value: ''}); refresh(); };
      document.getElementById('pv-clear').onclick = () => { body.innerHTML = ''; refresh(); };

      // Pasting several lines into the single KEY box sends them to the preview too.
      document.querySelector('input[name=key][list=known]')?.addEventListener('paste', e => {
        const t = (e.clipboardData || window.clipboardData).getData('text');
        if (/\n/.test(t.trim()) || /=/.test(t)) { e.preventDefault(); load(t); }
      });

      // Send the (possibly edited) preview rows as KEY="value" lines.
      form.addEventListener('submit', () => {
        if (ta.value.trim()) parse(ta.value).forEach(addRow);
        ta.value = rows().filter(r => r.key)
          .map(r => `${r.key}="${r.value.replace(/\\/g, '\\\\').replace(/"/g, '\\"')}"`).join('\n');
      });

      if (ta.value.trim()) load(ta.value);
    })();
    </script>

    <datalist id="known">@foreach(array_merge($ints, $floats) as $k)<option value="{{ $k }}">@endforeach</datalist>

    <details style="margin-top:20px">
      <summary class="muted" style="cursor:pointer">🔒 Locked keys (cannot be changed from the cloud)</summary>
      <div class="row" style="margin-top:10px">
        @foreach($locked as $k)<input type="text" class="mono" value="{{ $k }}" disabled style="width:auto;opacity:.6" title="This key is only set on the workstation">@endforeach
      </div>
    </details>
  @endif
</div>
@endsection
