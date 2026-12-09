<?php
declare(strict_types=1);
final class GroqProvider extends AbstractOpenAICompatibleProvider
{
    public function __construct(){parent::__construct('groq',trim((string)setting('ai_groq_endpoint','https://api.groq.com/openai/v1/chat/completions')),trim((string)setting('ai_groq_model','openai/gpt-oss-20b')),trim(decrypt_secret((string)setting('ai_groq_api_key',''))));}
}
