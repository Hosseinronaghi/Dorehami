'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const rules=require('../assets/js/table-engine.js');
const cards=require('../assets/js/card-score-engine.js');
const catan=()=>rules.catan(['آوا','نیما','عسل'],['red','blue','orange'],10,true);
const codes=(goal=1)=>rules.codes([['آوا','نیما'],['عسل','بهار']],[0,1],0,goal,'۶۰');
const record=(game,roads,knights=[0,0,0])=>rules.recordCatan(game,roads.map((road,i)=>({road,knights:knights[i],cities:0,villages:2})),0);
const turn=(game,correct,end='stop',amount=3)=>rules.turn(game,{clue:'درخت',amount,correct,end});

test('distinct players, colors and captains',()=>{
    assert.throws(()=>rules.catan(['ر','ز','س'],['red','red','blue'],10,true));
    assert.throws(()=>rules.codes([['ر','ز'],['س','ر']],[0,0],1,1,60));
    assert.throws(()=>rules.codes([['ر','ز'],['س','م']],[2,0],1,1,60));
});
test('awards require five roads or three knights',()=>{
    const g=record(catan(),[4,2,2],[0,2,1]);
    assert.equal(g.longest,null);
    assert.equal(g.army,null);
    assert.equal(rules.points(g,0),2);
});
test('ties retain current title and strictly larger values transfer it',()=>{
    const g=record(catan(),[5,3,2],[3,2,0]);
    assert.equal(rules.points(g,0),6);
    const tie=record(g,[5,5,2],[3,3,0]);
    assert.equal(tie.longest,0);
    assert.equal(tie.army,0);
    const next=record(tie,[5,6,2],[3,4,0]);
    assert.equal(next.longest,1);
    assert.equal(next.army,1);
    assert.equal(rules.points(next,0),2);
});
test('interrupted route and tie between two challengers leave award vacant',()=>{
    const prior=record(catan(),[7,6,6]);
    const g=record(prior,[4,6,6]);
    assert.equal(g.longest,null);
    assert.equal(rules.undo(g).longest,0);
});
test('only active player wins and cities replace settlements',()=>{
    const g=catan();
    const rows=[...g.settlements];
    rows[1]={villages:2,cities:3,road:6,knights:1};
    const next=rules.recordCatan(g,rows,0);
    assert.equal(next.winner,null);
    assert.equal(rules.recordCatan(next,rows,1).winner,1);
    assert.throws(()=>record(g,[16,0,0]));
    assert.throws(()=>record(g,[3,4,5],[8,7,4]));
});
test('claim requires last recorded player and enough points',()=>{
    const g=record(catan(),[6,3,2],[4,0,0]);
    assert.throws(()=>rules.claim(g,1,5));
    assert.throws(()=>rules.claim(g,0,3));
    const win=rules.claim(g,0,4);
    assert.equal(win.winner,0);
    assert.throws(()=>rules.recordCatan(win,win.settlements,0));
    assert.equal(rules.undo(win).winner,null);
});
test('normal, neutral and rival guesses',()=>{
    const g=turn(codes(),2,'opponent',2);
    assert.deepEqual(g.found,[2,1]);
    assert.equal(g.active,1);
    assert.deepEqual(turn(g,1,'neutral').found,[2,2]);
});
test('number plus one, optional zero and unlimited modes',()=>{
    assert.throws(()=>turn(codes(),2,'neutral',1));
    assert.throws(()=>turn(codes(),0));
    assert.deepEqual(turn(codes(),5,'stop',0).found,[5,0]);
    assert.equal(turn(codes(),9,'stop','free').winner,0);
    assert.throws(()=>turn(codes(),9,'assassin','free'));
});
test('assassin, penalty, invalid clue and time',()=>{
    assert.equal(turn(codes(),0,'assassin').winner,1);
    assert.deepEqual(turn(codes(),0,'penalty').found,[0,1]);
    assert.throws(()=>turn(codes(),1,'invalid'));
    assert.equal(turn(codes(),0,'time').active,1);
});
test('finding a rival’s last agent ends the match',()=>{
    const prior=turn(turn(codes(),1),7,'stop','free');
    assert.equal(turn(prior,0,'opponent').winner,1);
});
test('series alternates starting team and undo spans rounds',()=>{
    const one=turn(codes(2),0,'assassin');
    assert.equal(one.starter,1);
    assert.equal(rules.left(one,1),9);
    const win=turn(one,9,'stop',9);
    assert.equal(win.winner,1);
    const back=rules.undo(rules.undo(win));
    assert.deepEqual(back.wins,[0,0]);
    assert.equal(back.active,0);
});
test('four held jacks cannot also be the final play',()=>{
    const match=cards.newSession('seven',['آوا','نیما'],cards.defaults.seven,'one',0);
    assert.throws(()=>cards.scoreRound(match,{hands:[[],['SJ','HJ','DJ','CJ']],lastJack:true}));
});

test('undo restores previous captains and starting team after lineup changes',()=>{
    const next=turn(codes(2),0,'assassin');
    const changed={...next,starter:0,teams:next.teams.map(t=>({...t,captain:1-t.captain}))};
    const before=rules.undo(changed);
    assert.equal(before.starter,0);
    assert.deepEqual(before.teams.map(t=>t.captain),[0,1]);
});
