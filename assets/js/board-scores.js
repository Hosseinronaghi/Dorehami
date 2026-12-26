'use strict';

(() => {
    const engine=TableScores;
    const root=document.getElementById('tabletop');
    const view=document.getElementById('ttView');
    const notice=document.getElementById('ttNotice');
    const modal=document.getElementById('ttSecret');
    const key=`opg.tables.v1.${window.OPG.baseUrl}.${window.OPG.userId||'guest'}`;
    const teams=['قرمز','آبی'];
    const reasons={stop:'توقف یا تکمیل',neutral:'بی‌طرف',opponent:'کارت حریف',assassin:'قاتل',time:'پایان زمان',invalid:'سرنخ نامعتبر',penalty:'سرنخ نامعتبر و پوشاندن یک کارت حریف'};
    const fa=value=>window.escapeHtml(window.faDigits(value));
    const esc=window.escapeHtml;
    const stamp=new Intl.DateTimeFormat('fa-IR',{dateStyle:'medium',timeStyle:'short'});
    let sessions=[],raw=null,session=null,mode='catan',timer=null,pending=null;
    const title=kind=>kind==='codes'?'کدنیمز':'کاتان';
    const labels=g=>g.kind==='codes'?teams:g.names;
    const options=(pairs,current)=>Array.from(pairs).map(([k,v])=>
        `<option value="${esc(k)}" ${String(k)===String(current)?'selected':''}>${esc(v)}</option>`).join('');
    const values=(min,max)=>Array.from({length:max-min+1},(_,i)=>[i+min,fa(i+min)]);
    const select=(label,name,pairs,current)=>`<label>${label}<select name="${name}">${options(pairs,current)}</select></label>`;
    const button=(key,label,primary=false)=>`<button type="button" data-do="${key}" class="btn ${primary?'btn-primary':'btn-soft'}">${label}</button>`;
    const submit=label=>`<button type="submit" class="btn btn-primary">${label}</button>`;
    function flash(message=''){
        notice.textContent=message;
        if(message)notice.scrollIntoView({block:'nearest'});
    }
    function load(){
        raw=localStorage.getItem(key);
        const data=JSON.parse(raw??'[]');
        if(!Array.isArray(data))throw new Error('تاریخچهٔ مرورگر خوانده نشد.');
        sessions=data;
    }
    function persist(next){
        const updated=[next,...sessions.filter(item=>item.id!==next.id)];
        const encoded=JSON.stringify(updated);
        if(raw!==localStorage.getItem(key))throw new Error('در برگهٔ دیگری تغییری ثبت شده است. صفحه را تازه کنید.');
        localStorage.setItem(key,encoded);
        raw=encoded;
        sessions=updated;
        session=next;
    }
    function save(next,message){
        persist(next);
        show(next.kind,next);
        flash(message);
    }
    function start(record){
        save({...record,id:crypto.randomUUID?.()||String(Date.now()),created:Date.now()},'جلسه ذخیره شد.');
    }
    function history(){
        return `<section class="tt-box"><h2>تاریخچهٔ رومیزی</h2>
            ${sessions.map((g,i)=>`<article><strong>${title(g.kind)} · ${stamp.format(g.created)}</strong>
            <p>${esc(g.names?.join('، ')||g.teams.map(team=>team.names.join('، ')).join(' / '))}</p>
            <p>${g.winner===null?'در جریان':'برنده · '+esc(labels(g)[g.winner])} · ${fa(g.log.length)} نوبت</p>
            ${button('open-'+i,'مشاهده و ادامه')}</article>`).join('')||'<p>هنوز جلسه‌ای ثبت نشده است.</p>'}
            </section>`;
    }
    function setup(kind){
        const prior=sessions.find(g=>g.kind===kind&&g.winner===null);
        const resume=prior?`<div class="tt-box tt-row"><span>${stamp.format(prior.created)} · ${fa(prior.log.length)} نوبت</span>
            ${button('open-'+sessions.indexOf(prior),'ادامهٔ آخرین جلسه')}</div>`:'';
        if(kind==='catan')return resume+`<form id="newCatan" class="tt-box">
            <h2>میز تازهٔ کاتان</h2>
            <div class="tt-fields">${select('تعداد بازیکنان','count',values(3,6),4)}
            ${select('هدف پیروزی','goal',values(5,15),10)}</div>
            <div id="players">${Object.entries(engine.colors).map(([color],i)=>`<div class="tt-fields" ${i>3?'hidden':''}>
            <label>نام بازیکن ${fa(i+1)}<input name="player${i}" maxlength="40" autocomplete="off" ${i<=3?'required':'disabled'}></label>
            ${select('رنگ مهره','color'+i,Object.entries(engine.colors),color)}</div>`).join('')}</div>
            <label class="tt-tick"><input type="checkbox" name="dice" checked> تاس مجازی</label>
            <p>هر نفر با دو روستا شروع می‌کند. طول جاده را مطابق چیدمان واقعی اصلاح کنید.</p>
            ${submit('شروع کاتان')}</form>`;
        return resume+`<form id="newCodes" class="tt-box">
            <h2>تیم‌های کدنیمز</h2>
            <p>نام هر نفر را در یک خط بنویسید یا با ویرگول جدا کنید.</p>
            <div class="tt-fields">${teams.map((team,i)=>`<section class="tt-team team-${i}">
            <label>اعضای تیم ${team}<textarea name="members${i}" rows="3" required maxlength="800"></textarea></label>
            ${select('سرگروه '+team,'captain'+i,[],0)}</section>`).join('')}</div>
            <div class="tt-fields">${select('تیم شروع‌کننده','starter',teams.entries(),0)}
            ${select('تعداد برد لازم','goal',values(1,10),1)}
            <label>زمان هر نوبت به ثانیه<input name="seconds" inputmode="numeric" value="۶۰" required></label></div>
            <p>برای بازی بدون زمان، صفر بگذارید.</p>${submit('شروع کدنیمز')}</form>`;
    }
    function splitNames(text){return text.split(/[\n،,]/).map(name=>name.trim()).filter(Boolean);}
    function logView(g){
        const rows=g.log.map((row,i)=>{
            if(g.kind==='codes'){
                return `<li>نوبت ${fa(i+1)} · دست ${fa(row.gameNo)} · ${teams[row.team]} · ${esc(row.clue)||'—'} (${row.amount==='free'?'نامحدود':fa(row.amount)}) ·
                    ${fa(row.correct)} درست · ${reasons[row.end]} · قرمز ${fa(row.found[0])}، آبی ${fa(row.found[1])}
                    ${row.won!==null?' · برد '+teams[row.won]:''}</li>`;
            }
            return `<li><details><summary>نوبت ${fa(i+1)} · ${esc(g.names[row.player])} ${row.dice?' · تاس '+fa(row.dice.join(' و ')):''}</summary>
                ${row.settlements.map((x,j)=>`<p>${esc(g.names[j])} · ${fa(engine.points(row,j))} امتیاز ·
                ${fa(x.villages)} روستا، ${fa(x.cities)} شهر، مسیر ${fa(x.road)} و ${fa(x.knights)} شوالیه
                ${row.longest===j?' · طولانی‌ترین جاده':''}${row.army===j?' · بزرگ‌ترین ارتش':''}</p>`).join('')}
                </details></li>`;
        });
        return `<section class="tt-box"><h3>نوبت‌های ثبت‌شده</h3>${rows.length ?
            button('undo','برگرداندن آخرین نوبت')+`<ol reversed>${rows.reverse().join('')}</ol>`:'هنوز نوبتی ثبت نشده است.'}</section>`;
    }
    function catanView(g){
        const live=g.winner===null;
        const last=g.log.at(-1);
        const dice=g.diceEnabled && live ? `<div class="tt-row">${button('dice','ریختن تاس‌ها')}
            <output id="dice" aria-live="polite">${diceLabel(g.dice)}</output></div>`:'';
        return `<form id="catanTurn" class="tt-box">
            <h2>کاتان · هدف ${fa(g.goal)} امتیاز</h2>
            ${live?select('صاحب این نوبت','active',g.names.map((name,i)=>[i,name]),g.active):''}
            ${dice}
            <p>موجودی فعلی را وارد کنید. برای ارتقا، یک روستا کم و یک شهر اضافه کنید. طول مسیر پیوسته را از روی میز بخوانید.</p>
            <div class="tt-fields settlements">${g.names.map((name,i)=>{
                const row=g.settlements[i];
                return `<section class="tt-player piece-${esc(g.pieces[i])}">
                    <div class="tt-row"><strong>${esc(name)} · ${engine.colors[g.pieces[i]]}</strong>
                    <b id="points${i}">${fa(engine.points(g,i))} امتیاز</b></div>
                    <div class="tt-counts">${[['villages','روستا',5],['cities','شهر',4],['road','طول جاده',15],['knights','شوالیه',g.names.length>4?20:14]].map(([key,title,max])=>
                        live?select(title,key+i,values(0,max),row[key]):`<span>${title} ${fa(row[key])}</span>`).join('')}</div>
                    <small id="awards${i}">${awards(g,i)}</small>
                    ${live?button('secret-'+i,'کارت‌های پنهان '+esc(name)):''}
                    </section>`;
            }).join('')}</div>
            ${live?submit('ثبت نوبت کاتان'):''}
            ${live&&last?button('claim','اعلام برد پنهان '+esc(g.names[last.player])):''}</form>`;
    }
    function awards(g,i){
        return [g.longest===i?'طولانی‌ترین جاده ‌+۲':'',g.army===i?'بزرگ‌ترین ارتش ‌+۲':''].filter(Boolean).join(' · ');
    }
    function diceLabel(pair){
        if(!pair)return '';
        const sum=pair[0]+pair[1];
        return fa(pair.join(' + ')+' = '+sum)+(sum===7?' · راهزن':'');
    }
    function die(){
        const byte=new Uint8Array(1);
        do {crypto.getRandomValues(byte);} while(byte[0]>=252);
        return 1+byte[0]%6;
    }
    function readCatan(form){
        const data=new FormData(form);
        const rows=session.names.map((_,i)=>Object.fromEntries(
            ['villages','cities','road','knights'].map(k=>[k,data.get(k+i)])));
        return engine.recordCatan(session,rows,data.get('active'));
    }
    function codesView(g){
        const active=g.active;
        const live=g.winner===null;
        const first=!g.log.length || g.log.at(-1).gameNo!==g.gameNo;
        return `<section class="tt-box">
            <h2>دست ${fa(g.gameNo)} · هدف ${fa(g.goal)} برد</h2>
            <div class="tt-fields">${g.teams.map((team,i)=>`<section class="tt-team team-${i}">
                <div class="tt-row"><strong>${teams[i]}</strong><span>${fa(g.wins[i])} برد</span></div>
                <b>${fa(engine.left(g,i))} مأمور باقی‌مانده</b>
                <progress max="${i===g.starter?9:8}" value="${esc(g.found[i])}" aria-label="پیشرفت ${teams[i]}"></progress>
                <p>سرگروه · ${esc(team.names[team.captain])}</p>
                <p>${esc(team.names.filter((_,j)=>j!==team.captain).join('، '))}</p>
                </section>`).join('')}</div>
            ${live&&first?`<details><summary>تطبیق با کلید و سرگروه‌های این دست</summary><form id="lineup">
                ${select('تیم آغازگر','starter',teams.entries(),g.starter)}
                ${g.teams.map((team,i)=>select('سرگروه '+teams[i],'captain'+i,team.names.entries(),team.captain)).join('')}
                ${submit('ثبت ترکیب')}</form></details>`:''}
            ${live?`<form id="codeTurn"><h3>نوبت ${teams[active]} · ${esc(g.teams[active].names[g.teams[active].captain])}</h3>
            ${g.seconds?`<div class="tt-row"><output id="clock" role="timer"></output>${button('timer',g.clock?.end?'مکث':'شروع زمان')}${button('reset','از ابتدا')}</div>`:''}
            <div class="tt-fields"><label>سرنخ<input name="clue" maxlength="60" autocomplete="off"></label>
            ${select('عدد سرنخ','amount',[...values(0,9),['free','نامحدود']],1)}
            ${select('حدس درست خودی','correct',values(0,engine.left(g,active)),0)}
            ${select('علت پایان نوبت','end',Object.entries(reasons),'stop')}</div>
            ${submit('ثبت نوبت کدنیمز')}</form>`:''}</section>`;
    }
    function remaining(g){
        if(g.clock?.end)return Math.max(0,Math.ceil((g.clock.end-Date.now())/1000));
        return g.clock?.remaining??g.seconds;
    }
    function syncClock(){
        clearInterval(timer);
        const out=view.querySelector('#clock');
        if(!out)return;
        function tick(){
            const seconds=remaining(session);
            out.textContent=seconds?fa(seconds)+' ثانیه':'زمان تمام شد';
            if(!seconds)clearInterval(timer);
        }
        timer=setInterval(tick,500);
        tick();
    }
    function show(kind,g=null){
        session=g;
        mode=kind;
        flash();
        root.dataset.kind=kind;
        root.querySelectorAll('.tt-games button').forEach(el=>el.setAttribute('aria-pressed',String(el.dataset.show===kind)));
        if(!g) view.innerHTML=kind==='history'?history():setup(kind);
        else {
            const result=g.winner===null?'':`<section class="tt-box tt-win"><h2>برنده · ${esc(labels(g)[g.winner])}</h2>
                ${g.kind==='catan'?fa(engine.points(g,g.winner)+(g.revealed||0))+' امتیاز با '+fa(g.revealed||0)+' کارت پیروزی':fa(g.wins.join(' به '))+' · قرمز و آبی'}</section>`;
            view.innerHTML=`<div class="tt-row">${button('new','جلسهٔ جدید')}<span>${stamp.format(g.created)}</span></div>`+
                result+(kind==='codes'?codesView(g):catanView(g))+logView(g);
        }
        syncClock();
    }
    async function secretKey(password,salt){
        const material=await crypto.subtle.importKey('raw',new TextEncoder().encode(password),'PBKDF2',false,['deriveKey']);
        return crypto.subtle.deriveKey({name:'PBKDF2',hash:'SHA-256',iterations:600000,salt},material,
            {name:'AES-GCM',length:256},false,['encrypt','decrypt']);
    }
    function secretDialog(i,claim){
        if(!crypto.subtle)throw new Error('برای نگهداری رمزدار کارت‌ها، صفحه را با HTTPS باز کنید.');
        const g=session;
        const record=g.privateCards[i];
        if(claim&&!record)throw new Error('ابتدا کارت‌های پنهان این بازیکن را ثبت کنید.');
        modal.innerHTML=`<h2 id="secretTitle">${esc(g.names[i])} · ${claim?'اعلام برد':'کارت‌های پنهان'}</h2>
            <p>گوشی را به صاحب کارت‌ها بدهید. ${record?'رمز همین بازیکن را وارد کنید.':'برای این جلسه رمز شخصی بسازید. رمز گم‌شده قابل بازیابی نیست.'}</p>
            <form id="unlock"><label>رمز شخصی<input type="password" minlength="6" autocomplete="off" required></label>
            ${record?'':'<label>تکرار رمز<input type="password" minlength="6" autocomplete="off" required></label>'}
            ${submit(record?'باز کردن':'تعیین رمز')}</form>
            <p role="alert"></p>${button('close','بستن')}`;
        modal.showModal();
        const info=modal.querySelector('[role=alert]');
        const unlock=modal.querySelector('form');
        const aad=new TextEncoder().encode(g.id+'/'+i);
        unlock.onsubmit=async e=>{
            e.preventDefault();
            const password=unlock.elements[0].value;
            if(!record&&password!==unlock.elements[1].value){info.textContent='تکرار رمز یکسان نیست.';return;}
            unlock.querySelector('button').disabled=true;
            try{
                const salt=record?new Uint8Array(record.salt):crypto.getRandomValues(new Uint8Array(16));
                const key=await secretKey(password,salt);
                const count=record?new Uint8Array(await crypto.subtle.decrypt({name:'AES-GCM',iv:new Uint8Array(record.iv),additionalData:aad},key,new Uint8Array(record.data)))[0]:0;
                if(!modal.open||!unlock.isConnected)return;
                info.textContent='';
                unlock.innerHTML=claim?`<p>${fa(count)} کارت امتیاز · با تأیید، نتیجه آشکار می‌شود.</p>${submit('تأیید برد')}`:
                    select('کارت‌های پیروزی','number',values(0,5),count)+submit('ذخیره و پنهان کردن');
                unlock.onsubmit=async event=>{
                    event.preventDefault();
                    unlock.querySelector('button').disabled=true;
                    try{
                        if(claim){
                            save(engine.claim(g,i,count),'برد ثبت شد.');
                        }else{
                            const iv=crypto.getRandomValues(new Uint8Array(12));
                            const value=Number(unlock.elements.number.value);
                            const data=new Uint8Array(await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:aad},key,new Uint8Array([value])));
                            if(!modal.open||!unlock.isConnected)return;
                            persist({...g,privateCards:{...g.privateCards,[i]:{salt:[...salt],iv:[...iv],data:[...data]}}});
                        }
                        modal.close();
                    }catch(error){info.textContent=error.message;unlock.querySelector('button').disabled=false;}
                };
            }catch{info.textContent='رمز درست نیست یا داده خوانده نشد.';unlock.querySelector('button').disabled=false;}
        };
    }
    modal.addEventListener('close',()=>modal.replaceChildren());
    document.addEventListener('visibilitychange',()=>{if(document.hidden&&modal.open)modal.close();});
    root.querySelector('#rulesLink').onclick=()=>{
        if(mode!=='history')document.getElementById('guide-'+mode).open=true;
    };
    view.addEventListener('input',e=>{
        pending=null;
        const name=e.target.name||'';
        if(name.startsWith('members')){
            const field=e.target.form.elements['captain'+name.at(-1)];
            const names=splitNames(e.target.value);
            const selected=Math.min(Number(field.value),names.length-1);
            field.innerHTML=options(names.entries(),selected);
        }
    });
    view.addEventListener('change',e=>{
        if(e.target.name==='count'){
            view.querySelectorAll('#players>div').forEach((row,i)=>{
                row.hidden=i>=Number(e.target.value);
                row.querySelector('input').disabled=row.hidden;
                row.querySelector('input').required=!row.hidden;
            });
        }
        if(e.target.form?.id==='catanTurn'){
            try{
                const next=readCatan(e.target.form);
                next.names.forEach((_,i)=>{
                    document.getElementById('points'+i).textContent=fa(engine.points(next,i))+' امتیاز';
                    document.getElementById('awards'+i).textContent=awards(next,i);
                });
                flash();
            }catch(error){flash(error.message);}
        }
    });
    view.addEventListener('submit',e=>{
        e.preventDefault();
        if(!e.target.isConnected || (pending?.form===e.target && performance.now()<pending.until))return;
        const form=e.target, data=Object.fromEntries(new FormData(form));
        try{
            switch(form.id){
            case 'newCatan': {
                const fields=prefix=>Array.from({length:Number(data.count)},(_,i)=>data[prefix+i]);
                start(engine.catan(fields('player'),fields('color'),data.goal,Boolean(data.dice)));
                break;
            }
            case 'newCodes':
                start(engine.codes([splitNames(data.members0),splitNames(data.members1)],[data.captain0,data.captain1],data.starter,data.goal,data.seconds));
                break;
            case 'catanTurn':
                save(readCatan(form),'نوبت ثبت شد.');
                break;
            case 'codeTurn': {
                const next=engine.turn(session,data);
                const won=next.log.at(-1).won;
                save(next,won===null?'نوبت ثبت شد.':'برندهٔ دست · '+teams[won]);
                break;
            }
            case 'lineup': {
                const teams=session.teams.map((team,i)=>({...team,captain:Number(data['captain'+i])}));
                save({...session,starter:+data.starter,active:+data.starter,teams,clock:null},'ترکیب ثبت شد.');
                break;
            }
            }
            pending={form:view.querySelector('#'+form.id),until:performance.now()+350};
        }catch(error){flash(error.message);}
    });
    root.addEventListener('click',e=>{
        const control=e.target.closest('button');
        if(!control)return;
        try{
            const action=control.dataset.do;
            if(control.dataset.show){show(control.dataset.show);return;}
            if(!action)return;
            if(action.startsWith('open-')){
                const match=sessions[Number(action.slice(5))];
                show(match.kind,match);
                view.focus();
            }else if(action==='new')show(mode);
            else if(action==='undo'&&confirm('آخرین نوبت و نتیجهٔ آن برگردانده شود؟'))save(engine.undo(session),'نوبت برگشت.');
            else if(action==='dice'){
                const dice=[die(),die()];
                persist({...session,dice});
                document.getElementById('dice').textContent=diceLabel(dice);
            }else if(action==='timer'||action==='reset'){
                const seconds=remaining(session);
                const clock=action==='reset'?null:session.clock?.end?{remaining:seconds}:{end:Date.now()+1000*(seconds||session.seconds)};
                persist({...session,clock});
                view.querySelector('[data-do=timer]').textContent=clock?.end?'مکث':'شروع زمان';
                syncClock();
            }else if(action==='close')modal.close();
            else if(action==='claim')secretDialog(session.log.at(-1).player,true);
            else if(action.startsWith('secret-'))secretDialog(Number(action.slice(7)),false);
        }catch(error){flash(error.message);}
    });
    window.addEventListener('storage',e=>{
        if(e.key===key||e.key===null)flash('تاریخچه تغییر کرده است. برای ادامه صفحه را تازه کنید.');
    });
    try{
        load();
        const latest=sessions.find(g=>g.winner===null);
        show(latest?.kind||'catan',latest);
    }catch{
        raw='unavailable';
        flash('خواندن حافظهٔ مرورگر ممکن نشد. آموزش در دسترس است.');
    }
})();
