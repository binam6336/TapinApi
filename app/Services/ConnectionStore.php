<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOStatement;

final class ConnectionStore
{
    public function __construct(
        private CredentialCipher $cipher,
        private ShippingCatalog $catalog,
        private ApiInput $input,
        private ConnectionSchema $schema,
    ) {}

    public function pdo(): PDO
    {
        $database = DB::connection();
        $this->schema->ensure($database);
        return $database->getPdo();
    }

    public function query(PDO $db, string $sql, array $params): PDOStatement {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public function requestDrafts(Request $request, string $method, string $service, string $key): mixed {
        if ($service === 'woo') throw new AppError(404, 'مسیر پیدا نشد.');
        if (!in_array($method, ['GET', 'POST'], true)) throw new AppError(405, 'روش درخواست نامعتبر است.');
        $input = $method === 'GET' ? (object) ['operation' => 'load'] : $this->input->read($request);
        $profileId = $input->profileId ?? null;
        $operation = $input->operation ?? 'save';
        $db = $this->pdo();
        if ($profileId !== null) {
            if (!is_int($profileId) || $profileId <= 0) throw new AppError(400, 'شناسه اتصال نامعتبر است.');
            $owner = $this->query($db, 'SELECT id FROM profiles WHERE id = ? AND service = ?', [$profileId, $service])->fetchColumn();
            if ($owner === false) throw new AppError(404, 'اتصال ذخیره‌شده پیدا نشد.');
            $table = 'connection_request_drafts';
            $scope = 'profile_id';
            $scopeId = $profileId;
        } else {
            // Keep legacy drafts available under the unsaved connection.
            $table = 'request_drafts';
            $scope = 'service';
            $scopeId = $service;
        }
        if ($operation === 'load') {
            $drafts = [];
            foreach ($this->query($db, "SELECT endpoint, data FROM $table WHERE $scope = ?", [$scopeId]) as $row) {
                $drafts[$row['endpoint']] = $this->cipher->unseal($row['data'], $key)['body'];
            }
            return (object) $drafts;
        }
        if ($operation === 'reset-all') {
            $this->query($db, "DELETE FROM $table WHERE $scope = ?", [$scopeId]);
            return ['ok' => true];
        }
        if ($operation !== 'save') throw new AppError(400, 'عملیات پیش‌نویس نامعتبر است.');
        $id = $input->endpoint ?? null;
        $endpoint = is_string($id) ? ($this->catalog->endpoints($service)[$id] ?? null) : null;
        if (($endpoint['method'] ?? null) !== 'POST') throw new AppError(404, 'مسیر قابل ویرایش پیدا نشد.');
        if (!property_exists($input, 'body') || ($input->body !== null && !is_string($input->body))) {
            throw new AppError(400, 'بدنه پیش‌نویس نامعتبر است.');
        }
        if ($input->body === null) {
            $this->query($db, "DELETE FROM $table WHERE $scope = ? AND endpoint = ?", [$scopeId, $id]);
        } else {
            $data = $this->cipher->seal(['body' => $input->body], $key);
            $this->query($db, "INSERT INTO $table ($scope, endpoint, data) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE data = ?", [$scopeId, $id, $data, $data]);
        }
        return ['ok' => true];
    }

    public function orderedProfiles(PDO $db, string $service): array {
        $rows = $this->query($db, 'SELECT id, name FROM profiles WHERE service = ? ORDER BY id', [$service])->fetchAll();
        $saved = $this->query($db, 'SELECT profile_ids FROM profile_order WHERE service = ?', [$service])->fetchColumn();
        if ($saved === false) return $rows;

        $remaining = array_column($rows, null, 'id');
        $ordered = [];
        foreach (json_decode($saved, true, 512, JSON_THROW_ON_ERROR) as $id) {
            if (!isset($remaining[$id])) continue;
            $ordered[] = $remaining[$id];
            unset($remaining[$id]);
        }
        return array_merge($ordered, array_values($remaining));
    }

    public function saveProfileOrder(PDO $db, string $service, mixed $ids): array {
        if (!is_array($ids) || !array_is_list($ids) ||
            array_filter($ids, static fn($id) => !is_int($id) || $id <= 0) ||
            count(array_unique($ids, SORT_NUMERIC)) !== count($ids)) {
            throw new AppError(400, 'ترتیب اتصال‌ها نامعتبر است.');
        }
        $rows = $this->orderedProfiles($db, $service);
        $byId = array_column($rows, null, 'id');
        if (count($ids) !== count($rows) || array_diff($ids, array_keys($byId))) {
            throw new AppError(409, 'فهرست اتصال‌ها تغییر کرده است. صفحه را تازه کنید و دوباره تلاش کنید.');
        }
        $encoded = json_encode($ids, JSON_THROW_ON_ERROR);
        $this->query($db, 'INSERT INTO profile_order (service, profile_ids) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE profile_ids = ?', [$service, $encoded, $encoded]);
        return array_map(static fn(int $id) => $byId[$id], $ids);
    }
}
