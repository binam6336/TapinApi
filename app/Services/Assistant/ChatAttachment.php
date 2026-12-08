<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

final class ChatAttachment
{
    public const MAX_CHARS = 80000;
    private const TEXT_EXTENSIONS = ['txt', 'md', 'markdown', 'csv'];
    private const IMAGE_TYPES = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'];

    public static function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getPathname();
        $name = mb_substr($file->getClientOriginalName(), 0, 150);
        if (isset(self::IMAGE_TYPES[$extension])) {
            if (!config('assistant.vision')) {
                throw new AppError(422, 'ارسال تصویر برای این مدل فعال نیست.');
            }
            $image = @getimagesize($path);
            if (!$image || $image['mime'] !== self::IMAGE_TYPES[$extension] || $image[0] * $image[1] > 16000000) {
                throw new AppError(422, 'تصویر باید JPEG، PNG یا WebP معتبر با حداکثر ۱۶ مگاپیکسل باشد.');
            }
            return ['name'=>$name, 'image'=>'data:'.$image['mime'].';base64,'.base64_encode(file_get_contents($path))];
        }
        if (in_array($extension, self::TEXT_EXTENSIONS, true)) {
            $text = file_get_contents($path);
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
            if (!mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text)) {
                throw new AppError(422, 'فایل متنی باید با کدگذاری UTF-8 ذخیره شده باشد.');
            }
        } elseif (in_array($extension, ['xls', 'xlsx'], true)) {
            $text = self::spreadsheet($path, $extension);
        } else {
            throw new AppError(422, 'فرمت فایل پشتیبانی نمی‌شود. از TXT، MD، CSV، XLS یا XLSX استفاده کنید.');
        }
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > self::MAX_CHARS) {
            throw new AppError(422, 'فایل باید متن قابل خواندن و حداکثر ۸۰٬۰۰۰ نویسه داشته باشد.');
        }
        return ['name'=>$name, 'text'=>$text];
    }

    private static function spreadsheet(string $path, string $extension): string
    {
        if ($extension === 'xlsx') self::checkArchive($path);
        try {
            $format = $extension === 'xlsx' ? IOFactory::READER_XLSX : IOFactory::READER_XLS;
            $reader = IOFactory::createReader($format);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $sheets = $reader->listWorksheetInfo($path);
            if (count($sheets) > 5) throw new AppError(422, 'هر فایل اکسل حداکثر می‌تواند ۵ کاربرگ داشته باشد.');
            foreach ($sheets as $sheet) {
                if ($sheet['totalRows'] > 300 || $sheet['totalColumns'] > 30) {
                    throw new AppError(422, 'هر کاربرگ باید حداکثر ۳۰۰ ردیف و ۳۰ ستون داشته باشد.');
                }
            }

            $book = $reader->load($path);
            try {
                $lines = [];
                foreach ($sheets as $info) {
                    $sheet = $book->getSheetByName($info['worksheetName']);
                    if (!$sheet) continue;
                    $rows = [];
                    for ($row = 1; $row <= $info['totalRows']; $row++) {
                        $cells = [];
                        for ($col = 1; $col <= $info['totalColumns']; $col++) {
                            $address = Coordinate::stringFromColumnIndex($col).$row;
                            $cell = $sheet->cellExists($address) ? $sheet->getCell($address) : null;
                            $value = $cell?->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell?->getValue();
                            $cells[] = is_bool($value) ? ($value ? 'TRUE' : 'FALSE')
                                : str_replace(["\t", "\r", "\n"], ' ', (string) $value);
                        }
                        $line = rtrim(implode("\t", $cells), "\t");
                        if ($line !== '') $rows[] = $line;
                    }
                    if ($rows) array_push($lines, 'کاربرگ: '.$sheet->getTitle(), ...$rows);
                }
                return implode("\n", $lines);
            } finally {
                $book->disconnectWorksheets();
            }
        } catch (\PhpOffice\PhpSpreadsheet\Exception) {
            throw new AppError(422, 'فایل اکسل قابل خواندن نیست. فایل سالم XLS یا XLSX بفرستید.');
        }
    }

    private static function checkArchive(string $path): void
    {
        $archive = new ZipArchive();
        if ($archive->open($path, ZipArchive::RDONLY) !== true) throw new AppError(422, 'فایل XLSX سالم نیست.');
        try {
            if ($archive->numFiles > 150) throw new AppError(422, 'ساختار فایل اکسل بیش از حد بزرگ است.');
            $total = 0;
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $total += $archive->statIndex($i)['size'] ?? 0;
                if ($total > 12000000) throw new AppError(422, 'حجم بازشدهٔ فایل اکسل بیش از حد مجاز است.');
            }
        } finally {
            $archive->close();
        }
    }
}
