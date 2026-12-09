(()=>{
  const form=document.querySelector('[data-room-builder]');
  if(!form)return;
  const presetInput=form.querySelector('[data-selected-preset]');
  const presetSummary=document.querySelector('[data-preset-summary]');
  const presetButtons=[...form.querySelectorAll('[data-room-preset]')];
  let applyingPreset=false;

  const settingControls=key=>[...form.elements].filter(control=>{
    return control.name===`settings[${key}]`||control.name===`settings[${key}][]`;
  });

  const settingValue=key=>{
    const controls=settingControls(key).filter(control=>control.type!=='hidden');
    if(!controls.length)return '';
    if(controls[0].type==='checkbox'){
      if(controls.length===1)return controls[0].checked?'1':'0';
      return controls.filter(control=>control.checked).map(control=>control.value);
    }
    return controls[0].value;
  };

  const setSetting=(key,value)=>{
    const controls=settingControls(key).filter(control=>control.type!=='hidden');
    if(!controls.length)return;
    if(controls[0].type==='checkbox'){
      if(controls.length===1){controls[0].checked=String(value)==='1'||value===true;return;}
      const selected=Array.isArray(value)?value.map(String):String(value??'').split(',');
      controls.forEach(control=>{control.checked=selected.includes(control.value);});
      return;
    }
    controls[0].value=String(value??'');
  };

  const updateConditions=()=>{
    form.querySelectorAll('[data-visible-when]').forEach(wrapper=>{
      let rules={};
      try{rules=JSON.parse(wrapper.dataset.visibleWhen||'{}');}catch(_){rules={};}
      const visible=Object.entries(rules).every(([key,allowed])=>{
        const values=Array.isArray(allowed)?allowed.map(String):[String(allowed)];
        const current=settingValue(key);
        return Array.isArray(current)?current.some(value=>values.includes(String(value))):values.includes(String(current));
      });
      wrapper.classList.toggle('is-condition-hidden',!visible);
      wrapper.setAttribute('aria-hidden',visible?'false':'true');
      wrapper.querySelectorAll('input,select,textarea').forEach(control=>{control.disabled=!visible;});
    });

    const teamSection=form.querySelector('[data-team-config]');
    if(teamSection){
      const teamMode=settingValue('mode')==='team';
      teamSection.classList.toggle('is-condition-hidden',!teamMode);
      teamSection.setAttribute('aria-hidden',teamMode?'false':'true');
      teamSection.querySelectorAll('input').forEach(control=>{control.disabled=!teamMode;});
      const capacity=form.elements.namedItem('max_players');
      if(capacity instanceof HTMLInputElement){
        if(!capacity.dataset.baseMin)capacity.dataset.baseMin=capacity.min;
        if(!capacity.dataset.baseMax)capacity.dataset.baseMax=capacity.max;
        capacity.min=teamMode?'4':capacity.dataset.baseMin;
        capacity.max=teamMode&&form.dataset.game==='dowr'?'12':capacity.dataset.baseMax;
        const numeric=Number(capacity.value||capacity.min);
        capacity.value=String(Math.max(Number(capacity.min),Math.min(Number(capacity.max),numeric)));
      }
    }

    const spectators=form.querySelector('input[type="checkbox"][name="allow_spectators"]');
    const spectatorChat=form.querySelector('input[type="checkbox"][name="spectators_can_chat"]');
    if(spectators&&spectatorChat){
      if(!spectators.checked)spectatorChat.checked=false;
      spectatorChat.disabled=!spectators.checked;
      spectatorChat.closest('.setting-switch')?.classList.toggle('is-disabled',!spectators.checked);
    }
  };

  const selectPreset=button=>{
    let values={};
    try{values=JSON.parse(button.dataset.presetValues||'{}');}catch(_){values={};}
    applyingPreset=true;
    Object.entries(values).forEach(([key,value])=>setSetting(key,value));
    applyingPreset=false;
    presetButtons.forEach(item=>{
      const active=item===button;
      item.classList.toggle('active',active);
      item.setAttribute('aria-pressed',active?'true':'false');
    });
    if(presetInput)presetInput.value=button.dataset.roomPreset||'';
    if(presetSummary)presetSummary.textContent=button.querySelector('strong')?.textContent||'حالت آماده';
    updateConditions();
  };

  presetButtons.forEach(button=>button.addEventListener('click',()=>selectPreset(button)));
  form.addEventListener('change',event=>{
    if(applyingPreset)return;
    if(event.target instanceof HTMLInputElement||event.target instanceof HTMLSelectElement||event.target instanceof HTMLTextAreaElement){
      if(event.target.name.startsWith('settings[')){
        presetButtons.forEach(item=>{item.classList.remove('active');item.setAttribute('aria-pressed','false');});
        if(presetInput)presetInput.value='custom';
        if(presetSummary)presetSummary.textContent='تنظیم دلخواه';
      }
      updateConditions();
    }
  });
  updateConditions();
  let submitted=false;
  form.addEventListener('submit',event=>{
    if(submitted){event.preventDefault();return;}
    submitted=true;form.setAttribute('aria-busy','true');
    form.querySelectorAll('button[type="submit"]').forEach(button=>{button.disabled=true;button.textContent='در حال ساخت اتاق…';});
  });
  window.addEventListener('pageshow',event=>{if(event.persisted)location.reload();});
})();
