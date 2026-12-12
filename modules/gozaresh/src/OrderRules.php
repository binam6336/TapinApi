<?php
declare(strict_types=1);

namespace Tapin;

final class OrderRules
{
    public const POD = 33000;
    private const POSTPAID_SETTLEMENT_POD = 5500;
    private const POSTPAID_SERVICES = 71500;
    private const POSTPAID_SERVICES_99000 = 99000;
    private const ONLINE_PANEL_SERVICES = 71500;
    private const ONLINE_INSURANCE_RECONCILIATION = 55000;
    private const POD_CUTOFF = 14050215;
    public const UNUSED_FEE = 38500;
    private const METHODS = ['آنلاین', 'پس کرایه', 'ارسال رایگان', 'پرداخت در محل'];
    private const STATUSES = [
        'استفاده نشده', 'برگشتی', 'پیش برگشتی', 'تسویه مدیر مالی', 'تحت بررسی', 'حذف شده',
        'آماده به پرینت', 'آماده به ارسال', 'اشتباه در آماده به ارسال', 'تحویل شده', 'ارسال شده', 'توزیع شده',
        'تایید مدیر مالی', 'قبول شد', 'استان توزیع', 'توزیع شد', 'مراجعه اول', 'مراجعه دوم', 'نامه رسان',
        'باجه معطل', 'عدم قبول (مبدا)',
    ];

