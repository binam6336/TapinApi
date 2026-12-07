<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\FinancialReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tapin\ProcessingJob;
use Tapin\ReportRows;
use Tapin\StagedUpload;
use Tapin\Workbook;
use Throwable;

final class FinanceController
{
    public function __construct(private FinancialReport $finance) {}

    private function uploadData(?UploadedFile $file): ?array
    {
        return $file ? [
            'name' => $file->getClientOriginalName(), 'tmp_name' => $file->getPathname(),
            'size' => $file->isValid() ? $file->getSize() : 0, 'error' => $file->getError(),
        ] : null;
    }

    private function owned(Request $request, string $scope, mixed $token): string
    {
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{48}\z/', $token) ||
            !$request->session()->get('finance.' . $scope . '.' . $token)) {
            throw new RuntimeException('فایل یا گزارش این نشست پیدا نشد.');
        }
        return $token;
    }

    private function body(Request $request, int $max): array
    {
        $raw = $request->getContent();
        if (strlen($raw) > $max) throw new RuntimeException('اندازه درخواست نامعتبر است.');
        $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('درخواست معتبر نیست.');
        return $data;
    }

    public function index(Request $request): Response
    {
        $manualLabels = FinancialReport::MANUAL_LABELS;
        $data = ['manualLabels' => $manualLabels, 'manual' => array_fill_keys(array_keys($manualLabels), '0'),
            'result' => null, 'error' => null];
        if ($request->isMethod('POST')) {
            try {
                $data['manual'] = $this->finance->manual($request->post());
                $job = $request->has('report_job') ? $this->owned($request, 'batches', $request->input('report_job')) : null;
                $batch = $request->has('batch') && $job === null
                    ? $this->owned($request, 'batches', $request->input('batch')) : null;
                $data = array_replace($data, $this->finance->calculate($data['manual'], $job, $batch,
                    $this->uploadData($request->file('orders')), $this->uploadData($request->file('charges'))));
                $request->session()->put('finance.reports.' . $data['reportToken'], true);
            } catch (RuntimeException | InvalidArgumentException $error) {
                $data['error'] = $error->getMessage();
            } catch (Throwable $error) {
                report($error);
                $data['error'] = 'پردازش فایل‌ها کامل نشد. ساختار فایل و تنظیمات PHP را بررسی کنید.';
            }
        }
        return response()->view('financial.index', $data);
    }

    public function upload(Request $request): JsonResponse
    {
        try {
            $action = $request->input('action');
            if ($action === 'begin') {
                $sizes = [];
                foreach (['orders', 'charges'] as $name) {
                    $size = filter_var($request->input($name . '_size'), FILTER_VALIDATE_INT);
                    if (!is_int($size)) throw new RuntimeException('اندازه یا ترتیب فایل معتبر نیست.');
                    $sizes[$name] = $size;
                }
                $token = StagedUpload::begin($sizes);
                $request->session()->put('finance.batches.' . $token, true);
                return response()->json(['ok' => true, 'batch' => $token]);
            }
            $token = $this->owned($request, 'batches', $request->input('batch'));
            if ($action === 'append') {
                $offset = filter_var($request->input('offset'), FILTER_VALIDATE_INT);
                if (!is_int($offset)) throw new RuntimeException('اندازه یا ترتیب فایل معتبر نیست.');
                $file = $request->input('file');
                StagedUpload::append($token, is_string($file) ? $file : '', $offset,
                    $this->uploadData($request->file('chunk')) ?? []);
            } elseif ($action === 'discard') {
                StagedUpload::discard($token);
                $request->session()->forget('finance.batches.' . $token);
            } else {
                throw new RuntimeException('درخواست آپلود معتبر نیست.');
            }
            return response()->json(['ok' => true]);
        } catch (RuntimeException $error) {
            return response()->json(['error' => $error->getMessage()], 400);
        } catch (Throwable $error) {
            report($error);
            return response()->json(['error' => 'آپلود موقت در دسترس نیست. دوباره تلاش کنید.'], 503);
        }
    }

    public function process(Request $request): JsonResponse
    {
        try {
            $data = $this->body($request, 16384);
            $token = $this->owned($request, 'batches', $data['batch'] ?? null);
            $version = $data['version'] ?? null;
            $size = $data['size'] ?? null;
            $manual = $data['manual'] ?? [];
            if (!is_int($version) || $version < 0 || !is_int($size) || !is_array($manual)) {
                throw new RuntimeException('درخواست پردازش معتبر نیست.');
            }
            return response()->json(ProcessingJob::step($token, $version, $size, $manual));
        } catch (RuntimeException | InvalidArgumentException | JsonException $error) {
            return response()->json(['error' => $error->getMessage()], 400);
        } catch (Throwable $error) {
            report($error);
            return response()->json(['error' => 'پردازش این مرحله کامل نشد. دوباره تلاش کنید.'], 503);
        }
    }

    public function report(Request $request): JsonResponse
    {
        try {
            $data = $this->body($request, 65536);
            $token = $this->owned($request, 'reports', $data['report'] ?? null);
            $page = $data['page'] ?? null;
            $barcode = $data['barcode'] ?? '';
            $filters = $data['filters'] ?? [];
            if (!is_int($page) || $page < 1 || $page > (int) ceil(Workbook::MAX_ROWS / ReportRows::PAGE_SIZE) ||
                !is_string($barcode) || !is_array($filters)) {
                throw new RuntimeException('درخواست فیلتر معتبر نیست.');
            }
            $result = ReportRows::page($token, $page, $barcode, $filters);
            $html = view('financial.rows', ['reportPage' => $result['rows']])->render();
            return response()->json(['html' => $html, 'matches' => $result['matches'], 'pageSize' => ReportRows::PAGE_SIZE]);
        } catch (RuntimeException | JsonException $error) {
            return response()->json(['error' => $error->getMessage()], 400);
        }
    }

    public function export(Request $request): Response
    {
        $path = null;
        try {
            $token = $this->owned($request, 'reports', $request->input('report'));
            $path = tempnam(sys_get_temp_dir(), 'tapin-download-');
            if ($path === false) throw new RuntimeException('فضای موقت خروجی اکسل در دسترس نیست.');
            $filename = $this->finance->export($token, $request->input('format'),
                $request->input('barcode', ''), $request->input('filters', ''), $path);
            $download = response()->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
            $path = null;
            return $download;
        } catch (RuntimeException $error) {
            return response($error->getMessage(), 400)->header('Content-Type', 'text/plain; charset=utf-8');
        } catch (Throwable $error) {
            report($error);
            return response('خروجی اکسل آماده نشد. دوباره تلاش کنید.', 503)->header('Content-Type', 'text/plain; charset=utf-8');
        } finally {
            if (is_string($path)) @unlink($path);
        }
    }
}
