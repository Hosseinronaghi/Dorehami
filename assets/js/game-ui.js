window.GameUI=(()=>{
  const h=window.escapeHtml;
  const fd=n=>window.faDigits(n);
  const scoreBoard=(state,players=[])=>{const names={};players.forEach(p=>names[p.user_id]=p.display_name);const rows=Object.entries(state.scores||{}).sort((a,b)=>b[1]-a[1]).map(([id,s],i,all)=>`<div class="score-row"><b>${fd(all.findIndex(row=>Number(row[1])===Number(s))+1)}</b><span>${h(names[id]||`بازیکن ${id}`)}</span><strong>${fd(s)}</strong></div>`).join('');return `<aside class="game-scoreboard"><h3>جدول امتیاز</h3>${rows||'<p class="muted">هنوز امتیازی ثبت نشده است.</p>'}</aside>`};
  const timer=(deadline,audio=false)=>deadline?`<span class="game-timer" data-deadline="${deadline}" data-countdown-audio="${audio?'1':'0'}">⏱ ${fd(Math.max(0,deadline-Math.floor(window.GameClock?.nowSeconds?.() ?? Date.now()/1000)))}</span>`:'';
  const actionButton=(label,action,payload={},cls='btn btn-primary')=>`<button class="${cls}" data-game-action="${h(action)}" data-payload='${h(JSON.stringify(payload))}'>${label}</button>`;
  const playerOptions=(players,predicate=()=>true)=>players.filter(p=>['host','assistant','player'].includes(p.room_role)&&predicate(p)).map(p=>`<option value="${p.user_id}">${h(p.display_name)}</option>`).join('');
  const artwork = {
    name_family:'name-family', spy:'spy', dowr:'dowr', pantomime:'pantomime', truth_dare:'truth-dare',
    mafia:'mafia', twenty_questions:'twenty', lip_reading:'lip-reading', complete_sentence:'complete',
    guess_image:'guess-image', guess_movie:'guess-movie', guess_song:'guess-song', quiz:'quiz'
  };
  function progress(game,s){
    if(game==='mafia')return [s.alive?.length, (s.alive?.length||0)+(s.dead?.length||0), 'بازیکنان زنده'];
    if(game==='twenty_questions')return [s.questions?.length,s.max_questions,'سؤال‌های پاسخ‌داده‌شده'];
    if(s.max_turns)return [s.turn_no,s.max_turns,'نوبت'];
    return [s.round_no,s.max_rounds,'دور'];
  }
  function shell(title, sub, body, state, ctx, extra=''){
    const [value,max,label]=progress(ctx.game,state);
    const meter=max>0?`<progress aria-label="${label}" value="${Number(value)||0}" max="${Number(max)}"></progress>`:'';
    const icon=artwork[ctx.game];
    return `<div class="game-shell">
      <div class="game-shell-head">
        <img class="stage-mark" alt="" src="${h(window.OPG?.baseUrl||'')}/assets/icons/games/${icon}.svg">
        <div><h2>${h(title)}</h2><span>${h(sub)}</span></div>
        ${timer(state.deadline||0,!!state.countdown_audio)}
      </div>${meter}
      ${state.manual_winner_user_id?'<div class="alert alert-warning">برنده را میزبان یا داور تعیین کرده است.</div>':''}
      <div class="game-shell-grid"><div class="game-panel">${body}</div>${scoreBoard(state,ctx.players||[])}</div>
      ${extra}
      ${state.rules?`<details class="game-rules"><summary>قوانین بازی</summary><p>${h(state.rules).replace(/\n/g,'<br>')}</p></details>`:''}
      ${ctx.canControl?'<div class="game-danger-zone"><button class="btn btn-danger-outline" data-game-action="finish_game" data-payload="{}">پایان بازی و ثبت رکوردها</button></div>':''}
    </div>`;
  }

  const renderNameFamily=(s,c)=>{
    let body='';
    if(s.phase==='between')body=`<div class="game-center"><div class="round-badge">دور ${fd((s.round_no||0)+1)} از ${fd(s.max_rounds)}</div><h3>برای حرف بعدی آماده‌اید؟</h3>${c.canControl?`${actionButton('شروع با حرف تصادفی','start_round')}<div class="inline-form"><input id="nfLetter" maxlength="2" placeholder="یا حرف دلخواه"><button class="btn btn-soft" data-special="nf-letter">شروع</button></div>`:'<p>میزبان دور بعد را شروع می‌کند.</p>'}</div>`;
    else if(s.phase==='playing'){
      const mine=s.submissions?.[String(c.userId)]||{};const saved=Object.keys(mine).length>0;body=`<div class="letter-hero"><span>حرف این دور</span><strong>${h(s.letter)}</strong></div>${s.first_finisher?`<div class="alert alert-warning">یک بازیکن «تمام کردم» را زده است؛ فرصت اضافه در حال شمارش است.</div>`:''}<form id="nfForm" class="answer-grid">${s.categories.map(cat=>`<label><span>${h(cat)}</span><input name="${h(cat)}" value="${h(mine[cat]||'')}" placeholder="با حرف ${h(s.letter)}..."></label>`).join('')}<button class="btn btn-primary span-2">ذخیره پاسخ‌ها</button></form><div class="button-row">${s.finish_enabled&&saved&&!s.first_finisher?actionButton('سالارم تموم کردم!','finish_signal',{},'btn btn-finish-signal'):''}${c.canControl?actionButton('پایان و محاسبه امتیاز','finish_round',{},'btn btn-danger-outline'):''}</div>`;
    }else if(s.phase==='review'){const names={};(c.players||[]).forEach(p=>names[p.user_id]=p.display_name);body=`${s.validation_pending?'<p role="status">امتیازهای اولیه ثبت شده‌اند؛ کمک‌داوری در صف است. تغییر دستی داور اولویت دارد.</p>':''}<div class="nf-review">${Object.entries(s.round_scores||{}).map(([id,x])=>`<article class="nf-review-player"><header><strong>${h(names[id]||`بازیکن ${id}`)}</strong><b>${fd(x.total)} امتیاز</b></header><div class="nf-breakdown">${Object.entries(x.breakdown||{}).map(([cat,pts])=>`<div><span>${h(cat)}</span><em>${fd(pts)}</em>${c.canControl?`<div class="score-choice">${[0,5,10].map(n=>actionButton(fd(n),'adjust_round_score',{target:Number(id),category:cat,points:n},`mini-score ${Number(pts)===n?'active':''}`)).join('')}</div>`:''}</div>`).join('')}</div></article>`).join('')}</div>${c.canControl?actionButton((s.round_no>=s.max_rounds?'پایان بازی':'دور بعد'),'next_round'):''}`;}
    else body='<div class="game-center"><h3>بازی پایان یافت</h3><p>رکوردها ذخیره شدند.</p></div>';
    return shell('اسم و فامیل',`دور ${fd(s.round_no||0)}`,body,s,c);
  };

  const renderSpy=(s,c)=>{
    let body='';const role=s.private_role==='spy'?'جاسوس':s.private_role==='spectator'?'تماشاگر':'بازیکن عادی';const eligible=new Set((s.eligible_vote_ids||[]).map(Number));const voteOptions=playerOptions(c.players||[],p=>Number(p.user_id)!==Number(c.userId)&&(!eligible.size||eligible.has(Number(p.user_id))));
    if(s.phase==='between')body=`<div class="game-center"><h3>دور جدید جاسوس</h3><p>نقش‌ها و کلمه به‌صورت مخفی نمایش داده می‌شوند.</p>${c.canControl?actionButton('تقسیم نقش‌ها','start_round'):''}</div>`;
    else if(s.phase==='roles')body=`<div class="secret-card ${s.private_role==='spy'?'danger':''}"><span>نقش مخفی شما</span><h3>${role}</h3><p>${s.private_role==='spectator'?'نقش‌ها برای بازیکنان نمایش داده می‌شوند.':s.private_role==='spy'?'کلمه را نمی‌دانی؛ از گفت‌وگوها آن را پیدا کن.':`کلمه: <strong>${h(s.private_word)}</strong>`}</p></div>${(c.canControl||c.userId===Number(s.game_master))?actionButton('شروع گفت‌وگو','start_discussion'):''}`;
    else if(s.phase==='discussion')body=`<div class="secret-inline"><span>نقش: <b>${role}</b></span>${s.private_word?`<span>کلمه: <b>${h(s.private_word)}</b></span>`:''}</div><p class="game-instruction">سؤال بپرسید، پاسخ بدهید و جاسوس را شناسایی کنید.</p>${s.private_role==='spy'?`<form id="spyGuessForm" class="inline-form"><input placeholder="حدس کلمه"><button class="btn btn-primary">حدس نهایی</button></form>`:''}${(c.canControl||c.userId===Number(s.game_master))?actionButton('شروع رأی‌گیری','start_vote',{},'btn btn-soft'):''}`;
    else if(s.phase==='voting')body=`<form id="spyVoteForm" class="vote-list"><select>${voteOptions}</select><button class="btn btn-primary" ${s.viewer_voted||!voteOptions?'disabled':''}>${s.viewer_voted?'رأی ثبت شد':'ثبت رأی'}</button></form>${eligible.size?'<p class="muted">این دور فقط بین نامزدهای مساوی است.</p>':''}<p class="muted">${fd(s.vote_count||0)} رأی ثبت شده است.</p>${(c.canControl||c.userId===Number(s.game_master))?actionButton('محاسبه رأی‌ها','resolve_vote'):''}`;
    else if(s.phase==='result')body=`<div class="game-center"><h3>${s.winner==='none'?'این دور بدون رأی معتبر و بدون برنده پایان یافت':s.winner==='spies'?'جاسوس برنده شد':'بازیکنان برنده شدند'}</h3><p>کلمه این دور: <strong>${h(s.private_word||s.word)}</strong></p>${c.canControl?actionButton(s.round_no>=s.max_rounds?'پایان بازی':'دور بعد','next_round'):''}</div>`;
    else body='<div class="game-center"><h3>بازی پایان یافت</h3></div>';
    return shell('جاسوس',`دور ${fd(s.round_no||0)} از ${fd(s.max_rounds)}`,body,s,c);
  };

  const renderDowr=(s,c)=>{
    const performer=(c.players||[]).find(p=>Number(p.user_id)===Number(s.performer));
    const guesser=(c.players||[]).find(p=>Number(p.user_id)===Number(s.guesser));
    const teamNames={};(window.__ROOM_TEAMS||[]).forEach?.(t=>teamNames[t.id]=t.name);
    const teamScore=()=>{const rank=new Map((s.result_ranking||[]).map(x=>[String(x.id),x]));return Object.entries(s.team_scores||{}).map(([id,score])=>{const r=rank.get(String(id));const time=r?` · ${fd(r.time)} ثانیه`:'';return `<div class="score-row"><span>${h(teamNames[id]||id.replace('team_','تیم '))}</span><strong>${fd(score)}${time}</strong></div>`}).join('')};
    let body='';
    if(s.phase==='between') body=`<div class="game-center"><div class="round-badge">دور ${fd(Math.min(s.max_rounds||1,Math.floor((s.turn_no||0)/Math.max(1,s.players_per_round||1))+1))} از ${fd(s.max_rounds||1)} · نوبت ${fd((s.turn_no||0)+1)} از ${fd(s.max_turns)}</div><h3>برای نوبت بعد آماده‌اید؟</h3><p>${s.mode==='team'?'فقط حدس‌زن تیم فعال واژه را نمی‌بیند.':'فقط توضیح‌دهنده واژه را می‌بیند و بقیه حدس می‌زنند.'}</p>${c.canControl?actionButton('شروع نوبت','start_turn'):''}</div>`;
    else if(s.phase==='playing'){
      const isPerformer=Number(c.userId)===Number(s.performer);
      const isGuesser=Number(c.userId)===Number(s.guesser);
      const canMarkCorrect=isPerformer;
      const canManageTurn=isPerformer||c.canControl;
      const roleHint=isPerformer
        ? `<div class="secret-word">${h(s.word||'')}</div><small class="muted">${s.mode==='team'?`این واژه را برای ${h(guesser?.display_name||'هم‌تیمی')} توضیح بده.`:'این واژه را بدون گفتن خود کلمه برای بقیه توضیح بده.'}</small>`
        : s.mode==='individual'
          ? `<div class="alert alert-info"><strong>واژه برای شما مخفی است.</strong><p>${h(performer?.display_name||'بازیکن')} توضیح می‌دهد؛ پاسخ را شفاهی حدس بزنید.</p></div>`
          : isGuesser
            ? `<div class="alert alert-info"><strong>نوبت تیم شماست.</strong><p>${h(performer?.display_name||'هم‌تیمی شما')} توضیح می‌دهد؛ واژه برای شما مخفی است و باید آن را حدس بزنید.</p></div>`
            : `<div class="secret-word">${h(s.word||'')}</div><small class="muted">شما تماشاگر این نوبت هستید؛ فقط ${h(guesser?.display_name||'حدس‌زن')} واژه را نمی‌بیند.</small>`;
      body=`<div class="performer-card"><span>توضیح‌دهنده</span><h3>${h(performer?.display_name||'بازیکن')}</h3>${guesser?`<p>حدس‌زن: <strong>${h(guesser.display_name)}</strong></p>`:''}${s.active_team?`<p>تیم فعال: <strong>${h(teamNames[s.active_team]||s.active_team)}</strong></p>`:''}${roleHint}</div><div class="dowr-live-stats"><span>نوبت ${fd(s.turn_no||1)} از ${fd(s.max_turns||1)}</span><span>یک واژه برای این تیم</span></div>${(canMarkCorrect||canManageTurn)?`<div class="button-row dowr-actions">${canMarkCorrect?actionButton('درست ✓','correct',{},'btn btn-primary'):''}${canManageTurn?actionButton('رد کردن','pass',{},'btn btn-soft'):''}${canManageTurn?actionButton('پایان نوبت','end_turn',{},'btn btn-danger-outline'):''}</div>`:''}`;
    } else if(s.phase==='result') body=`<div class="game-center"><h3>نوبت تمام شد</h3><p>${fd(s.turn_correct||0)} پاسخ درست · ${fd(s.turn_passed||0)} رد شده</p>${c.canControl?actionButton('نوبت بعد','start_turn'):''}</div>`;
    else body='<div class="game-center"><h3>بازی دور پایان یافت</h3><p>امتیازها و رکوردها ذخیره شدند.</p></div>';
    const extra=s.mode==='team'?`<div class="game-team-scoreboard"><h3>امتیاز تیم‌ها</h3>${teamScore()}</div>`:'';
    if(s.waiting_team){body+=`<p role="status">در انتظار بازگشت اعضای ${h(teamNames[s.waiting_team]||s.waiting_team)}؛ نوبت‌های ردشده با زمان کامل در نتیجه حساب می‌شوند.</p>${c.canControl?actionButton('رد نوبت تیم‌های غایب و ادامه','start_turn',{skip_absent:true},'btn btn-soft'):''}`;}
    return shell('دور',`نوبت ${fd(s.turn_no||0)} از ${fd(s.max_turns||0)}`,body,s,c,extra);
  };

  const renderPantomime=(s,c)=>{
    const performer=(c.players||[]).find(p=>Number(p.user_id)===Number(s.performer));const performerTeam=String(s.teams?.[String(s.performer)]||'');const correctOptions=playerOptions(c.players||[],p=>Number(p.user_id)!==Number(s.performer)&&(s.mode!=='team'||String(s.teams?.[String(p.user_id)]||'')===performerTeam));let body='';
    if(s.phase==='between')body=`<div class="game-center"><h3>نوبت بعدی</h3><p>اجراکننده کلمه را فقط روی دستگاه خودش می‌بیند.</p>${c.canControl?actionButton('شروع نوبت','start_turn'):''}</div>`;
    else if(s.phase==='acting')body=`<div class="performer-card"><span>اجراکننده</span><h3>${h(performer?.display_name||'بازیکن')}</h3>${Number(c.userId)===Number(s.performer)?`<div class="secret-word">${h(s.word)}</div>`:'<p>کلمه از دیگران مخفی است.</p>'}</div>${Number(c.userId)!==Number(s.performer)&&(s.mode!=='team'||s.teams?.[c.userId]===performerTeam)?`<form id="simpleGuessForm" class="inline-form"><input placeholder="حدس کلمه"><button class="btn btn-primary">ارسال حدس</button></form>`:''}${c.canControl?`<form id="pantomimeCorrectForm" class="inline-form"><select>${correctOptions}</select><button class="btn btn-soft" ${correctOptions?'':'disabled'}>ثبت حدس درست شفاهی</button></form>${actionButton('رد کردن کلمه','pass',{},'btn btn-danger-outline')}`:''}`;
    else if(s.phase==='result')body=`<div class="game-center"><h3>کلمه: ${h(s.word)}</h3>${c.canControl?actionButton('نوبت بعد','start_turn'):''}</div>`;
    else body='<div class="game-center"><h3>پانتومیم پایان یافت</h3></div>';
    return shell('پانتومیم',`نوبت ${fd(s.turn_no||0)} از ${fd(s.max_turns)}`,body,s,c);
  };

  const renderTruth=(s,c)=>{
    let body='';const p=(c.players||[]).find(x=>Number(x.user_id)===Number(s.current_player));
    if(['ready','result'].includes(s.phase))body=`<div class="wheel-wrap"><div class="wheel ${s.phase==='ready'?'idle':''}"><span>حقیقت</span><span>جرأت</span></div><h3>${s.phase==='result'?'برای انتخاب بعدی آماده‌اید؟':'نوع چالش را انتخاب کنید'}</h3>${c.canControl?`<div class="button-row">${actionButton('حقیقت','spin',{type:'truth'},'btn btn-primary')}${actionButton('جرأت','spin',{type:'dare'},'btn btn-primary')}${actionButton('شانسی','spin',{},'btn btn-soft')}</div>`:''}</div>`;
    else if(s.phase==='challenge')body=`<div class="challenge-card"><span>${s.type==='truth'?'حقیقت':'جرأت'} برای ${h(p?.display_name||'بازیکن')}</span><h3>${h(s.challenge)}</h3></div>${(Number(c.userId)===Number(s.current_player)||c.canControl)?`<div class="button-row">${actionButton('انجام شد','complete')}${actionButton('رد می‌کنم','skip',{},'btn btn-danger-outline')}</div>`:''}`;
    else body='<div class="game-center"><h3>بازی پایان یافت</h3></div>';
    return shell('جرأت و حقیقت',`نوبت ${fd(s.turn_no||0)}`,body,s,c);
  };

  const roleFa={mafia:'مافیا',doctor:'دکتر',detective:'کارآگاه',citizen:'شهروند',sniper:'تک‌تیرانداز',bodyguard:'محافظ'};
  const renderMafia=(s,c)=>{
    const alive=new Set((s.alive||[]).map(Number));const mafiaIds=new Set((s.private_mafia_ids||[]).map(Number));const allAlive=(c.players||[]).filter(p=>alive.has(Number(p.user_id)));const nightTargets=allAlive.filter(p=>s.private_role==='doctor'||(Number(p.user_id)!==Number(c.userId)&&(s.private_role!=='mafia'||!mafiaIds.has(Number(p.user_id))))).map(p=>`<option value="${p.user_id}">${h(p.display_name)}</option>`).join('');const voteTargets=allAlive.filter(p=>Number(p.user_id)!==Number(c.userId)).map(p=>`<option value="${p.user_id}">${h(p.display_name)}</option>`).join('');const targets=allAlive.map(p=>`<option value="${p.user_id}">${h(p.display_name)}</option>`).join('');let body='';
    if(s.phase==='roles')body=`<div class="secret-card navy"><span>نقش شما</span><h3>${h(roleFa[s.private_role]||s.private_role)}</h3><p>نقش خود را مخفی نگه دارید.</p></div>${c.canControl?actionButton('شروع شب اول','advance'):''}`;
    else if(s.phase==='night'){const investigations=(s.private_investigations||[]).map(x=>{const p=(c.players||[]).find(v=>Number(v.user_id)===Number(x.target));return `<li>${h(p?.display_name||'بازیکن')}: ${x.result==='mafia'?'مافیا':'غیرمافیا'}</li>`}).join('');body=`<div class="night-scene"><h3>شب ${fd(s.day)}</h3><p>اقدام نقش‌های شبانه به‌صورت مخفی ثبت می‌شود.</p></div>${investigations?`<div class="hint-card"><strong>نتیجه استعلام‌های شما</strong><ul>${investigations}</ul></div>`:''}${alive.has(Number(c.userId))&&['mafia','doctor','detective','sniper','bodyguard'].includes(s.private_role)?`<form id="mafiaNightForm" class="inline-form"><select>${nightTargets}</select><button class="btn btn-primary">ثبت اقدام</button></form>`:''}${c.canControl?actionButton('پایان شب','resolve_night'):''}`;}
    else if(s.phase==='night_result')body=`<div class="game-center"><h3>${h(s.last_event)}</h3>${c.canControl?actionButton('شروع روز','advance'):''}</div>`;
    else if(s.phase==='day')body=`<div class="day-scene"><h3>روز ${fd(s.day)}</h3><p>گفت‌وگو کنید و به رفتارها دقت کنید.</p></div>${c.canControl?actionButton(s.vote_mode==='manual'?'ثبت نتیجه توسط گرداننده':'شروع رأی‌گیری','advance'):''}`;
    else if(s.phase==='day_vote')body=`${alive.has(Number(c.userId))?`<form id="mafiaVoteForm" class="inline-form"><select>${voteTargets}</select><button class="btn btn-primary" ${s.viewer_day_voted?'disabled':''}>${s.viewer_day_voted?'رأی ثبت شد':'ثبت رأی'}</button></form>`:'<p class="muted">بازیکنان حذف‌شده در رأی‌گیری شرکت نمی‌کنند.</p>'}<p class="muted">${fd(s.day_vote_count||0)} رأی ثبت شده است.</p>${c.canControl?actionButton('محاسبه رأی‌ها','resolve_day'):''}`;
    else if(s.phase==='day_manual')body=c.canControl?`<div class="game-instruction">نتیجه رأی‌گیری حضوری یا گفت‌وگوی گروه را ثبت کنید.</div><form id="mafiaManualForm" class="inline-form"><select><option value="0">کسی حذف نشد</option>${targets}</select><button class="btn btn-primary">ثبت نتیجه</button></form>`:'<div class="game-center"><h3>گرداننده در حال ثبت نتیجه است</h3></div>';
    else if(s.phase==='day_result')body=`<div class="game-center"><h3>${h(s.last_event)}</h3>${c.canControl?actionButton('شروع شب بعد','advance'):''}</div>`;
    else body=`<div class="game-center"><h3>${s.winner==='mafia'?'مافیا برنده شد':s.winner==='citizens'?'شهروندان برنده شدند':'بازی پایان یافت'}</h3></div>`;
    return shell('مافیا',`روز ${fd(s.day||0)} · ${roleFa[s.private_role]||'تماشاگر'}`,body,s,c,`<div class="alive-strip"><span>بازیکنان زنده: ${fd((s.alive||[]).length)}</span><span>حذف‌شده: ${fd((s.dead||[]).length)}</span></div>`);
  };

  const renderTwenty=(s,c)=>{let body='';
    if(s.phase==='setup')body=Number(c.userId)===Number(s.chooser)?`<form id="twentyWordForm" class="form-stack"><label>کلمه مخفی<input name="secret" required></label><label>راهنمای اختیاری<input name="hint"></label><button class="btn btn-primary">ثبت و شروع</button></form>`:`<div class="game-center"><h3>طراح در حال انتخاب کلمه است</h3></div>`;
    else if(s.phase==='questions')body=`${s.hint?`<div class="hint-card">راهنما: ${h(s.hint)}</div>`:''}<div class="qa-list">${(s.questions||[]).map((q,i)=>`<div><b>${fd(i+1)}.</b><span>${h(q.text)}</span><strong>${q.answer==='yes'?'بله':q.answer==='no'?'خیر':'شاید'}</strong></div>`).join('')}</div>${s.pending_question?`<div class="pending-question">${h(s.pending_question.text)}${s.pending_question.is_own?'<small>سؤال شما در حال پاسخ است.</small>':''}${Number(c.userId)===Number(s.chooser)?`<div>${actionButton('بله','answer',{answer:'yes'},'btn btn-soft')}${actionButton('خیر','answer',{answer:'no'},'btn btn-soft')}${actionButton('شاید','answer',{answer:'maybe'},'btn btn-soft')}</div>`:''}</div>`:''}${Number(c.userId)!==Number(s.chooser)?`<form id="twentyAskForm" class="inline-form"><input placeholder="سؤال بله/خیر" ${s.viewer_has_queued_question?'disabled':''}><button class="btn btn-primary" ${s.viewer_has_queued_question?'disabled':''}>${s.viewer_has_queued_question?'در صف انتظار':'پرسیدن'}</button></form><form id="twentyGuessForm" class="inline-form"><input placeholder="حدس نهایی"><button class="btn btn-soft">حدس (${fd(s.viewer_guess_attempts||0)}/۳)</button></form>`:''}<p class="muted">${fd(s.queued_question_count||0)} سؤال در صف است.</p>`;
    else if(s.phase==='result')body=`<div class="game-center"><h3>کلمه: ${h(s.secret)}</h3>${c.canControl?actionButton('دور بعد','next_round'):''}</div>`;
    else body='<div class="game-center"><h3>بازی پایان یافت</h3></div>';
    return shell('بیست سؤال',`سؤال ${fd((s.questions||[]).length)} از ${fd(s.max_questions)}`,body,s,c);
  };

  const renderLip=(s,c)=>{const p=(c.players||[]).find(x=>Number(x.user_id)===Number(s.performer));let body='';
    if(s.phase==='between')body=`<div class="game-center"><h3>نوبت بعدی لب‌خوانی</h3>${c.canControl?actionButton('شروع نوبت','start_turn'):''}</div>`;
    else if(s.phase==='guessing'){const options=playerOptions(c.players||[],x=>Number(x.user_id)!==Number(s.performer));body=`<div class="performer-card"><span>اجراکننده</span><h3>${h(p?.display_name||'بازیکن')}</h3>${Number(c.userId)===Number(s.performer)?`<div class="secret-word">${h(s.phrase)}</div>`:'<p>صدا ممنوع؛ فقط لب‌خوانی!</p>'}</div>${Number(c.userId)!==Number(s.performer)?`<form id="simpleGuessForm" class="inline-form"><input placeholder="حدس جمله"><button class="btn btn-primary">ارسال (${fd(s.viewer_attempts||0)}/۵)</button></form>`:''}${c.canControl?`<form id="lipCorrectForm" class="inline-form"><select>${options}</select><button class="btn btn-soft" ${options?'':'disabled'}>تأیید پاسخ شفاهی</button></form>${actionButton('رد کردن جمله','pass',{},'btn btn-danger-outline')}`:''}`;}
    else if(s.phase==='result')body=`<div class="game-center"><h3>${h(s.phrase)}</h3>${c.canControl?actionButton('نوبت بعد','start_turn'):''}</div>`;else body='<div class="game-center"><h3>بازی پایان یافت</h3></div>';
    return shell('لب‌خوانی',`نوبت ${fd(s.turn_no||0)}`,body,s,c);
  };

  const renderComplete=(s,c)=>{let body='';
    if(s.phase==='between')body=`<div class="game-center"><h3>جمله بعدی آماده است</h3>${c.canControl?actionButton('شروع دور','start_round'):''}</div>`;
    else if(s.phase==='writing')body=`<div class="prompt-card">${h(s.prompt)}</div><form id="sentenceForm" class="form-stack"><textarea maxlength="240" placeholder="ادامه جمله را بنویس...">${h(s.submissions?.[String(c.userId)]||'')}</textarea><button class="btn btn-primary">ثبت پاسخ</button></form>${c.canControl?actionButton('شروع رأی‌گیری','start_vote',{},'btn btn-soft'):''}`;
    else if(s.phase==='voting')body=`<div class="submission-cards">${(s.anonymous_submissions||[]).map(item=>item.is_own?`<div class="my-submission">پاسخ شما: ${h(item.text)}</div>`:`<button data-game-action="vote" data-payload='${h(JSON.stringify({token:item.token}))}' ${s.viewer_voted?'disabled':''}>${h(item.text)}</button>`).join('')}</div>${s.viewer_voted?'<p class="muted">رأی شما ثبت شد.</p>':''}${c.canControl?actionButton('محاسبه نتیجه','resolve'):''}`;
    else if(s.phase==='result')body=`<div class="game-center"><h3>${s.winning_submission?`پاسخ برنده: ${h(s.winning_submission)}`:s.round_outcome==='not_enough_submissions'?'پاسخ کافی ثبت نشد':s.is_tie?'رأی‌ها مساوی شد':'این دور برنده قطعی نداشت'}</h3><div class="submission-results">${(s.round_results||[]).map(x=>`<div class="${x.is_winner?'winner':''}"><span>${h(x.text)}${x.is_own?' (پاسخ شما)':''}</span><strong>${fd(x.votes)} رأی</strong></div>`).join('')}</div>${c.canControl?actionButton(s.round_no>=s.max_rounds?'پایان بازی':'دور بعد','start_round'):''}</div>`;else body='<div class="game-center"><h3>بازی پایان یافت</h3></div>';
    return shell('جمله را کامل کن',`دور ${fd(s.round_no||0)} از ${fd(s.max_rounds)}`,body,s,c);
  };

  const renderMedia=(s,c,game)=>{let body='';const titles={guess_image:'حدس تصویر',guess_song:'حدس آهنگ',guess_movie:'حدس فیلم'};
    if(s.phase==='between')body=`<div class="game-center"><h3>مرحله بعدی آماده است</h3>${c.canControl?actionButton('نمایش نشانه','start_round'):''}</div>`;
    else if(s.phase==='guessing'){
      let media='';const x=s.content||{};
      if(x.clue_type==='image')media=`<img class="guess-media-image" src="${h(window.OPG.baseUrl+'/'+x.media_path)}" alt="تصویر بازی">`;
      else if(x.clue_type==='audio')media=`<audio class="guess-audio" controls autoplay src="${h(window.OPG.baseUrl+'/'+x.media_path)}"></audio>`;
      else media=`<div class="movie-clue ${x.clue_type==='emoji'?'emoji':''}">${h(x.clue||'')}</div>`;
      const goal=game==='guess_song'?({title:'نام آهنگ',artist:'نام خواننده',either:'نام آهنگ یا خواننده'}[s.answer_mode]||'نام آهنگ'):game==='guess_movie'?'نام فیلم':'پاسخ تصویر';
      body=`<figure class="clue-frame">${media}<figcaption>${goal}</figcaption></figure><form id="simpleGuessForm" class="inline-form"><input placeholder="پاسخ شما"><button class="btn btn-primary">ارسال حدس</button></form>${c.canControl?actionButton('نمایش پاسخ','reveal',{},'btn btn-danger-outline'):''}`;
    }else if(s.phase==='result')body=`<div class="game-center"><h3>پاسخ: ${h(s.answer)}</h3>${game==='guess_song'&&s.content?.artist?`<p>خواننده: <strong>${h(s.content.artist)}</strong></p>`:''}${c.canControl?actionButton('مرحله بعد','start_round'):''}</div>`;else body='<div class="game-center"><h3>بازی پایان یافت</h3></div>';
    return shell(titles[game],`مرحله ${fd(s.round_no||0)} از ${fd(s.max_rounds)}`,body,s,c);
  };

  const renderQuiz=(s,c)=>{let body='';
    if(s.phase==='between')body=`<div class="game-center"><h3>سؤال بعدی</h3>${c.canControl?actionButton('نمایش سؤال','start_question'):''}</div>`;
    else if(s.phase==='question')body=`<div class="quiz-question"><h3>${h(s.question)}</h3><div class="quiz-options">${Object.entries(s.options||{}).map(([k,v])=>`<button data-game-action="answer" data-payload='${h(JSON.stringify({option:k}))}' ${s.viewer_answer!=null?'disabled':''} class="${String(s.viewer_answer)===k?'selected':''}"><b>${h(k.toUpperCase())}</b><span>${h(v)}</span></button>`).join('')}</div></div>${s.viewer_answer!=null?'<p class="muted">پاسخ شما ثبت شد.</p>':''}${c.canControl?actionButton('نمایش پاسخ','reveal',{},'btn btn-soft'):''}`;
    else if(s.phase==='result')body=`<div class="game-center"><h3>پاسخ درست: ${h(s.options?.[s.correct]||s.correct)}</h3><div class="quiz-result-counts">${Object.entries(s.options||{}).map(([key,label])=>`<div class="${key===s.correct?'correct':''}"><span>${h(label)}</span><strong>${fd(s.option_counts?.[key]||0)} انتخاب</strong></div>`).join('')}</div>${c.canControl?actionButton('سؤال بعدی','start_question'):''}</div>`;else body='<div class="game-center"><h3>کوییز پایان یافت</h3></div>';
    return shell('کوییز',`سؤال ${fd(s.round_no||0)} از ${fd(s.max_rounds)}`,body,s,c);
  };


  const gameSummary=(s,c,game)=>{
    const players=c.players||[],names={};players.forEach(p=>names[String(p.user_id)]=p.display_name);
    let scores=Object.entries(s.scores||{}).map(([id,score])=>({id:Number(id),score:Number(score||0),name:names[id]||`بازیکن ${id}`})).sort((a,b)=>b.score-a.score);
    const teamNames={};(window.__ROOM_TEAMS||[]).forEach?.(t=>teamNames[t.id]=t.name);
    const teams=Object.entries(s.team_scores||{}).map(([id,score])=>({id,name:teamNames[id]||id,score:Number(score||0)})).sort((a,b)=>b.score-a.score);
    const dowrRanking=game==='dowr'&&Array.isArray(s.result_ranking)?s.result_ranking:[];
    if(game==='dowr'&&dowrRanking.length&&dowrRanking[0].type==='player'){const rankIndex=new Map(dowrRanking.map((row,index)=>[Number(row.id),index]));scores=scores.sort((a,b)=>(rankIndex.get(a.id)??9999)-(rankIndex.get(b.id)??9999));}
    const manual=Number(s.manual_winner_user_id||0);
    const winners=manual ? scores.filter(x=>x.id===manual) :
      game==='mafia' && (!s.winner || s.winner==='manual') ? [] :
      dowrRanking.length ? scores.filter(x=>dowrRanking.some(r=>r.rank===1 && r.type==='player' && Number(r.id)===x.id)) :
      scores.filter(x=>x.score===scores[0].score);
    const best=winners.length?{name:winners.map(x=>x.name).join('، '),score:winners[0].score}:null;
    const caption=manual?'برنده به انتخاب داور':winners.length>1?'برندگان مشترک':'برنده';
    const topTeams=manual ? [] : dowrRanking.length ?
      teams.filter(t=>dowrRanking.some(r=>r.rank===1 && r.type==='team' && String(r.id)===t.id)) :
      teams.filter(t=>t.score===teams[0].score);
    const winnerTeam=topTeams.length?{name:topTeams.map(t=>t.name).join('، '),score:topTeams[0].score}:null;
    function standing(list,team){
      return list.map(x=>{
        const rank=list.findIndex(row=>row.score===x.score)+1;
        const order=dowrRanking.find(r=>r.type===(team?'team':'player') && String(r.id)===String(x.id));
        const position=manual ? (x.id===manual ? 1 : Math.max(2,rank)) : order?.rank||rank;
        return `<div class="summary-score-row ${team?'team':''}"><b>${fd(position)}</b><span>${h(x.name)}</span><strong>${fd(x.score)}</strong></div>`;
      }).join('');
    }
    const rows=standing(scores,false);
    const teamRows=standing(teams,true);
    const dowrStats=game==='dowr'?(()=>{const hist=s.history||[];const correct={};hist.forEach(x=>{const p=String(x.performer||0);if(x.result==='correct')correct[p]=(correct[p]||0)+1;});const top=Object.entries(correct).sort((a,b)=>b[1]-a[1])[0];const first=dowrRanking[0];const ranking=dowrRanking.map(r=>`<div class="summary-score-row team"><b>${fd(r.rank)}</b><span>${h(r.type==='team'?(teamNames[String(r.id)]||String(r.id)):(names[String(r.id)]||`بازیکن ${r.id}`))}</span><strong>${fd(r.time)} ثانیه · ${fd(r.correct)} درست · ${fd(r.passes)} رد</strong></div>`).join('');return `<div class="summary-highlights"><div><span>معیار اول نتیجه</span><strong>کمترین زمان</strong></div><div><span>زمان تیم/بازیکن اول</span><strong>${first?fd(first.time)+' ثانیه':'—'}</strong></div><div><span>بیشترین جواب درست</span><strong>${top?h(names[top[0]]||'—'):'—'}${top?` · ${fd(top[1])}`:''}</strong></div></div>${ranking?`<section class="summary-section"><h3>رتبه‌بندی دور بر اساس زمان</h3>${ranking}</section>`:''}`})():'';
    const shareText=winnerTeam?`تیم برنده: ${winnerTeam.name}`:best?`${caption}: ${best.name}`:'بازی بدون برنده پایان یافت';
    return `<div class="game-summary"><div class="summary-confetti">🎉</div><h2>خسته نباشید، بازی تموم شد!</h2><p>نتیجه نهایی ثبت شد. می‌توانید امتیازها را ببینید یا دوباره بازی کنید.</p>${!best&&!winnerTeam?'<p>برنده‌ای تعیین نشد.</p>':''}<div class="summary-hero-grid">${winnerTeam?`<article><span>🏆 تیم برنده</span><strong>${h(winnerTeam.name)}</strong><small>${fd(winnerTeam.score)} امتیاز</small></article>`:''}${best?`<article><span>${caption}</span><strong>${h(best.name)}</strong><small>${fd(best.score)} امتیاز</small></article>`:''}</div>${dowrStats}${teamRows?`<section class="summary-section"><h3>امتیاز تیم‌ها</h3>${teamRows}</section>`:''}<section class="summary-section"><h3>امتیاز بازیکنان</h3>${rows||'<p class="muted">امتیازی ثبت نشده است.</p>'}</section><div class="summary-actions">${c.isHost?'<button class="btn btn-primary" data-summary-action="restart">بازی دوباره</button>':''}<button class="btn btn-soft" data-summary-action="room">بازگشت به اتاق</button><button class="btn btn-ghost" data-summary-action="dashboard">پیشخوان</button><button class="btn btn-ghost" data-summary-action="share" data-share-text="${h(shareText)}">اشتراک نتیجه</button></div></div>`;
  };

  const activeTimers=new Set();
  function bind(root,ctx){
    root.querySelectorAll('[data-game-action]').forEach(btn=>btn.addEventListener('click',()=>{if(btn.dataset.gameAction==='finish_game'&&!confirm('بازی پایان یابد و رکوردها ثبت شوند؟'))return;ctx.action(btn.dataset.gameAction,JSON.parse(btn.dataset.payload||'{}'));}));
    root.querySelector('[data-special="nf-letter"]')?.addEventListener('click',()=>ctx.action('start_round',{letter:root.querySelector('#nfLetter').value}));
    root.querySelector('#nfForm')?.addEventListener('submit',e=>{e.preventDefault();const answers={};new FormData(e.currentTarget).forEach((v,k)=>answers[k]=v);ctx.action('submit',{answers})});
    root.querySelector('#spyGuessForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('spy_guess',{guess:e.currentTarget.querySelector('input').value})});
    root.querySelector('#spyVoteForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('vote',{target:Number(e.currentTarget.querySelector('select').value)})});
    root.querySelectorAll('#simpleGuessForm').forEach(f=>f.addEventListener('submit',e=>{e.preventDefault();ctx.action('guess',{guess:f.querySelector('input').value})}));
    root.querySelector('#pantomimeCorrectForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('mark_correct',{target:Number(e.currentTarget.querySelector('select').value)})});
    root.querySelector('#lipCorrectForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('mark_correct',{target:Number(e.currentTarget.querySelector('select').value)})});
    root.querySelector('#mafiaNightForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('night_action',{target:Number(e.currentTarget.querySelector('select').value)})});
    root.querySelector('#mafiaVoteForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('day_vote',{target:Number(e.currentTarget.querySelector('select').value)})});
    root.querySelector('#mafiaManualForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('manual_eliminate',{target:Number(e.currentTarget.querySelector('select').value)})});
    root.querySelector('#twentyWordForm')?.addEventListener('submit',e=>{e.preventDefault();const d=new FormData(e.currentTarget);ctx.action('set_word',{secret:d.get('secret'),hint:d.get('hint')})});
    root.querySelector('#twentyAskForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('ask',{question:e.currentTarget.querySelector('input').value})});
    root.querySelector('#twentyGuessForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('guess',{guess:e.currentTarget.querySelector('input').value})});
    root.querySelector('#sentenceForm')?.addEventListener('submit',e=>{e.preventDefault();ctx.action('submit',{text:e.currentTarget.querySelector('textarea').value})});
    root.querySelectorAll('[data-deadline]').forEach(el=>{let last=null;const tick=()=>{const left=Math.max(0,Number(el.dataset.deadline)-Math.floor(window.GameClock?.nowSeconds?.() ?? Date.now()/1000));el.textContent=`⏱ ${fd(left)}`;if(el.dataset.countdownAudio==='1'&&left>0&&left<=10&&left!==last){window.GameSound?.play?.('tick',left<=5?.58:.34);}last=left;};tick();const id=setInterval(tick,1000);activeTimers.add(id)});
  }

  function render(root,gameState,ctx){
    for(const id of activeTimers)clearInterval(id);activeTimers.clear();
    const s=gameState.state||{},game=gameState.game;ctx.players=ctx.players||window.__ROOM_MEMBERS||[];
    const send=ctx.action;
    ctx={...ctx,game,action:(action,payload={})=>send(action,{...payload,_session_id:gameState.session_id,_expected_revision:gameState.revision,_action_scope:gameState.action_scope,turn_no:s.turn_no,qid:s.pending_question?.qid})};
    let html=s.phase==='finished'?gameSummary(s,ctx,game):({name_family:renderNameFamily,spy:renderSpy,dowr:renderDowr,pantomime:renderPantomime,truth_dare:renderTruth,mafia:renderMafia,twenty_questions:renderTwenty,lip_reading:renderLip,complete_sentence:renderComplete,quiz:renderQuiz}[game]||((s,c)=>renderMedia(s,c,game)))(s,ctx);
    const paused=gameState.status==='paused';if(paused)html='<div class="game-paused-banner" role="status"><strong>بازی متوقف است</strong><span>تایمر فریز شده؛ میزبان یا داور می‌تواند ادامه دهد.</span></div>'+html;
    root.classList.remove('is-waiting');root.classList.toggle('is-paused',paused);const scope=[gameState.session_id,game,s.phase,s.round_no,s.turn_no,s.day].join('/');
    const audio=root.dataset?.draftScope===scope ? root.querySelector('audio.guess-audio') : null;
    const resumeAudio=audio && !audio.paused && !audio.ended;
    if(root.dataset){root.dataset.draftScope=scope;root.dataset.phase=s.phase;}
    root.innerHTML=html;
    const replacement=root.querySelector('audio.guess-audio');
    if(audio && replacement && audio.src===replacement.src){
      replacement.replaceWith(audio);
      if(resumeAudio && !paused)audio.play().catch(()=>{});
    }
    bind(root,ctx);
    if(gameState.member_role==='spectator'){
      root.querySelectorAll('form,[data-game-action]').forEach(node=>node.remove());
    }
    if(s.viewer_investigated)root.querySelector('#mafiaNightForm')?.replaceWith('استعلام این شب ثبت شد.');
    const limit=game==='twenty_questions'?3:5;
    const used=Number(game==='twenty_questions'?s.viewer_guess_attempts:s.viewer_attempts)||0;
    const guesses=root.querySelector('#simpleGuessForm, #twentyGuessForm');
    if(guesses){
      if(used>=limit)guesses.replaceWith('فرصت‌های حدس شما تمام شد.');
      else guesses.querySelector('button').textContent=`حدس · ${fd(limit-used)} فرصت`;
    }
    if(paused)root.querySelectorAll('button,input,textarea,select').forEach(el=>el.disabled=true);
  }
  return {render};
})();
