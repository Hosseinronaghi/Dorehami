'use strict';

const CardScore = (() => {
    const ranks = ['A', '2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K'];
    const suits = {S: 'پیک', H: 'دل', D: 'خشت', C: 'خاج'};
    const deck = Object.keys(suits).flatMap(suit => ranks.map(rank => suit + rank));
    const rankNames = {A: 'آس', J: 'سرباز', Q: 'بی‌بی', K: 'شاه'};
    const defaults = {
        seven: {limit: 100, jackDouble: true, penalties: {
            A: 11, 2: 2, 3: 3, 4: 4, 5: 5, 6: 6, 7: 7, 8: 8, 9: 9, 10: 10, J: 20, Q: 3, K: 4
        }},
        shelem: {target: 1165, jokers: false, success: 'captured', failure: 'bid'},
        twentyOne: {rounds: 5, ace: 'flex', natural: true, ties: 'all', winPoints: 1}
    };

    function requireRule(condition, message) {
        if (!condition) throw new Error(message);
    }

    function number(value, min, max) {
        const normalized = typeof value === 'string' ? value.trim()
            .replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) % 16))
            .replace(/^\d{1,3}(?:[٬,]\d{3})+$/, digits => digits.replace(/[٬,]/g, '')) : value;
        const valid = typeof normalized === 'number' || (typeof normalized === 'string' && /^\d+$/.test(normalized));
        const result = Number(normalized);
        requireRule(valid && Number.isInteger(result) && result >= min && result <= max,
            `عددی بین ${min.toLocaleString('fa-IR')} و ${max.toLocaleString('fa-IR')} وارد کنید.`);
        return result;
    }

    function options(game, input) {
        switch (game) {
        case 'seven':
            return {
                limit: number(input.limit, 1, 10000), jackDouble: input.jackDouble === true,
                penalties: Object.fromEntries(ranks.map(rank => [rank, number(input.penalties?.[rank], 0, 100)]))
            };
        case 'shelem':
            return {
                target: number(input.target, 165, 10000), jokers: input.jokers === true,
                success: input.success === 'bid' ? 'bid' : 'captured',
                failure: input.failure === 'doubleBehind' ? 'doubleBehind' : 'bid'
            };
        case 'twentyOne':
            return {
                rounds: number(input.rounds, 1, 100), ace: input.ace === 'one' ? 'one' : 'flex',
                natural: input.ace !== 'one' && input.natural === true,
                ties: input.ties === 'none' ? 'none' : 'all', winPoints: number(input.winPoints, 1, 100)
            };
        default:
            throw new Error('بازی را انتخاب کنید.');
        }
    }

    function newSession(game, names, input, id, createdAt) {
        const players = names.map(name => name.trim().replace(/\s+/gu, ' '));
        requireRule(game === 'shelem' ? players.length === 4 : players.length >= 2 && players.length <= 8,
            'تعداد بازیکنان با قواعد این بازی سازگار نیست.');
        requireRule(players.every(name => name.length > 0 && name.length <= 40), 'برای هر بازیکن نامی با حداکثر ۴۰ نویسه وارد کنید.');
        requireRule(new Set(players.map(name => name.normalize('NFKC').toLocaleLowerCase('fa'))).size === players.length,
            'نام بازیکنان باید متفاوت باشد.');
        const notes = typeof input.notes === 'string' ? input.notes.trim() : '';
        requireRule(notes.length <= 600, 'یادداشت قواعد باید حداکثر ۶۰۰ نویسه باشد.');
        return {id, game, players, rules: {...options(game, input), notes}, createdAt, rounds: [], closed: false};
    }

    function shelemTotal(rules) {
        return rules.jokers ? 200 : 165;
    }

    function validateHands(hands, count) {
        requireRule(Array.isArray(hands) && hands.length === count && hands.every(Array.isArray), 'کارت‌های همه بازیکنان را بررسی کنید.');
        const all = hands.flat();
        requireRule(all.every(card => deck.includes(card)), 'کارت نامعتبر است.');
        requireRule(new Set(all).size === all.length, 'هر کارت فقط یک بار در هر دور قابل ثبت است.');
    }

    function twentyOneHand(hand, rules) {
        let total = 0;
        let aces = 0;
        for (const card of hand) {
            const rank = card.slice(1);
            if (rank === 'A') aces++;
            total += rank === 'A' ? 1 : (Number(rank) || 10);
        }
        if (rules.ace === 'flex' && aces && total + 10 <= 21) total += 10;
        return {total, bust: total > 21, natural: rules.natural && hand.length === 2 && total === 21};
    }

    function scoreRound(session, input) {
        const {game, players, rules} = session;
        if (game === 'shelem') {
            const total = shelemTotal(rules);
            const bidder = number(input.bidder, 0, 1);
            const bid = number(input.bid, 100, total);
            const captured = number(input.captured, 0, total);
            requireRule(bid % 5 === 0 && captured % 5 === 0, 'پیشنهاد و امتیاز گرفته‌شده باید مضرب ۵ باشند.');
            const defense = total - captured;
            const won = captured >= bid;
            const scores = [];
            scores[bidder] = won ? (rules.success === 'bid' ? bid : captured) :
                -(rules.failure === 'doubleBehind' && captured < defense ? 2 : 1) * bid;
            scores[1 - bidder] = defense;
            return {scores, won, defense};
        }

        const hands = input.hands;
        validateHands(hands, players.length);
        if (game === 'seven') {
            requireRule(hands.filter(hand => hand.length === 0).length === 1,
                'در پایان دور فقط دست برنده باید خالی باشد. کارت‌های باقی‌ماندهٔ دیگران را وارد کنید.');
            requireRule(!input.lastJack || hands.flat().filter(card => card.endsWith('J')).length < 4,
                'وقتی هر چهار سرباز هنوز در دست بازیکنان است، کارت آخر نمی‌تواند سرباز باشد.');
            const multiplier = rules.jackDouble && input.lastJack === true ? 2 : 1;
            const scores = hands.map(hand => {
                const penalty = hand.reduce((sum, card) => sum + rules.penalties[card.slice(1)], 0);
                return penalty ? -penalty * multiplier : 0;
            });
            return {scores, multiplier};
        }

        requireRule(hands.every(hand => hand.length >= 2), 'برای هر بازیکن دست‌کم دو کارت وارد کنید.');
        const details = hands.map(hand => twentyOneHand(hand, rules));
        const strength = details.map(hand => hand.bust ? 0 : hand.natural ? 22 : hand.total);
        const best = Math.max(...strength);
        const winnerCount = strength.filter(value => value === best).length;
        const scores = strength.map(value => best && value === best && (winnerCount === 1 || rules.ties === 'all') ? rules.winPoints : 0);
        return {scores, details};
    }

    function table(session) {
        const {game, players, rules, rounds, closed} = session;
        const labels = game === 'shelem' ? [`${players[0]} و ${players[1]}`, `${players[2]} و ${players[3]}`] : players;
        const totals = labels.map(() => 0);
        for (const round of rounds) scoreRound(session, round).scores.forEach((score, index) => { totals[index] += score; });
        const targetReached = game === 'seven' ? totals.some(score => score <= -rules.limit) :
            game === 'shelem' ? totals.some(score => score >= rules.target) : rounds.length >= rules.rounds;
        const finished = closed || targetReached;
        const top = Math.max(...totals);
        return {labels, totals, finished, leaders: rounds.length ? labels.filter((_, index) => totals[index] === top) : []};
    }

    return {ranks, suits, deck, rankNames, defaults, newSession, scoreRound, table, shelemTotal};
})();

if (typeof module !== 'undefined' && module.exports) module.exports = CardScore;
