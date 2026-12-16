<?php

namespace App\Services;

use App\Models\DispatchLoad;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

class DispatchImportService
{
    /** Import a tabular workbook or pasted TSV. Existing loads are matched by app ID or day + load number + driver. */
    public function importRows(array $rows): array
    {
        $day = now()->toDateString();
        $headers = null;
        $added = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, &$day, &$headers, &$added, &$updated, &$skipped): void {
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    $skipped++;
                    continue;
                }

                $cells = array_map(fn ($cell) => trim((string) ($cell ?? '')), array_values($row));
                if (count(array_filter($cells, fn ($cell) => $cell !== '')) === 0) {
                    continue;
                }

                $joined = implode(' ', $cells);
                if (preg_match('/WORK\s+(\d{1,2})-(\d{1,2})-(\d{4})/i', $joined, $workDay)) {
                    $day = Carbon::createFromFormat('!d-m-Y', $workDay[1].'-'.$workDay[2].'-'.$workDay[3])->toDateString();
                    $headers = null;
                    continue;
                }

                if ($this->looksLikeHeader($cells)) {
                    $headers = $this->headerMap($cells);
                    continue;
                }

                $data = $headers ? $this->fromHeader($cells, $headers, $day) : $this->fromLegacyRow($cells, $day);
                if (!$data || (!$data['company'] && !$data['load_number'])) {
                    $skipped++;
                    continue;
                }

                $targetDay = $this->normalizeDay($data['work_day'] ?? $day) ?: $day;
                $data['work_day'] = $targetDay;
                $appId = isset($data['_app_id']) && ctype_digit((string) $data['_app_id']) ? (int) $data['_app_id'] : null;
                unset($data['_app_id']);

                $existing = $appId ? DispatchLoad::withTrashed()->find($appId) : null;
                if (!$existing && $data['load_number']) {
                    $existing = DispatchLoad::withTrashed()
                        ->whereDate('work_day', $targetDay)
                        ->where('load_number', $data['load_number'])
                        ->whereRaw('UPPER(COALESCE(driver, \'\')) = ?', [strtoupper($data['driver'] ?? '')])
                        ->first();
                }

                if ($existing) {
                    if ($existing->trashed()) $existing->restore();
                    // Preserve the payment flag if a pasted sheet leaves its payment column blank.
                    if (!array_key_exists('applied_for_payment', $data)) {
                        $data['applied_for_payment'] = $existing->applied_for_payment;
                    }
                    $existing->fill($data)->save();
                    $updated++;
                } else {
                    DispatchLoad::create($data);
                    $added++;
                }
            }
        });

        return compact('added', 'updated', 'skipped');
    }

    public function readUploadedFile(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        if ($extension === 'csv' || $extension === 'txt') {
            $rows = [];
            $handle = fopen($path, 'rb');
            if (!$handle) throw new RuntimeException('Unable to read the uploaded file.');
            while (($row = fgetcsv($handle)) !== false) $rows[] = $row;
            fclose($handle);
            return $rows;
        }

        if (!in_array($extension, ['xlsx', 'xls', 'ods'], true)) {
            throw new RuntimeException('Please upload an XLSX, XLS, ODS or CSV spreadsheet.');
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);
        $rows = [];
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            foreach ($sheet->toArray('', true, true, false) as $row) $rows[] = $row;
        }
        $spreadsheet->disconnectWorksheets();
        return $rows;
    }

    private function looksLikeHeader(array $cells): bool
    {
        $text = strtolower(implode('|', $cells));
        return (str_contains($text, 'driver') && str_contains($text, 'company'))
            || (str_contains($text, 'load_number') && str_contains($text, 'work_day'));
    }

    private function headerMap(array $cells): array
    {
        $aliases = [
            'app_id' => ['app_id', 'id'],
            'work_day' => ['work_day', 'work day', 'day', 'date'],
            'sequence' => ['sequence', 'sn', '#', 'no.'],
            'driver' => ['driver'],
            'company' => ['company', 'customer', 'broker'],
            'load_number' => ['load_number', 'load no', 'load no.', 'load number', 'load #'],
            'status' => ['status', 'load status'],
            'pickup' => ['pickup', 'from', 'origin', 'pickup city'],
            'delivery' => ['delivery', 'to', 'destination', 'delivery city'],
            'amount' => ['amount', 'amount $', 'rate', 'revenue'],
            'remarks_amount' => ['remarks_amount', 'remarks $', 'remarks', 'pay'],
            'applied_for_payment' => ['applied_for_payment', 'applied for payment', 'paid', 'payment applied'],
        ];

        $map = [];
        foreach ($cells as $index => $cell) {
            $key = strtolower(trim($cell));
            foreach ($aliases as $field => $names) {
                if (in_array($key, $names, true)) $map[$field] = $index;
            }
        }
        return $map;
    }

    private function fromHeader(array $cells, array $map, string $day): ?array
    {
        $get = function (string $field, mixed $default = '') use ($cells, $map): mixed {
            return isset($map[$field]) ? ($cells[$map[$field]] ?? $default) : $default;
        };

        $data = [
            '_app_id' => $get('app_id'),
            'work_day' => $get('work_day', $day) ?: $day,
            'sequence' => $get('sequence'),
            'driver' => $get('driver'),
            'company' => $get('company'),
            'load_number' => $get('load_number'),
            'status' => $get('status', 'Pending') ?: 'Pending',
            'pickup' => $get('pickup'),
            'delivery' => $get('delivery'),
            'amount' => $this->number($get('amount')),
            'remarks_amount' => $this->number($get('remarks_amount')),
        ];
        $paidValue = $get('applied_for_payment');
        if (isset($map['applied_for_payment']) && trim((string) $paidValue) !== '') {
            $data['applied_for_payment'] = $this->boolean($paidValue);
        }
        return $data;
    }

    private function fromLegacyRow(array $cells, string $day): ?array
    {
        // The provided HTML parser expects column A to be a grouping/blank column,
        // followed by SN, Driver, Company, Load no., Status, Pickup, Delivery, Amount, Remarks, Paid.
        $offset = count($cells) >= 11 ? 1 : 0;
        $slice = array_slice(array_pad($cells, $offset + 11, ''), $offset);
        if (strtoupper($slice[0] ?? '') === 'SN' || strtolower($slice[1] ?? '') === 'driver') return null;

        $data = [
            'work_day' => $day,
            'sequence' => $slice[0] ?? '',
            'driver' => $slice[1] ?? '',
            'company' => $slice[2] ?? '',
            'load_number' => $slice[3] ?? '',
            'status' => ($slice[4] ?? '') !== '' ? $slice[4] : 'Pending',
            'pickup' => $slice[5] ?? '',
            'delivery' => $slice[6] ?? '',
            'amount' => $this->number($slice[7] ?? ''),
            'remarks_amount' => $this->number($slice[8] ?? ''),
        ];
        if (trim((string) ($slice[9] ?? '')) !== '') {
            $data['applied_for_payment'] = $this->boolean($slice[9]);
        }
        return $data;
    }

    private function normalizeDay(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') return null;
        try { return Carbon::parse((string) $value)->toDateString(); }
        catch (Throwable) { return null; }
    }

    private function number(mixed $value): float
    {
        $value = preg_replace('/[^0-9.\-]/', '', (string) $value);
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function boolean(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'y', 'paid', 'applied', 'x'], true);
    }
}
