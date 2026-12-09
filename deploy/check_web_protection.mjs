// Staging-only request checks. Does not download or print response bodies.
const base=process.env.OPG_STAGING_BASE||'';
if(!/^https:\/\//i.test(base)||process.env.OPG_STAGING_ACK!=='YES')throw new Error('Require OPG_STAGING_BASE=https://staging... and OPG_STAGING_ACK=YES');
const targets=['config/local.php','sql/schema.sql','sql/install.sql','tests/runtime_regressions.php','storage/logs/','update/migrate.php','deploy/nginx-security.example.conf'];
let failed=0;
for(const file of targets){
 try{
  const r=await fetch(new URL(file,base.endsWith('/')?base:base+'/'),{redirect:'manual',signal:AbortSignal.timeout(7000)});
  const blocked=r.status===401||r.status===403||r.status===404;
  if(!blocked)failed++;
  console.log(`${blocked?'PASS':'CHECK'} ${file} HTTP ${r.status}`);
 }catch(e){console.log(`INCONCLUSIVE ${file}: ${e.name}`);failed++;}
}
if(failed)process.exitCode=1;
