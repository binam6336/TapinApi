<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DashboardUsers
{
    private const TABLE = 'dashboard_users';

    public static function ensure(Connection $database): void
    {
        if ($database->getSchemaBuilder()->hasTable(self::TABLE)) return;
        $database->statement('CREATE TABLE IF NOT EXISTS dashboard_users (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            permissions TEXT NOT NULL,
            UNIQUE KEY dashboard_users_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function query(): Builder
    {
        $database = DB::connection();
        self::ensure($database);
        return $database->table(self::TABLE);
    }

    public static function grants(object $user): array
    {
        $permissions = json_decode($user->permissions, true);
        return is_array($permissions) && array_is_list($permissions) ? $permissions : [];
    }
}
