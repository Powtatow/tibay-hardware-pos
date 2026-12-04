<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

/** One sheet per report section. Money in pesos, quantities in base units. */
class SalesReportExport implements Export, WithMultipleSheets
{
    public function __construct(private array $report, private string $period) {}

    public function sheets(): array
    {
        $r = $this->report;
        $p = fn (int $c) => round($c / 100, 2);
        $q = fn (int $m) => $m / 1000;

        return [
            $this->sheet('Totals', ['Period', 'Total sales (PHP)', 'Number of sales', 'Discounts (PHP)', 'Refunds (PHP)'],
                [[$this->period, $p($r['totals']['sales']), $r['totals']['count'], $p($r['totals']['discounts']), $p($r['totals']['refunds'])]]),
            $this->sheet('By branch', ['Branch', 'Sales (PHP)', 'Number of sales'], array_map(fn ($b) => [$b['name'], $p($b['total']), $b['count']], $r['byBranch'])),
            $this->sheet('Best sellers', ['Product', 'Quantity', 'Unit', 'Amount (PHP)'], array_map(fn ($b) => [$b['name'], $q($b['qty']), $b['base_unit'], $p($b['amount'])], $r['best'])),
            $this->sheet('By cashier', ['Cashier', 'Branch', 'Sales', 'Amount (PHP)', 'Discounts (PHP)'], array_map(fn ($c) => [$c['name'], $c['branch'], $c['count'], $p($c['amount']), $p($c['discounts'])], $r['byCashier'])),
            $this->sheet('Cash differences', ['Cashier', 'Branch', 'Shifts', 'Total short (PHP)', 'Total over (PHP)'], array_map(fn ($c) => [$c['name'], $c['branch'], $c['shifts'], $p($c['short']), $p($c['over'])], $r['cashDifferences'])),
            $this->sheet('Low stock', ['Product', 'Branch', 'In stock', 'Low level', 'Unit'], array_map(fn ($l) => [$l['name'], $l['branch'], $q($l['quantity']), $q($l['level']), $l['base_unit']], $r['lowStock'])),
            $this->sheet('Stock value', ['Branch', 'Value at cost (PHP)'], array_map(fn ($s) => [$s['name'], $p($s['value'])], $r['stockValue'])),
            $this->sheet('Transfers', ['Code', 'From', 'To', 'Items', 'Status', 'Sent'], array_map(fn ($t) => [$t['code'], $t['from'], $t['to'], $t['items'], $t['status'], $t['sent_at']], $r['transfers'])),
        ];
    }

    private function sheet(string $title, array $headings, array $rows): object
    {
        return new class($title, $headings, $rows) implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
        {
            public function __construct(private string $title, private array $headings, private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return $this->headings;
            }

            public function title(): string
            {
                return $this->title;
            }
        };
    }
}
