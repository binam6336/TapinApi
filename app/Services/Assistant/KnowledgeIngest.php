<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;

final class KnowledgeIngest
{
    public function __construct(private ModelClient $model, private KnowledgeStore $store)
    {
    }

    public function save(string $source): array
    {
        if (trim($source) === '') throw new AppError(422, 'متن یا سوال و جواب را برای ذخیره بفرستید.');
        $blocks = self::blocks($source);
        $reply = $this->model->complete([
            ['role'=>'system', 'content'=>Prompts::PLAN],
            ['role'=>'user', 'content'=>json_encode(['blocks' => array_combine(range(1, count($blocks)), $blocks)],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
        ], planning: true);
        $entries = self::entries(ModelClient::decode($reply)['entries'] ?? null, $blocks, true);
        if ($entries === []) {
            throw new AppError(502, 'مدل نتوانست متن کامل را دسته‌بندی کند. هیچ رکوردی ذخیره نشد. دوباره تلاش کنید.');
        }
        $saved = $this->store->save($entries);
        return ['saved' => $saved, 'duplicates' => count($entries) - $saved, 'sources' => [],
            'answer' => $saved ? sprintf('%s رکورد در دانشنامه ذخیره شد.', $saved) : 'این متن از قبل در دانشنامه ثبت شده است.'];
    }

    public static function blocks(string $source): array
    {
        $source = str_replace(["\r\n", "\r"], "\n", trim($source));
        $blocks = preg_split('/(?<=\n)|(?<!\S)(?=(?:س[ؤو]ال|پرسش|پاسخ|جواب)\h*[0-9۰-۹]*\h*[:：])|(?<=[.!؟؛])(?=\h+\S)/u',
            $source, -1, PREG_SPLIT_NO_EMPTY);
        if (count($blocks) > 500) {
            $blocks = array_map(static fn ($parts) => implode('', $parts), array_chunk($blocks, (int) ceil(count($blocks) / 500)));
        }
        return $blocks;
    }

    public static function entries(mixed $plan, array $blocks, bool $complete = false): array
    {
        if (!is_array($plan) || !array_is_list($plan) || $plan === [] || count($plan) > 180) return [];

        $entries = [];
        $next = 1;
        foreach ($plan as $entry) {
            $first = $entry['first'] ?? null;
            $last = $entry['last'] ?? null;
            $title = $entry['title'] ?? null;
            $kind = $entry['kind'] ?? null;
            if (!is_int($first) || $first < $next || ($complete && $first !== $next)
                || !is_int($last) || $last < $first || $last > count($blocks)
                || !is_string($title) || trim($title) === '' || mb_strlen($title) > 240
                || !in_array($kind, ['qa', 'note'], true)) return [];

            $body = trim(implode('', array_slice($blocks, $first - 1, $last - $first + 1)));
            if ($body === '') return [];
            $entries[] = ['title' => trim($title), 'body' => $body, 'kind' => $kind];
            $next = $last + 1;
        }
        return !$complete || $next === count($blocks) + 1 ? $entries : [];
    }
}
