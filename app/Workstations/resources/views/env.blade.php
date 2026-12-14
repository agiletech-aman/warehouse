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
        <input type="file" name="envfile" accept=".env,.txt,text/plain,*/*">
        <button class="btn primary">⬆ Import all</button>
      </div>
      @error('envfile')<div class="err-inline">{{ $message }}</div>@enderror
    </form>
    <script>
      // Pasting several lines into the single KEY box moves them to the bulk box.
      document.querySelector('input[name=key][list=known]')?.addEventListener('paste', e => {
        const t = (e.clipboardData || window.clipboardData).getData('text');
        if (/\n/.test(t.trim()) || /=/.test(t)) {
          e.preventDefault();
          const b = document.getElementById('bulk');
          b.value = (b.value.trim() ? b.value.trim() + '\n' : '') + t.trim();
          b.focus(); b.scrollIntoView({block: 'center'});
        }
      });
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
