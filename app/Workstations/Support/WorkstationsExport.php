<?php

namespace App\Workstations\Support;

use App\Workstations\Http\Controllers\DashboardController;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\{FromCollection, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping,
    WithStrictNullComparison};
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Workstation list as Excel. Rows must already be decorated and filtered.
 * StringValueBinder keeps text sent by agents (e.g. a hostname starting with "=") from becoming a formula.
 */
class WorkstationsExport extends StringValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithEvents,
    WithHeadings, WithMapping, WithStrictNullComparison
{
    const UPDATE_STATE = ['latest' => 'Up to date', 'outdated' => 'Outdated', 'frozen' => 'Auto-update off', 'unknown' => 'Unknown'];

    public function __construct(private Collection $rows)
    {
        $this->setNumericConversion(false);   // counts stay numbers
    }

    public function collection(): Collection
    {
        return $this->rows->values();
    }

    public function headings(): array
    {
        return ['Workstation', 'Workstation ID', 'Warehouse', 'Status', 'Version', 'Update', 'Pinned version',
            'Devices online', 'Devices total', 'Alerts', 'Last seen', 'Last seen (ago)', 'Hostname', 'IP'];
    }

    public function map($w): array
    {
        return [
            $w->label ?: $w->workstation_id, $w->workstation_id, $w->warehouse_code,
            DashboardController::STATUSES[$w->badge], $w->current_version, self::UPDATE_STATE[$w->vstate], $w->target_version,
            (int)$w->devices_online, (int)$w->devices_total, (int)$w->alerts,
            $w->last_seen_at?->format('d-m-Y H:i:s'), Timeline::ago($w->last_seen_at), $w->hostname, $w->ip,
        ];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $e) {
            $sheet = $e->sheet->getDelegate();
            $sheet->freezePane('A2');
            $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
            $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
        }];
    }
}
