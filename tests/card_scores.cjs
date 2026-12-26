'use strict';

const assert = require('node:assert/strict');
const {test} = require('node:test');
const engine = require('../assets/js/card-score-engine.js');
const {defaults, newSession, scoreRound, table} = engine;

function session(game, overrides = {}, players = game === 'shelem' ? ['آوا', 'مینا', 'کیان', 'امیر'] : ['آوا', 'امیر']) {
    return newSession(game, players, {...defaults[game], ...overrides}, 'fixture', 0);
}

test('validates names and exact Shelem team size', () => {
    assert.deepEqual(session('seven', {}, [' آوا  رضایی ', 'امیر']).players, ['آوا رضایی', 'امیر']);
    assert.throws(() => session('seven', {}, ['آوا', ' آوا ']), /متفاوت/);
    assert.throws(() => session('shelem', {}, ['آوا', 'کیان']), /تعداد/);
});

test('reads Persian and Arabic-Indic settings and snapshots penalties', () => {
    const penalties = {...defaults.seven.penalties, '7': '۱۲'};
    const match = session('seven', {penalties, limit: '١٠٠', notes: '  قانون جمع  '});
    penalties['7'] = 0;
    assert.equal(match.rules.limit, 100);
    assert.equal(session('shelem', {target: '۱٬۱۶۵'}).rules.target, 1165);
    assert.equal(match.rules.notes, 'قانون جمع');
    assert.equal(match.rules.penalties['7'], 12);
    assert.throws(() => session('seven', {limit: ''}), /عددی/);
    assert.throws(() => session('seven', {limit: '1e2'}), /عددی/);
});

test('scores remaining-card penalties and optional double on Jack', () => {
    const round = {hands: [[], ['H7', 'SQ']], lastJack: true};
    assert.deepEqual(scoreRound(session('seven'), round).scores, [0, -20]);
    assert.deepEqual(scoreRound(session('seven', {jackDouble: false}), round).scores, [0, -10]);
    assert.deepEqual(scoreRound(session('seven'), {hands: [['CA', 'CJ', 'CK'], []]}).scores, [-35, 0]);
});

test('rejects duplicate and invalid cards, or ambiguous Haft Khabis winner', () => {
    const match = session('seven', {}, ['آوا', 'کیان', 'امیر']);
    assert.throws(() => scoreRound(match, {hands: [[], ['SA'], ['SA']]}), /یک بار/);
    assert.throws(() => scoreRound(match, {hands: [[], ['S1'], ['SA']]}), /نامعتبر/);
    assert.throws(() => scoreRound(match, {hands: [[], [], ['SA']]}), /فقط/);
    assert.throws(() => scoreRound(match, {hands: [['S2'], ['S3'], ['SA']]}), /فقط/);
});

test('totals Haft Khabis after editing and reopens a corrected threshold', () => {
    const match = session('seven', {limit: 15});
    match.rounds = [{hands: [[], ['SJ']]}];
    assert.deepEqual(table(match).totals, [0, -20]);
    assert.deepEqual(table(match).leaders, ['آوا']);
    assert.equal(table(match).finished, true);
    match.rounds[0] = {hands: [[], ['S3']]};
    assert.equal(table(match).finished, false);
    assert.equal(table({...match, closed: true}).finished, true);
});

test('scores successful Shelem contracts using captured or contract points', () => {
    const round = {bidder: 0, bid: 120, captured: 140};
    assert.deepEqual(scoreRound(session('shelem'), round).scores, [140, 25]);
    assert.deepEqual(scoreRound(session('shelem', {success: 'bid'}), round).scores, [120, 25]);
});

test('scores failed contracts, team order and configurable doubling', () => {
    const round = {bidder: 1, bid: 120, captured: 80};
    assert.deepEqual(scoreRound(session('shelem'), round).scores, [85, -120]);
    const match = session('shelem', {failure: 'doubleBehind'});
    assert.deepEqual(scoreRound(match, round).scores, [85, -240]);
    assert.deepEqual(scoreRound(match, {...round, captured: 115}).scores, [50, -120]);
});

test('validates contract points and joker totals', () => {
    const round = {bidder: 0, bid: 170, captured: 175};
    assert.throws(() => scoreRound(session('shelem'), round), /عددی/);
    const match = session('shelem', {jokers: true, target: 175});
    assert.throws(() => scoreRound(match, {...round, bid: 171}), /مضرب/);
    assert.throws(() => scoreRound(match, {...round, captured: 205}), /عددی/);
    match.rounds.push(round);
    assert.deepEqual(table(match), {labels: ['آوا و مینا', 'کیان و امیر'], totals: [175, 25], finished: true, leaders: ['آوا و مینا']});
});

test('handles soft aces, repeated aces and a fixed one', () => {
    const hands = [['SA', 'HA', 'D9'], ['C7', 'C8']];
    assert.equal(scoreRound(session('twentyOne'), {hands}).details[0].total, 21);
    assert.deepEqual(scoreRound(session('twentyOne', {ace: 'one'}), {hands}).scores, [0, 1]);
    const hand = [['SA', 'H6', 'D9'], ['C7', 'C8']];
    assert.equal(scoreRound(session('twentyOne'), {hands: hand}).details[0].total, 16);
});

test('natural 21 precedence, ties and all players busting', () => {
    const round = {hands: [['SA', 'HK'], ['D7', 'C7', 'S7']]};
    assert.deepEqual(scoreRound(session('twentyOne'), round).scores, [1, 0]);
    assert.deepEqual(scoreRound(session('twentyOne', {natural: false}), round).scores, [1, 1]);
    assert.deepEqual(scoreRound(session('twentyOne', {natural: false, ties: 'none'}), round).scores, [0, 0]);
    const bust = {hands: [['S10', 'HK', 'H8'], ['D10', 'C10', 'S7']]};
    assert.deepEqual(scoreRound(session('twentyOne'), bust).scores, [0, 0]);
});

test('counts completed 21 rounds and validates every hand', () => {
    const match = session('twentyOne', {rounds: 1, winPoints: 3});
    assert.throws(() => scoreRound(match, {hands: [['S10'], ['D8', 'C10']]}), /دو کارت/);
    match.rounds.push({hands: [['S10', 'HA'], ['D8', 'C10']]});
    assert.deepEqual(table(match).totals, [3, 0]);
    assert.equal(table(match).finished, true);
});
