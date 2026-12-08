<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class KnowledgeStore
{
    public const TABLE = 'assistant_knowledge';
    private const PREFERENCES = 'assistant_preferences';
    private ?Connection $database = null;

    public static function ensure(Connection $database): void
    {
        $tables = $database->getSchemaBuilder()->getTableListing($database->getDatabaseName(), schemaQualified: false);
        if (!in_array(self::TABLE, $tables, true)) $database->statement('CREATE TABLE IF NOT EXISTS assistant_knowledge (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(240) NOT NULL,
            body MEDIUMTEXT NOT NULL,
            kind VARCHAR(8) NOT NULL,
            title_key CHAR(64) CHARACTER SET ascii NOT NULL,
            fingerprint CHAR(64) CHARACTER SET ascii NOT NULL,
            search_text MEDIUMTEXT NOT NULL,
            updated_at DATETIME NOT NULL,
            source_id BIGINT UNSIGNED NULL,
            UNIQUE KEY assistant_fingerprint (fingerprint),
            KEY assistant_title (title_key),
            FULLTEXT KEY assistant_search (search_text),
            CONSTRAINT assistant_source FOREIGN KEY (source_id) REFERENCES assistant_knowledge(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        if (!in_array(self::PREFERENCES, $tables, true)) $database->statement('CREATE TABLE IF NOT EXISTS assistant_preferences (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            instructions TEXT NOT NULL,
            auto_learn TINYINT UNSIGNED NOT NULL,
            auto_correct TINYINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    private function query(): Builder
    {
        if ($this->database === null) {
            $database = DB::connection();
            self::ensure($database);
            $this->database = $database;
        }
        return $this->database->table(self::TABLE);
    }

    public function retrieve(string $message): array
    {
        $terms = KnowledgeText::terms($message);
        $boolean = implode(' ', array_map(static fn ($term) => $term.'*', $terms));
        $exact = KnowledgeText::key($message);
        $query = $this->query()->select('id', 'title', 'body', 'kind', 'source_id');
        $rows = (clone $query)->where('title_key', $exact)->orderByDesc('id')->limit(6)->get();
        if ($rows->isEmpty() && $boolean !== '') {
            $rows = $query->whereRaw('MATCH(search_text) AGAINST (? IN BOOLEAN MODE)', [$boolean])
                ->orderByRaw('MATCH(search_text) AGAINST (? IN BOOLEAN MODE) DESC', [$boolean])
                ->orderByDesc('id')->limit(6)->get();
        }
        return $rows->map(static fn ($row) => [
            'id' => $row->id, 'title' => $row->title, 'kind' => $row->kind,
            'body' => KnowledgeText::excerpt($row->body, $terms), 'source_id' => $row->source_id,
        ])->all();
    }

    public function preferences(): array
    {
        $this->query();
        $row = $this->database->table(self::PREFERENCES)->where('id', 1)->first();
        return ['instructions' => $row->instructions ?? '', 'auto_learn' => (bool) ($row->auto_learn ?? true),
            'auto_correct' => (bool) ($row->auto_correct ?? true)];
    }

    public function setPreferences(array $preferences): array
    {
        $this->query();
        $this->database->table(self::PREFERENCES)->upsert([['id' => 1] + $preferences], ['id'],
            ['instructions', 'auto_learn', 'auto_correct']);
        return $this->preferences();
    }

    public function browse(string $search, int $before): array
    {
        $query = $this->query()
            ->select('id', 'title', 'kind', 'updated_at')->selectRaw('LEFT(body, 180) AS preview');
        if ($before > 0) $query->where('id', '<', $before);
        if ($search !== '') {
            $terms = KnowledgeText::terms($search);
            $this->filterBrowse($query, $search, $terms);
        }
        $entries = $query->orderByDesc('id')->limit(21)->get();
        $more = $entries->count() > 20;
        $entries = $entries->take(20)->values();
        return ['entries' => $entries, 'before' => $more ? $entries->last()->id : null];
    }

    private function filterBrowse(Builder $query, string $search, array $terms): void
    {
        if ($terms === []) {
            $query->where('title_key', KnowledgeText::key($search));
            return;
        }
        $query->whereRaw('MATCH(search_text) AGAINST (? IN BOOLEAN MODE)', [
            implode(' ', array_map(static fn ($term) => $term.'*', $terms)),
        ]);
    }

    public function find(int $id): object
    {
        $entry = $this->query()->where('id', $id)->first(['id', 'title', 'body', 'kind', 'updated_at']);
        if (!$entry) throw new AppError(404, 'رکورد دانشنامه پیدا نشد.');
        return $entry;
    }

    public function save(array $entries): int
    {
        $rows = array_map(fn (array $entry) => $this->row($entry['title'], $entry['body'], $entry['kind']), $entries);
        $this->query();
        return $this->database->transaction(function () use ($rows): int {
            $created = 0;
            foreach (array_chunk($rows, 16) as $chunk) {
                $created += $this->query()->upsert($chunk, ['fingerprint'], ['fingerprint']);
            }
            return $created;
        }, 3);
    }

    public function update(int $id, string $title, string $body): object
    {
        $this->query();
        try {
            return $this->database->transaction(function () use ($id, $title, $body): object {
                $entry = $this->query()->where('id', $id)->lockForUpdate()->first();
                if (!$entry) throw new AppError(404, 'رکورد دانشنامه پیدا نشد.');
                $source = $body === $entry->body ? $entry->source_id : null;
                $this->query()->where('id', $id)->update($this->row($title, $body, $entry->kind, $source));
                $this->removeOutdatedAnswers($id, $body);
                return $this->find($id);
            }, 3);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw new AppError(409, 'همین متن از قبل در دانشنامه وجود دارد.');
        }
    }

    public function delete(int $id): void
    {
        if (!$this->query()->where('id', $id)->delete()) throw new AppError(404, 'رکورد دانشنامه پیدا نشد.');
    }

    public function correct(int $id, string $old, string $replacement): ?int
    {
        $this->query();
        return $this->database->transaction(function () use ($id, $old, $replacement): ?int {
            $id = (int) ($this->query()->where('id', $id)->value('source_id') ?? $id);
            $entry = $this->query()->where('id', $id)->lockForUpdate()->first();
            if (!$entry || substr_count($entry->body, $old) !== 1) return null;
            $body = str_replace($old, $replacement, $entry->body);
            if (mb_strlen($body) > 80000) return null;
            try {
                $updated = $this->query()->where('id', $id)->update($this->row($entry->title, $body, $entry->kind)) > 0;
                if ($updated) $this->removeOutdatedAnswers($id, $body);
                return $updated ? $id : null;
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                return null;
            }
        }, 3);
    }

    public function saveAnswer(string $question, string $quote, int $source): int
    {
        $this->query();
        return $this->database->transaction(function () use ($question, $quote, $source): int {
            $source = (int) ($this->query()->where('id', $source)->value('source_id') ?? $source);
            $original = $this->query()->where('id', $source)->sharedLock()->value('body');
            if (!is_string($original) || !str_contains($original, $quote)) return 0;
            return $this->query()->upsert([$this->row($question, $quote, 'qa', $source)], ['fingerprint'], ['fingerprint']);
        }, 3);
    }

    private function removeOutdatedAnswers(int $source, string $body): void
    {
        // An automatically saved quotation is usable only while the original still contains it.
        $this->query()->where('source_id', $source)->whereRaw('LOCATE(BINARY body, BINARY ?) = 0', [$body])->delete();
    }

    private function row(string $title, string $body, string $kind, ?int $source = null): array
    {
        return [
            'title' => $title, 'body' => $body, 'kind' => $kind,
            'title_key' => KnowledgeText::key($title),
            'fingerprint' => hash('sha256', ($kind === 'qa' ? KnowledgeText::key($title)."\0" : '').trim($body)),
            'search_text' => KnowledgeText::normalize($title."\n".$body),
            'updated_at' => now()->toDateTimeString(),
            'source_id' => $source,
        ];
    }
}
