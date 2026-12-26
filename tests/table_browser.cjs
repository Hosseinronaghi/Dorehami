'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');

async function run(){
    const base=process.env.OPG_HTTP_BASE;
    const browser=await chromium.launch({executablePath:process.env.OPG_CHROMIUM_PATH,args:['--no-sandbox','--disable-dev-shm-usage','--disable-gpu']});
    const errors=[];
    try{
        for(const width of [360,1440]){
            const ctx=await browser.newContext({viewport:{width,height:850}});
            const page=await ctx.newPage();
            page.on('pageerror',error=>errors.push(error.message));
            page.setDefaultTimeout(25000);
            const checkWidth=async()=>{
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow '+width);
            };
            const field=name=>page.locator(`[name="${name}"]`);
            const click=action=>page.locator(`[data-do="${action}"]`).click();
            const submit=form=>page.locator(`#${form} button[type=submit]`).click();
            await page.goto(base);
            await page.locator('a[href$="board_scores.php"]').click();
            if(width===360)await page.locator('[data-theme-toggle]').click();
            await checkWidth();
            await field('count').selectOption('3');
            for (const [i,name] of ['آوا','بهزاد','شادی'].entries())await field('player'+i).fill(name);
            await field('goal').selectOption('7');
            await submit('newCatan');
            await checkWidth();
            await click('dice');
            assert.match(await page.locator('#dice').innerText(),/=/);
            await field('road0').selectOption('5');
            await field('knights0').selectOption('3');
            await click('secret-0');
            const pass=page.locator('#unlock input');
            await pass.first().fill('fixture-secret');
            await pass.last().fill('fixture-secret');
            await submit('unlock');
            await field('number').selectOption('1');
            await submit('unlock');
            await page.locator('dialog').waitFor({state:'hidden'});
            await submit('catanTurn');
            assert.match(await page.locator('#points0').innerText(),/۶/);
            await page.reload();
            assert.equal(await page.evaluate(()=>JSON.stringify(localStorage).includes('fixture-secret')),false);
            await click('claim');
            await pass.first().fill('wrong-secret');
            await submit('unlock');
            await page.locator('dialog [role=alert]').filter({hasText:'رمز درست نیست'}).waitFor();
            await pass.first().fill('fixture-secret');
            await submit('unlock');
            await page.getByText('تأیید برد',{exact:true}).click();
            assert.match(await page.locator('.tt-win').innerText(),/آوا/);
            await page.locator('[data-show=codes]').click();
            await field('members0').fill('آوا، امیر');
            await field('members1').fill('مونا، مینا');
            await field('captain1').selectOption('1');
            await submit('newCodes');
            await checkWidth();
            await click('timer');
            await page.reload();
            await click('timer');
            await field('clue').fill('آب');
            await field('correct').selectOption('1');
            await field('end').selectOption('opponent');
            await submit('codeTurn');
            assert.match(await page.locator('#codeTurn h3').innerText(),/مینا/);
            await field('clue').fill('زمین');
            await field('end').selectOption('assassin');
            await submit('codeTurn');
            assert.match(await page.locator('.tt-win').innerText(),/قرمز/);
            page.on('dialog',d=>d.accept());
            await click('undo');
            await page.locator('#codeTurn').waitFor();
            await page.locator('[data-show=history]').click();
            assert.equal(await page.locator('#ttView article').count(),2);
            await click('open-1');
            assert.match(await page.locator('.tt-win').innerText(),/آوا/);
            await page.locator('#rulesLink').click();
            assert.equal(await page.locator('#guide-catan').evaluate(el=>el.open),true);
            const fixture=JSON.parse(fs.readFileSync(process.env.OPG_HTTP_FIXTURE_JSON,'utf8'));
            const [name,value]=fixture.cookies[0].split('=');
            await ctx.addCookies([{name,value,url:base}]);
            await page.goto(base+'room.php?id='+fixture.room);
            await page.waitForSelector('#gameStage .game-shell',{state:'attached'});
            assert.equal(await page.evaluate(()=>window.ROOM_BOOT.members.length),24);
            const findings=await page.evaluate(()=>{
                window.OPG_ROOM_POLL_STOPPED=true;
                const stage=document.getElementById('gameStage');
                const players=window.ROOM_BOOT.members;
                const ctx={players,userId:1,canControl:true,action(){}};
                const samples={
                    name_family:{phase:'playing',categories:['اسم','شهر','کشور'],letter:'م'},
                    mafia:{phase:'night',alive:[1,2,3],day:1,private_role:'detective',viewer_investigated:true},
                    dowr:{phase:'playing',performer:1,word:'باران',mode:'individual'},
                    spy:{phase:'voting'},quiz:{phase:'question',options:{a:'پاسخ',b:'نمونه'},question:'متن سؤال'},
                    pantomime:{phase:'acting',performer:2,mode:'team',teams:{1:'a',2:'b'}},
                    truth_dare:{phase:'challenge',challenge:'یک خاطره تعریف کن',current_player:1,type:'truth'},
                    complete_sentence:{phase:'writing',prompt:'اگر فردا...'},
                    lip_reading:{phase:'guessing',performer:2,viewer_attempts:5},
                    twenty_questions:{phase:'questions',questions:[],chooser:2,max_questions:20},
                    guess_image:{phase:'guessing',content:{clue_type:'image',media_path:'assets/icons/games/quiz.svg'}},
                    guess_song:{phase:'guessing',content:{clue_type:'audio',media_path:'assets/sounds/click.mp3'}},
                    guess_movie:{phase:'guessing',content:{clue_type:'emoji',clue:'🎬'}}
                };
                const render=(game,state,extra={})=>{
                    document.getElementById('roomApp').dataset.game=game;
                    window.GameUI.render(stage,{game,session_id:1,state:{...state,scores:{1:10,2:10}},...extra},ctx);
                };
                const issues=[];
                for(const [game,state] of Object.entries(samples)){
                    render(game,state);
                    if(!stage.querySelector('.stage-mark')||stage.scrollWidth>stage.clientWidth+2)issues.push(game);
                    if(game==='mafia'&&stage.querySelector('#mafiaNightForm'))issues.push('duplicate investigation');
                    if(['lip_reading','pantomime'].includes(game)&&stage.querySelector('#simpleGuessForm'))issues.push('ineligible guess');
                    if(game==='guess_song'){
                        const audio=stage.querySelector('audio');
                        render(game,state);
                        if(audio!==stage.querySelector('audio'))issues.push('audio reset');
                    }
                    render(game,state,{member_role:'spectator'});
                    if(stage.querySelector('form,[data-game-action]'))issues.push('spectator '+game);
                }
                render('quiz',{phase:'finished'});
                if(!stage.textContent.includes('برندگان مشترک'))issues.push('tie');
                render('quiz',{phase:'finished',manual_winner_user_id:2});
                if(!stage.querySelector('.summary-hero-grid').textContent.includes(players.find(p=>p.user_id==2).display_name))issues.push('manual winner');
                return issues;
            });
            assert.deepEqual(findings,[]);
            await ctx.close();
            console.log('PASS board sessions, PIN, history, timer, undo and 13 online layouts at '+width);
        }
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
}
run().catch(error=>{console.error(error);process.exitCode=1;});
