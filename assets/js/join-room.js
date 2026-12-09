(() => {
  'use strict';
  const faToEn = v => String(v || '').replace(/[۰-۹٠-٩]/g, ch => '۰۱۲۳۴۵۶۷۸۹'.includes(ch) ? '۰۱۲۳۴۵۶۷۸۹'.indexOf(ch) : '٠١٢٣٤٥٦٧٨٩'.indexOf(ch));
  async function setup(form) {
    const code = form.querySelector('input[name*="code" i], input[id*="code" i]');
    const pass = form.querySelector('input[name*="room_password" i], input[name="password" i], input[id*="room-password" i]');
    if (!code || !pass) return;
    const wrap = pass.closest('[data-room-password],.field,.form-group,.input-group,label') || pass.parentElement;
    const setVisible = yes => { wrap.hidden=!yes; pass.disabled=!yes; pass.required=!!yes; if(!yes) pass.value=''; };
    setVisible(false);
    let timer=0;
    async function lookup(){
      code.value=faToEn(code.value).replace(/\D/g,'').slice(0,6);
      if(code.value.length!==6){setVisible(false);return;}
      try{
        const r=await fetch(`${window.OPG.baseUrl}/api/room_lookup.php?code=${encodeURIComponent(code.value)}`,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
        const j=await r.json(); setVisible(Boolean(r.ok && j.ok && j.needs_password));
        const spectator=form.querySelector('[data-spectator-option]');if(spectator) spectator.hidden=Boolean(j.ok && !j.spectator_allowed);
      }catch(_){ setVisible(false); }
    }
    code.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(lookup,250)});
    if(code.value) lookup();
  }
  addEventListener('DOMContentLoaded',()=>document.querySelectorAll('form').forEach(setup));
})();