    public function evaluate(array $order): array
    {
        $method = str_replace('-', ' ', Values::label($order['I']));
        $panelOnline = $method === 'پرداخت آنلاین (با اعتبار پنل)';
        if (in_array($method, ['پرداخت آنلاین', 'پرداخت آنلاین (با اعتبار پنل)'], true)) {
            $method = 'آنلاین';
        }
        $status = str_replace('-', ' ', Values::label($order['X']));
        $status = match ($status) {
            'برگشت خورده' => 'برگشتی',
            'پیش عودتی' => 'پیش برگشتی',
            'تأیید مدیر مالی' => 'تایید مدیر مالی',
            'عدم قبول ( مبدا)', 'عدم قبول (مبدأ)', 'عدم قبول ( مبدأ)' => 'عدم قبول (مبدا)',
            default => $status,
        };
        $warnings = [];
        $errors = [];
        $events = [];
        $metrics = [];
        if ($status === 'عودتی') {
            return compact('metrics', 'warnings', 'errors', 'events') + [
                'credit'=>0, 'debit'=>0, 'net'=>0, 'note'=>'عودتی؛ اثر مالی صفر و خارج از جمع مبالغ',
            ];
        }
        $unused = $status === 'استفاده نشده';
        $returned = in_array($status, ['برگشتی', 'پیش برگشتی'], true);
        $settled = $status === 'تسویه مدیر مالی';
        $cod = $method === 'پرداخت در محل';
        $postpaid = $method === 'پس کرایه';
        $free = $method === 'ارسال رایگان';
        foreach (['R', 'S', 'T', 'U', 'V', 'W'] as $column) {
            try {
                $metrics[$column] = Values::money($order[$column]);
            } catch (\InvalidArgumentException $exception) {
                $message = "ستون {$column}، " . $exception->getMessage();
                if ($unused || ($returned && $column !== 'T')) {
                    $warnings[] = $message;
                } else {
                    $errors[] = $message;
                }
            }
        }

        if (!in_array($method, self::METHODS, true)) {
            $message = 'روش پرداخت ناشناخته: ' . $method;
            if ($unused || $returned) {
                $warnings[] = $message;
            } else {
                $errors[] = $message;
            }
        }
        if (!in_array($status, self::STATUSES, true)) {
            $errors[] = 'وضعیت ناشناخته: ' . $status;
        }

        if (isset($metrics['T'])) {
            $metrics['deducted'] = abs($metrics['T']);
            if ($metrics['T'] > 0) {
                $warnings[] = 'ستون T مثبت است و قدر مطلق آن در فرمول اعمال شد.';
            }
        }
        if (isset($metrics['deducted'], $metrics['S'])) {
            $pod = 0;
            if (!$cod && !$postpaid) {
                $date = Values::jalaliDateKey($order['E'] ?? null);
                if ($date === null) {
                    $warnings[] = 'تاریخ ثبت قابل تشخیص نیست. هزینه POD از کارمزد کسر نشد.';
                }
                $pod = $date !== null && $date > self::POD_CUTOFF ? self::POD : 0;
            }
            $metrics['tapin'] = $metrics['deducted'] - $metrics['S'] - $pod;
        }
        if (isset($metrics['R'], $metrics['tapin'])) {
            $metrics['goods'] = $metrics['R'] - $metrics['tapin'];
        }
        if (!$cod && !$postpaid && isset($metrics['V'], $metrics['goods'])) {
            $packaging = $metrics['V'] - $metrics['deducted'] - $metrics['goods'];
            $metrics['packaging'] = $packaging === -33000 ? 0 : $packaging;
        }
        foreach (['tapin'=>'کارمزد تاپین', 'goods'=>'مبلغ کالا', 'packaging'=>'هزینه بسته‌بندی'] as $key => $label) {
            if (($metrics[$key] ?? 0) < 0) {
                $warnings[] = "مقدار محاسبه‌شدهٔ {$label} منفی است.";
            }
        }
        foreach (['R', 'S', 'U', 'V', 'W'] as $column) {
            if (($metrics[$column] ?? 0) < 0) {
                $warnings[] = "مبلغ ستون {$column} منفی است.";
            }
        }

        $financialSummary = [];
        $settlementAmount = $settlementStatus = null;
        $panelPodActive = false;
        if ($errors === []) {
            if ($unused) {
                $events[] = self::event('unused', -1, self::UNUSED_FEE, 'کسر ثابت وضعیت استفاده نشده');
            } elseif ($returned) {
                $events[] = self::event('deduction', -1, $metrics['deducted'], 'کسر هزینهٔ برگشتی یا پیش‌برگشتی');
            } else {
                $zeroPrepayment = $cod && $metrics['W'] === 0;
                if ($method === 'آنلاین' || $free || $zeroPrepayment) {
                    $deduction = $metrics['deducted'];
                    $reason = $settled && $zeroPrepayment
                        ? 'کسر اولیهٔ هزینهٔ پرداخت در محل با پیش‌پرداخت صفر'
                        : 'کسر هزینه مطابق روش پرداخت';
                    // The export has no insurance column. Require both observed
                    // amount identities before applying this reconciliation exception.
                    if ($panelOnline && $settled && trim((string) ($order['H'] ?? $order['barcode'] ?? '')) !== ''
                        && ($pod ?? 0) === self::POD && $metrics['T'] < 0 && $metrics['S'] > 0
                        && $metrics['R'] > self::ONLINE_PANEL_SERVICES && $metrics['U'] === 0 && $metrics['W'] === 0
                        && $metrics['V'] - $metrics['R'] - $metrics['S'] === self::POD
                        && $deduction - $metrics['S'] === self::ONLINE_PANEL_SERVICES + self::POD + self::ONLINE_INSURANCE_RECONCILIATION) {
                        $deduction -= self::ONLINE_INSURANCE_RECONCILIATION;
                        $reason = 'کسر هزینه با تعدیل ۵۵٬۰۰۰ ریالی بیمه طبق الگوی تطبیق';
                    }
                    $events[] = self::event('deduction', -1, $deduction, $reason);
                }
                if ($settled && $zeroPrepayment) {
                    $events[] = self::event('refund', 1, $metrics['deducted'], 'برگشت کسر اولیه هنگام تسویه');
                }
                if ($cod || $postpaid) {
                    $settlementAmount = $metrics['V'] - $metrics['tapin'] - $metrics['U'] - $metrics['S'] - $metrics['W'];
                    // Only use the observed Tapin export profile: V includes U as a surcharge,
                    // and the non-shipping charge contains services plus POD (with or without base POD).
                    $observedPostpaidProfile = $postpaid
                        && in_array($metrics['tapin'], [self::POSTPAID_SERVICES + self::POSTPAID_SETTLEMENT_POD,
                            self::POSTPAID_SERVICES + self::POSTPAID_SETTLEMENT_POD + self::POD], true)
                        && $metrics['V'] - $metrics['deducted'] - $metrics['U'] === $metrics['R'] - self::POSTPAID_SERVICES;
                    if ($observedPostpaidProfile) {
                        $settlementAmount -= $metrics['U'];
                    }
                    // In the verified 99,000-service profile, the full goods amount was
                    // prepaid, there was no discount, and the base settlement was zero.
                    // Recognize the wallet POD debit without changing the sale settlement.
                    $prepaidPostpaidPodProfile = $postpaid
                        && $metrics['tapin'] === self::POSTPAID_SERVICES_99000 + self::POD + self::POSTPAID_SETTLEMENT_POD
                        && $metrics['U'] === 0
                        && $metrics['W'] > 0
                        && $metrics['R'] - $metrics['W'] === self::POSTPAID_SERVICES_99000
                        && $settlementAmount === 0;
                    $settlementStatus = $settled ? 'تسویه شده' : 'تسویه نشده';
                    if ($settlementAmount < 0) {
                        $warnings[] = 'مبلغ تسویه منفی است و با همان علامت منظور شد.';
                    }
                    if ($postpaid) {
                        $financialSummary['postpaidSettlement'] = $settlementAmount;
                    }
                    if ($settled) {
                        $financialSummary[$cod ? 'settledCod' : 'settledPostpaid'] = $settlementAmount;
                        $events[] = self::event('settlement', 1, $settlementAmount, 'تسویه پس از کسر کارمزد، تخفیف، ارسال و پیش‌پرداخت');
                        if ($observedPostpaidProfile || $prepaidPostpaidPodProfile) {
                            $panelPodActive = true;
                            $events[] = self::event('postpaidPodFee', -1, self::POSTPAID_SETTLEMENT_POD, 'کسر POD پنل در تسویهٔ پس‌کرایه');
                        }
                    }
                    if (in_array($status, ['توزیع شد', 'تایید مدیر مالی'], true)) {
                        $financialSummary['postalReceivable'] = $settlementAmount + ($zeroPrepayment ? $metrics['deducted'] : 0);
                    }
                } elseif ($free) {
                    $settlementAmount = $metrics['goods'] + $metrics['packaging'];
                    $settlementStatus = $settled ? 'تسویه شده' : 'تسویه نشده';
                    if ($settled) {
                        $financialSummary['settledFree'] = $metrics['goods'];
                        $events[] = self::event('goods', 1, $metrics['goods'], 'تسویهٔ کالا پس از کسر کارمزد');
                        $events[] = self::event('packaging', 1, $metrics['packaging'], 'تسویهٔ بسته‌بندی ارسال رایگان');
                        if ($metrics['goods'] < 0) {
                            $warnings[] = 'مبلغ تسویهٔ کالا منفی است و با همان علامت منظور شد.';
                        }
                    }
                    if (in_array($status, ['توزیع شد', 'تایید مدیر مالی'], true)) {
                        $financialSummary['postalReceivable'] = $settlementAmount;
                    }
                }
            }
        }

        // Pending settlement is a reporting subtotal, not a wallet event or postal receivable.
        if ($settlementStatus === 'تسویه نشده') {
            $key = $cod ? 'unsettledCod' : ($postpaid ? 'unsettledPostpaid' : 'unsettledFree');
            $financialSummary[$key] = $settlementAmount;
        }

        $credit = $debit = 0;
        foreach ($events as &$event) {
            $event += array_intersect_key($order, array_flip(['row', 'barcode', 'date', 'method', 'status']));
            if ($event['direction'] === 1) {
                $credit += $event['amount'];
            } else {
                $debit += $event['amount'];
            }
        }
        unset($event);
        return compact('metrics', 'warnings', 'errors', 'events', 'credit', 'debit', 'settlementAmount', 'settlementStatus', 'panelPodActive', 'financialSummary')
            + ['net' => $credit - $debit];
    }

    private static function event(string $type, int $direction, int $amount, string $reason): array
    {
        return compact('type', 'direction', 'amount', 'reason');
    }
}
