<?php
declare(strict_types=1);

namespace App\Services\Assistant;

final class KnowledgeText
{
    public static function normalize(string $text): string
    {
        return mb_strtolower(strtr($text, ['ي'=>'ی', 'ى'=>'ی', 'ك'=>'ک', "‌"=>' ', 'إ'=>'ا', 'أ'=>'ا']));
    }

    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', self::normalize($text), $matches);
        return $matches[0];
    }

    public static function terms(string $query): array
    {
        $terms = array_filter(self::words($query), static fn (string $word) =>
            mb_strlen($word) >= 3 && mb_strlen($word) <= 56
            && !in_array($word, ['برای', 'چطور', 'چگونه', 'چیست', 'است', 'هست', 'میشه', 'شود', 'این', 'اون', 'یک', 'درباره', 'مورد', 'سلام'], true));
        return array_slice(array_values(array_unique($terms)), 0, 12);
    }

    public static function key(string $text): string
    {
        return hash('sha256', implode(' ', self::words($text)));
    }

    public static function excerpt(string $body, array $terms): string
    {
        if (mb_strlen($body) <= 1600) return $body;
        $normalized = self::normalize($body);
        foreach ($terms as $term) {
            $position = mb_strpos($normalized, $term);
            if ($position !== false) {
                $start = max(0, $position - 420);
                return ($start ? '…' : '').mb_substr($body, $start, 1550).'…';
            }
        }
        return mb_substr($body, 0, 1550).'…';
    }

    public static function savePayload(string $message): ?string
    {
        // Only a standalone command at the edge of a message can request a write.
        $lines = preg_split('/\R/u', $message);
        $command = '/^\s*(?:لطفا[ً]?\s+|لطفاً\s+)?(?:این(?:\s+(?:متن|اطلاعات|مطلب|سوال و جواب))?\s*(?:رو|را)?\s+|این(?:ا|ها)\s*(?:رو|را)?\s+)?(?:(?:به\s*عنوان|به|در|تو|توی|داخل|برای)\s+)?دانشنامه(?:[\s‌]*(?:رو|را|م))?\s+(?:ذخیره|سیو|ثبت|اضافه)\s*(?:اش\s*)?(?:ب?کن|ب?کنید|بزن)\s*[.!؟]*\s*$/u';
        $firstParts = preg_split('/[:：،]/u', $lines[0], 2);
        if (preg_match($command, self::normalize($firstParts[0]))) {
            array_shift($lines);
            if (isset($firstParts[1])) array_unshift($lines, ltrim($firstParts[1]));
            return trim(implode("\n", $lines));
        }
        if (count($lines) > 1 && preg_match($command, self::normalize(end($lines)))) {
            array_pop($lines);
            return trim(implode("\n", $lines));
        }
        return null;
    }
}
