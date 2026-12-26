(() => {
  const app=document.getElementById('roomApp'); if(!app) return;
  const roomId=Number(app.dataset.roomId), isHost=app.dataset.host==='1', isJudge=app.dataset.judge==='1', canControl=app.dataset.controller==='1', userId=Number(app.dataset.user), initialRole=isHost?'host':(isJudge?'judge':null);
  window.__ROOM_TEAMS=window.ROOM_BOOT.teams||[];
  window.__ROOM_MEMBERS=window.ROOM_BOOT.members||[];
  const renderKeyFor = g => [g.session_id,g.revision,version,!!g.state?.validation_pending].join(':');
  function olderThanScreen(g) {
    const [session, revision] = lastRenderKey.split(':').map(Number);
    return session > g.session_id || (session === Number(g.session_id) && revision > g.revision);
  }
  let version=Number(window.ROOM_BOOT.version||0),lastMessage=0,lastEvent=0,polling=false,currentTeams=window.ROOM_BOOT.teams||[],lastSoundNonce=0,lastPhase='',lastRenderKey='',roomStatus=window.ROOM_BOOT.status||'waiting',pollTimer=0,lastHeartbeat=0;
  const memberGrid=document.getElementById('memberGrid'),hostMemberList=document.getElementById('hostMemberList');
  const messages=document.getElementById('roomMessages'),events=document.getElementById('roomEvents'),roleRequestList=document.getElementById('roleRequestList');
  const conn=document.getElementById('connectionChip'),stage=document.getElementById('gameStage'),judgePlaceholder=document.getElementById('judgePanelPlaceholder');
  const participantRoles=['host','assistant','player'];
  const intents=new OPGActionIntents((path,body)=>apiFetch(path,{method:'POST',body}),()=>crypto.randomUUID?.()||`${Date.now()}-${Math.random().toString(36).slice(2)}`);
  let sending=false;
  function busy(on){
    for(const panel of [stage,judgePlaceholder]){
      if(!panel)continue;panel.setAttribute('aria-busy',String(on));
      panel.querySelectorAll('button').forEach(button=>{
        if(on){if(!button.hasAttribute('data-intent-disabled'))button.dataset.intentDisabled=button.disabled?'1':'0';button.disabled=true;}
        else if(button.hasAttribute('data-intent-disabled')){button.disabled=button.dataset.intentDisabled==='1';delete button.dataset.intentDisabled;}
      });
    }
  }
  const busyObserver=new MutationObserver(()=>{if(sending)busy(true);});
  for(const panel of [stage,judgePlaceholder])if(panel)busyObserver.observe(panel,{childList:true,subtree:true});
  const roleTitle=r=>({host:'میزبان',judge:'داور',assistant:'دستیار',player:'بازیکن',spectator:'تماشاگر'}[r]||r);
  const teamTitle=id=>(currentTeams.find(t=>t.id===id)||{}).name||id||'';
  const avatarSrc=p=>window.opgAvatarUrl(p);
  const playSound=name=>window.GameSound?.play?.(name);
  const setReadyButton=ready=>{const b=document.getElementById('readyButton');if(!b)return;b.dataset.ready=ready?'1':'0';b.classList.toggle('ready-on',ready);b.classList.toggle('ready-off',!ready);b.innerHTML=`<span class="ready-icon">${ready?'×':'✓'}</span><span>${ready?'آماده نیستم':'آماده هستم'}</span>`;};

  const renderMembers=list=>{
    if(!Array.isArray(list))return; window.__ROOM_MEMBERS=list;
    const participants=list.filter(x=>participantRoles.includes(x.room_role));
    const ready=participants.filter(x=>Number(x.is_ready)===1).length;
    document.getElementById('readyCount').textContent=faDigits(ready);
    document.getElementById('participantCount').textContent=faDigits(participants.length);
    const memberCard=p=>{
      const participant=participantRoles.includes(p.room_role),readyOn=Number(p.is_ready)===1;
      const team=currentTeams.find(t=>String(t.id)===String(p.team_id||''));
      const classes=['member-card',team?`team-member team-${team.color||'blue'}`:'',p.room_role==='spectator'?'spectator':'',participant?(readyOn?'is-ready':'is-not-ready'):''].join(' ');
      return `<article class="${classes}" data-member="${p.user_id}"><img class="avatar" src="${escapeHtml(avatarSrc(p))}" alt=""><div><strong>${escapeHtml(p.display_name)}</strong><span>${escapeHtml(roleTitle(p.room_role))}${Number(p.is_connected??1)===0?' · قطع اتصال':''}</span></div>${participant?`<span class="ready-badge">${readyOn?'✓ آماده':'× آماده نیست'}</span>`:`<span class="role-mini-badge">${escapeHtml(roleTitle(p.room_role))}</span>`}</article>`;
    };
    const groups=currentTeams.map(team=>{
      const rows=list.filter(p=>String(p.team_id||'')===String(team.id));
      return `<section class="team-roster team-roster-${escapeHtml(team.color||'blue')}" data-team-roster="${escapeHtml(team.id)}"><header><span class="team-color-dot"></span><strong>${escapeHtml(team.name)}</strong><small>${faDigits(rows.length)} نفر</small></header><div class="team-roster-members">${rows.map(memberCard).join('')}</div></section>`;
    });
    const unassigned=list.filter(p=>!p.team_id);
    if(unassigned.length)groups.push(`<section class="team-roster team-roster-none" data-team-roster=""><header><span class="team-color-dot"></span><strong>بدون تیم</strong><small>${faDigits(unassigned.length)} نفر</small></header><div class="team-roster-members">${unassigned.map(memberCard).join('')}</div></section>`);
    memberGrid.innerHTML=groups.join('');
    const host=list.find(x=>x.room_role==='host');if(host)document.getElementById('hostName').textContent=host.display_name;
    const me=list.find(x=>Number(x.user_id)===userId);if(me&&participantRoles.includes(me.room_role))setReadyButton(Number(me.is_ready)===1);
    if(isHost&&hostMemberList){
      hostMemberList.innerHTML=list.filter(p=>Number(p.user_id)!==userId).map(p=>{
        const canWarn=participantRoles.includes(p.room_role)&&Number(p.is_ready)!==1&&roomStatus==='waiting';
        return `<div class="host-member-row"><div><img class="avatar avatar-xs" src="${escapeHtml(avatarSrc(p))}"><span><strong>${escapeHtml(p.display_name)}</strong><small>${escapeHtml(roleTitle(p.room_role))}${Number(p.is_ready)===1?' · آماده':' · آماده نیست'}</small></span></div><select data-role-target="${p.user_id}"><option value="player" ${p.room_role==='player'?'selected':''}>بازیکن</option><option value="judge" ${p.room_role==='judge'?'selected':''}>داور</option><option value="assistant" ${p.room_role==='assistant'?'selected':''}>دستیار</option><option value="spectator" ${p.room_role==='spectator'?'selected':''}>تماشاگر</option></select>${canWarn?`<button class="icon-btn warning" data-warn="${p.user_id}" title="اخطار آمادگی">!</button>`:''}<button class="icon-btn danger" data-kick="${p.user_id}" title="اخراج">×</button></div>`;
      }).join('');
    }
  };
  const stickerHtml=message=>{const m=String(message||'').match(/^\[\[sticker:([a-z0-9_-]+)\]\]$/i);if(!m)return null;const safe=['clap','fire','win','laugh','wow','think','heart','gg','oops','go','turn','trophy'];if(!safe.includes(m[1]))return null;return `<img class="chat-sticker" src="${window.OPG.baseUrl}/assets/stickers/${m[1]}.svg" alt="استیکر">`;};
  const renderMessages=list=>{if(!list?.length)return;for(const m of list){lastMessage=Math.max(lastMessage,Number(m.id));const body=stickerHtml(m.message)||`<p>${escapeHtml(m.message)}</p>`;messages.insertAdjacentHTML('beforeend',`<div class="chat-message ${Number(m.user_id)===userId?'mine':''}"><img class="avatar avatar-xs" src="${escapeHtml(avatarSrc(m))}"><div><span><strong>${escapeHtml(m.display_name)}</strong><small>${escapeHtml(roleTitle(m.room_role||'player'))}</small></span>${body}<time>${new Date(m.created_at.replace(' ','T')).toLocaleTimeString('fa-IR',{hour:'2-digit',minute:'2-digit'})}</time></div></div>`);}messages.scrollTop=messages.scrollHeight;if(list.some(m=>Number(m.user_id)!==userId))playSound('notify');};
  const renderEvents=list=>{if(!list?.length)return;for(const ev of list){lastEvent=Math.max(lastEvent,Number(ev.id));events.insertAdjacentHTML('afterbegin',`<div class="event-item"><i></i><span>${escapeHtml(ev.message)}</span><time>${new Date(ev.created_at.replace(' ','T')).toLocaleTimeString('fa-IR',{hour:'2-digit',minute:'2-digit'})}</time></div>`);if(String(ev.message).includes('اخطار'))playSound('warning');}while(events.children.length>10)events.lastElementChild.remove();};
  const renderRoleRequests=list=>{if(!roleRequestList)return;roleRequestList.innerHTML=list?.length?`<h4>درخواست‌های بازیکن شدن</h4>${list.map(r=>`<div class="role-request"><span>${escapeHtml(r.display_name)}</span><button class="btn btn-soft" data-request="${r.id}" data-accept="1">پذیرش</button><button class="btn btn-danger-outline" data-request="${r.id}" data-accept="0">رد</button></div>`).join('')}`:'';};
  const setConnected=ok=>{if(!conn)return;conn.classList.toggle('offline',!ok);conn.innerHTML=`<i></i>${ok?'متصل':'قطع ارتباط'}`;};

  function renderJudgePanel(game){
    if(!judgePlaceholder||!game?.can_control||!game?.active)return;
    const context={_session_id:game.session_id,_expected_revision:game.revision};
    judgePlaceholder.dataset.session=String(context._session_id);judgePlaceholder.dataset.revision=String(context._expected_revision);
    if(judgePlaceholder.contains(document.activeElement))return;
    const s=game.state||{},players=(window.__ROOM_MEMBERS||[]).filter(p=>participantRoles.includes(p.room_role));
    const options=players.map(p=>`<option value="${p.user_id}">${escapeHtml(p.display_name)} · ${faDigits(s.scores?.[String(p.user_id)]||0)}</option>`).join('');
    const winner=Number(s.manual_winner_user_id||0);
    judgePlaceholder.innerHTML=`<form id="judgeScoreForm" class="judge-form"><label>بازیکن<select name="target">${options}</select></label><label>تغییر امتیاز<input type="number" name="points" min="-100" max="100" value="5"></label><label class="span-2">دلیل اختیاری<input name="reason" maxlength="240" placeholder="مثلاً تصحیح پاسخ مورد تأیید"></label><button class="btn btn-soft span-2">اعمال تغییر امتیاز</button></form><div class="judge-winner"><label>برنده دستی<select id="judgeWinner"><option value="">بدون تغییر دستی</option>${players.map(p=>`<option value="${p.user_id}" ${winner===Number(p.user_id)?'selected':''}>${escapeHtml(p.display_name)}</option>`).join('')}</select></label><div class="button-row"><button class="btn btn-primary" id="setWinnerButton">ثبت برنده</button><button class="btn btn-danger-outline" id="clearWinnerButton">لغو برنده دستی</button></div></div>`;
    document.getElementById('judgeScoreForm')?.addEventListener('submit',e=>{e.preventDefault();const d=new FormData(e.currentTarget);judgeAction('adjust_score',{target:Number(d.get('target')),points:Number(d.get('points')),reason:d.get('reason')});});
    document.getElementById('setWinnerButton')?.addEventListener('click',()=>{const target=Number(document.getElementById('judgeWinner').value);if(!target)return toast('برنده را انتخاب کنید','error');judgeAction('set_winner',{target,reason:'انتخاب دستی میزبان/داور'});});
    document.getElementById('clearWinnerButton')?.addEventListener('click',()=>judgeAction('clear_winner',{}));
  }

  function formSnapshot() {
    const fields = new Map();
    for (const field of stage.querySelectorAll('input,textarea,select')) {
      const key = [field.form?.id, field.name || field.id || field.placeholder].join('/');
      fields.set(key, {value:field.value, focus:field===document.activeElement,
        start:field.selectionStart, end:field.selectionEnd});
    }
    return {scope:stage.dataset.draftScope, fields, focused:stage.contains(document.activeElement)};
  }

  function restoreSnapshot(snapshot) {
    if (stage.dataset.draftScope !== snapshot.scope) return;
    for (const field of stage.querySelectorAll('input,textarea,select')) {
      const key = [field.form?.id, field.name || field.id || field.placeholder].join('/');
      const item = snapshot.fields.get(key);
      if (!item || field.disabled) continue;
      if (field.options && !Array.from(field.options).some(option=>option.value===item.value)) continue;
      field.value = item.value;
      if (item.focus) {
        field.focus({preventScroll:true});
        if (item.start !== null) field.setSelectionRange(item.start,item.end);
      }
    }
  }

  function schedulePoll(delay){clearTimeout(pollTimer);if(!window.OPG_ROOM_POLL_STOPPED)pollTimer=setTimeout(pollAll,delay);}
  async function pollAll(){if(window.OPG_ROOM_POLL_STOPPED)return;if(polling)return schedulePoll(500);polling=true;const heartbeat=Date.now()-lastHeartbeat>=30000?1:0;try{const d=await apiFetch(`api/live_state.php?room_id=${roomId}&version=${version}&after_message=${lastMessage}&after_event=${lastEvent}&heartbeat=${heartbeat}`);if(heartbeat)lastHeartbeat=Date.now();setConnected(true);version=d.version;roomStatus=d.room.status;if(roomStatus==='closed'){window.OPG_ROOM_POLL_STOPPED=true;toast('این اتاق بسته شده است.','info');location.href=`${window.OPG.baseUrl}/dashboard.php`;return;}currentTeams=d.room.teams||currentTeams;window.__ROOM_TEAMS=currentTeams;
      const startButton=document.getElementById('startGameButton'),startHint=document.getElementById('waitingStartHint');
      if(startButton&&roomStatus==='waiting'){
        const eligible=Number(d.room.participant_count||0)>=Number(window.ROOM_BOOT.minPlayers||2);
        const canStart=Boolean(d.room.all_ready)&&eligible;
        startButton.disabled=!canStart;
        startButton.setAttribute('aria-disabled',canStart?'false':'true');
        if(startHint)startHint.textContent=canStart?'همه آماده‌اند؛ بازی را شروع کنید.':(!eligible?'تعداد بازیکنان برای شروع کافی نیست.':'در انتظار آماده‌شدن همه بازیکنان…');
      }const nowHost=Number(d.room.host_user_id)===userId;const liveRole=String(d.room.viewer_role||'');if(nowHost!==isHost || (initialRole==='judge')!==(liveRole==='judge') || (initialRole===null && liveRole==='judge')){location.reload();return;}if(d.members)renderMembers(d.members);else if(d.presence&&window.__ROOM_MEMBERS){let presenceChanged=false;for(const p of d.presence){const m=window.__ROOM_MEMBERS.find(x=>Number(x.user_id)===Number(p.user_id));if(m&&Number(m.is_connected??1)!==Number(p.is_connected)){m.is_connected=Number(p.is_connected);presenceChanged=true;}}if(presenceChanged)renderMembers(window.__ROOM_MEMBERS);}if(d.role_requests)renderRoleRequests(d.role_requests);renderMessages(d.messages);renderEvents(d.events);document.getElementById('roomLockBadge').textContent=Number(d.room.is_locked)?'قفل‌شده':'باز';
      const g=d.game;if(g?.server_time)window.GameClock?.sync?.(g.server_time);if(g?.active && !olderThanScreen(g)){const s=g.state||{};const renderKey=renderKeyFor(g);if(renderKey!==lastRenderKey){const prevPhase=lastPhase;const snap=formSnapshot();window.GameUI.render(stage,g,{roomId,userId,isHost:g.is_host,isJudge:g.is_judge,canControl:g.can_control,players:window.__ROOM_MEMBERS||[],action:gameAction});restoreSnapshot(snap);renderJudgePanel(g);lastRenderKey=renderKey;if(prevPhase&&prevPhase!==s.phase&&!snap.focused)stage.focus({preventScroll:true});}const nonce=Number(s.sound_nonce||0);if(nonce&&nonce!==lastSoundNonce){lastSoundNonce=nonce;playSound(s.sound_event||'round_start');}lastPhase=s.phase;}
      const sensitive=['playing','question','acting','guessing','voting','night','day_vote','writing','challenge','discussion'].includes(g?.state?.phase);let delay=Number(window.OPG.pollingInterval||1000);if(window.OPG.adaptivePolling&&!sensitive)delay=Number(window.OPG.slowPollingInterval||3000);if(document.hidden)delay=Math.max(delay,10000);schedulePoll(delay);
    }catch(e){setConnected(false);schedulePoll(document.hidden?15000:5000);}finally{polling=false;}}
  document.addEventListener('visibilitychange',()=>schedulePoll(document.hidden?10000:150));
  async function fetchInitialGameState(attempts=8){
    let lastError=null;
    for(let i=0;i<attempts;i++){
      try{
        const d=await apiFetch(`api/game_state.php?room_id=${roomId}&_=${Date.now()}`);
        const g=d.game;
        if(g?.active && !olderThanScreen(g)){
          window.GameUI.render(stage,g,{roomId,userId,isHost:g.is_host,isJudge:g.is_judge,canControl:g.can_control,players:window.__ROOM_MEMBERS||[],action:gameAction});
          renderJudgePanel(g);
          const s=g.state||{};
          lastRenderKey=renderKeyFor(g);
          lastPhase=s.phase||'';
          return g;
        }
      }catch(e){lastError=e;}
      await new Promise(resolve=>setTimeout(resolve,250+(i*150)));
    }
    throw lastError||new Error('مرحله نخست بازی از سرور دریافت نشد. صفحه را تازه‌سازی کنید.');
  }

  const roomPending=new Map();
  function roomAction(action,extra={}){
    const key=JSON.stringify([action,extra]);if(roomPending.has(key))return roomPending.get(key);
    const ids={ready:'readyButton',lock:'lockButton',pause:'pauseGameButton',close_room:'closeRoomButton'};
    const button=document.getElementById(ids[action]||'');const wasDisabled=button?.disabled;
    if(button){button.disabled=true;button.setAttribute('aria-busy','true');}
    const promise=performRoomAction(action,extra).finally(()=>{roomPending.delete(key);if(button){button.disabled=!!wasDisabled;button.removeAttribute('aria-busy');}});
    roomPending.set(key,promise);return promise;
  }
  async function performRoomAction(action,extra={}){try{const startButton=document.getElementById('startGameButton');if(action==='start'&&startButton){startButton.disabled=true;startButton.innerHTML='در حال شروع...';}const d=await apiFetch('api/room_action.php',{method:'POST',body:{room_id:roomId,action,...extra}});toast(d.message||'انجام شد','success');if(action==='leave'||action==='close_room'){window.OPG_ROOM_POLL_STOPPED=true;location.href=`${window.OPG.baseUrl}/dashboard.php`;return;}if(action==='restart_room'){window.OPG_ROOM_POLL_STOPPED=true;location.replace(`${window.OPG.baseUrl}/room.php?id=${roomId}`);return d;}if(action==='ready')playSound(extra.ready?'ready':'unready');if(action==='start'){roomStatus='playing';window.ROOM_BOOT.status='playing';playSound('game_start');if(d.game?.active){window.GameClock?.sync?.(d.game.server_time);window.GameUI.render(stage,d.game,{roomId,userId,isHost:d.game.is_host,isJudge:d.game.is_judge,canControl:d.game.can_control,players:window.__ROOM_MEMBERS||[],action:gameAction});renderJudgePanel(d.game);const s=d.game.state||{};lastRenderKey=renderKeyFor(d.game);lastPhase=s.phase||'';schedulePoll(250);return d;}stage.innerHTML='<div class="alert alert-error"><strong>مرحله نخست ساخته نشد.</strong><p>اتاق به‌صورت خودکار به حالت قابل بازیابی برمی‌گردد.</p><button class="btn btn-soft" type="button" data-reload-room>بازخوانی اتاق</button></div>';stage.querySelector('[data-reload-room]')?.addEventListener('click',()=>location.reload());window.OPGReportError?.({message:'Start API returned without active initial game state',source:'room.js/start',room_id:roomId});schedulePoll(250);return d;}else{await pollAll();}}catch(e){toast(e.message,'error');const startButton=document.getElementById('startGameButton');if(startButton){startButton.disabled=false;startButton.innerHTML='▶ شروع بازی';}throw e;}}
  async function sendIntent(path,action,payload){
    if(sending)return;
    sending=true;busy(true);
    try{
      const d=await intents.run(path,{room_id:roomId,action,payload});
      toast(d.message||'انجام شد','success');
      if(d.state?.active && !olderThanScreen(d.state)){
        window.GameClock?.sync?.(d.state.server_time);
        window.GameUI.render(stage,d.state,{roomId,userId,isHost:d.state.is_host,isJudge:d.state.is_judge,canControl:d.state.can_control,players:window.__ROOM_MEMBERS||[],action:gameAction});
        renderJudgePanel(d.state);lastRenderKey=renderKeyFor(d.state);
        const s=d.state.state||{},nonce=Number(s.sound_nonce||0);
        if(nonce&&nonce!==lastSoundNonce){lastSoundNonce=nonce;playSound(s.sound_event||'round_start');}
        lastPhase=s.phase||lastPhase;
      }
    }catch(e){toast(e.message,'error');schedulePoll(50);}
    finally{sending=false;busy(false);}
  }
  function gameAction(action,payload={}){return sendIntent('api/game_action.php',action,payload);}
  function judgeAction(action,payload={}){
    return sendIntent('api/judge_action.php',action,{...payload,_session_id:Number(judgePlaceholder.dataset.session),_expected_revision:Number(judgePlaceholder.dataset.revision)});
  }

  document.getElementById('teamPicker')?.addEventListener('click',e=>{const b=e.target.closest('[data-team]');if(!b||b.disabled)return;const team=b.dataset.team||null;roomAction('team',{team}).then(()=>{document.querySelectorAll('#teamPicker .team-button').forEach(x=>x.classList.toggle('active',x===b));const me=(window.__ROOM_MEMBERS||[]).find(x=>Number(x.user_id)===userId);if(me){me.team_id=team;me.is_ready=0;renderMembers(window.__ROOM_MEMBERS);}toast(team?`به ${teamTitle(team)} پیوستی.`:'از تیم خارج شدی.','success');}).catch(()=>{});});
  document.getElementById('teamNamesForm')?.addEventListener('submit',e=>{e.preventDefault();const names=[...new FormData(e.currentTarget).getAll('team_names[]')];roomAction('teams',{team_names:names}).then(()=>location.reload()).catch(()=>{});});
  document.getElementById('readyButton')?.addEventListener('click',e=>{const ready=e.currentTarget.dataset.ready!=='1';roomAction('ready',{ready}).then(()=>{setReadyButton(ready);if(ready)window.RoomMobile?.close?.();}).catch(()=>{});});
  document.getElementById('requestPlayerButton')?.addEventListener('click',()=>roomAction('request_player'));
  roleRequestList?.addEventListener('click',e=>{const b=e.target.closest('[data-request]');if(b)roomAction('role_request',{request_id:Number(b.dataset.request),accept:b.dataset.accept==='1'})});
  document.getElementById('leaveRoomButton')?.addEventListener('click',()=>{if(confirm('از این بازی خارج می‌شوید؟'))roomAction('leave')});
  document.getElementById('closeRoomButton')?.addEventListener('click',()=>{if(confirm('اتاق به‌طور کامل بسته شود؟ همه بازیکنان از این اتاق خارج می‌شوند و بازی جاری پایان می‌یابد.'))roomAction('close_room')});
  document.getElementById('startGameButton')?.addEventListener('click',()=>roomAction('start'));
  stage?.addEventListener('click',e=>{
    const b=e.target.closest('[data-summary-action]');if(!b)return;
    const action=b.dataset.summaryAction;
    if(action==='restart')roomAction('restart_room');
    else if(action==='dashboard')location.href=`${window.OPG.baseUrl}/dashboard.php`;
    else if(action==='room')location.href=`${window.OPG.baseUrl}/room.php?id=${roomId}`;
    else if(action==='share'){const text=b.dataset.shareText||'نتیجه بازی';if(navigator.share)navigator.share({title:'نتیجه بازی',text,url:location.href}).catch(()=>{});else navigator.clipboard?.writeText(`${text} ${location.href}`).then(()=>toast('نتیجه کپی شد','success'));}
  });
  document.getElementById('pauseGameButton')?.addEventListener('click',e=>{const paused=e.currentTarget.dataset.paused==='1';roomAction(paused?'resume':'pause').then(()=>location.reload()).catch(()=>{});});
  document.getElementById('lockButton')?.addEventListener('click',e=>{const b=e.currentTarget;const locked=b.dataset.locked!=='1';roomAction('lock',{locked}).then(()=>{b.dataset.locked=locked?'1':'0';b.textContent=locked?'باز کردن اتاق':'قفل اتاق';}).catch(()=>{});});
  document.getElementById('nextHostSelect')?.addEventListener('change',e=>e.target.value&&roomAction('next_host',{target:Number(e.target.value)}));
  hostMemberList?.addEventListener('change',e=>{if(e.target.matches('[data-role-target]'))roomAction('role',{target:Number(e.target.dataset.roleTarget),role:e.target.value})});
  hostMemberList?.addEventListener('click',e=>{const warn=e.target.closest('[data-warn]');if(warn){roomAction('warn_ready',{target:Number(warn.dataset.warn)});return;}const kick=e.target.closest('[data-kick]');if(kick&&confirm('این بازیکن اخراج شود؟'))roomAction('kick',{target:Number(kick.dataset.kick)})});
  document.getElementById('roomSettingsForm')?.addEventListener('submit',e=>{
    e.preventDefault();const fd=new FormData(e.currentTarget),settings={};
    for(const [k,v] of fd.entries()){if(k.endsWith('[]')){(settings[k.slice(0,-2)]??=[]).push(v);}else settings[k]=v;}
    e.currentTarget.querySelectorAll('input[type=checkbox]').forEach(x=>{if(x.name.endsWith('[]'))settings[x.name.slice(0,-2)]??=[];else if(!x.checked)settings[x.name]=0;});
    roomAction('settings',{settings}).then(()=>location.reload()).catch(()=>{});
  });
  document.getElementById('roomChatForm')?.addEventListener('submit',async e=>{e.preventDefault();const input=document.getElementById('roomChatInput'),message=input.value.trim();if(!message)return;try{await apiFetch('api/chat.php',{method:'POST',body:{room_id:roomId,message}});input.value='';await pollAll();}catch(err){toast(err.message,'error')}});
  const stickerToggle=document.getElementById('roomStickerToggle'),stickerPicker=document.getElementById('roomStickerPicker');
  stickerToggle?.addEventListener('click',()=>{const open=stickerPicker.hidden;stickerPicker.hidden=!open;stickerToggle.setAttribute('aria-expanded',open?'true':'false')});
  stickerPicker?.addEventListener('click',async e=>{const b=e.target.closest('[data-sticker]');if(!b)return;try{await apiFetch('api/chat.php',{method:'POST',body:{room_id:roomId,message:`[[sticker:${b.dataset.sticker}]]`}});stickerPicker.hidden=true;stickerToggle?.setAttribute('aria-expanded','false');await pollAll();}catch(err){toast(err.message,'error')}});

  try{
    const initial=window.ROOM_BOOT?.initialGame;
    if(initial?.active){
      window.GameUI.render(stage,initial,{roomId,userId,isHost:initial.is_host,isJudge:initial.is_judge,canControl:initial.can_control,players:window.__ROOM_MEMBERS||[],action:gameAction});
      renderJudgePanel(initial);const st=initial.state||{};lastPhase=st.phase||'';lastRenderKey=renderKeyFor(initial);
    } else if(window.ROOM_BOOT?.status!=='waiting' && !window.ROOM_BOOT?.initialGameError){
      window.OPGReportError?.({message:'Initial game state missing on active room',source:'room.js/bootstrap',room_id:roomId});
      stage.innerHTML='<div class="alert alert-warning"><strong>وضعیت بازی ناقص بود.</strong><p>سیستم در حال بازیابی اتاق است؛ چند لحظه بعد دوباره بررسی می‌شود.</p><button class="btn btn-soft" type="button" onclick="location.reload()">بازخوانی اتاق</button></div>';
    }
  }catch(e){
    const ref=`JS-${Date.now().toString(36)}-${Math.random().toString(36).slice(2,7)}`;
    window.OPGReportError?.({message:`${ref} ${e.message||String(e)}`,source:'room.js/initial-render',stack:e.stack||''});
    stage.innerHTML=`<div class="alert alert-error"><strong>نمایش مرحله بازی با خطا روبه‌رو شد.</strong><p>شناسه خطا: <code dir="ltr">${ref}</code></p><p>${escapeHtml(e.message||String(e))}</p><button class="btn btn-soft" onclick="location.reload()">تلاش دوباره</button></div>`;
  }
  schedulePoll(50);
})();


