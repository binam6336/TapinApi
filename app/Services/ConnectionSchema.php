<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;

final class ConnectionSchema
{
    private const TABLES = ['profiles', 'request_drafts', 'connection_request_drafts', 'profile_order'];

    public function ensure(Connection $database): void
    {
        $schema = $database->getSchemaBuilder();
        $existing = $schema->getTableListing($database->getDatabaseName(), schemaQualified: false);
        if (!array_diff(self::TABLES, $existing)) {
            return;
        }

        // Include indexes and foreign keys in the CREATE statements so a failed
        // statement can be retried without leaving an incomplete table behind.
        $database->statement('CREATE TABLE IF NOT EXISTS profiles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            service VARCHAR(16) NOT NULL,
            name VARCHAR(80) NOT NULL,
            data MEDIUMTEXT NOT NULL,
            UNIQUE KEY profiles_service_name_unique (service, name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');

        $database->statement('CREATE TABLE IF NOT EXISTS request_drafts (
            service VARCHAR(16) NOT NULL,
            endpoint VARCHAR(64) NOT NULL,
            data MEDIUMTEXT NOT NULL,
            PRIMARY KEY (service, endpoint)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');

        $database->statement('CREATE TABLE IF NOT EXISTS connection_request_drafts (
            profile_id INT UNSIGNED NOT NULL,
            endpoint VARCHAR(64) NOT NULL,
            data MEDIUMTEXT NOT NULL,
            PRIMARY KEY (profile_id, endpoint),
            CONSTRAINT connection_request_drafts_profile_id_foreign
                FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');

        $database->statement('CREATE TABLE IF NOT EXISTS profile_order (
            service VARCHAR(16) NOT NULL PRIMARY KEY,
            profile_ids LONGTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
    }
}
