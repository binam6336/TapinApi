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
        $terms = [];
        foreach (self::words($query) as $word) {
            if (mb_strlen($word) < 3 || mb_strlen($word) > 56 || in_array($word, [
                'برای', 'چطور', 'چگونه', 'چیست', 'است', 'هست', 'میشه', 'شود', 'این', 'اون', 'یک',
                'درباره', 'مورد', 'سلام', 'لطفا', 'لطفاً', 'بگو', 'بگید', 'کدام', 'کدوم', 'چقدر',
                'چقدره', 'چنده', 'چند', 'کنم', 'کنید', 'اگر', 'حالا', 'باید', 'آیا', 'پاسخ', 'سوال', 'پرسش',
                'جزئیاتش', 'شرایطش', 'توضیحش', 'مدتش', 'ممنون', 'مرسی',
            ], true)) continue;
            $stem = preg_replace('/(?:هایی|های|ها)$/u', '', $word);
            $terms[] = mb_strlen($stem) >= 3 ? $stem : $word;
        }
        return array_slice(array_values(array_unique($terms)), 0, 12);
    }

    public static function key(string $text): string
    {
        return hash('sha256', implode(' ', self::words($text)));
    }

    public static function coverage(string $text, array $terms): int
    {
        $text = self::normalize($text);
        $matches = 0;
        foreach ($terms as $term) {
            // Match the word start, as in the full-text prefix query.
            $matches += preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'/u', $text);
        }
        return $matches;
    }

    public static function excerpt(string $body, array $terms, array $topic = []): string
    {
        $length = mb_strlen($body);
        if ($length <= 1550) return $body;
        $best = 0;
        $start = 0;
        // Score overlapping windows, including the end, by distinct matches.
        for ($offset = 0; ; $offset = min($offset + 775, $length - 1550)) {
            $window = mb_substr($body, $offset, 1550);
            $score = 2 * self::coverage($window, $terms) + self::coverage($window, $topic);
            if ($score > $best) {
                $best = $score;
                $start = $offset;
                if ($best === 2 * count($terms) + count($topic)) break;
            }
            if ($offset === $length - 1550) break;
        }
        return ($start ? '…' : '').mb_substr($body, $start, 1550).($start + 1550 < $length ? '…' : '');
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
