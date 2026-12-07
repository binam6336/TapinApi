<?php

use Dotenv\Exception\InvalidFileException;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$root = dirname(__DIR__);
ini_set('display_errors', '0');

$logStartupError = static function ($reason) use ($root) {
    $record = sprintf("[%s] TapinApi startup: %s\n", gmdate('c'), $reason);
    if (!@error_log($record, 3, $root.'/storage/logs/startup.log')) {
        error_log(rtrim($record));
    }
};

$fail = static function ($reason) use ($logStartupError) {
    $logStartupError($reason);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    echo 'راه‌اندازی TapinApi ناموفق بود. گزارش خطای سرور را بررسی کنید.';
};

if (PHP_VERSION_ID < 80200 || PHP_INT_SIZE !== 8) {
    $fail('PHP 8.2+ (64-bit) is required. Web PHP version: '.PHP_VERSION.'.');
    return;
}

$requiredExtensions = [
    'curl', 'dom', 'fileinfo', 'filter', 'gd', 'iconv', 'libxml', 'openssl', 'pdo_mysql',
    'session', 'simplexml', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip',
];
$missingExtensions = array_filter($requiredExtensions, static function ($extension) {
    return !extension_loaded($extension);
});
if ($missingExtensions) {
    $fail('Required PHP extensions are missing: '.implode(', ', $missingExtensions).'.');
    return;
}

$autoload = $root.'/vendor/autoload.php';
if (!is_readable($autoload)) {
    $fail('vendor/autoload.php is missing or unreadable. Upload the complete cPanel package.');
    return;
}

$stage = 'maintenance check';
try {
    if (is_file($maintenance = $root.'/storage/framework/maintenance.php')) {
        require $maintenance;
    }

    $stage = 'Composer autoload';
    require $autoload;

    $stage = 'Laravel bootstrap';
    $app = require $root.'/bootstrap/app.php';

    if (!$app->configurationIsCached() && is_file($app->environmentFilePath()) && !is_readable($app->environmentFilePath())) {
        $fail('The .env file is unreadable by web PHP.');
        return;
    }
    if (!is_file($app->getCachedPackagesPath()) && !is_writable(dirname($app->getCachedPackagesPath()))) {
        $fail('bootstrap/cache must be writable by web PHP to build the package manifest.');
        return;
    }

    $app->instance(LoadEnvironmentVariables::class, new class($fail) extends LoadEnvironmentVariables {
        private $fail;

        public function __construct(Closure $fail)
        {
            $this->fail = $fail;
        }

        protected function writeErrorAndDie(InvalidFileException $exception)
        {
            // Dotenv errors can include the original line and its secret value.
            ($this->fail)('Invalid .env syntax. Check the quotes and remove literal backslashes added by formatted text.');
            exit(1);
        }
    });

    $stage = 'Laravel request';
    $app->handleRequest(Request::capture());
} catch (Throwable $exception) {
    $fail(sprintf('%s failed (%s, %s:%d).', $stage, get_class($exception),
        basename($exception->getFile()), $exception->getLine()));
}
