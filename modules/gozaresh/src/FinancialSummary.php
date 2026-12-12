<?php
declare(strict_types=1);

namespace Tapin;

final class FinancialSummary
{
    public static function hasSettlementBreakdown(array $totals): bool
    {
        return isset($totals['settlementDue'], $totals['postpaidSettlement'], $totals['unsettledCount'],
            $totals['settledCount'], $totals['postalReceivable'], $totals['settledCod'], $totals['settledFree'],
            $totals['settledPostpaid']);
    }

    /** @return list<array{string, int|string, 'ریال'|'تعداد'|null}> */
    public static function rows(array $totals, ?int $balance): array
    {
        $online = $totals['recharge'];
        $cash = $totals['positive'];
        $otherExpenses = Values::add($totals['expense'], $totals['subscription']);
        $barcodeCosts = Values::add(
            Values::add($totals['deduction'], $totals['unused']),
            $totals['postpaidPodFee'] ?? 0,
        );
        $postpaid = $totals['settledPostpaid'];
        $cod = $totals['settledCod'];
        $free = Values::add($totals['settledFree'], $totals['packaging']);
        $settled = Values::add(Values::add($postpaid, $cod), $free);

        $rows = [
            ['کل شارژ انجام شده', Values::add($online, $cash), 'ریال'],
            ['شارژ آنلاین', $online, 'ریال'],
            ['شارژ نقدی (مثبت دستی)', $cash, 'ریال'],
            ['مجموع برداشت وجه، هزینه بابت سایر سرویس‌ها، جریمه', $otherExpenses, 'ریال'],
            ['کل هزینه‌های کسر شده بابت بارکد', $barcodeCosts, 'ریال'],
            ['مجموع هزینه بسته‌بندی پس‌کرایه', $totals['postpaidSettlement'], 'ریال'],
            ['هزینه بسته‌بندی تسویه‌شده', $postpaid, 'ریال'],
            ['مجموع تسویه‌ها', $totals['settlementDue'], 'ریال'],
            ['مجموع تسویه انجام‌شده', $settled, 'ریال'],
            ['تعداد تسویه‌های انجام‌نشده', $totals['unsettledCount'], 'تعداد'],
            ['تعداد تسویه‌های انجام‌شده', $totals['settledCount'], 'تعداد'],
            ['کل مبلغ تسویه‌شده COD', $cod, 'ریال'],
            ['کل مبلغ تسویه‌شده ارسال رایگان', $free, 'ریال'],
            ['کل بستانکاری از پست (مبالغ تسویه نشده)', $totals['postalReceivable'], 'ریال'],
            ['موجودی فعلی', $balance ?? 'قابل محاسبه نیست', $balance === null ? null : 'ریال'],
        ];

        return $rows;
    }
}
