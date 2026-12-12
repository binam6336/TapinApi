<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Tapin\FinancialSummary;
use Tapin\ProcessingJob;
use Tapin\Reconciliation;
use Tapin\ReportExcel;
use Tapin\ReportRows;
use Tapin\StagedUpload;
use Tapin\Workbook;
use Throwable;

final class FinancialReport
{
    public const MANUAL_LABELS = ['expense' => 'هزینه دستی', 'positive' => 'مثبت دستی', 'subscription' => 'حق اشتراک'];

    public function manual(array $input): array
    {
        $manual = array_fill_keys(array_keys(self::MANUAL_LABELS), '0');
        foreach ($manual as $key => $default) {
            $value = $input[$key] ?? $default;
            if (!is_string($value)) throw new InvalidArgumentException('ورودی مبلغ دستی نامعتبر است.');
            $manual[$key] = $value;
        }
        return $manual;
    }

    public function calculate(array $manual, ?string $job, ?string $batch, ?array $orders, ?array $charges): array
    {
        if ($job !== null) {
            [$result, $filterOptions] = ProcessingJob::completed($job);
            $reportToken = $job;
        } else {
            if ($batch !== null) {
                $directory = StagedUpload::claim($batch);
                $ordersPath = $directory . '/orders';
                $chargesPath = $directory . '/charges';
            } else {
                $ordersPath = Workbook::upload($orders);
                $chargesPath = Workbook::upload($charges);
            }
            $report = ReportRows::create();
            try {
                $book = new Workbook();
                $result = (new Reconciliation())->calculate($book->rows($ordersPath, true),
                    $book->rows($chargesPath, false), $manual, $report->append(...));
                $filterOptions = $report->finish();
                $reportToken = $report->token;
            } catch (Throwable $error) {
                $report->discard();
                throw $error;
            }
        }
        if (FinancialSummary::hasSettlementBreakdown($result['totals'])) {
            ReportRows::saveSummary($reportToken, $result['totals'], $result['balance'] !== null);
        }
        return compact('result', 'filterOptions', 'reportToken');
    }

    public function export(string $token, mixed $mode, mixed $barcode, mixed $encodedFilters, string $path): string
    {
        if ($mode === 'summary') {
            ReportExcel::writeSummary(ReportRows::summary($token), $path);
            return 'tapin-financial-summary.xlsx';
        }
        if ($mode === 'filtered') {
            if (!is_string($barcode) || !is_string($encodedFilters)) {
                throw new RuntimeException('فیلترهای خروجی اکسل معتبر نیستند.');
            }
            try {
                $filters = json_decode($encodedFilters, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('فیلترهای خروجی اکسل معتبر نیستند.');
            }
            if (!is_array($filters)) throw new RuntimeException('فیلترهای خروجی اکسل معتبر نیستند.');
            ReportExcel::write(ReportRows::filtered($token, $barcode, $filters), $path);
            return 'tapin-filtered-orders.xlsx';
        }
        ReportExcel::writeGeneral(ReportRows::all($token), ReportRows::summary($token), $path);
        return 'tapin-order-details.xlsx';
    }
}
