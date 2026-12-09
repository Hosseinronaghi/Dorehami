import assert from 'node:assert/strict';
import fs from 'node:fs';
const f=JSON.parse(fs.readFileSync(process.env.OPG_HTTP_FIXTURE_JSON,'utf8')),base=process.env.OPG_HTTP_BASE;
if(!base||!['127.0.0.1','localhost'].includes(new URL(base).hostname))throw new Error('Local disposable fixture required.');
const headers={cookie:f.cookies[0],'X-CSRF-Token':f.csrf,'Content-Type':'application/json'};
let r=await fetch(base+'api/live_state.php?room_id='+f.room);assert.equal(r.status,401);assert.equal((await r.json()).ok,false);
r=await fetch(base+'api/room_action.php',{headers});assert.equal(r.status,405);
r=await fetch(base+'api/room_action.php',{method:'POST',headers:{...headers,'X-CSRF-Token':'wrong'},body:'{}'});assert.equal(r.status,403,'CSRF response '+await r.text());
r=await fetch(base+'api/room_action.php',{method:'POST',headers,body:'{broken'});assert.equal(r.status,400);assert.equal((await r.json()).ok,false);
r=await fetch(base+'api/room_action.php',{method:'POST',headers,body:JSON.stringify({room_id:f.room,action:'lock',locked:true})});assert.equal(r.status,200);assert.equal((await r.json()).ok,true);
r=await fetch(base+'install/');assert.equal(r.status,404);
for(const path of ['config/local.php','sql/schema.sql','tests/runtime_regressions.php','storage/installed.lock','update/migrate.php','deploy/nginx-security.example.conf','uploads/blocked.php']){
 r=await fetch(base+path,{redirect:'manual'});assert.ok([403,404].includes(r.status),`${path}: ${r.status}`);
}
console.log('PASS HTTP auth401, POST405, CSRF403, JSON400, room mutation200, installer lock404, protected paths');
const stats=[];const started=Date.now();
await Promise.all(f.cookies.map(async cookie=>{
 for(let i=0;i<15;i++){
  const t=performance.now();const res=await fetch(base+`api/live_state.php?room_id=${f.room}&version=0&heartbeat=${i===0?1:0}`,{headers:{cookie},signal:AbortSignal.timeout(12000)});const data=await res.json();
  stats.push({iteration:i,ms:performance.now()-t,ok:res.ok&&data.ok===true,queries:Number(res.headers.get('X-OPG-Query-Count'))});
  assert.ok(res.ok&&data.ok===true,JSON.stringify(data));
  await new Promise(resolve=>setTimeout(resolve,Math.max(0,1000-(performance.now()-t))));
 }
}));
const times=stats.map(s=>s.ms).sort((a,b)=>a-b);
const warm=stats.filter(s=>s.iteration>1).map(s=>s.ms).sort((a,b)=>a-b);
const report={warm_p95_ms:Math.round(warm[Math.floor(warm.length*.95)]),users:24,requests:stats.length,errors:stats.filter(s=>!s.ok).length,seconds:Math.round((Date.now()-started)/1000),p50_ms:Math.round(times[Math.floor(times.length*.5)]),p95_ms:Math.round(times[Math.floor(times.length*.95)]),min_queries:Math.min(...stats.map(s=>s.queries)),max_queries:Math.max(...stats.map(s=>s.queries)),mean_queries:Math.round(stats.reduce((a,s)=>a+s.queries,0)/stats.length*10)/10};
fs.writeFileSync(process.env.OPG_HTTP_REPORT||'/tmp/opg-benchmark.json',JSON.stringify(report,null,2));console.log('PASS 24 authenticated clients '+JSON.stringify(report));

const current=await (await fetch(base+'api/game_state.php?room_id='+f.room,{headers})).json();const g=current.game;
await Promise.all(f.cookies.map(async(cookie,i)=>{const res=await fetch(base+'api/game_action.php',{method:'POST',headers:{...headers,cookie},body:JSON.stringify({room_id:f.room,action:'answer',request_id:'concurrent-answer-user-'+i,payload:{option:Object.keys(g.state.options)[0],_session_id:g.session_id,_expected_revision:g.revision,_action_scope:g.action_scope}})});const data=await res.json();assert.ok(res.ok&&data.ok,JSON.stringify(data));}));
const all=await (await fetch(base+'api/game_state.php?room_id='+f.room,{headers})).json();assert.equal(all.game.state.answer_count,24);
console.log('PASS HTTP: 24 simultaneous quiz answers from one revision persisted');
