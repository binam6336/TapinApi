<?php

return [
    'url' => env('AI_URL', 'https://apihub.agnes-ai.com/v1/chat/completions'),
    'model' => env('AI_MODEL', 'agnes-2.5-flash'),
    'key' => env('AI_API_KEY', ''),
    'require_key' => (bool) env('AI_REQUIRE_KEY', true),
    'timeout' => (int) env('AI_TIMEOUT', 60),
    'max_tokens' => (int) env('AI_MAX_TOKENS', 1200),
    'analysis_max_tokens' => (int) env('AI_ANALYSIS_MAX_TOKENS', 5000),
    'vision' => (bool) env('AI_VISION', false),
];
