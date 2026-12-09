<?php
declare(strict_types=1);
final class GeminiProvider extends AbstractOpenAICompatibleProvider
{
    public function __construct(){parent::__construct('gemini',trim((string)setting('ai_gemini_endpoint','https://generativelanguage.googleapis.com/v1beta/openai/chat/completions')),trim((string)setting('ai_gemini_model','gemini-2.5-flash-lite')),trim(decrypt_secret((string)setting('ai_gemini_api_key',''))));}
}
