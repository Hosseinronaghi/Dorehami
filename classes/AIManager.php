<?php
declare(strict_types=1);
final class AIManager
{
    private AICache $cache;private AILogger $logger;private AIRateLimiter $limiter;
    public function __construct(){ $this->cache=new AICache();$this->logger=new AILogger();$this->limiter=new AIRateLimiter(); }
    public function isConfigured(): bool
    {if(setting('ai_enabled','0')!=='1')return false;foreach($this->providerOrder() as $id){$p=$this->provider($id);if($p&&$p->isConfigured())return true;}return false;}
    /** @return array<string,mixed> */
    public function json(string $system,string $user,int $timeout=10,string $task='generic',bool $allowCache=true): array
    {
        if(setting('ai_enabled','0')!=='1')throw new RuntimeException('هوش مصنوعی غیرفعال است.');
        $errors=[];
        // This is an overall caller budget, not a full timeout PER provider.
        // Otherwise four consecutive fallback failures can block one PHP request for 40 s.
        $deadline=microtime(true)+max(1,min(30,$timeout));
        foreach($this->providerOrder() as $id){
            $remaining=(int)ceil($deadline-microtime(true));
            if($remaining<1){$errors[]='مهلت کلی هوش مصنوعی پایان یافت.';break;}
            $p=$this->provider($id);
            if(!$p||!$p->isConfigured()||!$this->providerEnabled($id))continue;
            $cacheKey=$this->cache->key($system,$user,$id,$p->model(),$task,AITaskSchemas::VERSION.':'.hash('sha256',(string)setting('ai_'.$id.'_endpoint','')));
            if($allowCache&&setting('ai_cache_enabled','1')==='1'){
                $hit=$this->cache->get($cacheKey);
                if($hit!==null){
                    $this->logger->write($id,$p->model(),$task,'cache_hit',0);
                    return $hit;
                }
            }
            if(!$this->limiter->available($id))continue;
            try{
                $response=$p->json($system,$user,max(1,min($remaining,6)));
                $this->limiter->success($id);
                $this->logger->write($id,$p->model(),$task,'success',(int)$response['latency_ms']);
                $data=$response['data'];
                if($allowCache&&setting('ai_cache_enabled','1')==='1'){
                    $this->cache->put($cacheKey,$data,(int)setting('ai_cache_ttl','3600'));
                }
                return $data;
            }catch(AIProviderException $e){
                $this->limiter->failure($id,$e->httpStatus,$e->retryAfter);
                $this->logger->write($id,$p->model(),$task,'error',0,$e->getMessage());
                $errors[]=$id.': '.$e->getMessage();
            }catch(Throwable $e){
                $this->limiter->failure($id);
                $this->logger->write($id,$p->model(),$task,'error',0,$e->getMessage());
                $errors[]=$id.': '.$e->getMessage();
            }
        }
        throw new RuntimeException('هیچ ارائه‌دهنده هوش مصنوعی در دسترس نبود.'.($errors?' '.clean_text(implode(' | ',$errors),600):''));
    }
    /** @return array{ok:bool,message:string,provider?:string,data?:array<string,mixed>} */
    public function test(?string $onlyProvider=null): array
    {
        try{
            if(setting('ai_enabled','0')!=='1')throw new RuntimeException('ابتدا هوش مصنوعی را فعال کنید.');
            $ids=$onlyProvider!==null?[$onlyProvider]:$this->providerOrder();
            foreach($ids as $id){
                $p=$this->provider($id);
                if(!$p)return ['ok'=>false,'message'=>'Provider ناشناخته است.','provider'=>$id];
                if(!$p->isConfigured())return ['ok'=>false,'message'=>'تنظیمات این Provider کامل نیست؛ Model، Endpoint و API Key را بررسی کنید.','provider'=>$id];
                // Manual admin tests intentionally bypass provider-enabled state and the circuit breaker.
                // Otherwise a provider that failed a few times could never be re-tested from this screen.
                try{$r=$p->json('فقط JSON معتبر برگردان.','{"task":"connection_test","instruction":"فقط {\"ok\":true,\"message\":\"اتصال برقرار است\"} را برگردان."}',15);$this->limiter->success($id);$this->logger->write($id,$p->model(),'connection_test','success',(int)$r['latency_ms']);return ['ok'=>true,'message'=>(string)($r['data']['message']??'اتصال برقرار است.'),'provider'=>$id,'data'=>$r['data'],'diagnostics'=>$r['diagnostics']??[]];}
                catch(AIProviderException $e){$this->limiter->failure($id,$e->httpStatus,$e->retryAfter);$this->logger->write($id,$p->model(),'connection_test','error',0,$e->getMessage());if($onlyProvider!==null)return ['ok'=>false,'message'=>$e->getMessage(),'provider'=>$id,'diagnostics'=>$e->diagnostics];}
            }
            throw new RuntimeException('هیچ Provider قابل تستی پیدا نشد.');
        }catch(Throwable $e){app_log($e,'ai_test');return ['ok'=>false,'message'=>public_error($e)];}
    }
    /** @return list<string> */
    public function providerOrder(): array
    {
        $ids=[];foreach(['ai_primary_provider','ai_fallback_provider_1','ai_fallback_provider_2','ai_fallback_provider_3'] as $k){$v=strtolower(trim((string)setting($k,$k==='ai_primary_provider'?'groq':'')));if(in_array($v,['groq','gemini','openrouter','openai'],true)&&!in_array($v,$ids,true))$ids[]=$v;}return $ids?:['groq','gemini','openrouter','openai'];
    }

    public function providerEnabled(string $id): bool
    {
        // Existing installations remain enabled unless the admin explicitly disables a provider.
        return setting('ai_'.$id.'_enabled','1')==='1';
    }
    /** @return array{available:bool,fail_count:int,circuit_open_until:?string} */
    public function providerStatus(string $id): array{return $this->limiter->status($id);}
    public function resetProviderCircuit(?string $id=null): void{$this->limiter->reset($id);}
    public function provider(string $id): ?AIProviderInterface
    {return match(strtolower($id)){'groq'=>new GroqProvider(),'gemini'=>new GeminiProvider(),'openrouter'=>new OpenRouterProvider(),'openai'=>new OpenAIProvider(),default=>null};}
}
