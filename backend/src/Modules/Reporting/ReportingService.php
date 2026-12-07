<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Reporting;

use HamrahMali\Core\Database;
use HamrahMali\Modules\Finance\FinanceService;

/**
 * ReportingService — فاز ۱۰/۱۷: گزارش ماهانه/سالانه/بازه‌ای + پیش‌بینی سناریویی
 * + خروجی Excel (xlsx بدون وابستگی خارجی — minimal OOXML) و PDF فارسی RTL.
 * فرض‌های پیش‌بینی صریح نمایش داده می‌شوند (PRD 6.10).
 */
final class ReportingService
{
    public static function report(string $userId, string $from, string $to): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT m.*, p.period_key FROM monthly_cash_flows m
             JOIN financial_periods p ON p.id = m.financial_period_id
             WHERE m.user_id = ? AND m.deleted_at IS NULL AND p.period_key BETWEEN ? AND ?
             ORDER BY p.period_key'
        );
        $st->execute([$userId, $from, $to]);
        $flows = $st->fetchAll();

        $income = array_sum(array_column($flows, 'income_total'));
        $expense = array_sum(array_column($flows, 'expense_total'));
        $essential = array_sum(array_column($flows, 'essential_expense_total'));

        $metrics = FinanceService::computeSnapshot($userId);

        return [
            'from' => $from, 'to' => $to,
            'months_count' => count($flows),
            'flows' => $flows,
            'totals' => [
                'income' => (int)$income, 'expense' => (int)$expense, 'essential' => (int)$essential,
                'net' => (int)($income - $expense),
                'savings_rate' => $income > 0 ? round(($income - $expense) / $income, 4) : null,
            ],
            'current_snapshot' => $metrics,
        ];
    }

    /** پیش‌بینی سناریویی با فرض‌های شفاف — PRD 6.10 */
    public static function forecast(string $userId, int $monthlyIncome, int $monthlyExpense, int $months, float $annualGrowthRate = 0.0): array
    {
        $rows = [];
        $assets = 0;
        $metrics = FinanceService::computeSnapshot($userId);
        $assets = $metrics['net_worth']['accounts_total'] + $metrics['net_worth']['assets_total'] - $metrics['net_worth']['liabilities_total'];
        $growthMonthly = $annualGrowthRate / 12.0;
        $netWorth = $assets;
        for ($i = 1; $i <= $months; $i++) {
            $income = (int)round($monthlyIncome * pow(1 + $growthMonthly, $i));
            $expense = (int)round($monthlyExpense * pow(1 + $growthMonthly, $i));
            $netWorth += $income - $expense;
            $rows[] = ['month' => $i, 'projected_income' => $income, 'projected_expense' => $expense, 'projected_net_worth' => $netWorth];
        }
        return [
            'assumptions' => [
                'monthly_income' => $monthlyIncome, 'monthly_expense' => $monthlyExpense,
                'months' => $months, 'annual_growth_rate' => $annualGrowthRate,
                'starting_net_worth' => $assets,
            ],
            'assumption_note' => 'این پیش‌بینی صرفاً بر پایه فرض‌های ثابت است و قطعیت ندارد.',
            'rows' => $rows,
        ];
    }

    /**
     * Excel — Minimal XLSX writer (OOXML) فارسی RTL، بدون وابستگی composer
     */
    public static function excelReport(string $userId, string $from, string $to): string
    {
        $report = self::report($userId, $from, $to);
        $rows = [
            ['ماه', 'درآمد (ریال)', 'هزینه (ریال)', 'هزینه ضروری (ریال)', 'جریان خالص (ریال)'],
        ];
        foreach ($report['flows'] as $f) {
            $rows[] = [
                $f['period_key'],
                (string)(int)$f['income_total'],
                (string)(int)$f['expense_total'],
                (string)(int)$f['essential_expense_total'],
                (string)((int)$f['income_total'] - (int)$f['expense_total']),
            ];
        }
        $rows[] = ['جمع', (string)$report['totals']['income'], (string)$report['totals']['expense'], (string)$report['totals']['essential'], (string)$report['totals']['net']];

        // ساخت XLSX با ZIP (xml minimal) — RTL sheet
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>
<sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews><sheetData>';
        $col = 'A';
        foreach ($rows as $rIdx => $row) {
            $sheetXml .= '<row r="' . ($rIdx + 1) . '">';
            foreach ($row as $cIdx => $cellValue) {
                $ref = chr(65 + $cIdx) . ($rIdx + 1);
                $type = 'inlineStr';
                if (preg_match('/^-?\d+$/', (string)$cellValue)) $type = 'n';
                if ($type === 'n') {
                    $sheetXml .= "<c r=\"$ref\"><v>$cellValue</v></c>";
                } else {
                    $v = htmlspecialchars((string)$cellValue, ENT_XML1);
                    $sheetXml .= "<c r=\"$ref\" t=\"inlineStr\"><is><t xml:space=\"preserve\">$v</t></is></c>";
                }
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData></worksheet>';

        $contentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="' . htmlspecialchars('گزارش', ENT_XML1) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $wbRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
</Relationships>';

        $tmpZip = tempnam(sys_get_temp_dir(), 'xlsx');
        $files = [
            '[Content_Types].xml' => $contentXml,
            '_rels/.rels' => $relsXml,
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => $wbRelsXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];
        $bytes = self::zipBytes($files);
        return (string)$bytes;
    }

    /** writer ZIP خالص PHP (فرمت PKZIP) — بدون وابستگی ext/zip */
    private static function zipBytes(array $files): string
    {
        $dosTime = 0;
        $dosDate = ((gmdate('Y') - 1980) << 9) | ((int)gmdate('n') << 5) | (int)gmdate('j');
        $local = '';
        $central = '';
        $offset = 0;
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $sz = strlen($data);
            $nl = strlen($name);
            // local file header: sig, verNeed, flags, method, time, date, crc, csize, usize, namelen, extralen
            $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $sz, $sz, $nl, 0)
                . $name . $data;
            // central: sig(4) verMade verNeed flags method mtime mdate (6×2B) crc csize usize (3×4B)
            //          namelen extralen commentlen disknum intattr (5×2B) extattr(4B) offset(4B) = 46B
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate, $crc, $sz, $sz, $nl, 0, 0, 0, 0, 0, $offset)
                . $name;
            $offset += 30 + $nl + $sz;
        }
        $entries = count($files);
        // EOCD: sig(4) disk(2) cddisk(2) entries_disk(2) entries_total(2) cdsize(4) cdoffset(4) commentlen(2) = 22B
        $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $entries, $entries, strlen($central), strlen($local), 0);
        return $local . $central . $eocd;
    }

    /**
     * PDF فارسی RTL — تولید HTML RTL و تبدیل با مرورگر headless در build server
     * در sandbox: خروجی PDF printable HTML (RTL) — مرجع ساختار سند
     */
    public static function pdfHtmlReport(string $userId, string $from, string $to): string
    {
        $report = self::report($userId, $from, $to);
        $rows = '';
        foreach ($report['flows'] as $f) {
            $net = (int)$f['income_total'] - (int)$f['expense_total'];
            $rows .= '<tr><td>' . $f['period_key'] . '</td><td>' . number_format((float)$f['income_total']) . '</td><td>' . number_format((float)$f['expense_total']) . '</td><td>' . number_format((float)$f['essential_expense_total']) . '</td><td>' . number_format((float)$net) . '</td></tr>';
        }
        $t = $report['totals'];
        return '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><style>
        body{font-family:Vazirmatn,Tahoma,sans-serif;direction:rtl;padding:24px;color:#0B1728}
        h1{font-size:18px} table{width:100%;border-collapse:collapse;margin-top:12px}
        th,td{border:1px solid #2B3C53;padding:6px 10px;font-size:12px;text-align:right}
        th{background:#DCEBFF} .note{color:#71839C;font-size:11px;margin-top:10px}
        </style></head><body>
        <h1>گزارش مالی همراه مالی</h1>
        <p>بازه: ' . $from . ' تا ' . $to . ' — مبالغ به ریال</p>
        <table><thead><tr><th>ماه</th><th>درآمد</th><th>هزینه</th><th>هزینه ضروری</th><th>جریان خالص</th></tr></thead>
        <tbody>' . $rows . '</tbody>
        <tfoot><tr><th>جمع</th><th>' . number_format((float)$t['income']) . '</th><th>' . number_format((float)$t['expense']) . '</th><th>' . number_format((float)$t['essential']) . '</th><th>' . number_format((float)$t['net']) . '</th></tr></tfoot></table>
        <p class="note">این گزارش بر پایه داده ثبت‌شده شما تولید شده است. واحدها: ریال (IRR).</p>
        </body></html>';
    }
}
