'use strict';

(() => {
    const root = document.getElementById('cardScores');
    if (!root) return;

    const engine = CardScore;
    const names = {seven: 'هفت خبیث', shelem: 'شلم', twentyOne: 'بیست‌ویک'};
    const guideIds = {seven: 'csGuideSeven', shelem: 'csGuideShelem', twentyOne: 'csGuideTwentyOne'};
    const symbols = {S: '♠', H: '♥', D: '♦', C: '♣'};
    const date = new Intl.DateTimeFormat('fa-IR', {dateStyle: 'medium', timeStyle: 'short'});
    const key = `opg.card-scores.v1.${window.OPG?.userId || 'guest'}`;
    const play = document.getElementById('csPlay');
    const history = document.getElementById('csHistory');
    const notice = document.getElementById('csNotice');
    let raw = null;
    let sessions = [];
    let activeId = null;
    let savedGame = 'seven';
    let editIndex = null;
    let storageBlocked = false;
    let fieldId = 0;

    function el(tag, content = '', className = '') {
        const node = document.createElement(tag);
        node.textContent = content;
        if (className) node.className = className;
        return node;
    }

    function button(text, onClick, className = 'btn btn-soft') {
        const node = el('button', text, className);
        node.type = 'button';
        if (onClick) node.addEventListener('click', onClick);
        return node;
    }

    function number(value) {
        return value.toLocaleString('fa-IR');
    }

    function report(message = '') {
        notice.textContent = message;
    }

    function field(label, control) {
        const wrapper = el('div', '', 'cs-field');
        const caption = el('label', label);
        control.id = `csField${++fieldId}`;
        caption.htmlFor = control.id;
        wrapper.append(caption, control);
        return wrapper;
    }

    function input(value = '', numeric = false) {
        const control = el('input');
        control.value = value;
        if (numeric) control.inputMode = 'numeric';
        return control;
    }

    function select(values, current) {
        const control = el('select');
        for (const [value, label] of values) {
            const option = el('option', label);
            option.value = value;
            control.append(option);
        }
        control.value = current;
        return control;
    }

    function checkbox(label, checked) {
        const control = el('input');
        control.type = 'checkbox';
        control.checked = checked;
        const wrapper = el('label', '', 'cs-check');
        wrapper.append(control, el('span', label));
        return [wrapper, control];
    }

    function section(name) {
        play.hidden = name !== 'play';
        history.hidden = name !== 'history';
        root.querySelectorAll('[data-section]').forEach(control => {
            control.setAttribute('aria-pressed', String(control.dataset.section === name));
        });
    }

    function load() {
        const stored = localStorage.getItem(key);
        const parsed = stored ? JSON.parse(stored) : [];
        if (!Array.isArray(parsed)) throw new Error('Invalid score history');
        for (const item of parsed) {
            if (typeof item.id !== 'string' || !Number.isFinite(item.createdAt) || !Array.isArray(item.rounds)) {
                throw new Error('Invalid score session');
            }
            engine.newSession(item.game, item.players, item.rules, item.id, item.createdAt);
            engine.table(item);
        }
        sessions = parsed;
        raw = stored;
    }

    function save(next) {
        if (storageBlocked) throw new Error('ذخیرهٔ تاریخچه در این مرورگر در دسترس نیست.');
        try {
            if (localStorage.getItem(key) !== raw) {
                throw new Error('تاریخچه در برگهٔ دیگری تغییر کرده است. برای بارگذاری آخرین وضعیت، صفحه را بازخوانی کنید.');
            }
            const serialized = JSON.stringify(next);
            localStorage.setItem(key, serialized);
            raw = serialized;
            sessions = next;
        } catch (error) {
            if (error instanceof DOMException) throw new Error('ذخیره ممکن نشد. دسترسی حافظه و فضای مرورگر را بررسی کنید.');
            throw error;
        }
    }

    function replace(session, changes) {
        save(sessions.map(item => item.id === session.id ? {...item, ...changes} : item));
    }

    function ruleInputs(game, container, rules, locked = false) {
        const grid = el('div', '', 'cs-grid');
        const readers = {};
        function add(key, label, control) {
            control.disabled = locked;
            grid.append(field(label, control));
            readers[key] = () => control.value;
            return control;
        }
        function check(key, label) {
            const [wrapper, control] = checkbox(label, rules[key]);
            control.disabled = locked;
            grid.append(wrapper);
            readers[key] = () => control.checked;
            return control;
        }
        container.append(grid);
        if (game === 'seven') {
            add('limit', 'سقف جریمهٔ پایان جلسه', input(number(rules.limit), true));
            check('jackDouble', 'دو برابر شدن جریمه با آخرین کارتِ سرباز');
            const penalties = el('div', '', 'cs-grid cs-penalties');
            const details = el('details');
            details.append(el('summary', 'ارزش منفی هر رتبه'), penalties);
            container.append(details);
            const controls = engine.ranks.map(rank => {
                const control = input(number(rules.penalties[rank]), true);
                control.disabled = locked;
                penalties.append(field(engine.rankNames[rank] || number(Number(rank)), control));
                return [rank, control];
            });
            readers.penalties = () => Object.fromEntries(controls.map(([rank, control]) => [rank, control.value]));
        } else if (game === 'shelem') {
            add('target', 'امتیاز هدف جلسه', input(number(rules.target), true));
            check('jokers', 'دو جوکر، مجموع ۲۰۰ امتیاز در هر دور');
            add('success', 'امتیاز حاکم در صورت موفقیت', select([['captured', 'امتیاز گرفته‌شده'], ['bid', 'رقم پیشنهاد']], rules.success));
            add('failure', 'جریمهٔ حاکم در صورت شکست', select([['bid', 'منفیِ پیشنهاد'], ['doubleBehind', 'دو برابرِ پیشنهاد در صورت عقب‌ماندن از دفاع']], rules.failure));
        } else {
            add('rounds', 'تعداد دورهای جلسه', input(number(rules.rounds), true));
            const ace = add('ace', 'ارزش آس', select([['flex', '۱ یا ۱۱'], ['one', 'همیشه ۱']], rules.ace));
            const natural = check('natural', 'برتری ۲۱ طبیعی با دو کارت');
            natural.disabled = locked || ace.value === 'one';
            ace.addEventListener('change', () => { natural.disabled = ace.value === 'one'; });
            add('ties', 'تساوی بهترین دست دور', select([['all', 'همهٔ نفرات مساوی امتیاز بگیرند'], ['none', 'امتیازی ثبت نشود']], rules.ties));
            add('winPoints', 'امتیاز برد هر دور', input(number(rules.winPoints), true));
        }
        const notes = el('textarea');
        notes.rows = 2;
        notes.maxLength = 600;
        notes.value = rules.notes || '';
        notes.disabled = locked;
        container.append(field('توافق‌های تکمیلی (اختیاری)', notes));
        readers.notes = () => notes.value;
        return () => Object.fromEntries(Object.entries(readers).map(([key, read]) => [key, read()]));
    }

    function guideLink(game) {
        const link = el('a', 'آموزش این بازی', 'btn btn-soft');
        link.href = '#' + guideIds[game];
        link.addEventListener('click', () => { document.getElementById(guideIds[game]).open = true; });
        return link;
    }

    function setup() {
        const form = el('form', '', 'cs-panel cs-form');
        const game = select(Object.entries(names), savedGame);
        const count = select(Array.from({length: 7}, (_, index) => [index + 2, number(index + 2)]), '2');
        const playerGrid = el('div', '', 'cs-grid');
        const controls = el('div', '', 'cs-stack');
        const links = el('div', '', 'cs-actions');
        const hint = el('p', '', 'cs-hint');
        let playerInputs = [];
        let readRules;

        function renderPlayers() {
            const previous = playerInputs.map(control => control.value);
            playerInputs = Array.from({length: Number(count.value)}, (_, index) => {
                const control = input(previous[index] || '');
                control.maxLength = 40;
                control.required = true;
                return control;
            });
            const labels = game.value === 'shelem' ?
                ['بازیکن اول تیم ۱', 'بازیکن دوم تیم ۱', 'بازیکن اول تیم ۲', 'بازیکن دوم تیم ۲'] :
                playerInputs.map((_, index) => `نام بازیکن ${number(index + 1)}`);
            playerGrid.replaceChildren(...playerInputs.map((control, index) => field(labels[index], control)));
        }

        function update() {
            savedGame = game.value;
            root.dataset.game = savedGame;
            count.disabled = savedGame === 'shelem';
            if (count.disabled) count.value = '4';
            hint.textContent = count.disabled ? 'هم‌تیمی‌ها باید روبه‌روی هم بنشینند.' : '';
            controls.replaceChildren();
            readRules = ruleInputs(savedGame, controls, engine.defaults[savedGame]);
            links.replaceChildren(guideLink(savedGame));
            renderPlayers();
        }

        game.addEventListener('change', update);
        count.addEventListener('change', renderPlayers);
        const start = button('شروع جلسه', null, 'btn btn-primary');
        start.type = 'submit';
        form.append(el('h2', 'جلسهٔ جدید'), field('بازی', game), field('تعداد بازیکنان', count),
            hint, playerGrid, el('h3', 'قواعد این جلسه'), controls, links, el('div', 'پس از شروع، قواعد همین جلسه ثابت می‌مانند.', 'cs-hint'), start);
        form.addEventListener('submit', event => {
            event.preventDefault();
            try {
                const id = globalThis.crypto?.randomUUID?.() || `${Date.now()}-${Math.random().toString(36).slice(2)}`;
                const session = engine.newSession(game.value, playerInputs.map(control => control.value), readRules(), id, Date.now());
                save([session, ...sessions]);
                openSession(session.id);
                report('جلسه شروع شد.');
            } catch (error) { report(error.message); }
        });
        update();
        return form;
    }

    function scoreGrid(labels, values, format = number) {
        const grid = el('div', '', 'cs-grid');
        labels.forEach((label, index) => {
            const score = el('dl', '', 'cs-score');
            score.append(el('dt', label), el('dd', format(values[index], index)));
            grid.append(score);
        });
        return grid;
    }

    function cardPicker(session, initial, onChange) {
        const hands = initial ? initial.map(hand => [...hand]) : session.players.map(() => []);
        const teams = session.players;
        const picker = el('div', '', 'cs-picker');
        const player = select(teams.map((name, index) => [index, name]), '0');
        const suit = select(Object.entries(engine.suits).map(([code, label]) => [code, symbols[code] + ' ' + label]), 'S');
        const suitField = field('خال کارت', suit);
        const summary = el('div');
        const deck = el('div', '', 'cs-deck');
        deck.setAttribute('aria-label', 'کارت‌ها');
        const controls = new Map();
        const rankLabel = rank => engine.rankNames[rank] || number(Number(rank));
        function refresh() {
            const active = Number(player.value);
            const byCard = new Map(hands.flatMap((hand, index) => hand.map(card => [card, index])));
            for (const [card, control] of controls) {
                const owner = byCard.get(card);
                control.hidden = card[0] !== suit.value;
                control.disabled = owner !== undefined && owner !== active;
                control.setAttribute('aria-pressed', String(owner === active));
            }
            summary.replaceChildren(scoreGrid(teams, hands, cards => cards.map(card => {
                const rank = card.slice(1);
                const label = `${rankLabel(rank)} ${symbols[card[0]]}`;
                return session.game === 'seven' ? `${label} (${number(session.rules.penalties[rank])} جریمه)` : label;
            }).join('، ') || 'بدون کارت'));
        }
        for (const card of engine.deck) {
            const rank = card.slice(1);
            const control = button(rankLabel(rank) + ' ' + symbols[card[0]], () => {
                const hand = hands[Number(player.value)];
                const index = hand.indexOf(card);
                if (index < 0) hand.push(card);
                else hand.splice(index, 1);
                refresh();
                onChange();
            }, 'cs-card');
            if (session.game === 'seven') control.append(el('small', number(session.rules.penalties[rank])));
            control.setAttribute('aria-label', `${rankLabel(rank)} ${engine.suits[card[0]]}`);
            control.dataset.suit = card[0];
            controls.set(card, control);
            deck.append(control);
        }
        player.addEventListener('change', refresh);
        suit.addEventListener('change', refresh);
        const filters = el('div', '', 'cs-grid');
        filters.append(field('بازیکن برای انتخاب کارت', player), suitField);
        picker.append(filters, deck, summary);
        refresh();
        return [picker, hands];
    }

    function showRound(session, round, labels, result) {
        if (session.game === 'shelem') {
            return `حاکم: ${labels[Number(round.bidder)]} · پیشنهاد ${number(Number(round.bid))} · گرفته‌شده ${number(Number(round.captured))} · ${result.won ? 'موفق' : 'ناموفق'}`;
        }
        if (session.game === 'seven') {
            return `برندهٔ دور: ${labels[round.hands.findIndex(hand => !hand.length)]}${result.multiplier === 2 ? ' · جریمهٔ دوبرابر' : ''}`;
        }
        return result.details.map((hand, index) =>
            `${labels[index]}: ${number(hand.total)}${hand.bust ? ' (سوخته)' : hand.natural ? ' (۲۱ طبیعی)' : ''}`).join(' · ');
    }

    function roundForm(session, labels) {
        const index = editIndex;
        const old = index === null ? null : session.rounds[index];
        const form = el('form', '', 'cs-panel cs-form');
        const title = el('h2', index === null ? 'ثبت دور جدید' : `اصلاح دور ${number(index + 1)}`);
        title.tabIndex = -1;
        const preview = el('div', '', 'cs-preview');
        preview.setAttribute('aria-live', 'polite');
        let read;
        function refresh() {
            try {
                const result = engine.scoreRound(session, read());
                preview.replaceChildren(el('p', showRound(session, read(), labels, result)), scoreGrid(labels, result.scores));
            } catch {
                preview.textContent = 'پس از تکمیل اطلاعات دور، پیش‌نمایش امتیاز نمایش داده می‌شود.';
            }
        }
        form.append(title);
        if (session.game === 'shelem') {
            const bidder = select(labels.map((name, index) => [index, name]), String(old?.bidder ?? 0));
            const bid = input(old ? number(old.bid) : '', true);
            const captured = input(old ? number(old.captured) : '', true);
            bid.required = true;
            captured.required = true;
            const grid = el('div', '', 'cs-grid');
            grid.append(field('تیم حاکم', bidder), field('رقم پیشنهاد', bid), field('امتیاز خام حاکم', captured));
            form.append(el('p', `مجموع امتیاز خام دو تیم ${number(engine.shelemTotal(session.rules))} است.`, 'cs-hint'), grid);
            form.addEventListener('input', refresh);
            read = () => ({bidder: Number(bidder.value), bid: parseNumeric(bid.value), captured: parseNumeric(captured.value)});
        } else {
            const seven = session.game === 'seven';
            const [picker, hands] = cardPicker(session, old?.hands, refresh);
            const [wrapper, jack] = checkbox('آخرین کارت برنده سرباز بود', old?.lastJack || false);
            form.append(el('p', seven ?
                'برای هر نفر، کارت‌های مانده را انتخاب کنید. دست برنده را خالی بگذارید.' :
                'برای هر نفر، همهٔ کارت‌های دست را وارد کنید.', 'cs-hint'), picker);
            if (seven && session.rules.jackDouble) {
                form.append(wrapper);
                jack.addEventListener('change', refresh);
            }
            read = () => ({hands, ...(seven ? {lastJack: jack.checked} : {})});
        }
        const saveRound = button(index === null ? 'ثبت دور' : 'ذخیرهٔ اصلاح', null, 'btn btn-primary');
        saveRound.type = 'submit';
        const actions = el('div', '', 'cs-actions');
        actions.append(saveRound);
        if (index !== null) actions.append(button('لغو اصلاح', () => openSession(session.id)));
        form.append(preview, actions);
        form.addEventListener('submit', event => {
            event.preventDefault();
            try {
                const entry = read();
                engine.scoreRound(session, entry);
                const rounds = [...session.rounds];
                if (index === null) rounds.push(entry);
                else rounds[index] = entry;
                if (index !== null && index < rounds.length - 1) {
                    const earlier = {...session, closed:false, rounds:rounds.slice(0,index+1)};
                    for (let i = index + 1; i < rounds.length; i++) {
                        if (engine.table(earlier).finished) throw new Error('با این اصلاح، جلسه پیش از دورهای ثبت‌شده به پایان می‌رسد. امتیاز را بررسی کنید.');
                        earlier.rounds.push(rounds[i]);
                    }
                }
                replace(session, {rounds});
                openSession(session.id);
                report(index === null ? 'امتیاز دور ثبت شد.' : 'امتیاز دور اصلاح شد.');
                play.querySelector('h2')?.focus();
            } catch (error) { report(error.message); }
        });
        refresh();
        return form;
    }

    function parseNumeric(value) {
        const input = value.trim().replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) % 16));
        return /^\d+$/.test(input) ? Number(input) : NaN;
    }

    function sessionView(session) {
        root.dataset.game = session.game;
        const result = engine.table(session);
        const heading = el('div', '', 'cs-panel');
        const title = el('h2', names[session.game]);
        title.tabIndex = -1;
        const goal = session.game === 'seven' ? `سقف جریمه ${number(session.rules.limit)}` :
            session.game === 'shelem' ? `هدف ${number(session.rules.target)} امتیاز` :
                `${number(session.rules.rounds)} دور`;
        const state = result.leaders.length && result.finished ?
            `${result.leaders.length > 1 ? 'نتیجهٔ مساوی' : 'برندهٔ جلسه'} — ${result.leaders.join('، ')}` :
            result.finished ? 'جلسه پایان یافته است.' : 'جلسه در جریان است.';
        const rules = el('details', '', 'cs-settings');
        const ruleBody = el('div', '', 'cs-stack');
        rules.append(el('summary', 'قواعد ثبت‌شدهٔ جلسه'), ruleBody);
        ruleInputs(session.game, ruleBody, session.rules, true);
        const actions = el('div', '', 'cs-actions');
        actions.append(guideLink(session.game), button('جلسهٔ جدید', () => {
            activeId = null;
            editIndex = null;
            report();
            render();
            play.querySelector('select')?.focus();
        }));
        if (!result.finished || session.closed) actions.append(button(session.closed ? 'بازگشایی جلسه' : 'پایان جلسه', () => {
            try {
                replace(session, {closed: !session.closed});
                openSession(session.id);
                report(session.closed ? 'وضعیت جلسه به‌روزرسانی شد.' : 'جلسه پایان یافت.');
            } catch (error) { report(error.message); }
        }));
        heading.append(title, el('p', `${number(session.rounds.length)} دور ثبت شده · ${goal}`, 'cs-hint'), el('p', state), scoreGrid(result.labels, result.totals), rules, actions);
        play.append(heading);
        if (!result.finished || editIndex !== null) play.append(roundForm(session, result.labels));
        const rounds = el('section', '', 'cs-panel');
        rounds.append(el('h3', 'دورهای ثبت‌شده'));
        if (!session.rounds.length) rounds.append(el('p', 'هنوز دوری ثبت نشده است.', 'cs-hint'));
        session.rounds.forEach((round, index) => {
            const scored = engine.scoreRound(session, round);
            const row = el('div', '', 'cs-entry');
            row.append(el('strong', `دور ${number(index + 1)}`), el('p', showRound(session, round, result.labels, scored)),
                scoreGrid(result.labels, scored.scores), button(`اصلاح دور ${number(index + 1)}`, () => {
                    editIndex = index;
                    report();
                    render();
                    play.querySelector('form h2')?.focus();
                }));
            if (round.hands) {
                const handLog = el('details');
                handLog.append(el('summary', 'کارت‌های این دور'));
                round.hands.forEach((cards, player) => {
                    const list = cards.map(card => {
                        const rank = card.slice(1);
                        return (engine.rankNames[rank] || number(Number(rank))) + ' ' + engine.suits[card[0]];
                    });
                    handLog.append(el('p', session.players[player] + ' • ' + (list.join('، ') || 'دست خالی')));
                });
                row.append(handLog);
            }
            rounds.append(row);
        });
        play.append(rounds);
    }

    function openSession(id) {
        activeId = id;
        editIndex = null;
        const session = sessions.find(item => item.id === id);
        if (session) savedGame = session.game;
        report();
        render();
        section('play');
    }

    function render() {
        const session = sessions.find(item => item.id === activeId);
        play.replaceChildren();
        if (session) sessionView(session);
        else play.append(setup());
        const panel = el('div', '', 'cs-panel');
        panel.append(el('h2', 'تاریخچهٔ جلسه‌ها'), el('p', 'نام‌ها و نتایج برای همین مرورگر و وضعیت ورود فعلی ذخیره می‌شوند. پاک‌کردن داده‌های سایت، تاریخچهٔ محلی را حذف می‌کند.', 'cs-hint'));
        if (!sessions.length) panel.append(el('p', 'هنوز جلسه‌ای ذخیره نشده است.'));
        for (const item of sessions) {
            const result = engine.table(item);
            const row = el('details', '', 'cs-entry');
            row.append(el('summary', `${names[item.game]} · ${date.format(item.createdAt)} · ${result.finished ? 'پایان‌یافته' : 'در جریان'}`),
                el('p', `${item.players.join('، ')} · ${number(item.rounds.length)} دور`), scoreGrid(result.labels, result.totals),
                button('مشاهدهٔ جلسه و دورها', () => {
                    openSession(item.id);
                    play.querySelector('h2')?.focus();
                }));
            panel.append(row);
        }
        history.replaceChildren(panel);
    }

    root.querySelectorAll('[data-section]').forEach(control => {
        control.addEventListener('click', () => section(control.dataset.section));
    });
    window.addEventListener('storage', event => {
        if (event.key === key || event.key === null) report('تاریخچه در برگهٔ دیگری تغییر کرد. برای دریافت آخرین وضعیت، صفحه را بازخوانی کنید.');
    });
    try {
        load();
        activeId = sessions.find(item => !engine.table(item).finished)?.id ?? null;
    } catch {
        storageBlocked = true;
        report('تاریخچهٔ محلی خوانده نشد. برای حفظ داده‌ها، ذخیرهٔ تغییرات در این صفحه غیرفعال است.');
    }
    render();
})();
