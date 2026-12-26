'use strict';

// Rules for recording outcomes observed at the physical table.
const TableScores = (() => {
    const colors = {red:'قرمز', blue:'آبی', orange:'نارنجی', white:'سفید', green:'سبز', brown:'قهوه‌ای'};
    function check(ok, message) {
        if (!ok) throw new Error(message);
    }
    function integer(value, min, max) {
        const digits = String(value).trim().replace(/[۰-۹٠-٩]/g, d => String(d.charCodeAt(0) % 16));
        check(/^\d+$/.test(digits) && +digits >= min && +digits <= max,
            `مقدار باید عدد صحیح بین ${min.toLocaleString('fa')} و ${max.toLocaleString('fa')} باشد.`);
        return +digits;
    }
    function roster(values) {
        const names = values.map(value => value.trim().replace(/\s+/g,' '));
        check(names.every(name => name.length && name.length <= 40), 'نام هر نفر را با حداکثر ۴۰ نویسه بنویسید.');
        check(new Set(names.map(name=>name.normalize('NFKC').toLowerCase())).size===names.length,'نام‌ها باید متفاوت باشند.');
        return names;
    }
    function award(values, min, holder) {
        const max = Math.max(...values);
        if (max < min) return null;
        if (holder != null && values[holder] === max) return holder;
        return values.indexOf(max) === values.lastIndexOf(max) ? values.indexOf(max) : null;
    }
    function catan(names, pieces, goal, diceEnabled) {
        check(names.length>=3 && names.length<=6 && names.length===pieces.length,'۳ تا ۶ بازیکن انتخاب کنید.');
        check(pieces.every(color=>Object.hasOwn(colors,color)) && new Set(pieces).size===pieces.length,'برای هر نفر رنگ متفاوت انتخاب کنید.');
        return {kind:'catan',names:roster(names),pieces,goal:integer(goal,5,15),diceEnabled,
            settlements:names.map(()=>({villages:2,cities:0,road:1,knights:0})),longest:null,army:null,
            active:0,dice:null,winner:null,log:[],privateCards:{}};
    }
    function points(game,i) {
        const row=game.settlements[i];
        return row.villages + 2*row.cities + (game.longest===i?2:0) + (game.army===i?2:0);
    }
    function recordCatan(game, rows, active) {
        check(game.winner===null && rows.length===game.names.length,'جلسه یا ردیف‌ها را بررسی کنید.');
        const player=integer(active,0,rows.length-1);
        const settlements=rows.map(row=>({
            villages:integer(row.villages,0,5),cities:integer(row.cities,0,4),
            road:integer(row.road,0,15),knights:integer(row.knights,0,game.names.length<=4?14:20)
        }));
        const total=settlements.reduce((sum,row)=>sum+row.knights,0);
        check(total<=(game.names.length<=4?14:20),'جمع شوالیه‌های بازی‌شده بیش از تعداد کارت‌های دسته است.');
        const longest=award(settlements.map(x=>x.road),5,game.longest);
        const army=award(settlements.map(x=>x.knights),3,game.army);
        const snapshot={settlements,longest,army,player,dice:game.dice};
        const next={...game,settlements,longest,army,active:(player+1)%rows.length,dice:null,log:[...game.log,snapshot]};
        if(points(next,player)>=game.goal) next.winner=player;
        return next;
    }
    function claim(game,index,count) {
        check(game.winner===null && game.log.at(-1)?.player===index,'اعلام برد فقط برای صاحب آخرین نوبت ثبت‌شده ممکن است.');
        const revealed=integer(count,0,5);
        check(points(game,index)+revealed>=game.goal,'امتیاز برای برد کافی نیست.');
        return {...game,winner:index,revealed};
    }
    function codes(members,captains,starter,goal,seconds) {
        check(members.length===2 && members.every(list=>list.length>=2),'هر تیم دست‌کم دو عضو می‌خواهد.');
        roster(members.flat());
        const teams=members.map((team,i)=>({names:roster(team),captain:integer(captains[i],0,team.length-1)}));
        return {kind:'codes',teams,starter:integer(starter,0,1),active:integer(starter,0,1),goal:integer(goal,1,10),
            seconds:integer(seconds,0,600),found:[0,0],wins:[0,0],gameNo:1,log:[],winner:null,clock:null};
    }
    function left(game,i) {
        return (game.starter===i?9:8)-game.found[i];
    }
    function turn(game, input) {
        check(game.winner===null,'این مسابقه پایان یافته است.');
        const team=game.active, other=1-team;
        const clue=input.clue.trim();
        const end=input.end;
        check(['stop','neutral','opponent','assassin','time','invalid','penalty'].includes(end),'پایان نوبت را انتخاب کنید.');
        const invalid=end==='invalid'||end==='penalty';
        check((clue || invalid || end==='time') && clue.length<=60,'سرنخ این نوبت را بنویسید.');
        const amount=input.amount==='free'?'free':integer(input.amount,0,9);
        const correct=integer(input.correct,0,left(game,team));
        const mistake=['opponent','neutral','assassin'].includes(end);
        check(!invalid || !correct,'برای سرنخ نامعتبر، حدس درست ثبت نمی‌شود.');
        check(end!=='stop' || correct>0,'پیش از توقف داوطلبانه دست‌کم یک حدس لازم است.');
        check(!amount || amount==='free' || correct+Number(mistake)<=amount+1,'تعداد حدس‌ها از حد مجاز بیشتر است.');
        check(correct!==left(game,team) || end==='stop','با آخرین واژهٔ تیم، بازی همان لحظه تمام می‌شود. «توقف یا تکمیل» را انتخاب کنید.');
        if(end==='neutral'){
            const used=game.log.filter(row=>row.gameNo===game.gameNo && row.end==='neutral').length;
            check(used<7,'هر هفت کارت بی‌طرف این دست ثبت شده‌اند.');
        }
        const found=[...game.found], wins=[...game.wins];
        found[team]+=correct;
        if(end==='opponent'||end==='penalty')found[other]++;
        let won=null;
        if(end==='assassin'||left({...game,found},other)===0)won=other;
        else if(left({...game,found},team)===0)won=team;
        const result={gameNo:game.gameNo,starter:game.starter,captains:game.teams.map(t=>t.captain),team,clue,amount,correct,end,found,won};
        const next={...game,log:[...game.log,result],clock:null,found,wins,active:other};
        if(won!==null){
            wins[won]++;
            if(wins[won]>=game.goal) next.winner=won;
            else {
                next.gameNo++;
                next.active=next.starter=1-game.starter;
                next.found=[0,0];
            }
        }
        return next;
    }
    function undo(game) {
        check(game.log.length,'هنوز نوبتی ثبت نشده است.');
        const log=game.log.slice(0,-1);
        const last=game.log.at(-1);
        if(game.kind==='codes'){
            const wins=[...game.wins];
            if(last.won!==null) wins[last.won]--;
            const prior=log.at(-1);
            const starter=last.starter;
            const teams=game.teams.map((t,i)=>({...t,captain:last.captains[i]}));
            return {...game,wins,starter,teams,gameNo:last.gameNo,active:last.team,clock:null,log,winner:null,
                found:prior?.gameNo===last.gameNo?prior.found:[0,0]};
        }
        const prev=log.at(-1);
        const initial=catan(game.names,game.pieces,game.goal,game.diceEnabled);
        return {...game,log,winner:null,revealed:undefined,active:last.player,dice:last.dice,
            settlements:prev?.settlements??initial.settlements,longest:prev?.longest??null,army:prev?.army??null};
    }
    return {colors,catan,points,recordCatan,claim,codes,left,turn,undo,integer};
})();
if(typeof module!=='undefined') module.exports=TableScores;
