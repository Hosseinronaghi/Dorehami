const {chromium}=require('playwright');
const fs=require('node:fs'),assert=require('node:assert/strict');
(async()=>{
 const fixture=JSON.parse(fs.readFileSync(process.env.OPG_HTTP_FIXTURE_JSON,'utf8'));
 const browser=await chromium.launch({executablePath:process.env.OPG_CHROMIUM_PATH,headless:true,args:['--no-sandbox','--disable-dev-shm-usage','--no-process-singleton','--disable-gpu','--no-zygote']});
 const results=[];const errors=[];
 for(const size of [{width:360,height:800},{width:1440,height:900}]){
  const context=await browser.newContext({viewport:size});
  const [name,value]=fixture.cookies[0].split('=');await context.addCookies([{name,value,domain:'127.0.0.1',path:'/'}]);
  const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
  for(const mode of ['light','dark']){
   await page.addInitScript(mode=>localStorage.setItem('opg_mode',mode),mode);
   for(const path of ['dashboard.php','create_room.php?game=quiz','room.php?id='+fixture.room,'records.php']){
    await page.goto(process.env.OPG_HTTP_BASE+path,{waitUntil:'networkidle'});
    if(path.startsWith('room.php'))assert.equal(await page.locator('#roomApp').count(),1,'actual room loaded');
    if(await page.locator('.quick-guide-ok').count())await page.locator('.quick-guide-ok').click();
    if(path.startsWith('room.php')&&size.width===360){await page.locator('[data-room-drawer=members]').click();await page.locator('.mobile-drawer-close').click();}
    const state=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,text:document.body.innerText,font:getComputedStyle(document.body).fontFamily}));
    assert.ok(!/Fatal error|Warning:|Uncaught/.test(state.text),path+' PHP error');
    assert.ok(state.scroll<=state.width+2,JSON.stringify({path,mode,...state,text:undefined}));
    assert.ok(state.font.includes('Vazirmatn'),'local font '+path);
    results.push({viewport:size.width,mode,path,overflow:false});
    if(path.startsWith('room.php'))await page.screenshot({path:`/tmp/opg-ui-${size.width}-${mode}.png`,fullPage:true});
   }
  }
  await context.close();
 }
 const anonymous=await browser.newContext();const page=await anonymous.newPage();
 await page.goto(process.env.OPG_HTTP_BASE+'join.php?invite='+fixture.invite);
 assert.ok(page.url().includes('login.php?next='));
 const next=await page.locator('.guest-form input[name="next"]').inputValue();assert.ok(next.includes(fixture.invite));
 await anonymous.close();await browser.close();
 assert.deepEqual(errors,[]);
 fs.writeFileSync('/tmp/opg-browser-results.json',JSON.stringify({checks:results,invite_preserved:true,page_errors:errors},null,2));
 console.log('PASS browser: '+results.length+' viewport/theme/page checks; local Vazirmatn; no overflow or JS errors; guest invite preserved');
})().catch(e=>{console.error(e);process.exit(1)});
