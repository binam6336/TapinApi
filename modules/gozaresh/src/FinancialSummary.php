<?php
declare(strict_types=1);

namespace Tapin;

final class FinancialSummary
{
    /** @return list<array{string, int}> */
    public static function rows(array $totals): array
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

        return [
            ['کل شارژ انجام شده', Values::add($online, $cash)],
            ['شارژ آنلاین', $online],
            ['شارژ نقدی (مثبت دستی)', $cash],
            ['مجموع برداشت وجه، هزینه بابت سایر سرویس‌ها، جریمه', $otherExpenses],
            ['کل هزینه‌های کسر شده بابت بارکد', $barcodeCosts],
            ['کل مبلغ تسویه شده', $settled],
            ['کل مبلغ تسویه‌شده پس کرایه', $postpaid],
            ['کل مبلغ تسویه‌شده COD', $cod],
            ['کل مبلغ تسویه‌شده ارسال رایگان', $free],
            ['کل بستانکاری از پست (مبالغ تسویه نشده)', $totals['postalReceivable']],
        ];
    }
}
