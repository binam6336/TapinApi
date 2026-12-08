<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;

final class ChatAssistant
{
    public function __construct(private ModelClient $model, private KnowledgeStore $store, private KnowledgeIngest $ingest)
    {
    }

    public function send(string $message, array $history, bool $explicitSave): array
    {
        if ($message === '') throw new AppError(422, 'متن پیام را وارد کنید.');
        $source = KnowledgeText::savePayload($message);
        if ($explicitSave || $source !== null) {
            if ($source === '') {
                $pair = array_slice($history, -2);
                if (array_column($pair, 'role') !== ['user', 'assistant']) {
                    throw new AppError(422, 'برای ذخیره، متن را همراه دستور بفرستید یا ابتدا یک پرسش و پاسخ کامل داشته باشید.');
                }
                $source = "سوال: ".$pair[0]['content']."\nپاسخ: ".$pair[1]['content'];
            }
            return $this->ingest->save($source ?? $message);
        }

        $preferences = $this->store->preferences();
        $query = $message;
        if (count(KnowledgeText::terms($query)) < 3) {
            foreach (array_reverse($history) as $turn) {
                if ($turn['role'] === 'user') {
                    $query .= "\n".$turn['content'];
                    break;
                }
            }
        }
        $records = $this->store->retrieve(mb_substr($query, 0, 4000));
        $context = json_encode(['knowledge' => $records, 'preferences' => $preferences],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $reply = $this->model->complete([
            ['role'=>'system', 'content'=>Prompts::CHAT."\n<reference_data>\n".$context."\n</reference_data>"],
            ...$history,
            ['role'=>'user', 'content'=>$message],
        ]);
        $parsed = ModelClient::decode($reply);
        $answer = $parsed['answer'] ?? null;
        if (!is_string($answer) || trim($answer) === '') {
            throw new AppError(502, 'مدل پاسخ را در قالب مورد انتظار برنگرداند. دوباره تلاش کنید.');
        }

        $sourceIds = is_array($parsed['sources'] ?? null) ? $parsed['sources'] : [];
        $sources = [];
        foreach ($records as $record) {
            if (in_array((int) $record['id'], $sourceIds, true)) {
                $id = $record['source_id'] ?? $record['id'];
                $sources[$id] = ['id' => $id, 'title' => $record['title']];
            }
        }
        $change = $this->remember($parsed['memory'] ?? null, $message, $preferences, $records);
        return ['answer' => $answer, 'sources' => array_values($sources)] + $change;
    }

    private function remember(mixed $memory, string $message, array $preferences, array $records): array
    {
        if (!is_array($memory)) return [];
        if (($memory['type'] ?? null) === 'new' && $preferences['auto_learn']) {
            $quote = $memory['quote'] ?? null;
            $title = $memory['title'] ?? null;
            if (is_string($title) && trim($title) !== '' && mb_strlen($title) <= 240
                && is_string($quote) && mb_strlen(trim($quote)) >= 8 && str_contains($message, $quote)) {
                $saved = $this->store->save([['title' => trim($title), 'body' => trim($quote), 'kind' => 'note']]);
                return $saved ? ['saved' => $saved] : [];
            }
        }
        if (($memory['type'] ?? null) === 'qa' && $preferences['auto_learn'] && mb_strlen($message) <= 240) {
            $id = $memory['id'] ?? null;
            $quote = $memory['quote'] ?? null;
            $titles = array_map(static fn ($entry) => KnowledgeText::key($entry['title']), $records);
            if (!is_int($id) || !is_string($quote) || mb_strlen(trim($quote)) < 8
                || in_array(KnowledgeText::key($message), $titles, true)) return [];
            foreach ($records as $record) {
                if ((int) $record['id'] !== $id || !str_contains($record['body'], $quote)) continue;
                $saved = $this->store->saveAnswer($message, trim($quote), $id);
                return $saved ? ['saved' => $saved] : [];
            }
        }
        if (($memory['type'] ?? null) !== 'correct' || !$preferences['auto_correct']) return [];
        $id = $memory['id'] ?? null;
        $old = $memory['old'] ?? null;
        $replacement = $memory['replacement'] ?? null;
        $evidence = $memory['evidence'] ?? null;
        if (!is_int($id) || !in_array($id, array_map(static fn ($entry) => (int) $entry['id'], $records), true)
            || !is_string($old) || trim($old) === '' || !is_string($replacement) || trim($replacement) === '' || $replacement === $old
            || !is_string($evidence) || !str_contains($message, $evidence) || !str_contains($evidence, $replacement)
            || !preg_match('/اصلاح|اشتباه|به جای|بجای|درستش|تغییر (?:کرده|کرد)|قبلا/u', KnowledgeText::normalize($evidence))) return [];
        $updated = $this->store->correct($id, $old, $replacement);
        return $updated === null ? [] : ['updated' => $updated];
    }
}
