(()=>{if(window.__OPG_APP_LOADED)return;window.__OPG_APP_LOADED=true;
  const root = document.documentElement;
  document.querySelectorAll('input[type="password"]').forEach((input,index)=>{
    const wrapper=input.closest('.input-wrap');if(!wrapper)return;
    wrapper.classList.add('has-password-toggle');
    if(!input.id)input.id=`password-field-${index}`;
    const toggle=document.createElement('button');toggle.type='button';toggle.className='password-toggle';toggle.textContent='نمایش';
    toggle.setAttribute('aria-controls',input.id);toggle.setAttribute('aria-pressed','false');toggle.setAttribute('aria-label','نمایش رمز عبور');
    toggle.addEventListener('click',()=>{const show=input.type==='password';input.type=show?'text':'password';toggle.textContent=show?'پنهان':'نمایش';toggle.setAttribute('aria-pressed',String(show));toggle.setAttribute('aria-label',show?'پنهان کردن رمز عبور':'نمایش رمز عبور');});
    wrapper.appendChild(toggle);
  });
  document.querySelectorAll('input[type="search"],input[placeholder*="جستجو"],input[placeholder*="جست‌وجو"]').forEach(input=>{
    if(!input.hasAttribute('aria-label')&&!input.closest('label'))input.setAttribute('aria-label',input.placeholder||'جست‌وجو');
  });
  const savedMode = localStorage.getItem('opg_mode') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  root.dataset.mode = savedMode;
  document.querySelectorAll('[data-theme-toggle]').forEach(btn => btn.addEventListener('click', () => {
    const next = root.dataset.mode === 'dark' ? 'light' : 'dark';
    root.dataset.mode = next; localStorage.setItem('opg_mode', next);
  }));

  window.escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
  window.latinDigits = value => String(value ?? '').replace(/[۰-۹٠-٩]/g,c=>({'۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'}[c]||c));
  window.faDigits = value => String(value ?? '').replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
  const legacyAvatarMap={'princess.svg':'woman_sunrise.svg','queen.svg':'woman_lilac.svg','human_woman_1.svg':'woman_sunrise.svg','human_woman_2.svg':'woman_lilac.svg','human_woman_3.svg':'woman_sunrise.svg','human_woman_4.svg':'woman_lilac.svg','human_woman_5.svg':'woman_sunrise.svg','human_woman_6.svg':'woman_lilac.svg','king.svg':'man_ocean.svg','cowboy.svg':'man_amber.svg','human_man_1.svg':'man_ocean.svg','human_man_2.svg':'man_amber.svg','human_man_3.svg':'man_ocean.svg','human_man_4.svg':'man_amber.svg','human_man_5.svg':'man_ocean.svg','human_man_6.svg':'man_amber.svg','robot-antenna-waving.svg':'robot_orbit.svg','robot.svg':'robot_orbit.svg','cat-character-clapping.svg':'cat_mint.svg','cat.svg':'cat_mint.svg','dog-character-clapping.svg':'fox_coral.svg','dog.svg':'fox_coral.svg','fox.svg':'fox_coral.svg','panda-character-clapping.svg':'panda_cloud.svg','panda.svg':'panda_cloud.svg','alien.svg':'alien_neon.svg','astronaut.svg':'astronaut_nova.svg','wizard.svg':'alien_neon.svg','ninja.svg':'astronaut_nova.svg','hero.svg':'robot_orbit.svg'};
  window.opgAvatarUrl = user => {
    let path=String(user?.avatar_path||'');
    if(/koboyo\.com\/icons\/svg\//i.test(path)||/^assets\/avatars\/v2\//i.test(path)){
      const file=(path.split('/').pop()||'').toLowerCase();path=`assets/avatars/v3/${legacyAvatarMap[file]||'robot_orbit.svg'}`;
    }else{
      const old=path.match(/^assets\/avatars\/presets\/(female|male)_([0-9]{2})\.svg$/i);
      if(old){const even=Number(old[2])%2===0;path=`assets/avatars/v3/${old[1].toLowerCase()==='female'?(even?'woman_lilac.svg':'woman_sunrise.svg'):(even?'man_amber.svg':'man_ocean.svg')}`;}
    }
    if(/^https?:\/\//i.test(path))path='assets/avatars/v3/robot_orbit.svg';
    return path?`${window.OPG.baseUrl}/${path.replace(/^\//,'')}`:`${window.OPG.baseUrl}/assets/avatars/default.svg`;
  };

  // Server-authoritative timer anchor: prevents a misconfigured device clock from
  // moving game deadlines. performance.now() is monotonic between syncs.
  window.GameClock=(()=>{
    let anchorServer=0,anchorClient=0;
    return {
      sync(serverSeconds){
        const value=Number(serverSeconds);
        if(!Number.isFinite(value)||value<=0)return;
        anchorServer=value;anchorClient=performance.now();
      },
      nowSeconds(){return anchorServer>0 ? anchorServer+(performance.now()-anchorClient)/1000 : Date.now()/1000;}
    };
  })();

  const soundFiles={click:'click.mp3',ready:'ready.mp3',unready:'unready.mp3',notify:'notify.mp3',warning:'warning.mp3',round_start:'round_start.mp3',round_end:'round_end.mp3',game_start:'game_start.mp3',game_end:'game_end.mp3',win:'win.mp3',error:'error.mp3',tick:'tick.mp3'};
  const initialSound = localStorage.getItem('opg_sound') ?? (window.OPG?.soundEnabled ? '1' : '0');
  let soundEnabled = initialSound === '1';
  const audioCache=new Map();
  window.GameSound={
    enabled:()=>soundEnabled,
    set:on=>{soundEnabled=!!on;localStorage.setItem('opg_sound',soundEnabled?'1':'0');document.documentElement.dataset.sound=soundEnabled?'on':'off';document.querySelectorAll('[data-sound-toggle]').forEach(x=>x.classList.toggle('muted',!soundEnabled));},
    play:(name,volume=0.7)=>{
      if(!soundEnabled||!soundFiles[name])return;
      try{
        const base=window.OPG.soundBase||`${window.OPG.baseUrl}/assets/sounds`;
        const src=`${base}/${soundFiles[name]}`;
        let a=audioCache.get(name);if(!a){a=new Audio(src);a.preload='auto';audioCache.set(name,a);}else{a.pause();a.currentTime=0;}
        a.volume=Math.max(0,Math.min(1,volume));a.play().catch(()=>{});
      }catch{}
    }
  };
  window.GameSound.set(soundEnabled);
  document.querySelectorAll('[data-sound-toggle]').forEach(btn=>btn.addEventListener('click',()=>{window.GameSound.set(!window.GameSound.enabled());window.GameSound.play('click',.45);window.toast(window.GameSound.enabled()?'صدای بازی فعال شد':'صدای بازی قطع شد','info');}));

  window.toast = (message, type='info') => {
    let toastRoot = document.getElementById('toastRoot');
    if (!toastRoot) { toastRoot = document.createElement('div'); toastRoot.id='toastRoot'; toastRoot.className='toast-root';toastRoot.setAttribute('role','status');toastRoot.setAttribute('aria-live','polite'); document.body.appendChild(toastRoot); }
    const el = document.createElement('div');el.setAttribute('role','status'); const cls=`toast toast-${type}`;el.className=cls; el.textContent=message; toastRoot.appendChild(el);
    if(type==='error')window.GameSound?.play('error',.55); else if(type==='warning')window.GameSound?.play('warning',.5);
    requestAnimationFrame(()=>el.classList.add('show')); setTimeout(()=>{el.classList.remove('show');setTimeout(()=>el.remove(),250)},3500);
  };
  window.apiFetch = async (path, options={}) => {
    const url = new URL(path,`${window.OPG.baseUrl.replace(/\/$/,'')}/`);
    if(url.origin!==location.origin)throw new Error('آدرس درخواست خارج از سایت مجاز نیست.');
    options.headers = {...(options.headers||{}),'X-CSRF-Token':window.OPG.csrf};
    if (options.body && !(options.body instanceof FormData) && typeof options.body !== 'string') {
      options.headers['Content-Type']='application/json'; options.body=JSON.stringify(options.body);
    }
    const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),12000);
    if(options.signal)options.signal.addEventListener('abort',()=>controller.abort(),{once:true});
    let r;try{r=await fetch(url.href,{...options,signal:controller.signal});}finally{clearTimeout(timer);} const requestId=r.headers.get('X-Request-ID')||''; const data=await r.json().catch(()=>({ok:false,message:'پاسخ نامعتبر سرور'}));
    if(!r.ok || data.ok===false){const err=new Error(data.message||'خطای سرور');err.status=r.status;err.requestId=requestId;window.OPGReportError?.({message:`API ${path}: ${err.message}${requestId?` [${requestId}]`:''}`,source:'apiFetch'});throw err;} return data;
  };

  document.addEventListener('click', async e => {
    const share=e.target.closest('[data-share]'); if(share){const shareUrl=share.dataset.share;const title=share.dataset.shareTitle||document.title;try{if(navigator.share){await navigator.share({title,url:shareUrl});window.GameSound?.play('click',.3);}else{await navigator.clipboard.writeText(shareUrl);toast('لینک دعوت کپی شد','success')}}catch(err){if(err?.name!=='AbortError')toast('اشتراک‌گذاری انجام نشد','error')}return;}
    const copy=e.target.closest('[data-copy]'); if(copy){
      try{await navigator.clipboard.writeText(copy.dataset.copy);window.GameSound.play('click',.35);toast(copy.dataset.copyMessage||'کپی شد','success');}catch{toast('امکان کپی خودکار نبود','error');}
    }
    if(e.target.closest('button,.btn,.icon-btn'))window.GameSound.play('click',.22);
  });
  const avatarInput=document.getElementById('avatarInput');
  if(avatarInput) avatarInput.addEventListener('change',()=>{const f=avatarInput.files[0];if(f)document.getElementById('avatarPreview').src=URL.createObjectURL(f)});
  document.querySelectorAll('.avatar-preset input').forEach(input=>input.addEventListener('change',()=>{const preview=document.getElementById('avatarPreview');if(preview)preview.src=input.closest('.avatar-preset').querySelector('img').src;}));

  const gameSearch=document.getElementById('gameSearch'), gameGrid=document.getElementById('gameGrid');
  const filterGames=()=>{if(!gameGrid)return;const q=(gameSearch?.value||'').trim().toLowerCase();const active=document.querySelector('[data-game-filter].active')?.dataset.gameFilter||'all';gameGrid.querySelectorAll('.game-card').forEach(el=>{el.hidden=!(el.dataset.name.toLowerCase().includes(q)&&(active==='all'||el.dataset.category===active));});};
  gameSearch?.addEventListener('input',filterGames);document.querySelectorAll('[data-game-filter]').forEach(btn=>btn.addEventListener('click',()=>{document.querySelectorAll('[data-game-filter]').forEach(x=>x.classList.remove('active'));btn.classList.add('active');filterGames();}));
  const roomSearch=document.getElementById('roomSearch'),roomGrid=document.getElementById('roomGrid');
  roomSearch?.addEventListener('input',()=>{const q=roomSearch.value.trim().toLowerCase();roomGrid?.querySelectorAll('.room-tile').forEach(el=>el.hidden=!el.dataset.name.toLowerCase().includes(q));});



  // v2.2.5: send browser-side failures to the admin debugger without blocking the UI.
  const reportClientError=(payload={})=>{
    try{
      if(!window.OPG?.userId)return;
      const key='opg_last_client_error',now=Date.now(),last=Number(sessionStorage.getItem(key)||0);if(now-last<1500)return;sessionStorage.setItem(key,String(now));
      fetch(`${window.OPG.baseUrl}/api/client_error.php`,{method:'POST',keepalive:true,headers:{'Content-Type':'application/json','X-CSRF-Token':window.OPG.csrf},body:JSON.stringify({...payload,page:location.href,room_id:Number(window.ROOM_BOOT?.id||0)})}).catch(()=>{});
    }catch{}
  };
  window.addEventListener('error',e=>reportClientError({message:e.message||'JavaScript error',source:`${e.filename||''}:${e.lineno||0}:${e.colno||0}`,stack:e.error?.stack||''}));
  window.addEventListener('unhandledrejection',e=>reportClientError({message:String(e.reason?.message||e.reason||'Unhandled promise rejection'),source:'unhandledrejection',stack:e.reason?.stack||''}));
  window.OPGReportError=reportClientError;

  document.querySelectorAll('input[placeholder],textarea[placeholder]').forEach(el=>{if(!el.getAttribute('aria-label')&&!el.id)el.setAttribute('aria-label',el.getAttribute('placeholder'))});
  document.querySelectorAll('input[data-numeric-code],input[name="code"]').forEach(i=>i.addEventListener('input',()=>{i.value=window.latinDigits(i.value).replace(/\D/g,'').slice(0,6)}));
  const moreSheet=document.getElementById('mobileMoreSheet');
  const moreBackdrop=document.querySelector('.mobile-more-backdrop');
  const moreToggle=document.querySelector('[data-mobile-more-toggle]');
  const setMore=open=>{
    if(!moreSheet)return;
    moreSheet.hidden=!open;if(moreBackdrop)moreBackdrop.hidden=!open;
    moreToggle?.setAttribute('aria-expanded',open?'true':'false');
    document.body.classList.toggle('mobile-more-open',open);
    if(open)moreSheet.querySelector('a,button')?.focus();else moreToggle?.focus();
  };
  moreToggle?.addEventListener('click',()=>setMore(moreSheet?.hidden!==false));
  document.querySelectorAll('[data-mobile-more-close]').forEach(x=>x.addEventListener('click',()=>setMore(false)));
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&moreSheet&&!moreSheet.hidden)setMore(false)});
  if('serviceWorker' in navigator && location.protocol==='https:') navigator.serviceWorker.register(`${window.OPG.baseUrl}/sw.js`).catch(()=>{});
})();
