<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WooOrdersExportController
{
    public function __invoke(Request $request): StreamedResponse
    {
        abort_if(strlen($request->getContent()) > 4 * 1024 * 1024, 413, 'حجم اطلاعات سفارش‌ها بیش از حد مجاز است.');
        $mixin = $request->routeIs('mixin.export');
        $request->validate([
            'orders' => ['required','array','list','max:' . ($mixin ? 10000 : 100)],
            'orders.*' => ['required','array'],
            'orders.*.items' => ['sometimes','array','list'],
            'orders.*.items.*' => ['required','array'],
        ]);
        $orders = $request->input('orders');
        abort_if(array_sum(array_map(static fn ($order) => count($order['items'] ?? []), $orders)) > 10000,
            422, 'تعداد اقلام برای یک فایل بیش از حد مجاز است.');

        $book = new Spreadsheet();
        $orderColumns = [
            'number'=>'شماره سفارش', 'status'=>'وضعیت', 'date'=>'تاریخ ثبت', 'payment'=>'روش پرداخت',
            'name'=>'نام مشتری', 'email'=>'ایمیل', 'phone'=>'تلفن', 'billing_address'=>'آدرس صورتحساب',
            'shipping_name'=>'نام گیرنده', 'shipping_address'=>'آدرس ارسال', 'shipping_method'=>'روش ارسال',
            'customer_note'=>'یادداشت مشتری', 'currency'=>'واحد پول', 'total'=>'مبلغ کل',
            'payment_status'=>'وضعیت پرداخت', 'tracking_code'=>'کد رهگیری',
            'discount_total'=>'تخفیف', 'shipping_total'=>'هزینه ارسال', 'total_tax'=>'مالیات',
        ];
        if (!$mixin) unset($orderColumns['payment_status'], $orderColumns['tracking_code']);
        $itemColumns = [
            'order'=>'شماره سفارش', 'name'=>'نام محصول', 'sku'=>'کد محصول', 'product_id'=>'شناسه محصول',
            'variation_id'=>'شناسه تنوع', 'quantity'=>'تعداد', 'subtotal'=>'مبلغ پیش از تخفیف',
            'total'=>'مبلغ نهایی قلم', 'total_tax'=>'مالیات قلم',
        ];
        $items = (static function () use ($orders): \Generator {
            foreach ($orders as $order) {
                foreach ($order['items'] ?? [] as $item) {
                    yield ['order'=>$order['number'] ?? null] + $item;
                }
            }
        })();

        $this->table($book->getActiveSheet(), 'سفارش‌ها', 'WooOrders', $orderColumns, $orders);
        $this->table($book->createSheet(), 'اقلام سفارش', 'WooOrderItems', $itemColumns, $items);
        return response()->streamDownload(static function () use ($book): void {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $mixin ? 'mixin-orders.xlsx' : 'woocommerce-orders.xlsx', ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function table(Worksheet $sheet, string $title, string $tableName, array $columns, iterable $rows): void
    {
        $sheet->setTitle($title)->setRightToLeft(true)->freezePane('B2');
        $sheet->fromArray(array_values($columns), null, 'A1');
        foreach (array_keys($columns) as $index => $key) {
            $sheet->getColumnDimensionByColumn($index + 1)
                ->setWidth(in_array($key, ['billing_address','shipping_address','customer_note'], true) ? 42 : 22);
        }

        $row = 1;
        foreach ($rows as $record) {
            $row++;
            foreach (array_keys($columns) as $index => $key) {
                $value = $record[$key] ?? null;
                if (!is_string($value) && !is_int($value) && !is_float($value)) continue;
                $numeric = in_array($key, ['total','discount_total','shipping_total','total_tax','quantity','subtotal'], true)
                    && is_numeric($value) && is_finite((float) $value);
                $sheet->setCellValueExplicit([$index + 1, $row], $numeric ? (float) $value : (string) $value,
                    $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }
        if ($row > 1) {
            $range = 'A1:' . Coordinate::stringFromColumnIndex(count($columns)) . $row;
            $table = new Table($range, $tableName);
            $table->getStyle()->setTheme('TableStyleMedium2')->setShowRowStripes(true);
            $sheet->addTable($table);
        } else {
            $sheet->getStyle('1:1')->getFont()->setBold(true);
        }
    }
}
