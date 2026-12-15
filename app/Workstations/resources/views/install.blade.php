@extends('workstations::layout')
@section('title', 'Add Workstation')
@push('head')
<style>
.combo{position:relative}
.combo ul{position:absolute;z-index:20;top:calc(100% + 4px);left:0;right:0;max-height:280px;overflow-y:auto;margin:0;padding:4px;list-style:none;
background:#fff;border:1px solid #cfd6e2;border-radius:8px;box-shadow:0 8px 24px rgba(29,36,51,.14)}
.combo li{padding:8px 10px;border-radius:6px;cursor:pointer}.combo li.on{background:#eef3ff;color:var(--brand)}
.combo li.none{color:var(--muted);cursor:default}
</style>
@endpush
@section('content')
<h1>Add a new workstation</h1>
<p class="sub">3 simple steps: choose a warehouse → copy the command → run it on the workstation.</p>

@if(!$keyReady || !$latest)
  <div class="flash err">
    Do this first:
    @unless($keyReady) Set <span class="mono">WSM_PUBLIC_KEY</span> in <span class="mono">.env</span>. @endunless
    @unless($latest) <a href="{{ route('wsm.releases') }}">Upload a signed release and set it as latest</a>. @endunless
  </div>
@endif

@if($command)
  <div class="card" style="border-color:#bfe5cd">
    <h2>✅ Step 2: Copy this command</h2>
    <p class="muted" style="margin-top:0">Warehouse <b>{{ $forCode }}</b> · for {{ $uses }} workstation(s) · valid until <b>{{ $expires }}</b>. This command is shown only once.</p>
    <div class="codebox"><span id="cmd">{{ $command }}</span><button class="btn sm" type="button" id="copy">📋 Copy</button></div>
    <h2 style="margin-top:20px">Step 3: Run it on the workstation</h2>
    <ol style="margin:0;padding-left:20px;line-height:1.9">
      <li>Open a terminal on the workstation (Linux) or connect over SSH.</li>
      <li>Paste the command above and press Enter. Enter the sudo password if asked.</li>
      <li>When you see "GasMonitor is running", go to the <a href="{{ route('wsm.index') }}">Workstations</a> page.</li>
      <li>The new workstation appears as <span class="badge b-pending">Pending</span> — click <b>Approve</b>. Done!</li>
    </ol>
  </div>
@endif

<div class="card">
  <h2>{{ $command ? 'Create another command' : 'Step 1: Choose a warehouse' }}</h2>
  <form method="post" action="{{ route('wsm.add.create') }}">
    @csrf
    <div class="grid g2">
      <label class="f"><span>Warehouse</span>
        @if($codes->count())
          <select name="warehouse_code" id="wh-select" required>
            <option value="">— choose —</option>
            @foreach($codes as $code => $name)<option value="{{ $code }}" @selected(old('warehouse_code') === $code)>{{ $code }}{{ $name !== $code ? " — $name" : '' }}</option>@endforeach
          </select>
        @else
          <input type="text" name="warehouse_code" value="{{ old('warehouse_code') }}" placeholder="e.g. WH-DEL-01" required>
        @endif
        @error('warehouse_code')<div class="err-inline">{{ $message }}</div>@enderror</label>
      <label class="f"><span>How many workstations will use this command?</span>
        <input type="number" name="uses" value="{{ old('uses', 1) }}" min="1" max="50">
        @error('uses')<div class="err-inline">{{ $message }}</div>@enderror</label>
    </div>
    <button class="btn primary" @disabled(!$keyReady || !$latest)>Create install command →</button>
    <p class="muted" style="font-size:13px;margin-bottom:0">🔒 The command contains a one-time token that expires in {{ (int)round(config('workstations.install_token_ttl')/60) }} hours. Do not share it.</p>
  </form>
</div>
@endsection
@push('scripts')
<script>
// Type-to-filter warehouse picker. The <select> still submits the value, and is used as is without JavaScript.
(function () {
  var sel = document.getElementById('wh-select'); if (!sel) return;
  var opts = Array.prototype.filter.call(sel.options, function (o) { return o.value; });
  var box = document.createElement('div'), inp = document.createElement('input'), list = document.createElement('ul');
  var shown = [], active = -1;
  box.className = 'combo';
  inp.type = 'text'; inp.autocomplete = 'off'; inp.placeholder = 'Type warehouse code or name…';
  inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-autocomplete', 'list');
  inp.setAttribute('aria-controls', 'wh-list'); inp.setAttribute('aria-expanded', 'false');
  list.id = 'wh-list'; list.setAttribute('role', 'listbox'); list.hidden = true;
  box.appendChild(inp); box.appendChild(list);
  sel.parentNode.insertBefore(box, sel);
  sel.hidden = true; sel.required = false;

  function check() { inp.setCustomValidity(sel.value ? '' : 'Choose a warehouse from the list.'); }
  function close() { list.hidden = true; active = -1; inp.setAttribute('aria-expanded', 'false'); inp.removeAttribute('aria-activedescendant'); }
  function mark(i) {
    if (active >= 0) { list.children[active].className = ''; list.children[active].setAttribute('aria-selected', 'false'); }
    active = i;
    if (i < 0) { inp.removeAttribute('aria-activedescendant'); return; }
    var li = list.children[i];
    li.className = 'on'; li.setAttribute('aria-selected', 'true');
    inp.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' });
  }
  function open(query) {
    var words = query.toLowerCase().split(/\s+/).filter(Boolean);
    shown = opts.filter(function (o) {
      var t = o.text.toLowerCase();
      return words.every(function (w) { return t.indexOf(w) !== -1; });
    });
    list.textContent = ''; active = -1;
    shown.forEach(function (o, i) {
      var li = document.createElement('li');
      li.id = 'wh-opt-' + i; li.textContent = o.text;
      li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false');
      list.appendChild(li);
    });
    if (!shown.length) {
      var none = document.createElement('li'); none.className = 'none'; none.textContent = 'No warehouse found'; list.appendChild(none);
    }
    list.hidden = false; inp.setAttribute('aria-expanded', 'true');
    mark(shown.length && words.length ? 0 : -1);
  }
  function pick(o) { sel.value = o.value; inp.value = o.text; check(); close(); }

  inp.addEventListener('input', function () { sel.value = ''; check(); open(inp.value); });
  inp.addEventListener('click', function () { if (list.hidden) open(sel.value ? '' : inp.value); });
  inp.addEventListener('focus', function () { if (sel.value) inp.select(); });
  inp.addEventListener('blur', close);
  inp.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (list.hidden) open(sel.value ? '' : inp.value);
      if (!shown.length) return;
      var step = e.key === 'ArrowDown' ? 1 : -1;
      mark(active < 0 ? (step > 0 ? 0 : shown.length - 1) : (active + step + shown.length) % shown.length);
    } else if (e.key === 'Enter' && !list.hidden) {
      e.preventDefault(); if (active >= 0) pick(shown[active]);
    } else if (e.key === 'Escape') { close(); }
  });
  list.addEventListener('mousedown', function (e) { e.preventDefault(); });   // keep focus in the input
  list.addEventListener('click', function (e) {
    e.preventDefault();   // the surrounding <label> would re-open the list
    var i = Array.prototype.indexOf.call(list.children, e.target.closest('li'));
    if (shown[i]) pick(shown[i]);
  });

  if (sel.value) inp.value = sel.options[sel.selectedIndex].text;
  check();
})();
</script>
<script>
(function () {
  var b = document.getElementById('copy'); if (!b) return;
  b.addEventListener('click', function () {
    var t = document.getElementById('cmd').textContent;
    var done = function () { b.textContent = '✓ Copied'; setTimeout(function () { b.textContent = '📋 Copy'; }, 2000); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(done); }
    else { var r = document.createRange(); r.selectNodeContents(document.getElementById('cmd'));
      var s = getSelection(); s.removeAllRanges(); s.addRange(r); document.execCommand('copy'); done(); }
  });
})();
</script>
@endpush
