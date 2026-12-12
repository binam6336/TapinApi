<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tapin\OrderRules;
use Tapin\Reconciliation;
use Tapin\ReportRows;
use Tapin\ReportExcel;
use Tapin\Values;
use Tapin\Workbook;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = $failures = 0;
function check(string $label, mixed $input, mixed $expected, mixed $actual): void
{
    global $checks, $failures;
    $checks++;
    $pass = $actual === $expected;
    $failures += (int) !$pass;
    echo json_encode([$pass ? 'PASS' : 'FAIL', $label, 'input'=>$input, 'expected'=>$expected, 'actual'=>$actual],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
}

function throws(callable $run): bool
{
    try {
        $run();
        return false;
    } catch (RuntimeException | InvalidArgumentException) {
        return true;
    }
}

function order(string $method, string $status, int $prepaid = 0, array $changes = []): array
{
    return $changes + [
        'E'=>'1405-09-11', 'H'=>'00123', 'I'=>$method, 'R'=>450000, 'S'=>100000,
        'T'=>-150000, 'U'=>3000, 'V'=>630000, 'W'=>$prepaid, 'X'=>$status,
    ];
}

$normal = 'آماده به ارسال';
$settled = 'تسویه مدیر مالی';
$returned = 'برگشتی';
$cod = 'پرداخت در محل';
$free = 'ارسال رایگان';
$postpaid = 'پس کرایه';
$online = 'آنلاین';
$fixture = [
    [$online, $normal, 0, [0,150000,['deduction']]],
    [$online, $returned, 0, [0,150000,['deduction']]],
    [$online, $settled, 0, [0,150000,['deduction']]],
    [$postpaid, $normal, 0, [0,0,[]]],
    [$postpaid, $returned, 0, [0,150000,['deduction']]],
    [$postpaid, $settled, 0, [477000,0,['settlement']]],
    [$free, $normal, 0, [0,150000,['deduction']]],
    [$free, 'تسویه  مدیر مالی', 0, [480000,150000,['deduction','goods','packaging']]],
    [$cod, $normal, 0, [0,150000,['deduction']]],
    [$cod, $normal, 900, [0,0,[]]],
    [$cod, $settled, 0, [627000,150000,['deduction','refund','settlement']]],
    [$cod, $settled, 900, [476100,0,['settlement']]],
    [$cod, $returned, 0, [0,150000,['deduction']]],
    [$cod, $returned, 900, [0,150000,['deduction']]],
    [$cod, 'پیش‌برگشتی', 0, [0,150000,['deduction']]],
    [$cod, 'پیش‌برگشتی', 900, [0,150000,['deduction']]],
];
foreach ([$online, $postpaid, $free, $cod] as $method) {
    $fixture[] = [$method, 'استفاده نشده', 900, [0,38500,['unused']]];
    $fixture[] = [$method, 'عودتی', 900, [0,0,[]]];
}
$reconciliation = new Reconciliation();
foreach ($fixture as [$method, $status, $prepaid, $expected]) {
    $input = order($method, $status, $prepaid);
    $report = $reconciliation->calculate([2=>$input], [], []);
    $result = $report['details'][0];
    check('قانون سفارش', $input, $expected, [$result['credit'], $result['debit'], array_column($result['events'], 'type')]);
}

$panelOnline = 'پرداخت آنلاین (با اعتبار پنل)';
$orders = [
    2=>order($panelOnline, $normal, 0, ['T'=>-1618980, 'S'=>1514480, 'R'=>7571500, 'V'=>9118980]),
    20=>order($panelOnline, $settled, 0, ['T'=>-520300, 'S'=>520300, 'R'=>400000, 'V'=>920300]),
];
$report = $reconciliation->calculate($orders, [], []);
check('عنوان آنلاین در خروجی تاپین', $orders, [[], 2139280, 0, -2139280, [0, 0]],
    [$report['errors'], $report['debit'], $report['credit'], $report['balance'],
        array_column(array_column($report['details'], 'metrics'), 'packaging')]);

foreach (['تایید مدیر مالی', 'تأیید مدیر مالی', 'قبول شد', 'استان توزیع', 'توزیع شد', 'مراجعه اول', 'مراجعه دوم', 'نامه‌رسان',
    'باجه معطل', 'عدم قبول ( مبدا)', 'عدم قبول (مبدا)', 'عدم قبول (مبدأ)',
] as $status) {
    $input = order($free, $status);
    $report = $reconciliation->calculate([2=>$input], [], []);
    check('شناخت وضعیت بدون تسویه', $input, [[], -150000, ['deduction']],
        [$report['errors'], $report['balance'], array_column($report['details'][0]['events'], 'type')]);
}

foreach ([[$online, 0, -150000], [$cod, 0, -150000], [$cod, 900, 0]] as [$method, $prepaid, $balance]) {
    $input = order($method, 'اشتباه در آماده به ارسال', $prepaid);
    $report = $reconciliation->calculate([6=>$input], [], []);
    check('اشتباه در آماده به ارسال بدون تسویه یا بستانکاری', $input, [[], $balance, 0, 0],
        [$report['errors'], $report['balance'], $report['totals']['settledCod'], $report['totals']['postalReceivable']]);
}

$summaryOrders = [
    2=>order($online, 'توزیع شد'),
    3=>order($cod, 'تأیید مدیر مالی'),
    4=>order($cod, $settled, 900),
    5=>order($free, 'توزیع شد'),
    6=>order($free, $settled),
    7=>order($postpaid, 'تایید مدیر مالی'),
    8=>order($cod, 'توزیع شد', 0, ['H'=>'']),
];
$summary = $reconciliation->calculate($summaryOrders, [2=>['D'=>1200000]], ['positive'=>'20000', 'expense'=>'35000']);
$summaryAmounts = array_intersect_key($summary['totals'], array_flip([
    'recharge', 'deduction', 'packaging', 'postpaidSettlement', 'postalReceivable', 'settledCod', 'settledFree', 'expense', 'positive',
]));
check('خلاصه مالی به تفکیک و بستانکاری', [], [
    'recharge'=>1200000, 'deduction'=>600000, 'packaging'=>47000, 'postpaidSettlement'=>477000,
    'postalReceivable'=>1584000, 'settledCod'=>476100, 'settledFree'=>433000, 'expense'=>35000, 'positive'=>20000,
], $summaryAmounts);

$displayTotals = array_replace($summary['totals'], ['subscription'=>8000, 'postpaidPodFee'=>5500]);
check('تفکیک شارژ، هزینه‌ها و تسویه در گزارش کلی', [], [1220000,1200000,20000,43000,605500,477000,0,2390100,956100,3,2,476100,480000,1434000,477000,477000,480000,1584000,-1234],
    array_column(\Tapin\FinancialSummary::rows($displayTotals, -1234), 1));

$awaiting = $reconciliation->calculate([
    2=>order($free, 'استان توزیع'),
    3=>order('پس-کرایه', $normal, 478000),
    4=>order($cod, 'قبول شد', 900),
    5=>order($online, $normal),
    6=>order($free, $normal, 0, ['H'=>'']),
], [], []);
check('تسویه‌نشده‌ها به تفکیک، مستقل از بستانکاری پست', [], [955100, -1000, 476100, 480000, 0, 3, 0, -300000],
    [...array_map(static fn ($key) => $awaiting['totals'][$key], [
        'settlementDue', 'unsettledPostpaid', 'unsettledCod', 'unsettledFree', 'postalReceivable', 'unsettledCount', 'settledCount',
    ]), $awaiting['balance']]);

$rules = new OrderRules();
foreach ([0, 900] as $prepaid) {
    $result = $rules->evaluate(order($cod, $settled, $prepaid));
    $events = $prepaid === 0 ? ['deduction'=>150000, 'refund'=>150000] : [];
    check('تسویهٔ COD پس از کسر تخفیف، هزینه‌ها و پیش‌پرداخت', $prepaid, [
        ['settledCod'=>477000 - $prepaid], $events + ['settlement'=>477000 - $prepaid],
    ], [$result['financialSummary'], array_column($result['events'], 'amount', 'type')]);

    foreach (['توزیع شد', 'تأیید مدیر مالی'] as $status) {
        $result = $rules->evaluate(order($cod, $status, $prepaid));
        $events = $prepaid === 0 ? ['deduction'=>150000] : [];
        check('بستانکاری COD قبل از تسویه', [$status, $prepaid],
            [['postalReceivable'=>477000 - $prepaid + ($prepaid === 0 ? 150000 : 0), 'unsettledCod'=>477000 - $prepaid], $events],
            [$result['financialSummary'], array_column($result['events'], 'amount', 'type')]);
    }

    foreach ([$returned, 'پیش‌برگشتی'] as $status) {
        $result = $rules->evaluate(order($cod, $status, $prepaid));
        check('اولویت برگشتی COD و کسر یکتا', [$status, $prepaid], [[], ['deduction'=>150000]],
            [$result['financialSummary'], array_column($result['events'], 'amount', 'type')]);
    }
}

$result = $rules->evaluate(order($cod, $settled, 478000));
check('حفظ علامت تسویهٔ منفی COD', 478000, [-1000, -1000, true], [
    $result['financialSummary']['settledCod'],
    array_column($result['events'], 'amount', 'type')['settlement'],
    $result['warnings'] !== [],
]);

foreach ([
    ['1404-12-29', 50000, 0],
    ['1405-02-14 08-15-00', 50000, 0],
    ['1405-02-15 23-59-59', 50000, 0],
    ['۱۴۰۵/۲/۱۶', 17000, 0],
    ['1405-03-01', 17000, 0],
    ['', 50000, 1],
] as [$date, $fee, $warningCount]) {
    $dated = order($free, $normal, 0, ['E'=>$date]);
    $datedResult = $rules->evaluate($dated);
    check('تاریخ شروع هزینه POD', $date, [$fee,$warningCount],
        [$datedResult['metrics']['tapin'], count($datedResult['warnings'])]);
}

$input = order($free, $normal);
$result = $rules->evaluate($input);
check('کارمزد و کالا و بسته‌بندی', $input, [-150000,150000,17000,433000,47000],
    array_values(array_intersect_key($result['metrics'], array_flip(['T','deducted','tapin','goods','packaging']))));

$input = order($postpaid, $settled, 1000000, ['R'=>1071500, 'S'=>979786, 'T'=>-1084286, 'U'=>0, 'V'=>3084286]);
$report = $reconciliation->calculate([2=>$input], [], []);
check('کارمزد و مبلغ تسویه پس کرایه با پیش‌پرداخت', $input, [104500,1000000,1000000,1000000],
    [$report['details'][0]['metrics']['tapin'], $report['details'][0]['settlementAmount'],
        $report['totals']['postpaidSettlement'], $report['balance']]);

foreach ([$cod, $postpaid] as $method) {
    foreach ([$normal, $settled, $returned, 'استفاده نشده', 'عودتی'] as $status) {
        $row = $rules->evaluate(order($method, $status, 200000, ['T'=>150000, 'U'=>9999]));
        $excluded = in_array($status, [$returned, 'استفاده نشده', 'عودتی'], true);
        $amount = $excluded ? null : 270001;
        $statusLabel = $excluded ? null : ($status === $settled ? 'تسویه شده' : 'تسویه نشده');
        check('فرمول تسویه با کسر تخفیف ستون U و با وضعیت مستقل', [$method, $status],
            [$amount, $statusLabel, $status === $settled ? 270001 : 0],
            [$row['settlementAmount'] ?? null, $row['settlementStatus'] ?? null, $row['credit']]);
    }
}

foreach ([-33001, -33000, -32999] as $calculated) {
    $input = order($free, $settled, 0, ['V'=>583000 + $calculated]);
    $report = $reconciliation->calculate([2=>$input], [], []);
    $expected = $calculated === -33000 ? 0 : $calculated;
    check('صفر شدن فقط بسته‌بندی منفی ۳۳٬۰۰۰ ریال', $input, [$expected,283000 + $expected,$expected < 0],
        [$report['details'][0]['metrics']['packaging'], $report['balance'], $report['warnings'] !== []]);
}

$input = order('پس‌کرایه', $settled, 0, ['V'=>580000]);
$report = $reconciliation->calculate([2=>$input], [], []);
check('پس‌کرایه از فرمول بسته‌بندی قدیم استفاده نمی‌کند', $input, [427000,427000,[]],
    [$report['details'][0]['settlementAmount'], $report['balance'], $report['warnings']]);

$input = order($free, $settled, 0, ['V'=>580000]);
$result = $rules->evaluate($input);
check('بسته‌بندی منفی با هشدار', $input, [-3000,430000,true],
    [$result['metrics']['packaging'], $result['credit'], $result['warnings'] !== []]);

$input = order('نامعتبر', 'استفاده نشده', 0, ['T'=>'ناخوانا']);
$result = $rules->evaluate($input);
check('اولویت استفاده نشده', $input, [38500,0,true], [$result['debit'], count($result['errors']), $result['warnings'] !== []]);
$input = order($online, 'عودتی', 0, ['T'=>'ناخوانا']);
$result = $rules->evaluate($input);
check('عودتی بدون نیاز به T', $input, [0,0,[]], [$result['credit'], $result['debit'], $result['errors']]);

$input = order($online, $normal, 0, ['H'=>'', 'T'=>'ناخوانا']);
$report = $reconciliation->calculate([3=>$input], [], []);
check('ردیف بدون بارکد', $input, [1,0,0], [count($report['skipped']), count($report['details']), $report['balance']]);

$orders = [2=>order($online, $normal), 3=>order($cod, $settled), 4=>order($postpaid, 'استفاده نشده')];
$charges = [2=>['D'=>'۱٬۰۰۰٬۰۰۰'], 3=>['D'=>200000], 4=>['D'=>'متن'], 5=>['D'=>null]];
$manual = ['expense'=>'۲۰٬۰۰۰', 'positive'=>'15,000', 'subscription'=>'5,000'];
$report = $reconciliation->calculate($orders, $charges, $manual);
check('کنترل دستی مجموع‌ها', [$orders,$charges,$manual], [1200000,20000,15000,5000,1842000,363500,1478500],
    [$report['totals']['recharge'],$report['totals']['expense'],$report['totals']['positive'],$report['totals']['subscription'],
        $report['credit'],$report['debit'],$report['balance']]);
foreach ([order('نامعتبر', $normal), order($online, 'نامعتبر'), order($online, $normal, 0, ['T'=>''])] as $input) {
    $report = $reconciliation->calculate([19=>$input], [], []);
    check('مانده نامعتبر و شماره ردیف', $input, [null,true], [$report['balance'], str_contains($report['errors'][0], '19')]);
}
foreach (['۱٬۵۰۰'=>1500, '١ ٥٠٠'=>1500, '−00001'=>-1, '999999999999999'=>999999999999999] as $input => $expected) {
    check('نرمال‌سازی مبلغ', $input, $expected, Values::money($input));
}
foreach (['1,00', '10.5', '12e4', '1000000000000000'] as $input) {
    check('رد کردن عدد نامعتبر', $input, true, throws(fn () => Values::money($input)));
}
check('رد هزینه دستی منفی', '-100', true, throws(fn () => $reconciliation->calculate([], [], ['expense'=>'-100'])));

$stored = ReportRows::create();
try {
    foreach ([['00123', $online], ['00127', $postpaid], ['00128', $online], ['999', $free]] as [$barcode, $method]) {
        $stored->append(['barcode'=>$barcode, 'method'=>$method, 'status'=>$normal]);
    }
    $stored->finish();
    $query = '۰۰۱۲۳, 127، 00123,';
    $page = ReportRows::page($stored->token, 1, $query, []);
    check('جست‌وجوی چند بارکد بدون تکرار ردیف', $query, [2, ['00123', '00127']],
        [$page['matches'], array_column($page['rows'], 'barcode')]);
    $rows = iterator_to_array(ReportRows::filtered($stored->token, $query, [['field'=>'method', 'value'=>$online]]));
    check('جست‌وجوی چند بارکد همراه با فیلتر روش پرداخت', $query, ['00123'], array_column($rows, 'barcode'));
    check('حفظ صفر در جست‌وجوی بارکد', '0', 3, ReportRows::page($stored->token, 1, '0', [])['matches']);
} finally {
    $stored->discard();
}

$book = new Workbook();
foreach ([Xls::class, Xlsx::class] as $writer) {
    $file = tempnam(sys_get_temp_dir(), 'tapin-test-');
    try {
        $sheet = new Spreadsheet();
        $tab = $sheet->getActiveSheet();
        $headers = ['E'=>'تاریخ ثبت', 'H'=>'بارکد', 'I'=>'روش پرداخت', 'R'=>'مبلغ کالا، خدمات و حق ثبت', 'S'=>'هزینه ارسال',
            'T'=>'مبلغ کسر شده از اعتبار پنل', 'U'=>'تخفیف', 'V'=>'مبلغ نهایی فاکتور', 'W'=>'مبلغ پیش پرداخت', 'X'=>'وضعیت'];
        foreach ($headers as $column => $text) {
            $tab->setCellValue($column . '1', $text);
        }
        foreach (order($free, $settled) as $column => $value) {
            $tab->setCellValue($column . '2', $value);
        }
        $tab->setCellValueExplicit('H2', '00123', DataType::TYPE_STRING);
        $tab->setCellValue('H3', 456)->getStyle('H3')->getNumberFormat()->setFormatCode('00000');
        (new $writer($sheet))->save($file);
        $report = $reconciliation->calculate($book->rows($file, true), [], []);
        check('خواندن سفارش و حفظ بارکد', $writer, ['00123','00456',null],
            [$report['details'][0]['barcode'],$report['details'][1]['barcode'],$report['balance']]);

        $tab->setCellValue('E1', 'تاریخ سفارش');
        (new $writer($sheet))->save($file);
        $rows = iterator_to_array($book->rows($file, true));
        check('عنوان متفاوت ستون تاریخ', $writer, '1405-09-11', $rows[2]['E']);
        foreach (order($cod, $settled, 900) as $column => $value) {
            $tab->setCellValue($column . '2', $value);
        }
        $tab->setCellValue('H3', null);
        (new $writer($sheet))->save($file);
        $report = $reconciliation->calculate($book->rows($file, true), [], []);
        check('ماندهٔ COD با پیش‌پرداخت از فایل اکسل', $writer, [476100, 0, 476100],
            [$report['totals']['settledCod'], $report['totals']['packaging'], $report['balance']]);
        $tab->setCellValue('T1', 'عنوان اشتباه');
        (new $writer($sheet))->save($file);
        check('عنوان اشتباه ستون مالی همراه با تاریخ', $writer, true,
            throws(fn () => iterator_to_array($book->rows($file, true))));

        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([['تاریخ', 'شماره فاکتور', 'نوع پرداخت', 'مبلغ'], [null,null,null,250]]);
        (new $writer($sheet))->save($file);
        $report = $reconciliation->calculate([], $book->rows($file, false), []);
        check('خواندن مبلغ ستون D', $writer, 250, $report['balance']);
        check('رد ساختار اکسل اشتباه', $writer, true, throws(fn () => iterator_to_array($book->rows($file, true))));
        file_put_contents($file, 'invalid');
        check('رد فایل خراب', $writer, true, throws(fn () => iterator_to_array($book->rows($file, false))));
    } finally {
        unlink($file);
    }
}

$verifiedPostpaid = [
    order($postpaid, $settled, 95000000, ['R'=>120071500, 'S'=>902847, 'T'=>-1012847, 'U'=>25000000, 'V'=>146012847]),
    order($postpaid, $settled, 24000000, ['R'=>24071500, 'S'=>990847, 'T'=>-1067847, 'U'=>0, 'V'=>25067847]),
];
foreach ($verifiedPostpaid as $input) {
    $recognized = $rules->evaluate($input);
    check('POD فقط از مانده کم می‌شود و تسویه کالا صفر می‌ماند', $input, [0, true, 5500, -5500],
        [$recognized['settlementAmount'], $recognized['panelPodActive'], $recognized['debit'], $recognized['net']]);
    foreach ([$normal, 'تایید مدیر مالی', $returned, 'استفاده نشده'] as $status) {
        $notSettled = $rules->evaluate(array_replace($input, ['X'=>$status]));
        check('بدون کسر POD پیش از تسویه یا بعد از برگشت', $status, [false, false],
            [$notSettled['panelPodActive'], in_array('postpaidPodFee', array_column($notSettled['events'], 'type'), true)]);
    }
}
$unrecognized = $rules->evaluate(array_replace($verifiedPostpaid[0], ['V'=>121012847]));
check('عدم کسر دوباره تخفیف در خروجی با الگوی متفاوت', [], [0, false, 0],
    [$unrecognized['settlementAmount'], $unrecognized['panelPodActive'], $unrecognized['debit']]);

$newPostpaidPod = order($postpaid, $settled, 4000000, [
    'R'=>4099000, 'S'=>1139649, 'T'=>-1277149, 'U'=>0, 'V'=>5277149,
]);
$actual = $reconciliation->calculate([62 => $newPostpaidPod], [], []);
$detail = $actual['details'][0];
check('الگوی خدمات ۹۹۰۰۰ فقط یک کسر POD ایجاد می‌کند', [], [0, true, 5500, -5500, ['settlement','postpaidPodFee']],
    [$detail['settlementAmount'], $detail['panelPodActive'], $actual['totals']['postpaidPodFee'],
        $actual['balance'], array_column($detail['events'], 'type')]);
foreach ([
    ['I'=>$cod], ['I'=>'آنلاین'], ['X'=>$normal], ['X'=>'تایید مدیر مالی'],
    ['X'=>$returned], ['X'=>'استفاده نشده'], ['X'=>'حذف شده'],
    ['R'=>4099001], ['V'=>5277150], ['U'=>1, 'V'=>5277150], ['S'=>1139650],
    ['W'=>0,'R'=>99000,'V'=>1277149],
] as $change) {
    $different = $rules->evaluate(array_replace($newPostpaidPod, $change));
    check('الگوی خدمات ۹۹۰۰۰ به موارد دیگر تعمیم نمی‌یابد', $change, [false,false],
        [$different['panelPodActive'], in_array('postpaidPodFee', array_column($different['events'], 'type'), true)]);
}
$withoutBarcode = $reconciliation->calculate([62 => array_replace($newPostpaidPod, ['H'=>''])], [], []);
check('استثنای بی‌بارکد حتی با الگوی جدید اثر مالی ندارد', [], [0,0,1],
    [$withoutBarcode['balance'],$withoutBarcode['totals']['postpaidPodFee'],count($withoutBarcode['skipped'])]);

$insuranceProfile = order($panelOnline, $settled, 0, [
    'R'=>5071500, 'S'=>1000000, 'T'=>-1159500, 'U'=>0, 'V'=>6104500,
]);
$insuranceReport = $reconciliation->calculate([9=>$insuranceProfile], [], []);
$insured = $insuranceReport['details'][0];
check('تعدیل بیمه فقط در کسر مانده اعمال می‌شود', [], [-1104500, 1159500, 1104500, null, false],
    [$insuranceReport['balance'], $insured['metrics']['deducted'], $insured['debit'],
        $insured['settlementAmount'], $insured['panelPodActive']]);
foreach ([
    ['I'=>$online], ['I'=>'پرداخت آنلاین'], ['I'=>$free], ['I'=>$cod], ['I'=>$postpaid],
    ['E'=>'1405-02-15'], ['X'=>$normal], ['X'=>'حذف شده'], ['X'=>$returned],
    ['U'=>1], ['W'=>1], ['V'=>6104501], ['T'=>-1159499], ['S'=>1000001], ['R'=>5071499],
] as $change) {
    $different = $reconciliation->calculate([9=>array_replace($insuranceProfile, $change)], [], [])['details'][0];
    check('تعدیل بیمه برای الگوهای دیگر فعال نمی‌شود', $change, false,
        str_contains($different['events'][0]['reason'] ?? '', 'تعدیل'));
}
$insuranceNoBarcode = $reconciliation->calculate([9=>array_replace($insuranceProfile, ['H'=>''])], [], []);
check('تعدیل بیمه برای سفارش بی‌بارکد اثر ندارد', [], [0,1],
    [$insuranceNoBarcode['balance'],count($insuranceNoBarcode['skipped'])]);

$export = tempnam(sys_get_temp_dir(), 'tapin-settlement-');
try {
    $exportReport = $reconciliation->calculate([
        2 => order($postpaid, $normal, 250000),
        3 => order($postpaid, $settled, 478000),
        4 => order($cod, $settled, 900),
        5 => $verifiedPostpaid[0],
    ], [], []);
    ReportExcel::write($exportReport['details'], $export);
    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
    $cells = $reader->load($export)->getActiveSheet()->toArray();
    check('ستون و علامت مبلغ تسویه در خروجی اکسل', [], [
        'مبلغ تسویه (ریال)', 'وضعیت تسویه', false, 227000, 'تسویه نشده', -1000, 'تسویه شده',
    ], [
        $cells[0][11], $cells[0][12], in_array('بسته‌بندی (ریال)', $cells[0], true),
        (int) $cells[1][11], $cells[1][12], (int) $cells[2][11], $cells[2][12],
    ]);
    $summaryInput = ['totals'=>$exportReport['totals'], 'complete'=>true, 'balance'=>$exportReport['balance']];
    ReportExcel::writeSummary($summaryInput, $export);
    check('ستون POD پنل و تشخیص فقط ردیف مشمول', [], ['POD پنل فعال', null, null, null, 'فعال'],
        array_column($cells, 13));
    $summaryCells = $reader->load($export)->getActiveSheet()->toArray(null, false, false);
    check('ترتیب، مبلغ و تعداد در خلاصهٔ اکسل', [], [
        ['شرح', 'مقدار', 'واحد'],
        ['کل شارژ انجام شده', 0, 'ریال'],
        ['شارژ آنلاین', 0, 'ریال'],
        ['شارژ نقدی (مثبت دستی)', 0, 'ریال'],
        ['مجموع برداشت وجه، هزینه بابت سایر سرویس‌ها، جریمه', 0, 'ریال'],
        ['کل هزینه‌های کسر شده بابت بارکد', 5500, 'ریال'],
        ['مجموع هزینه بسته‌بندی پس‌کرایه', 226000, 'ریال'],
        ['هزینه بسته‌بندی تسویه‌شده', -1000, 'ریال'],
        ['مجموع تسویه‌ها', 702100, 'ریال'],
        ['مجموع تسویه انجام‌شده', 475100, 'ریال'],
        ['تعداد تسویه‌های انجام‌نشده', 1, 'تعداد'],
        ['تعداد تسویه‌های انجام‌شده', 3, 'تعداد'],
        ['کل مبلغ تسویه‌شده COD', 476100, 'ریال'],
        ['کل مبلغ تسویه‌شده ارسال رایگان', 0, 'ریال'],
        ['مجموع تسویه انجام‌نشده', 227000, 'ریال'],
        ['مبلغ تسویه‌نشده پس‌کرایه', 227000, 'ریال'],
        ['مبلغ تسویه‌نشده COD', 0, 'ریال'],
        ['مبلغ تسویه‌نشده ارسال رایگان', 0, 'ریال'],
        ['کل بستانکاری از پست (توزیع شد یا تأیید مدیر مالی)', 0, 'ریال'],
        ['موجودی فعلی', 469600, 'ریال'],
    ], $summaryCells);

    ReportExcel::writeGeneral($exportReport['details'], $summaryInput, $export);
    $general = $reader->load($export);
    check('گزارش کلی همان ریز و خلاصهٔ مستقل را دارد', [], [
        ['ریز سفارش‌ها', 'خلاصه مالی'], $cells, $summaryCells,
    ], [
        $general->getSheetNames(), $general->getSheet(0)->toArray(), $general->getSheet(1)->toArray(null, false, false),
    ]);

    foreach ([0, -1234, null] as $balance) {
        ReportExcel::writeSummary(array_replace($summaryInput, ['balance'=>$balance, 'complete'=>$balance !== null]), $export);
        $rows = $reader->load($export)->getActiveSheet()->toArray(null, false, false);
        check('نمایش موجودی صفر، منفی و نامعتبر در اکسل', $balance,
            [['موجودی فعلی', $balance ?? 'قابل محاسبه نیست', $balance === null ? null : 'ریال']],
            array_values(array_filter($rows, static fn (array $row) => $row[0] === 'موجودی فعلی')));
    }

    $excluded = $reconciliation->calculate([
        2 => order($online, $settled),
        3 => order($postpaid, $returned),
        4 => order($cod, 'عودتی'),
        5 => order($postpaid, 'استفاده نشده'),
        6 => order($free, $settled, 0, ['H'=>'']),
        7 => order($cod, 'وضعیت نامعتبر'),
    ], [], []);
    check('عدم شمول آنلاین، عودتی، برگشتی، استفاده‌نشده، بدون بارکد و خطادار', [], [0,0,0,0],
        array_map(static fn ($key) => $excluded['totals'][$key],
            ['postpaidSettlement', 'settlementDue', 'unsettledCount', 'settledCount']));

} finally {
    unlink($export);
}

if ($argc === 3) {
    $report = $reconciliation->calculate($book->rows($argv[1], true), $book->rows($argv[2], false), []);
    $ignored = count(array_filter($report['details'], static fn ($row) => isset($row['note'])));
    check('کنترل مستقل نمونه‌های تاپین', 'دو فایل نمونه و مقادیر دستی صفر',
        [167,135,32,110,29,20101646,0,20101646,539000,19562646,[]],
        [$report['count'],count($report['details']),count($report['skipped']),$ignored,$report['chargeCount'],
            $report['totals']['recharge'],$report['totals']['packaging'],$report['credit'],$report['debit'],$report['balance'],$report['errors']]);
}
echo "Checks: {$checks}; failures: {$failures}", PHP_EOL;
exit($failures === 0 ? 0 : 1);
