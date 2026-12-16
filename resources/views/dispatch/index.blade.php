@extends('layouts.site')
@section('title', 'Dispatch portal')
@push('head')<meta name="robots" content="noindex,nofollow">@endpush
@section('content')
<section class="section dispatch-section">
<div class="wrap dispatch-wrap">
    <div class="dispatch-heading">
        <div><p class="eyebrow">STAFF WORKSPACE</p><h1 class="page-title">Dispatch portal</h1><p class="lead">Manage daily loads, drivers, status updates and payment follow-up. All changes are saved to the server database.</p></div>
        <form method="POST" action="{{ route('dispatch.logout') }}">@csrf<button class="btn alt" type="submit">Sign out</button></form>
    </div>

    @if ($errors->any()) <div class="flash error"><strong>Please check:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
    @if (session('error')) <div class="flash error">{{ session('error') }}</div> @endif

    <div class="integration-card card">
        <div class="integration-copy"><h3>Spreadsheet workspace</h3><p class="note">Use the Laravel portal as your secure master record, or connect your existing Google Sheet to import and sync dispatch rows.</p></div>
        <div class="acts integration-actions">
            @if ($googleUrl)
                <a class="btn alt small" href="{{ route('dispatch.google.open') }}" target="_blank" rel="noopener">Open Google Sheet ↗</a>
            @else
                <span class="pill">Google Sheet not linked</span>
            @endif
            @if ($googleConfigured)
                <form method="POST" action="{{ route('dispatch.google.import') }}" data-confirm="Import rows from Google Sheets into this portal? Matching loads will be updated.">@csrf<button class="btn small" type="submit">Import from Google Sheet</button></form>
                <form method="POST" action="{{ route('dispatch.google.export') }}" data-confirm="This replaces values in the configured Google Sheet range with all active portal loads. Continue only if that range is dedicated to Rosewell dispatch.">@csrf<button class="btn alt small" type="submit">Sync portal to Sheet</button></form>
                <span class="pill ok">Connected</span>
            @else
                <span class="note">Connect by adding the Google service-account JSON file and spreadsheet ID to the server’s .env configuration. See README.md.</span>
            @endif
        </div>
    </div>

    <div class="import-grid">
        <form class="card import-card" method="POST" action="{{ route('dispatch.import.paste') }}">
            @csrf
            <h3>Paste Excel rows</h3>
            <p class="note">Copy the WORK day blocks from Excel and paste the tab-separated cells below.</p>
            <textarea name="paste_rows" rows="4" placeholder="Paste rows copied from Excel here…" required></textarea>
            <button class="btn small" type="submit">Import pasted rows</button>
        </form>
        <form class="card import-card" method="POST" action="{{ route('dispatch.import.file') }}" enctype="multipart/form-data">
            @csrf
            <h3>Upload spreadsheet</h3>
            <p class="note">Import XLSX, XLS, ODS or CSV files. Re-importing a day/load/driver combination updates the existing load.</p>
            <input type="file" name="sheet_file" accept=".xlsx,.xls,.ods,.csv,.txt" required>
            <button class="btn small" type="submit">Upload and import</button>
        </form>
    </div>

    <div class="stats">
        <a class="stat {{ $group === 'All' ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['group' => 'All', 'page' => 1]) }}"><b>{{ number_format($stats['All']) }}</b>All loads</a>
        @foreach (\App\Support\LoadStatus::GROUPS as $statusGroup)
            <a class="stat {{ $group === $statusGroup ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['group' => $statusGroup, 'page' => 1]) }}"><b>{{ number_format($stats[$statusGroup]) }}</b>{{ $statusGroup }}</a>
        @endforeach
    </div>

    <form class="filter-tools" method="GET" action="{{ route('dispatch.index') }}">
        <select name="day" aria-label="Work day"><option value="">All work days</option>@foreach ($days as $day)<option value="{{ \Carbon\Carbon::parse($day)->format('Y-m-d') }}" @selected(request('day') === \Carbon\Carbon::parse($day)->format('Y-m-d'))>{{ \Carbon\Carbon::parse($day)->format('D, M j, Y') }}</option>@endforeach</select>
        <select name="driver" aria-label="Driver"><option value="">All drivers</option>@foreach ($drivers as $driver)<option value="{{ $driver }}" @selected(request('driver') === $driver)>{{ $driver }}</option>@endforeach</select>
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search company, load no., city…" aria-label="Search loads">
        <input type="hidden" name="group" value="{{ $group }}">
        <button class="btn small" type="submit">Filter</button>
        <a class="btn alt small" href="{{ route('dispatch.index') }}">Reset</a>
    </form>

    <div class="dispatch-actions">
        <a class="btn" href="{{ route('dispatch.loads.create') }}">＋ Add load</a>
        <a class="btn alt small" href="{{ $summaryUrl }}" target="_blank" rel="noopener">Email day summary</a>
        <a class="btn alt small" href="{{ route('dispatch.export.xlsx', request()->query()) }}">Export XLSX</a>
        <a class="btn alt small" href="{{ route('dispatch.export.csv', request()->query()) }}">Export CSV</a>
        <button class="btn alt small" id="copy-excel" type="button" data-copy-url="{{ route('dispatch.export.tsv', request()->query()) }}">Copy filtered rows for Excel</button>
        <span class="note">{{ number_format($loads->total()) }} result(s) · {{ $loads->perPage() }} per page</span>
    </div>

    <form id="bulk-form" method="POST" action="{{ route('dispatch.bulk.status') }}" class="bulk-toolbar" data-confirm-delete="Delete the selected loads? They can be restored using Undo.">
        @csrf
        <strong>Selected load actions</strong>
        <select name="status" aria-label="Set selected loads to status">
            @foreach (['Pending','AT PKUP','AT DEL','ON THE WAY TO DEL','DELIVERED','DEL TOMORROW','LOADED','NOT DONE','WAITING','HANDOVER','DROPPED'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach
        </select>
        <button class="btn small" type="submit" formaction="{{ route('dispatch.bulk.status') }}">Set status</button>
        <button class="btn alt small" type="submit" formaction="{{ route('dispatch.bulk.paid') }}">Mark applied for payment</button>
        <button class="btn danger small" type="submit" formaction="{{ route('dispatch.bulk.delete') }}" data-delete-selected="1">Delete selected</button>
        <button class="btn alt small" type="button" id="clear-selection">Clear selection</button><span class="note">Tick the first column in the table to select loads.</span>
    </form>

    @if (session('last_deleted_load_ids'))
        <div class="undo-bar"><span>Recently deleted loads are recoverable.</span><form method="POST" action="{{ route('dispatch.undo') }}">@csrf<button class="btn small" type="submit">Undo delete</button></form></div>
    @endif

    <div class="table-summary note">Showing {{ $loads->firstItem() ?? 0 }}–{{ $loads->lastItem() ?? 0 }} of {{ $loads->total() }} loads · ${{ number_format($boardTotals['amount'], 2) }} total amount · {{ $boardTotals['paid'] }} marked applied for payment. Status text is automatically grouped: e.g. “ETA TO DEL 6PM” is In transit; “100$ REVISED” is Needs attention.</div>
    <div class="table-wrap">
        <table id="load-table">
            <thead><tr>
                <th class="select-col"><input type="checkbox" id="select-all" aria-label="Select all visible loads"></th>
                @php($columns = ['work_day' => 'Day', 'sequence' => '#', 'driver' => 'Driver', 'company' => 'Company', 'load_number' => 'Load no.', 'status_group' => 'Status', 'pickup' => 'Pickup', 'delivery' => 'Delivery', 'amount' => 'Amount', 'remarks_amount' => 'Remarks $', 'applied_for_payment' => 'Paid'])
                @foreach ($columns as $key => $label)
                    @php($nextDirection = ($sort === $key && $direction === 'asc') ? 'desc' : 'asc')
                    <th><a class="sort-link" href="{{ request()->fullUrlWithQuery(['sort' => $key, 'direction' => $nextDirection]) }}">{{ $label }} @if ($sort === $key){{ $direction === 'asc' ? '▲' : '▼' }}@endif</a></th>
                @endforeach
                <th>Actions</th>
            </tr></thead>
            <tbody>
            @forelse ($loads as $load)
                <tr data-load-row>
                    <td class="select-col"><input type="checkbox" name="load_ids[]" value="{{ $load->id }}" form="bulk-form" class="load-select" aria-label="Select {{ $load->load_number }}"></td>
                    <td data-copy>{{ $load->work_day?->format('D, M j') }}</td>
                    <td data-copy>{{ $load->sequence }}</td>
                    <td data-copy>{{ $load->driver }}</td>
                    <td data-copy>{{ $load->company }}</td>
                    <td data-copy><strong>{{ $load->load_number }}</strong></td>
                    <td>
                        <form method="POST" action="{{ route('dispatch.loads.status', $load) }}" class="inline-status">
                            @csrf @method('PATCH')
                            <input class="status-input {{ \App\Support\LoadStatus::css($load->status) }}" name="status" list="status-options" value="{{ $load->status ?: 'Pending' }}" aria-label="Status for {{ $load->load_number }}">
                            <button class="icon-button" type="submit" title="Save status" aria-label="Save status">✓</button>
                        </form>
                    </td>
                    <td data-copy>{{ $load->pickup }}</td>
                    <td data-copy>{{ $load->delivery }}</td>
                    <td data-copy>{{ (float) $load->amount > 0 ? '$'.number_format((float) $load->amount, 2) : '–' }}</td>
                    <td data-copy>{{ (float) $load->remarks_amount > 0 ? '$'.number_format((float) $load->remarks_amount, 2) : '–' }}</td>
                    <td>
                        <form method="POST" action="{{ route('dispatch.loads.payment', $load) }}" class="paid-form">
                            @csrf @method('PATCH')
                            <input type="hidden" name="applied_for_payment" value="0">
                            <input type="checkbox" name="applied_for_payment" value="1" @checked($load->applied_for_payment) onchange="this.form.submit()" aria-label="Applied for payment {{ $load->load_number }}">
                        </form>
                    </td>
                    <td><div class="row-actions">
                        <a class="btn tiny" href="{{ \App\Support\OutlookLinks::email($load) }}" target="_blank" rel="noopener">Email</a>
                        <a class="btn alt tiny" href="{{ \App\Support\OutlookLinks::calendar($load) }}" target="_blank" rel="noopener">Calendar</a>
                        <a class="btn alt tiny" href="{{ \App\Support\OutlookLinks::desktopEmail($load) }}">Desktop</a>
                        <a class="btn alt tiny" href="{{ route('dispatch.loads.edit', $load) }}">Edit</a>
                        <form method="POST" action="{{ route('dispatch.loads.copy', $load) }}">@csrf<button class="btn alt tiny" type="submit">Copy</button></form>
                        <form method="POST" action="{{ route('dispatch.loads.destroy', $load) }}" data-confirm="Move this load to deleted records? You can undo it.">@csrf @method('DELETE')<button class="btn danger tiny" type="submit">Delete</button></form>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="13" class="empty-state">No loads match these filters yet. Import spreadsheet rows or choose “Add load” to get started.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <datalist id="status-options"><option>DELIVERED</option><option>AT PKUP</option><option>AT DEL</option><option>ON THE WAY TO DEL</option><option>DEL TOMORROW</option><option>LOADED</option><option>NOT DONE</option><option>WAITING</option><option>HANDOVER</option><option>DROPPED</option></datalist>
    <div class="pagination-wrap">{{ $loads->links() }}</div>

    <div class="danger-zone card">
        <div><h3>Clear dispatch board</h3><p class="note">Moves all active loads to deleted records. This does not permanently erase them, and Undo is available immediately after clearing.</p></div>
        <form method="POST" action="{{ route('dispatch.clear') }}" data-confirm="Move EVERY active load to deleted records? You can undo this action immediately afterward.">@csrf<button class="btn danger small" type="submit">Clear all loads</button></form>
    </div>
</div>
</section>
@endsection
@push('scripts')<script src="{{ asset('js/dispatch.js') }}" defer></script>@endpush