// v2.2.10 mobile room simplification: game stays visible; secondary content opens in one bottom drawer.
(()=>{
  const quick=document.getElementById('roomMobileQuick');
  const backdrop=document.getElementById('roomMobileBackdrop');
  const panels=[...document.querySelectorAll('[data-room-panel]')];
  const isMobile=()=>matchMedia('(max-width:760px)').matches;
  const moved=[];
  const drawer=document.createElement('section');
  drawer.className='room-mobile-drawer';drawer.hidden=true;drawer.setAttribute('role','dialog');drawer.setAttribute('aria-modal','true');drawer.setAttribute('aria-label','جزئیات بازی');
  drawer.innerHTML='<header><strong id="roomDrawerTitle">جزئیات</strong><button type="button" class="mobile-drawer-close" aria-label="بستن">×</button></header><div class="room-mobile-drawer-content"></div>';
  document.body.appendChild(drawer);
  const content=drawer.querySelector('.room-mobile-drawer-content');
  const title=drawer.querySelector('#roomDrawerTitle');
  const restore=()=>{while(moved.length){const x=moved.pop();x.placeholder.parentNode?.insertBefore(x.panel,x.placeholder);x.placeholder.remove();x.panel.classList.remove('mobile-drawer-open');}};
  const close=()=>{
    restore();drawer.hidden=true;
    quick?.querySelectorAll('[data-room-drawer]').forEach(b=>b.classList.remove('active'));
    if(backdrop){backdrop.hidden=true;backdrop.classList.remove('show');}
    document.body.classList.remove('room-drawer-active');
  };
  const labels={members:'بازیکنان',chat:'چت بازی',tools:'مدیریت اتاق',judge:'داوری'};
  const open=name=>{
    if(!isMobile())return;
    close();
    const targets=panels.filter(p=>p.dataset.roomPanel===name);
    if(!targets.length)return;
    title.textContent=labels[name]||'جزئیات';
    targets.forEach(p=>{const ph=document.createComment('room-panel-placeholder');p.parentNode.insertBefore(ph,p);moved.push({panel:p,placeholder:ph});p.classList.add('mobile-drawer-open');content.appendChild(p);});
    const b=quick?.querySelector(`[data-room-drawer="${name}"]`);b?.classList.add('active');
    drawer.hidden=false;
    if(backdrop){backdrop.hidden=false;requestAnimationFrame(()=>backdrop.classList.add('show'));}
    document.body.classList.add('room-drawer-active');
    content.scrollTop=0;drawer.querySelector('.mobile-drawer-close')?.focus();
  };
  window.RoomMobile={open,close};
  quick?.addEventListener('click',e=>{const b=e.target.closest('[data-room-drawer]');if(b)open(b.dataset.roomDrawer)});
  drawer.querySelector('.mobile-drawer-close')?.addEventListener('click',close);
  backdrop?.addEventListener('click',close);
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!drawer.hidden)close()});
  matchMedia('(min-width:761px)').addEventListener?.('change',ev=>{if(ev.matches)close()});
  try{
    const game=(window.ROOM_BOOT&&ROOM_BOOT.game)||'room',key=`opg-guide-${game}-v3`;
    if(!localStorage.getItem(key)){
      const wrap=document.createElement('div');wrap.className='quick-guide';wrap.setAttribute('role','dialog');wrap.setAttribute('aria-modal','true');wrap.setAttribute('aria-label','راهنمای سریع بازی');
      const roleHint=document.getElementById('roomApp')?.dataset.host==='1'?' دکمه «مدیریت» فقط برای میزبان نمایش داده می‌شود.':'';
      wrap.innerHTML=`<div class="quick-guide-card"><button class="quick-guide-close" aria-label="بستن">×</button><span class="badge">راهنمای سریع</span><h2>بازی ساده‌تر شده</h2><ol><li>مرحله اصلی بازی همیشه روی صفحه می‌ماند.</li><li>بازیکنان و چت فقط وقتی لازم باشد از پایین باز می‌شوند.</li><li>بعد از زدن «آماده‌ام» خودکار به صفحه اصلی بازی برمی‌گردی.${roleHint}</li></ol><button class="btn btn-primary btn-block quick-guide-ok">متوجه شدم</button></div>`;
      document.body.appendChild(wrap);const done=()=>{localStorage.setItem(key,'1');wrap.remove()};wrap.querySelector('.quick-guide-close').onclick=done;wrap.querySelector('.quick-guide-ok').onclick=done;wrap.querySelector('.quick-guide-ok').focus();
    }
  }catch{}
})();


