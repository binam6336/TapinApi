<?php
declare(strict_types=1);

namespace Tapin;

final class ReportExcel
{
    private const SHEET = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const HEADERS = [
        'ردیف Excel', 'بارکد', 'تاریخ ثبت', 'روش پرداخت', 'وضعیت',
        'مبلغ کسرشده (ریال)', 'هزینه ارسال (ریال)', 'کارمزد تاپین (ریال)', 'مبلغ خالص کالا (ریال)',
        'تخفیف (ریال)', 'پیش‌پرداخت (ریال)', 'مبلغ تسویه (ریال)', 'وضعیت تسویه', 'POD پنل فعال', 'کسورات (ریال)',
        'مبالغ مثبت (ریال)', 'اثر خالص (ریال)', 'رویدادها و مبالغ (ریال)', 'خطاها', 'هشدارها',
    ];

    public static function write(iterable $orders, string $output): void
    {
        self::writeWorkbook([self::detailsSheet($orders)], $output);
    }

    public static function writeGeneral(iterable $orders, array $summary, string $output): void
    {
        self::writeWorkbook([self::detailsSheet($orders), self::summarySheet($summary)], $output);
    }

    public static function writeSummary(array $summary, string $output): void
    {
        self::writeWorkbook([self::summarySheet($summary)], $output);
    }

    private static function detailsSheet(iterable $orders): array
    {
        return [self::detailRows($orders), self::HEADERS, 'ریز سفارش‌ها', 'T'];
    }

    private static function summarySheet(array $summary): array
    {
        $totals = $summary['totals'];
        if (!FinancialSummary::hasSettlementBreakdown($totals)) {
            throw new \RuntimeException('برای دریافت خلاصهٔ جدید، گزارش را دوباره محاسبه کنید.');
        }
        $rows = FinancialSummary::rows($totals, $summary['balance'] ?? null);
        if (!$summary['complete']) {
            $rows[] = ['گزارش دارای خطای داده است. مبالغ بر اساس ردیف‌های قابل محاسبه‌اند.', null, null];
        }
        return [$rows, ['شرح', 'مقدار', 'واحد'], 'خلاصه مالی', 'C'];
    }

    private static function writeWorkbook(array $sheets, string $output): void
    {
        $files = [];
        try {
            foreach ($sheets as [$rows, $headers, $title, $lastColumn]) {
                $sheet = tempnam(sys_get_temp_dir(), 'tapin-export-');
                if ($sheet === false) {
                    throw new \RuntimeException('فضای موقت خروجی اکسل در دسترس نیست.');
                }
                $files[$title] = $sheet;
                self::writeSheet($rows, $headers, $lastColumn, $sheet);
            }
            self::archive($files, $output);
        } finally {
            foreach ($files as $sheet) {
                @unlink($sheet);
            }
        }
    }

    private static function writeSheet(iterable $rows, array $headers, string $lastColumn, string $path): void
    {
        $xml = new \XMLWriter();
        if (!$xml->openUri($path)) {
            throw new \RuntimeException('ساخت کاربرگ اکسل ممکن نیست.');
        }

        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'worksheet', self::SHEET);
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->writeAttribute('rightToLeft', '1');
        $xml->startElement('pane');
        foreach (['ySplit'=>'1', 'topLeftCell'=>'A2', 'activePane'=>'bottomLeft', 'state'=>'frozen'] as $name => $value) {
            $xml->writeAttribute($name, $value);
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        if ($lastColumn === 'C') {
            $xml->startElement('cols');
            foreach ([1 => 68, 2 => 22, 3 => 12] as $column => $width) {
                $xml->startElement('col');
                $xml->writeAttribute('min', (string) $column);
                $xml->writeAttribute('max', (string) $column);
                $xml->writeAttribute('width', (string) $width);
                $xml->writeAttribute('customWidth', '1');
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->startElement('sheetData');
        $row = 1;
        self::writeRow($xml, $row, $headers);
        foreach ($rows as $values) {
            self::writeRow($xml, ++$row, $values);
        }
        $xml->endElement();
        $xml->startElement('autoFilter');
        $xml->writeAttribute('ref', 'A1:' . $lastColumn . $row);
        $xml->endElement();
        if (!$xml->endDocument() || $xml->flush() === -1) {
            throw new \RuntimeException('نوشتن کاربرگ اکسل کامل نشد.');
        }
    }

    private static function detailRows(iterable $orders): \Generator
    {
        foreach ($orders as $order) {
            $values = [$order['row'], $order['barcode'], $order['date'], $order['method'], $order['status']];
            foreach (['T', 'S', 'tapin', 'goods', 'U', 'W'] as $key) {
                $values[] = $order['metrics'][$key] ?? null;
            }
            $values[] = $order['settlementAmount'] ?? null;
            $values[] = $order['settlementStatus'] ?? null;
            $values[] = ($order['panelPodActive'] ?? false) ? 'فعال' : null;
            $errors = $order['errors'];
            foreach (['debit', 'credit', 'net'] as $key) {
                $values[] = $errors === [] ? $order[$key] : null;
            }
            $events = array_map(static fn (array $event): string =>
                $event['reason'] . ' (' . ($event['direction'] * $event['amount']) . ')', $order['events']);
            $values[] = $events === [] ? ($order['note'] ?? '') : implode("\n", $events);
            $values[] = implode("\n", $errors);
            $values[] = implode("\n", $order['warnings']);
            yield $values;
        }
    }

    private static function writeRow(\XMLWriter $xml, int $row, array $values): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $row);
        foreach ($values as $column => $value) {
            if ($value === null) {
                continue;
            }
            $xml->startElement('c');
            $xml->writeAttribute('r', chr(65 + $column) . $row);
            if (is_int($value)) {
                $xml->writeElement('v', (string) $value);
            } else {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '');
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
        }
        if (!$xml->endElement()) {
            throw new \RuntimeException('نوشتن ردیف اکسل ممکن نیست.');
        }
    }

    /** @param array<string, string> $sheets worksheet title => XML file */
    private static function archive(array $sheets, string $output): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($output, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('ساخت فایل اکسل ممکن نیست.');
        }

        $added = true;
        $overrides = $sheetNodes = $sheetRelationships = '';
        $index = 0;
        foreach ($sheets as $title => $file) {
            $index++;
            $target = "worksheets/sheet{$index}.xml";
            $name = htmlspecialchars($title, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $overrides .= '<Override PartName="/xl/' . $target
                . '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetNodes .= '<sheet name="' . $name . '" sheetId="' . $index . '" r:id="rId' . $index . '"/>';
            $sheetRelationships .= '<Relationship Id="rId' . $index . '" Type="' . self::REL
                . '/worksheet" Target="' . $target . '"/>';
            $added = $zip->addFile($file, 'xl/' . $target) && $added;
        }

        $entries = [
            '[Content_Types].xml' =>
                '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . $overrides . '</Types>',
            '_rels/.rels' => '<Relationships xmlns="' . self::PACKAGE . '"><Relationship Id="rId1" Type="'
                . self::REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="' . self::SHEET . '" xmlns:r="' . self::REL . '">'
                . '<bookViews><workbookView/></bookViews><sheets>' . $sheetNodes . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . self::PACKAGE . '">'
                . $sheetRelationships . '</Relationships>',
        ];

        foreach ($entries as $name => $contents) {
            $added = $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8"?>' . $contents) && $added;
        }
        if (!$zip->close() || !$added) {
            throw new \RuntimeException('ذخیرهٔ فایل اکسل کامل نشد.');
        }
    }
}
