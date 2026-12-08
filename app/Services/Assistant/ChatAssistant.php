<?php
declare(strict_types=1);

namespace App\Services\Assistant;

use App\Services\AppError;

final class ChatAssistant
{
    public function __construct(private ModelClient $model, private KnowledgeStore $store, private KnowledgeIngest $ingest)
    {
    }

    public function send(string $message, array $history, bool $explicitSave, ?array $attachment = null): array
    {
        if ($message === '' && $attachment === null) throw new AppError(422, 'متن پیام را وارد کنید.');
        $source = KnowledgeText::savePayload($message);
        if ($explicitSave || $source !== null) {
            if ($source === '' && isset($attachment['text'])) return $this->ingest->save($attachment['text']);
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
        if (preg_match('/(?:ذخیره|سیو|ثبت)\s+نکن(?:ید)?|(?:فقط|صرفاً)\s+(?:خلاصه|ترجمه|تحلیل|بررسی)/u', KnowledgeText::normalize($message))) {
            $preferences['auto_learn'] = $preferences['auto_correct'] = false;
        }
        $bulk = isset($attachment['text']) || ($attachment === null && mb_strlen($message) > 1400);
        $blocks = $bulk ? KnowledgeIngest::blocks($attachment['text'] ?? $message) : [];
        $query = mb_substr($message, 0, 4000);
        $topic = $this->followupTopic($query, $history);
        $records = $this->store->retrieve($query, $topic);
        $context = json_encode(['knowledge' => $records, 'preferences' => $preferences],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $userContent = $message;
        if ($bulk) {
            $userContent = json_encode([
                'request' => $attachment !== null ? $message : null,
                'filename' => $attachment['name'] ?? null,
                'new_material' => $attachment === null || $attachment['fresh'],
                'source_blocks' => array_combine(range(1, count($blocks)), $blocks),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } elseif (isset($attachment['image'])) {
            $userContent = [
                ['type'=>'text', 'text'=>$message !== '' ? $message : 'این تصویر را توضیح بده.'],
                ['type'=>'image_url', 'image_url'=>['url'=>$attachment['image']]],
            ];
        }
        $reply = $this->model->complete([
            ['role'=>'system', 'content'=>Prompts::CHAT."\n<reference_data>\n".$context."\n</reference_data>"],
            ...$history,
            ['role'=>'user', 'content'=>$userContent],
        ], planning: $bulk);
        $parsed = ModelClient::decode($reply);
        $answer = $parsed['answer'] ?? null;
        if (!is_string($answer) || trim($answer) === '') {
            throw new AppError(502, 'مدل پاسخ را در قالب مورد انتظار برنگرداند. دوباره تلاش کنید.');
        }

        $sourceIds = [];
        foreach (is_array($parsed['sources'] ?? null) ? $parsed['sources'] : [] as $id) {
            if (is_int($id) || (is_string($id) && ctype_digit($id))) $sourceIds[(string) $id] = true;
        }
        $sources = [];
        foreach ($records as $record) {
            if (isset($sourceIds[$record['id']])) {
                $id = $record['source_id'] ?? $record['id'];
                $sources[$id] = ['id' => $id, 'title' => $record['title']];
            }
        }
        $memory = $parsed['memory'] ?? null;
        $change = ($memory['type'] ?? null) === 'qa' && $topic !== ''
            ? [] : $this->remember($memory, $message, $preferences, $records);
        if (($memory['type'] ?? null) === 'records' && $preferences['auto_learn'] && $blocks
            && ($attachment === null || $attachment['fresh'])) {
            $entries = KnowledgeIngest::entries($memory['entries'] ?? null, $blocks);
            if ($entries) $change = ['saved' => $this->store->save($entries)];
        }
        return ['answer' => $answer, 'sources' => array_values($sources)] + $change;
    }

    private function followupTopic(string $message, array $history): string
    {
        $normalized = trim(KnowledgeText::normalize($message));
        $terms = KnowledgeText::terms($normalized);
        $reference = preg_match('/(?:^|\s)(?:همون|همان|این یکی|اون یکی|این حالت|اون حالت|مورد قبلی|جزئیاتش|شرایطش|مدتش|هزینهش)(?=[\s؟?!،.]|$)/u', $normalized);
        if (!$terms && !$reference && !preg_match('/[؟?]|(?:چی|چند|کدوم|چطور|چقدره|چنده)\s*[.!؟?]*$/u', $normalized)) return '';
        if (count($terms) >= 3 && !$reference) return '';

        $topics = [];
        foreach (array_reverse($history) as $turn) {
            if ($turn['role'] !== 'user') continue;
            $prior = KnowledgeText::terms($turn['content']);
            if (!$prior) continue;
            $topics[] = implode(' ', $prior);
            if (count($prior) >= 3 || count($topics) >= 2) break;
        }
        return implode(' ', $topics);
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
