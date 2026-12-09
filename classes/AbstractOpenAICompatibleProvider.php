<?php
declare(strict_types=1);

abstract class AbstractOpenAICompatibleProvider implements AIProviderInterface
{
    public function __construct(
        protected string $providerId,
        protected string $endpoint,
        protected string $modelName,
        protected string $apiKey,
        protected array $extraHeaders=[]
    ){}

    public function id(): string{return $this->providerId;}
    public function model(): string{return $this->modelName;}
    public function isConfigured(): bool{return trim($this->endpoint)!==''&&trim($this->modelName)!==''&&trim($this->apiKey)!=='';}

    /** @return array{0:string,1:string} endpoint and a pinned cURL DNS entry */
    private function validatedEndpoint(): array
    {
        $parts=parse_url(trim($this->endpoint));
        if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'||empty($parts['host'])
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])){
            throw new AIProviderException('Endpoint باید یک آدرس HTTPS عمومی و معتبر باشد.',$this->id());
        }
        $host=(string)$parts['host'];$port=(int)($parts['port']??443);
        if($port!==443)throw new AIProviderException('برای Endpoint فقط پورت امن ۴۴۳ مجاز است.',$this->id());
        $addresses=[];
        if(filter_var($host,FILTER_VALIDATE_IP))$addresses[]=$host;
        elseif(function_exists('dns_get_record')){
            foreach(dns_get_record($host,DNS_A|DNS_AAAA)?:[] as $record){
                $address=(string)($record['ip']??$record['ipv6']??'');if($address!=='')$addresses[]=$address;
            }
        }
        if(!$addresses){foreach(gethostbynamel($host)?:[] as $address)$addresses[]=(string)$address;}
        $public='';
        foreach(array_unique($addresses) as $address){
            if(str_starts_with(strtolower($address),'::ffff:'))continue;
            if(filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)){ $public=$address;break; }
        }
        if($public==='')throw new AIProviderException('دامنه Endpoint به IP عمومی معتبری متصل نیست.',$this->id());
        $pinned=str_contains($public,':')?'['.$public.']':$public;
        return [trim($this->endpoint),$host.':443:'.$pinned];
    }

    /** @return array<string,mixed> */
    public function json(string $system,string $user,int $timeout=10): array
    {
        if(!$this->isConfigured())throw new AIProviderException('تنظیمات ارائه‌دهنده کامل نیست.',$this->id());
        if(!function_exists('curl_init'))throw new AIProviderException('افزونه cURL روی سرور فعال نیست.',$this->id());
        $deadline=microtime(true)+max(1,min(30,$timeout));
        [$endpoint,$pinnedDns]=$this->validatedEndpoint();

        $requestTimeout=max(1,min($timeout,(int)setting('ai_request_timeout',(string)$timeout)));
        $connectTimeout=max(1,min($requestTimeout,(int)setting('ai_connect_timeout','5')));
        $payload=[
            'model'=>$this->modelName,
            'messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$user]],
            'response_format'=>['type'=>'json_object'],
        ];
        $headers=array_merge(['Content-Type: application/json','Authorization: Bearer '.$this->apiKey],$this->extraHeaders);

        $send=function(array $body)use($headers,$requestTimeout,$connectTimeout,$endpoint,$pinnedDns,$deadline):array{
            $remainingMs=(int)floor(($deadline-microtime(true))*1000);
            if($remainingMs<1)throw new AIProviderException('مهلت کلی هوش مصنوعی پایان یافت.',$this->id());
            $ch=curl_init($endpoint);$started=microtime(true);$responseHeaders='';$responseBody='';$tooLarge=false;
            $options=[
                CURLOPT_POST=>true,
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_HEADER=>false,
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT_MS=>min($remainingMs,$connectTimeout*1000),
                CURLOPT_TIMEOUT_MS=>min($remainingMs,$requestTimeout*1000),
                CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_HTTPHEADER=>$headers,
                CURLOPT_POSTFIELDS=>json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                CURLOPT_RESOLVE=>[$pinnedDns],
                CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$responseHeaders):int{
                    if(strlen($responseHeaders)<65536)$responseHeaders.=$line;
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$responseBody,&$tooLarge):int{
                    if(strlen($responseBody)+strlen($chunk)>1048576){$tooLarge=true;return 0;}
                    $responseBody.=$chunk;return strlen($chunk);
                },
            ];
            if(defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS'))$options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
            curl_setopt_array($ch,$options);
            $raw=curl_exec($ch);
            $curlError=curl_error($ch);
            $curlErrno=curl_errno($ch);
            $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            $primaryIp=(string)curl_getinfo($ch,CURLINFO_PRIMARY_IP);
            $namelookupMs=(int)round(((float)curl_getinfo($ch,CURLINFO_NAMELOOKUP_TIME))*1000);
            $connectMs=(int)round(((float)curl_getinfo($ch,CURLINFO_CONNECT_TIME))*1000);
            $latency=(int)round((microtime(true)-$started)*1000);
            curl_close($ch);
            if($tooLarge)return [$responseHeaders,'','پاسخ سرویس بیش از یک مگابایت است',23,$status,$latency,$primaryIp,$namelookupMs,$connectMs];
            if($raw===false)return [$responseHeaders,'',$curlError,$curlErrno,$status,$latency,$primaryIp,$namelookupMs,$connectMs];
            return [$responseHeaders,$responseBody,$curlError,$curlErrno,$status,$latency,$primaryIp,$namelookupMs,$connectMs];
        };

        [$headerRaw,$bodyRaw,$curlError,$curlErrno,$status,$latency,$primaryIp,$namelookupMs,$connectMs]=$send($payload);
        $outer=$bodyRaw!==''?json_decode($bodyRaw,true):null;

        // Some providers/models reject response_format. Retry once without it.
        if($status===400 && isset($payload['response_format'])){
            $msg=strtolower((string)(is_array($outer)?($outer['error']['message']??''):''));
            if(str_contains($msg,'response_format')||str_contains($msg,'unsupported')||str_contains($msg,'json_object')){
                unset($payload['response_format']);
                [$headerRaw,$bodyRaw,$curlError,$curlErrno,$status,$latency,$primaryIp,$namelookupMs,$connectMs]=$send($payload);
                $outer=$bodyRaw!==''?json_decode($bodyRaw,true):null;
            }
        }

        $requestId='';
        if(preg_match('/^(?:x-request-id|request-id|x-groq-request-id):\s*([^\r\n]+)/mi',$headerRaw,$m))$requestId=trim($m[1]);
        $retryAfter=0;if(preg_match('/^Retry-After:\s*(\d+)/mi',$headerRaw,$m))$retryAfter=(int)$m[1];
        $host=(string)(parse_url($this->endpoint,PHP_URL_HOST)?:'');
        $diagnostics=[
            'provider'=>$this->id(),'model'=>$this->modelName,'endpoint_host'=>$host,'http_status'=>$status,
            'curl_errno'=>$curlErrno,'curl_error'=>$curlError,'latency_ms'=>$latency,'dns_ms'=>$namelookupMs,
            'connect_ms'=>$connectMs,'primary_ip'=>$primaryIp,'request_id'=>$requestId,
        ];

        if($bodyRaw===''){
            $friendly='پاسخی از سرویس هوش مصنوعی دریافت نشد';
            if($curlError!=='')$friendly.=': '.$curlError;
            if($curlErrno===6 || str_contains(strtolower($curlError),'resolving timed out'))$friendly.=' (احتمال خطای DNS یا شبکه خروجی هاست)';
            throw new AIProviderException($friendly,$this->id(),$status,$retryAfter,$diagnostics);
        }

        if(!is_array($outer))$outer=json_decode($bodyRaw,true);
        if($status<200||$status>=300){
            $msg='';
            if(is_array($outer))$msg=(string)($outer['error']['message']??$outer['message']??'');
            if($msg==='')$msg=$this->safeExcerpt($bodyRaw);
            if($msg==='')$msg='HTTP '.$status;
            $diagnostics['response_excerpt']=$this->safeExcerpt($bodyRaw);
            throw new AIProviderException(clean_text(str_replace($this->apiKey,'[REDACTED]',$msg),500),$this->id(),$status,$retryAfter,$diagnostics);
        }

        $content=$outer['choices'][0]['message']['content']??'';
        if(is_array($content)){
            $parts=[];foreach($content as $part){if(is_array($part)&&isset($part['text']))$parts[]=(string)$part['text'];elseif(is_string($part))$parts[]=$part;}
            $content=implode("\n",$parts);
        }
        $content=trim((string)$content);
        if($content===''){
            $diagnostics['response_excerpt']=$this->safeExcerpt($bodyRaw);
            throw new AIProviderException('پاسخ مدل فاقد محتوای قابل پردازش است.',$this->id(),$status,$retryAfter,$diagnostics);
        }

        $data=$this->decodeJsonContent($content);
        if(!is_array($data)){
            // OpenRouter/free and some models occasionally wrap JSON in prose. One repair retry is safer than failing immediately.
            if($this->id()==='openrouter'){
                $repair=$payload;
                unset($repair['response_format']);
                $repair['messages'][]=['role'=>'user','content'=>'پاسخ قبلی فقط باید یک JSON object معتبر و بدون Markdown یا توضیح اضافی باشد. همان پاسخ را فقط به شکل JSON معتبر بازگردان.'];
                [$h2,$b2,$e2,$en2,$s2,$l2,$ip2,$dns2,$con2]=$send($repair);
                $o2=$b2!==''?json_decode($b2,true):null;
                if($s2>=200&&$s2<300&&is_array($o2)){
                    $c2=$o2['choices'][0]['message']['content']??'';
                    if(is_array($c2)){$tmp=[];foreach($c2 as $part){if(is_array($part)&&isset($part['text']))$tmp[]=(string)$part['text'];elseif(is_string($part))$tmp[]=$part;}$c2=implode("\n",$tmp);}
                    $data=$this->decodeJsonContent((string)$c2);
                    if(is_array($data)){$latency+=$l2;$diagnostics['json_repair_retry']=true;}
                }
            }
        }
        if(!is_array($data)){
            $diagnostics['response_excerpt']=$this->safeExcerpt($content);
            throw new AIProviderException('خروجی مدل JSON معتبر نیست.',$this->id(),$status,$retryAfter,$diagnostics);
        }

        return ['data'=>$data,'latency_ms'=>$latency,'http_status'=>$status,'request_id'=>$requestId,'diagnostics'=>$diagnostics];
    }

    /** @return array<string,mixed>|null */
    private function decodeJsonContent(string $content): ?array
    {
        $content=trim($content);
        $content=(string)(preg_replace('/^```(?:json)?\s*|\s*```$/ui','',$content)??$content);
        $decoded=json_decode($content,true);if(is_array($decoded))return $decoded;

        // Extract the first balanced JSON object from surrounding prose/code fences.
        $start=strpos($content,'{');if($start===false)return null;
        $depth=0;$inString=false;$escape=false;$len=strlen($content);
        for($i=$start;$i<$len;$i++){
            $ch=$content[$i];
            if($inString){if($escape){$escape=false;continue;}if($ch==='\\'){$escape=true;continue;}if($ch==='"')$inString=false;continue;}
            if($ch==='"'){$inString=true;continue;}
            if($ch==='{')$depth++;
            elseif($ch==='}'){$depth--;if($depth===0){$candidate=substr($content,$start,$i-$start+1);$decoded=json_decode($candidate,true);return is_array($decoded)?$decoded:null;}}
        }
        return null;
    }

    private function safeExcerpt(string $text): string
    {
        $text=str_replace($this->apiKey,'[REDACTED]',$text);
        $text=trim(strip_tags($text));$text=preg_replace('/\s+/u',' ',$text)??$text;
        return clean_text($text,700);
    }
}
