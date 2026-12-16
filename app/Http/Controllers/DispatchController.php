<?php

namespace App\Http\Controllers;

use App\Models\DispatchLoad;
use App\Support\LoadStatus;
use App\Support\OutlookLinks;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DispatchController extends Controller
{
    private const SORTABLE = ['work_day', 'sequence', 'driver', 'company', 'load_number', 'status_group', 'status', 'pickup', 'delivery', 'amount', 'remarks_amount', 'applied_for_payment'];

    public function index(Request $request): ViewContract
    {
        $base = DispatchLoad::query()->with('quoteRequest');
        if ($request->filled('day')) $base->whereDate('work_day', $request->string('day')->toString());
        if ($request->filled('driver')) {
            $driver = strtoupper($request->string('driver')->toString());
            $base->where(function ($query) use ($driver) {
                $query->whereRaw('UPPER(driver) = ?', [$driver])->orWhere('driver', 'like', '%'.$driver.'%');
            });
        }
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $base->where(function ($query) use ($term) {
                foreach (['company', 'load_number', 'pickup', 'delivery', 'driver', 'sequence', 'status'] as $column) {
                    $query->orWhere($column, 'like', $term);
                }
            });
        }

        $unfilteredByGroup = $base->get();
        $stats = ['All' => $unfilteredByGroup->count()];
        foreach (LoadStatus::GROUPS as $group) {
            $stats[$group] = $unfilteredByGroup->filter(fn (DispatchLoad $load) => LoadStatus::group($load->status) === $group)->count();
        }

        $group = $request->string('group', 'All')->toString();
        if ($group !== 'All' && in_array($group, LoadStatus::GROUPS, true)) {
            $unfilteredByGroup = $unfilteredByGroup->filter(fn (DispatchLoad $load) => LoadStatus::group($load->status) === $group);
        } else {
            $group = 'All';
        }

        $sort = $request->string('sort', 'work_day')->toString();
        if (!in_array($sort, self::SORTABLE, true)) $sort = 'work_day';
        $direction = strtolower($request->string('direction', 'desc')->toString()) === 'asc' ? 'asc' : 'desc';
        $unfilteredByGroup = $this->sortLoads($unfilteredByGroup, $sort, $direction);
        $boardTotals = [
            'amount' => (float) $unfilteredByGroup->sum(fn (DispatchLoad $load) => (float) $load->amount),
            'paid' => $unfilteredByGroup->where('applied_for_payment', true)->count(),
        ];

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 100;
        $loads = new LengthAwarePaginator(
            $unfilteredByGroup->forPage($page, $perPage)->values(),
            $unfilteredByGroup->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $summaryBase = $base->get();
        $summaryUrl = OutlookLinks::summary(
            $summaryBase,
            $request->filled('day') ? $request->string('day')->toString() : null,
            $request->filled('driver') ? $request->string('driver')->toString() : null,
        );

        $days = DispatchLoad::query()->select('work_day')->distinct()->orderByDesc('work_day')->pluck('work_day');
        $drivers = DispatchLoad::query()->whereNotNull('driver')->where('driver', '<>', '')->distinct()->orderBy('driver')->pluck('driver')
            ->flatMap(fn ($driver) => LoadStatus::driverTokens($driver))->unique()->sort()->values();

        return view('dispatch.index', [
            'loads' => $loads,
            'stats' => $stats,
            'group' => $group,
            'sort' => $sort,
            'direction' => $direction,
            'days' => $days,
            'drivers' => $drivers,
            'summaryUrl' => $summaryUrl,
            'boardTotals' => $boardTotals,
            'googleConfigured' => app(\App\Services\GoogleSheetsService::class)->isConfigured(),
            'googleUrl' => app(\App\Services\GoogleSheetsService::class)->spreadsheetUrl(),
        ]);
    }

    public function create(): ViewContract
    {
        return view('dispatch.form', ['load' => new DispatchLoad(), 'isCopy' => false]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedLoad($request);
        DispatchLoad::create($data);
        return redirect()->route('dispatch.index')->with('status', 'Load saved.');
    }

    public function edit(DispatchLoad $load): ViewContract
    {
        return view('dispatch.form', ['load' => $load, 'isCopy' => false]);
    }

    public function update(Request $request, DispatchLoad $load): RedirectResponse
    {
        $load->update($this->validatedLoad($request));
        return redirect()->route('dispatch.index')->with('status', 'Load updated.');
    }

    public function updateStatus(Request $request, DispatchLoad $load): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string', 'max:120']]);
        $load->update(['status' => $data['status']]);
        return back()->with('status', 'Status updated for '.$load->load_number.'.');
    }

    public function togglePaid(Request $request, DispatchLoad $load): RedirectResponse
    {
        $load->update(['applied_for_payment' => $request->boolean('applied_for_payment')]);
        return back()->with('status', 'Payment status updated for '.$load->load_number.'.');
    }

    public function copy(DispatchLoad $load): RedirectResponse
    {
        $copy = $load->replicate(['quote_request_id']);
        $copy->load_number = $load->load_number ? $load->load_number.'-COPY' : null;
        $copy->status = 'Pending';
        $copy->applied_for_payment = false;
        $copy->save();
        return redirect()->route('dispatch.loads.edit', $copy)->with('status', 'A copy of the load was created. Review it before saving.');
    }

    public function destroy(DispatchLoad $load): RedirectResponse
    {
        DB::transaction(fn () => $load->delete());
        session()->put('last_deleted_load_ids', [$load->id]);
        return back()->with('status', 'Load moved to deleted records. You can undo this action.');
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'load_ids' => ['required', 'array', 'min:1', 'max:500'],
            'load_ids.*' => ['integer', 'distinct'],
            'status' => ['required', 'string', 'max:120'],
        ]);
        $count = DispatchLoad::whereIn('id', $data['load_ids'])->update(['status' => $data['status']]);
        return back()->with('status', $count.' load(s) updated to '.$data['status'].'.');
    }

    public function bulkPaid(Request $request): RedirectResponse
    {
        $data = $request->validate(['load_ids' => ['required', 'array', 'min:1', 'max:500'], 'load_ids.*' => ['integer', 'distinct']]);
        $count = DispatchLoad::whereIn('id', $data['load_ids'])->update(['applied_for_payment' => true]);
        return back()->with('status', $count.' load(s) marked as applied for payment.');
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $data = $request->validate(['load_ids' => ['required', 'array', 'min:1', 'max:500'], 'load_ids.*' => ['integer', 'distinct']]);
        $ids = DispatchLoad::whereIn('id', $data['load_ids'])->pluck('id')->all();
        DispatchLoad::whereIn('id', $ids)->delete();
        session()->put('last_deleted_load_ids', $ids);
        return back()->with('status', count($ids).' load(s) moved to deleted records. You can undo this action.');
    }

    public function clearAll(): RedirectResponse
    {
        $ids = DispatchLoad::query()->pluck('id')->all();
        DispatchLoad::query()->delete();
        session()->put('last_deleted_load_ids', $ids);
        return redirect()->route('dispatch.index')->with('status', count($ids).' load(s) moved to deleted records. You can undo this action.');
    }

    public function undo(): RedirectResponse
    {
        $ids = session()->pull('last_deleted_load_ids', []);
        if (!$ids) return back()->with('error', 'There are no recently deleted loads to restore.');
        $count = DispatchLoad::onlyTrashed()->whereIn('id', $ids)->restore();
        return back()->with('status', $count.' load(s) restored.');
    }

    public function exportTsv(Request $request): \Illuminate\Http\Response
    {
        $loads = $this->filteredLoads($request);
        $rows = [['Work day', 'SN', 'Driver', 'Company', 'Load no.', 'Status', 'Pickup', 'Delivery', 'Amount', 'Remarks $', 'Applied for payment']];
        foreach ($loads as $load) {
            $rows[] = [
                $load->work_day?->format('Y-m-d'), $load->sequence, $load->driver, $load->company,
                $load->load_number, $load->status, $load->pickup, $load->delivery,
                $load->amount, $load->remarks_amount, $load->applied_for_payment ? 'Yes' : 'No',
            ];
        }
        $text = implode("\n", array_map(fn ($row) => implode("\t", array_map(
            fn ($value) => str_replace(["\r", "\n", "\t"], ' ', (string) ($value ?? '')), $row
        )), $rows));
        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $loads = $this->filteredLoads($request);
        $filename = 'rosewell-dispatch-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($loads): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Work day', 'SN', 'Driver', 'Company', 'Load no.', 'Status', 'Pickup', 'Delivery', 'Amount', 'Remarks $', 'Applied for payment']);
            foreach ($loads as $load) {
                fputcsv($out, [
                    $load->work_day?->format('Y-m-d'), $load->sequence, $load->driver, $load->company,
                    $load->load_number, $load->status, $load->pickup, $load->delivery,
                    $load->amount, $load->remarks_amount, $load->applied_for_payment ? 'Yes' : 'No',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportXlsx(Request $request): StreamedResponse
    {
        $loads = $this->filteredLoads($request);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Dispatch');
        $sheet->fromArray(['Work day', 'SN', 'Driver', 'Company', 'Load no.', 'Status', 'Pickup', 'Delivery', 'Amount', 'Remarks $', 'Applied for payment'], null, 'A1');
        $row = 2;
        foreach ($loads as $load) {
            $sheet->fromArray([[
                $load->work_day?->format('Y-m-d'), $load->sequence, $load->driver, $load->company,
                $load->load_number, $load->status, $load->pickup, $load->delivery,
                (float) $load->amount, (float) $load->remarks_amount, $load->applied_for_payment ? 'Yes' : 'No',
            ]], null, 'A'.$row++);
        }
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
        foreach (range('A', 'K') as $column) $sheet->getColumnDimension($column)->setAutoSize(true);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'rosewell-dispatch-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function validatedLoad(Request $request): array
    {
        $data = $request->validate([
            'work_day' => ['required', 'date'],
            'sequence' => ['nullable', 'string', 'max:30'],
            'driver' => ['nullable', 'string', 'max:160'],
            'company' => ['required', 'string', 'max:190'],
            'load_number' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:120'],
            'pickup' => ['nullable', 'string', 'max:190'],
            'delivery' => ['nullable', 'string', 'max:190'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'remarks_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'applied_for_payment' => ['sometimes', 'boolean'],
        ]);
        $data['driver'] = $data['driver'] ?? '';
        $data['amount'] = $data['amount'] ?? 0;
        $data['remarks_amount'] = $data['remarks_amount'] ?? 0;
        $data['status'] = filled($data['status'] ?? null) ? $data['status'] : 'Pending';
        $data['applied_for_payment'] = $request->boolean('applied_for_payment');
        return $data;
    }

    private function filteredLoads(Request $request): Collection
    {
        $query = DispatchLoad::query();
        if ($request->filled('day')) $query->whereDate('work_day', $request->string('day')->toString());
        if ($request->filled('driver')) $query->where('driver', 'like', '%'.$request->string('driver')->toString().'%');
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function ($q) use ($term) {
                foreach (['company', 'load_number', 'pickup', 'delivery', 'driver', 'sequence', 'status'] as $column) $q->orWhere($column, 'like', $term);
            });
        }
        $loads = $query->get();
        $group = $request->string('group', 'All')->toString();
        if (in_array($group, LoadStatus::GROUPS, true)) $loads = $loads->filter(fn ($load) => LoadStatus::group($load->status) === $group);
        return $loads->values();
    }

    private function sortLoads(Collection $loads, string $sort, string $direction): Collection
    {
        $multiplier = $direction === 'asc' ? 1 : -1;
        return $loads->sort(function (DispatchLoad $a, DispatchLoad $b) use ($sort, $multiplier): int {
            if ($sort === 'status_group') {
                $left = array_search(LoadStatus::group($a->status), LoadStatus::GROUPS, true);
                $right = array_search(LoadStatus::group($b->status), LoadStatus::GROUPS, true);
            } else {
                $left = $a->{$sort};
                $right = $b->{$sort};
            }
            if ($left instanceof \Carbon\CarbonInterface) $left = $left->getTimestamp();
            if ($right instanceof \Carbon\CarbonInterface) $right = $right->getTimestamp();
            if (in_array($sort, ['amount', 'remarks_amount', 'applied_for_payment'], true)) $comparison = $left <=> $right;
            else $comparison = strnatcasecmp((string) $left, (string) $right);
            if ($comparison === 0) $comparison = strnatcasecmp((string) $a->driver, (string) $b->driver);
            return $comparison * $multiplier;
        })->values();
    }
}
