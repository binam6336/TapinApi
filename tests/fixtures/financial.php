<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tapin\Reconciliation;
use Tapin\ReportExcel;
use Tapin\ReportRows;
use Tapin\Workbook;

[$script, $autoload, $directory, $action] = $argv;
require $autoload;
$manual = ['expense' => '۲۰٬۰۰۰', 'positive' => '15,000', 'subscription' => '5,000'];
if (in_array($action, ['generate', 'generate-legacy-parity'], true)) {
    $orders = new Spreadsheet();
    $sheet = $orders->getActiveSheet();
    foreach (['E'=>'تاریخ ثبت', 'H'=>'بارکد', 'I'=>'روش پرداخت', 'R'=>'مبلغ کالا، خدمات و حق ثبت', 'S'=>'هزینه ارسال',
        'T'=>'مبلغ کسر شده از اعتبار پنل', 'U'=>'تخفیف', 'V'=>'مبلغ نهایی فاکتور', 'W'=>'مبلغ پیش پرداخت', 'X'=>'وضعیت'] as $column => $text) {
        $sheet->setCellValue($column . '1', $text);
    }
    $defaults = ['E' => '1405-09-11', 'R' => 450000, 'S' => 100000, 'T' => -150000, 'U' => 3000, 'V' => 630000, 'W' => 0];
    $cases = [
        ['I'=>'آنلاین', 'X'=>'آماده به ارسال'],
        ['I'=>'پرداخت در محل', 'X'=>'تسویه مدیر مالی'],
        ['I'=>'پرداخت در محل', 'X'=>'تسویه مدیر مالی', 'W'=>$action === 'generate-legacy-parity' ? 0 : 900],
        ['I'=>'ارسال رایگان', 'X'=>'تسویه مدیر مالی', 'V'=>580000],
        ['I'=>'پس کرایه', 'X'=>'برگشتی'],
        ['I'=>'پس کرایه', 'X'=>'تسویه مدیر مالی'],
        ['I'=>'آنلاین', 'X'=>'عودتی'],
        ['I'=>'آنلاین', 'X'=>'استفاده نشده'],
        ['I'=>'آنلاین', 'X'=>'آماده به ارسال', 'H'=>''],
        ['I'=>'آنلاین', 'X'=>'آماده به ارسال', 'E'=>'1405-01-02'],
    ];
    foreach ($cases as $index => $case) {
        $row = $index + 2;
        $barcode = $case['H'] ?? ('0012' . $row);
        $sheet->setCellValueExplicit('H' . $row, $barcode, DataType::TYPE_STRING);
        foreach (array_diff_key($case, ['H' => true]) + $defaults as $column => $value) $sheet->setCellValue($column . $row, $value);
    }
    $charges = new Spreadsheet();
    $charges->getActiveSheet()->fromArray([['تاریخ', 'شماره فاکتور', 'نوع پرداخت', 'مبلغ'],
        [null, null, null, '۱٬۲۰۰٬۰۰۰'], [null, null, null, 300000], [null, null, null, 'یادداشت']]);
    foreach (['xlsx' => Xlsx::class, 'xls' => Xls::class] as $extension => $writer) {
        (new $writer($orders))->save($directory . '/orders.' . $extension);
        (new $writer($charges))->save($directory . '/charges.' . $extension);
    }
    exit;
}
$results = [];
foreach (['xlsx', 'xls'] as $extension) {
    $book = new Workbook();
    $engine = new Reconciliation();
    $stored = ReportRows::create();
    try {
        $result = $engine->calculate($book->rows("$directory/orders.$extension", true),
            $book->rows("$directory/charges.$extension", false), $manual, $stored->append(...));
        $filters = $stored->finish();
        ReportRows::saveSummary($stored->token, $result['totals'], $result['balance'] !== null);
        $page = ReportRows::page($stored->token, 1, '0012', []);
        $exports = [];
        foreach (['summary', 'details', 'filtered'] as $mode) {
            $file = tempnam($directory, 'output-');
            try {
                match ($mode) {
                    'summary' => ReportExcel::writeSummary(ReportRows::summary($stored->token), $file),
                    'filtered' => ReportExcel::write(ReportRows::filtered($stored->token, '00123', []), $file),
                    'details' => ReportExcel::write(ReportRows::all($stored->token), $file),
                };
                $export = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($file);
                $exports[$mode] = array_map(fn ($sheet) => $sheet->toArray(), $export->getAllSheets());
            } finally {
                unlink($file);
            }
        }
        $results[$extension] = compact('result', 'filters', 'page', 'exports');
    } finally {
        $stored->discard();
    }
}
echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
