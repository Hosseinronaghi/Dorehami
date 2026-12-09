<?php
declare(strict_types=1);
final class OpenAIProvider extends AbstractOpenAICompatibleProvider
{
    public function __construct(){parent::__construct('openai',trim((string)setting('ai_openai_endpoint','https://api.openai.com/v1/chat/completions')),trim((string)setting('ai_openai_model','')),trim(decrypt_secret((string)setting('ai_openai_api_key',''))));}
}
