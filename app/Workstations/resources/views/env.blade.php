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

    <h2 style="margin-top:20px">New setting <span class="muted" id="ns-count" style="font-weight:400;font-size:14px"></span></h2>
    <p class="muted" style="margin-top:0">Type one key, or paste several <span class="mono">KEY=VALUE</span> lines from a .env into the KEY box (or choose a .env file) — each line becomes its own row. Keys that can't be set are marked and skipped.</p>
    <form method="post" action="{{ route('wsm.env.save') }}" id="ns-form">
      @csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="ref" value="{{ $ref }}"><input type="hidden" name="action" value="bulk">
      <input type="hidden" name="bulk" id="ns-bulk">
      <div id="ns-rows"></div>
      <div class="row" style="margin-top:10px">
        <button type="button" class="btn sm" id="ns-addrow">+ Row</button>
        <label class="btn sm" style="cursor:pointer">📄 Upload .env<input type="file" id="ns-file" accept=".env,.txt,text/plain,*/*" hidden></label>
        <span style="flex:1"></span>
        <button class="btn primary" id="ns-submit">+ Add</button>
      </div>
      @error('envfile')<div class="err-inline">{{ $message }}</div>@enderror
      @if($errRow === 'new')<div class="err-inline">{{ $errors->first('value') }}</div>@endif
    </form>
    <script>
    (() => {
      const LOCKED = @json(array_values($locked)), INTS = @json(array_values($ints)), FLOATS = @json(array_values($floats));
      const box = document.getElementById('ns-rows'), file = document.getElementById('ns-file');

      function unquote(v) {
        let m = v.match(/^"((?:[^"\\]|\\.)*)"/);
        if (m) return m[1].replace(/\\(["\\])/g, '$1');
        m = v.match(/^'([^']*)'/);
        if (m) return m[1];
        return v.replace(/\s+#.*$/, '').trim();
      }
      function parse(text) {
        const out = [];
        text.replace(/^\uFEFF/, '').split(/\r\n|\r|\n/).forEach(l => {
          l = l.trim();
          if (!l || l.startsWith('#')) return;
          l = l.replace(/^export\s+/i, '');
          const i = l.indexOf('=');
          out.push(i < 0 ? {key: l.toUpperCase(), value: ''} : {key: l.slice(0, i).trim().toUpperCase(), value: unquote(l.slice(i + 1).trim())});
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
      function addRow(r = {key: '', value: ''}, after = null) {
        const d = document.createElement('div');
        d.className = 'ns-row';
        d.style.marginBottom = '8px';
        d.innerHTML = `<div class="row" style="flex-wrap:nowrap">
            <input type="text" class="mono k" list="known" placeholder="KEY_NAME" style="text-transform:uppercase;flex:1;min-width:180px">
            <input type="text" class="mono v" placeholder="value" style="flex:2;min-width:180px">
            <button type="button" class="btn sm danger" title="Remove">✕</button></div>
          <div class="err-inline"></div>`;
        const k = d.querySelector('.k'), v = d.querySelector('.v');
        k.value = r.key; v.value = r.value;
        d.querySelector('button').onclick = () => { d.remove(); if (!box.children.length) addRow(); refresh(); };
        [k, v].forEach(i => i.addEventListener('input', refresh));
        [k, v].forEach(i => i.addEventListener('paste', e => {
          const t = (e.clipboardData || window.clipboardData).getData('text');
          if (!/\n/.test(t.trim()) && !(i === k && t.includes('='))) return; // plain single value: normal paste
          e.preventDefault();
          load(t, d);
        }));
        after ? after.after(d) : box.appendChild(d);
        return d;
      }
      const rows = () => [...box.children].map(d => ({d, key: d.querySelector('.k').value.trim().toUpperCase(), value: d.querySelector('.v').value}));
      function refresh() {
        const all = rows().filter(r => r.key || r.value.trim());
        const last = {}; all.forEach((r, i) => last[r.key] = i);
        let ok = 0;
        rows().forEach(r => { r.d.querySelector('.err-inline').textContent = ''; r.d.style.background = ''; });
        all.forEach((r, i) => {
          let p = problem(r.key, r.value);
          if (!p && last[r.key] !== i) p = 'duplicate — the later row wins';
          else if (p) p += ' (will be skipped)';
          r.d.querySelector('.err-inline').textContent = p ? '⚠ ' + p : '';
          r.d.style.background = p ? 'var(--warn-bg)' : '';
          if (!p) ok++;
        });
        document.getElementById('ns-count').textContent = all.length > 1 ? `— ${ok} will be saved, ${all.length - ok} skipped` : '';
        const btn = document.getElementById('ns-submit');
        btn.textContent = ok > 1 ? `+ Add ${ok} settings` : '+ Add';
        btn.disabled = ok === 0;
      }
      // Fill rows from .env text; the row it was pasted into is reused if empty.
      function load(text, at = null) {
        const list = parse(text);
        if (!list.length) return;
        let cur = at;
        if (cur && !cur.querySelector('.k').value.trim() && !cur.querySelector('.v').value.trim()) {
          const f = list.shift();
          cur.querySelector('.k').value = f.key; cur.querySelector('.v').value = f.value;
        }
        // drop trailing blank rows so new ones line up
        [...box.children].forEach(d => { if (d !== cur && !d.querySelector('.k').value.trim() && !d.querySelector('.v').value.trim()) d.remove(); });
        list.forEach(r => { cur = addRow(r, cur); });
        refresh();
      }
      file.addEventListener('change', () => {
        const f = file.files[0]; if (!f) return;
        if (f.size > 512 * 1024) { alert('File is larger than 512 KB.'); file.value = ''; return; }
        f.text().then(t => { load(t, box.lastElementChild); file.value = ''; });
      });
      document.getElementById('ns-addrow').onclick = () => { addRow().querySelector('.k').focus(); refresh(); };
      document.getElementById('ns-form').addEventListener('submit', () => {
        document.getElementById('ns-bulk').value = rows().filter(r => r.key)
          .map(r => `${r.key}="${r.value.replace(/\\/g, '\\\\').replace(/"/g, '\\"')}"`).join('\n');
      });

      @if($errRow === 'new') addRow(@json(['key' => (string)old('key'), 'value' => (string)old('value')])); @else addRow(); @endif
      refresh();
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
