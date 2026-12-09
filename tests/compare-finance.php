<?php
declare(strict_types=1);

$source = $argv[1] ?? '';
$original = realpath($source . '/vendor/autoload.php');
if ($source === '' || $original === false) {
    fwrite(STDERR, "Pass the read-only Gozaresh checkout path.\n");
    exit(2);
}
$target = dirname(__DIR__) . '/vendor/autoload.php';
$fixture = __DIR__ . '/fixtures/financial.php';
$directory = sys_get_temp_dir() . '/tapin-parity-' . bin2hex(random_bytes(12));
mkdir($directory, 0700);

function runEngine(string $fixture, string $autoload, string $directory, string $action): string
{
    $process = proc_open([PHP_BINARY, $fixture, $autoload, $directory, $action],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Unable to run the financial fixture.');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) throw new RuntimeException('The financial fixture failed.');
    return $output;
}

function withoutPackagingEstimateWarning(array $comparison): array
{
    $warning = 'مبلغ بسته‌بندی تأیید نشده است. رقم گزارش برآورد فرمول قبلی است.';
    $remove = static fn (array $warnings): array => array_values(array_filter(
        $warnings, static fn (string $message): bool => $message !== $warning
    ));

    foreach ($comparison as &$format) {
        $format['result']['warnings'] = array_values(array_filter($format['result']['warnings'],
            static fn (string $message): bool => !str_ends_with($message, ': ' . $warning)));
        foreach ($format['result']['details'] as &$row) $row['warnings'] = $remove($row['warnings']);
        unset($row);
        foreach ($format['page']['rows'] as &$row) $row['warnings'] = $remove($row['warnings']);
        unset($row);

        foreach (['details', 'filtered'] as $mode) {
            $sheet = &$format['exports'][$mode][0];
            $column = array_search('هشدارها', $sheet[0], true);
            foreach ($sheet as &$row) {
                if ($column === false || !is_string($row[$column])) continue;
                $row[$column] = implode("\n", $remove(explode("\n", $row[$column])));
            }
            unset($row, $sheet);
        }
    }

    return $comparison;
}

try {
    runEngine($fixture, $original, $directory, 'generate-legacy-parity');
    $before = json_decode(runEngine($fixture, $original, $directory, 'compare'), true, flags: JSON_THROW_ON_ERROR);
    $after = withoutPackagingEstimateWarning(json_decode(runEngine($fixture, $target, $directory, 'compare'),
        true, flags: JSON_THROW_ON_ERROR));
    if ($before !== $after) {
        foreach ($before as $format => $sections) {
            foreach ($sections as $section => $expected) {
                if ($expected !== ($after[$format][$section] ?? null)) fwrite(STDERR, "Mismatch: $format/$section\n");
            }
        }
        exit(1);
    }
    $originalResult = $before['xlsx']['result'];
    $report = [
        'orders' => $originalResult['count'], 'charges' => $originalResult['chargeCount'],
        'skipped' => count($originalResult['skipped']), 'warnings' => count($originalResult['warnings']),
        'errors' => count($originalResult['errors']), 'events' => array_sum(array_map(
            static fn ($row) => count($row['events']), $originalResult['details'])),
        'tapin_fees' => array_sum(array_map(static fn ($row) => $row['metrics']['tapin'] ?? 0, $originalResult['details'])),
        'credit' => $originalResult['credit'], 'debit' => $originalResult['debit'],
        'balance' => $originalResult['balance'], 'totals' => $originalResult['totals'],
    ];
    echo "XLS and XLSX: results, filters, rows, events, and three Excel exports match on fixtures outside the corrected COD rule and the new packaging estimate warning.\n",
        json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} finally {
    foreach (glob($directory . '/*') as $path) unlink($path);
    rmdir($directory);
}