// v2.2.14 compact room information on mobile.
(()=>{
  const toggle=document.getElementById('roomInfoToggle'),panel=document.getElementById('roomInfoPanel');if(!toggle||!panel)return;
  const mobile=()=>matchMedia('(max-width:760px)').matches;
  const set=open=>{panel.classList.toggle('is-open',open||!mobile());toggle.setAttribute('aria-expanded',open?'true':'false');toggle.classList.toggle('is-open',open);};
  set(false);toggle.addEventListener('click',()=>set(toggle.getAttribute('aria-expanded')!=='true'));
  matchMedia('(max-width:760px)').addEventListener?.('change',ev=>set(!ev.matches));
})();
(()=>{const btn=document.getElementById('inviteQrButton'),dlg=document.getElementById('inviteQrDialog'),canvas=document.getElementById('inviteQrCanvas'),close=document.getElementById('inviteQrClose');if(!btn||!dlg||!canvas||!window.OPGQRCode)return;const hide=()=>{dlg.hidden=true;btn.focus()};btn.addEventListener('click',()=>{canvas.innerHTML=OPGQRCode.svg(btn.dataset.qrValue||location.href);dlg.hidden=false;close?.focus()});close?.addEventListener('click',hide);dlg.addEventListener('click',e=>{if(e.target===dlg)hide()});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!dlg.hidden)hide()})})();

// Stop background activity immediately after membership is revoked.
window.addEventListener('opg:api-error', function(e){
 const msg=String(e.detail?.message||'');
 if(msg.includes('عضو این بازی نیستید')){window.OPG_ROOM_POLL_STOPPED=true;setTimeout(()=>location.href='dashboard.php?notice=left-room',400);}
});
