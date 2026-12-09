// Staging-only benchmark; never run against production without operator approval.
// OPG_BENCH_BASE=https://staging.example.org/ OPG_BENCH_ROOM=123
// OPG_BENCH_SESSIONS_JSON='["PHPSESSID=...",...]' node deploy/bench_live_state.mjs
const base=process.env.OPG_BENCH_BASE||'', room=Number(process.env.OPG_BENCH_ROOM||0);
const sessions=JSON.parse(process.env.OPG_BENCH_SESSIONS_JSON||'[]');
const seconds=Math.max(3,Math.min(30,Number(process.env.OPG_BENCH_SECONDS||15)));
if(!/^https:\/\//i.test(base)||!Number.isInteger(room)||room<1||!Array.isArray(sessions)||sessions.length<2||sessions.length>24||sessions.some(x=>typeof x!=='string'||x.length<6)){
  throw new Error('Only HTTPS staging + numeric room + 2-24 authenticated session cookies are accepted.');
}
if(process.env.OPG_STAGING_ACK!=='YES')throw new Error('Set OPG_STAGING_ACK=YES after verifying this is your staging host.');
const url=new URL('api/live_state.php',base.endsWith('/')?base:base+'/');
url.searchParams.set('room_id',String(room));url.searchParams.set('version','0');url.searchParams.set('after_message','0');url.searchParams.set('after_event','0');
const stats=[];
async function worker(cookie){
 const stop=Date.now()+seconds*1000;
 while(Date.now()<stop){
  const started=performance.now();let code=0,ok=false;
  try{const res=await fetch(url,{headers:{cookie,accept:'application/json'},signal:AbortSignal.timeout(10000),cache:'no-store'});code=res.status;const json=await res.json();ok=res.ok&&json.ok===true;}
  catch{}stats.push({ms:performance.now()-started,code,ok});
  const rest=1000-(performance.now()-started);if(rest>0)await new Promise(resolve=>setTimeout(resolve,rest));
 }
}
await Promise.all(sessions.map(worker));
const sorted=stats.map(x=>x.ms).sort((a,b)=>a-b),percentile=p=>sorted[Math.min(sorted.length-1,Math.floor(p*sorted.length))];
console.log(JSON.stringify({users:sessions.length,duration_seconds:seconds,requests:stats.length,ok:stats.filter(x=>x.ok).length,errors:stats.filter(x=>!x.ok).length,p50_ms:Math.round(percentile(.50)||0),p95_ms:Math.round(percentile(.95)||0),http_codes:Object.fromEntries([...new Set(stats.map(x=>x.code))].map(c=>[c,stats.filter(x=>x.code===c).length]))},null,2));
