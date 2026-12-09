<?php
declare(strict_types=1);
final class OpenRouterProvider extends AbstractOpenAICompatibleProvider
{
    public function __construct(){
        $headers=[];$site=trim((string)setting('ai_openrouter_site_url',''));if($site!=='')$headers[]='HTTP-Referer: '.$site;$title=trim((string)setting('ai_openrouter_app_name',APP_NAME));if($title!=='')$headers[]='X-Title: '.$title;
        parent::__construct('openrouter',trim((string)setting('ai_openrouter_endpoint','https://openrouter.ai/api/v1/chat/completions')),trim((string)setting('ai_openrouter_model','openrouter/free')),trim(decrypt_secret((string)setting('ai_openrouter_api_key',''))),$headers);
    }
}
