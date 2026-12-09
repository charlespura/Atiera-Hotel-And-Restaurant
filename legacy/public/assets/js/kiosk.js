/*
 * ATIERA self-service kiosk (public/kiosk/, docs/kiosk.md).
 * One page, drawn here from /kiosk/api.php. Guests order food (dine-in or take-out, pay at the counter) or request
 * a room (confirmed at the front desk), by touch or with the AI helper. The AI can fill the cart and the room form,
 * but only the guest's own tap on "Send" sends anything. After a while without a touch the kiosk starts over.
 * All text from the server or the AI is inserted as text (esc()), never as HTML.
 */
(function () {
    'use strict';

    var root = document.getElementById('kiosk');
    var API = document.body.dataset.api;
    var LOGO = document.body.dataset.logo;
    var BRAND = document.body.dataset.brand;
    var IDLE_MS = 75000;        // no touch for this long: ask "Are you still there?"
    var IDLE_COUNT = 20;        // seconds on that question before starting over
    var DONE_MS = 45000;        // a finished order or request goes back to the start after this

    /* ---------- Kiosk key: from the link once, then remembered on this screen ---------- */
    var params = new URLSearchParams(location.search);
    var key = (params.get('k') || '').toLowerCase();
    try {
        if (/^[a-f0-9]{32}$/.test(key)) localStorage.setItem('atiera_kiosk_key', key);
        else key = localStorage.getItem('atiera_kiosk_key') || '';
    } catch (e) { /* private mode: keep the key from the link */ }
    if (params.has('k')) history.replaceState(null, '', location.pathname); // keep the key out of sight

    /* ---------- Words, in English and Filipino ---------- */
    var WORDS = {
        en: {
            welcome: 'Welcome to', tagline: 'Order a meal or book your stay right here. Tap a choice, or just tell our AI helper what you need.',
            order_food: 'Order food', order_food_sub: 'Dine in or take out · pay at the counter',
            book_room: 'Book a room', book_room_sub: 'See free rooms and the price for your stay',
            ask_ai: 'Ask our AI helper', ask_ai_sub: 'Talk or type: "Something spicy for two" or "A room tonight"',
            pay_counter: 'Nothing is paid here: you pay at the counter or front desk.',
            back: 'Back', start_over: 'Start over', how_eat: 'How would you like your food?',
            dine_in: 'Dine in', dine_in_sub: 'Eat here at the restaurant', take_out: 'Take out', take_out_sub: 'Packed to go',
            items: 'item(s)', review: 'Review order', your_order: 'Your order', empty_cart: 'Your order is empty. Add something from the menu.',
            add_more: 'Add more', note_ph: 'Note for the kitchen (optional)', subtotal: 'Food and drinks', service: 'Service charge', total: 'Total to pay',
            vat: 'Prices include VAT.', your_name: 'Your name', name_hint: 'we call this name when your order is ready', name_ph: 'e.g. Ana',
            order_note: 'Anything else?', optional: 'optional', send_order: 'Send order', sending: 'Sending…',
            closed: 'is closed right now', closed_long: 'We are not taking orders right now. Opening hours:',
            pay_note: 'Your order goes to our staff. Pay at the counter with your order number; the kitchen starts once it is accepted.',
            order_sent: 'Order sent!', your_no: 'Your order number', pay_at_counter: 'Please pay at the counter:', scan_follow: 'Scan to follow your order',
            new_order: 'Done', stay_title: 'When are you staying?', arrive: 'Arriving', leave: 'Leaving', guests: 'Guests',
            tonight: 'Tonight', tomorrow: 'Tomorrow', two_nights: '2 nights', find_rooms: 'Show free rooms', nights: 'night(s)', for_stay: 'for your stay',
            free: 'free', full: 'Fully booked', too_small: 'Sleeps up to', choose: 'Choose this room', sleeps: 'Sleeps',
            your_details: 'Your details', first: 'First name', last: 'Last name', mobile: 'Mobile number', email: 'Email', requests: 'Requests',
            consent: 'I agree that ATIERA uses my details to handle this booking, under the Data Privacy Act of 2012.',
            send_request: 'Send request', request_sent: 'Request sent!', your_ref: 'Your reference',
            go_desk: 'Please go to the front desk. They will confirm your room and take the deposit.', change_room: 'Change room',
            ai_title: 'AI helper', ai_sub: 'I can fill your order or find a room. You always tap Send yourself.',
            ai_hello: 'Hi! I am the ATIÉRA helper. What would you like to eat, or when would you like to stay?',
            ai_ph: 'Type here…', ai_send: 'Send', ai_listen: 'Talk', ai_voice: 'Read replies aloud', close: 'Close',
            chip1: 'What do you recommend?', chip2: 'Food for 2 under ₱800', chip3: 'A room tonight for 2', chip4: 'Something sweet',
            still: 'Are you still there?', still_sub: 'We will start over for the next guest in', still_yes: 'Yes, I am here',
            paused: 'The kiosk is paused', paused_sub: 'Please order at the counter or ask the front desk.',
            not_set: 'This kiosk is not set up', not_set_sub: 'Please ask our staff. (Staff: open the kiosk link from Restaurant → QR orders → Kiosks.)',
            offline: 'Connection problem. Please try again.', remove: 'Remove', added: 'Added'
        },
        fil: {
            welcome: 'Maligayang pagdating sa', tagline: 'Umorder ng pagkain o mag-book ng kuwarto dito. Pumili, o sabihin lang sa aming AI helper ang kailangan mo.',
            order_food: 'Umorder ng pagkain', order_food_sub: 'Dine in o take out · bayad sa counter',
            book_room: 'Mag-book ng kuwarto', book_room_sub: 'Tingnan ang bakanteng kuwarto at presyo',
            ask_ai: 'Magtanong sa AI helper', ask_ai_sub: 'Magsalita o mag-type: "Maanghang para sa dalawa" o "Kuwarto ngayong gabi"',
            pay_counter: 'Walang bayad dito: sa counter o front desk ka magbabayad.',
            back: 'Bumalik', start_over: 'Umulit', how_eat: 'Paano mo gustong kainin?',
            dine_in: 'Dine in', dine_in_sub: 'Kakain dito sa restaurant', take_out: 'Take out', take_out_sub: 'Iuuwi',
            items: 'item', review: 'Tingnan ang order', your_order: 'Ang order mo', empty_cart: 'Wala pang laman ang order mo. Pumili sa menu.',
            add_more: 'Magdagdag pa', note_ph: 'Bilin sa kusina (opsyonal)', subtotal: 'Pagkain at inumin', service: 'Service charge', total: 'Kabuuang babayaran',
            vat: 'Kasama na ang VAT.', your_name: 'Pangalan mo', name_hint: 'tatawagin namin ito kapag handa na ang order', name_ph: 'hal. Ana',
            order_note: 'May iba pa?', optional: 'opsyonal', send_order: 'Ipadala ang order', sending: 'Ipinapadala…',
            closed: 'ay sarado ngayon', closed_long: 'Hindi kami tumatanggap ng order ngayon. Oras ng bukas:',
            pay_note: 'Mapupunta ang order mo sa aming staff. Magbayad sa counter gamit ang order number; magsisimula ang kusina kapag tinanggap na.',
            order_sent: 'Naipadala na!', your_no: 'Order number mo', pay_at_counter: 'Magbayad sa counter:', scan_follow: 'I-scan para masundan ang order',
            new_order: 'Tapos na', stay_title: 'Kailan ka mananatili?', arrive: 'Pagdating', leave: 'Pag-alis', guests: 'Bisita',
            tonight: 'Ngayong gabi', tomorrow: 'Bukas', two_nights: '2 gabi', find_rooms: 'Ipakita ang bakante', nights: 'gabi', for_stay: 'para sa buong stay',
            free: 'bakante', full: 'Puno na', too_small: 'Hanggang', choose: 'Piliin ito', sleeps: 'Kasya ang',
            your_details: 'Iyong detalye', first: 'Pangalan', last: 'Apelyido', mobile: 'Mobile number', email: 'Email', requests: 'Mga hiling',
            consent: 'Pumapayag ako na gamitin ng ATIERA ang aking detalye para sa booking na ito, ayon sa Data Privacy Act of 2012.',
            send_request: 'Ipadala ang request', request_sent: 'Naipadala na!', your_ref: 'Reference mo',
            go_desk: 'Pumunta sa front desk. Kukumpirmahin nila ang kuwarto at kukunin ang deposit.', change_room: 'Palitan ang kuwarto',
            ai_title: 'AI helper', ai_sub: 'Kaya kong punan ang order o maghanap ng kuwarto. Ikaw pa rin ang pipindot ng Ipadala.',
            ai_hello: 'Hi! Ako ang ATIÉRA helper. Ano ang gusto mong kainin, o kailan ka mananatili?',
            ai_ph: 'Mag-type dito…', ai_send: 'Ipadala', ai_listen: 'Magsalita', ai_voice: 'Basahin nang malakas', close: 'Isara',
            chip1: 'Ano ang masarap dito?', chip2: 'Pagkain para sa 2, ₱800 pababa', chip3: 'Kuwarto ngayong gabi para sa 2', chip4: 'May matamis ba?',
            still: 'Nandiyan ka pa ba?', still_sub: 'Uulit kami para sa susunod na bisita sa loob ng', still_yes: 'Oo, nandito pa ako',
            paused: 'Naka-pause ang kiosk', paused_sub: 'Umorder sa counter o magtanong sa front desk.',
            not_set: 'Hindi pa naka-set up ang kiosk', not_set_sub: 'Magtanong sa aming staff.',
            offline: 'May problema sa koneksyon. Subukan ulit.', remove: 'Alisin', added: 'Naidagdag'
        }
    };

    var ICONS = {
        food: '<path d="M7 2v8a3 3 0 0 0 6 0V2M10 2v20M17 2c-1.7 1.3-3 3.7-3 7s1.3 4 3 4v9"/>',
        bed: '<path d="M3 18V6M3 13h18v5M21 18v-3a4 4 0 0 0-4-4h-6v2"/><circle cx="7.5" cy="10.5" r="2"/>',
        spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
        back: '<path d="M15 18l-6-6 6-6"/>', plus: '<path d="M12 5v14M5 12h14"/>', check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>', send: '<path d="M4 12l16-8-6 16-2.5-6.5z"/>',
        speaker: '<path d="M4 9v6h4l5 4V5L8 9zM16.5 8.5a5 5 0 0 1 0 7"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
        bag: '<path d="M5 8h14l-1 13H6zM9 8V6a3 3 0 0 1 6 0v2"/>', plate: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/>'
    };
    function icon(name) { return '<svg class="k-icon" viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || '') + '</svg>'; }
    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    var money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    function peso(n) { return money.format(Number(n) || 0); }
    function addDays(iso, n) { var d = new Date(iso + 'T12:00:00'); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); }
    function niceDate(iso) { return new Date(iso + 'T12:00:00').toLocaleDateString(S.lang === 'fil' ? 'fil-PH' : 'en-PH', { weekday: 'short', month: 'short', day: 'numeric' }); }

    /* ---------- State ---------- */
    var S;
    function fresh() {
        var today = S && S.data ? S.data.hotel.today : new Date().toISOString().slice(0, 10);
        return {
            token: S ? S.token : '', data: S ? S.data : null, lang: S ? S.lang : 'en',
            screen: 'home', cat: null, cart: { lines: [], count: 0, subtotal: 0, service_charge: 0, total: 0 }, orderType: 'Take-out',
            stay: { arrival: today, departure: addDays(today, 1), guests: 2 }, rooms: null, roomDraft: null,
            form: { name: '', note: '', first_name: '', last_name: '', phone: '', email: '', requests: '', consent: false },
            ai: { open: false, msgs: [], busy: false, speak: S ? S.ai.speak : false, retryAt: 0 },
            done: null, error: '', busy: false
        };
    }
    S = fresh();
    function t(k) { return (WORDS[S.lang] && WORDS[S.lang][k]) || WORDS.en[k] || k; }

    /* ---------- Server ---------- */
    function api(action, body, retried) {
        var opts = { headers: { 'X-Kiosk-Key': key, 'Accept': 'application/json' }, credentials: 'same-origin' };
        var url = API + '?action=' + encodeURIComponent(action);
        if (body) {
            var form = new URLSearchParams();
            form.set('action', action);
            Object.keys(body).forEach(function (k) { if (body[k] !== undefined && body[k] !== null) form.set(k, body[k]); });
            opts.method = 'POST';
            opts.body = form;
            opts.headers['X-CSRF-Token'] = S.token;
            opts.headers['Content-Type'] = 'application/x-www-form-urlencoded';
            url = API;
        }
        return fetch(url, opts).then(function (res) {
            return res.json().catch(function () { return { ok: false, error: t('offline') }; }).then(function (json) {
                if (json.token) S.token = json.token;
                if (res.status === 419 && !retried && body) return api(action, body, true);
                if (res.status === 403 && json.code === 'kiosk') { S.screen = 'not_set'; render(); }
                if (json.cart) { S.cart = json.cart; }
                if (json.order_type) { S.orderType = json.order_type; }
                return json;
            });
        }, function () { return { ok: false, error: t('offline') }; });
    }

    function load() {
        if (!/^[a-f0-9]{32}$/.test(key)) { S.screen = 'not_set'; render(); return; }
        api('state').then(function (json) {
            if (!json.ok) { if (S.screen !== 'not_set') { S.screen = 'home'; toast(json.error || t('offline'), true); } render(); setTimeout(load, 15000); return; }
            S.data = json;
            S.stay.arrival = json.hotel.today;
            S.stay.departure = addDays(json.hotel.today, 1);
            if (json.room_draft) S.roomDraft = json.room_draft;
            render();
        });
    }

    /* ---------- Drawing ---------- */
    function render() {
        var keepScroll = root.querySelector('.k-scroll');
        var scroll = keepScroll && keepScroll.dataset.screen === S.screen ? keepScroll.scrollTop : 0;
        var aiPanel = root.querySelector('.k-ai');
        root.innerHTML = top() + '<div class="k-main"><div class="k-screen">' + screen() + '</div></div>';
        var main = root.querySelector('.k-main');
        if (S.ai.open) {
            if (aiPanel) main.appendChild(aiPanel); else main.insertAdjacentHTML('beforeend', aiHtml());
            renderMsgs();
        }
        var sc = root.querySelector('.k-scroll');
        if (sc) { sc.dataset.screen = S.screen; sc.scrollTop = scroll; }
        if (S.screen === 'done_order' && S.done && S.done.status_url) drawQr();
    }

    function top() {
        if (!S.data || S.screen === 'not_set') return '';
        return '<header class="k-top"><button class="k-brand" type="button" data-go="home"><img src="' + esc(LOGO) + '" alt=""><span><b>ATIÉRA</b><small>' + esc(S.data.kiosk.name) + '</small></span></button>'
            + (S.data.kiosk.ai && !S.ai.open && S.screen !== 'home' && S.screen.indexOf('done') !== 0 ? '<button class="k-pill k-pill-ai" type="button" data-act="ai-open"><span class="k-orb"></span>' + t('ask_ai') + '</button>' : '')
            + (S.screen !== 'home' ? '<button class="k-pill" type="button" data-act="restart">' + t('start_over') + '</button>' : '')
            + '<span class="k-lang" role="group" aria-label="Language"><button type="button" data-lang="en" aria-pressed="' + (S.lang === 'en') + '">EN</button><button type="button" data-lang="fil" aria-pressed="' + (S.lang === 'fil') + '">FIL</button></span>'
            + '</header>';
    }

    function screen() {
        if (S.screen === 'not_set') return '<div class="k-done"><img src="' + esc(LOGO) + '" alt="" width="44" height="56" style="margin:auto"><h2>' + t('not_set') + '</h2><p class="k-muted">' + t('not_set_sub') + '</p></div>';
        if (!S.data) return '<div class="k-loading"><p>…</p></div>';
        if (!S.data.kiosk.enabled) return '<div class="k-done"><h2>' + t('paused') + '</h2><p class="k-muted">' + t('paused_sub') + '</p></div>';
        switch (S.screen) {
            case 'type': return typeScreen();
            case 'menu': return menuScreen();
            case 'cart': return cartScreen();
            case 'done_order': return doneOrder();
            case 'rooms': return roomsScreen();
            case 'room_form': return roomForm();
            case 'done_room': return doneRoom();
        }
        return homeScreen();
    }

    function homeScreen() {
        var k = S.data.kiosk, c = '';
        if (k.takes_food) c += '<button class="k-choice" type="button" data-go="type">' + icon('food') + '<b>' + t('order_food') + '</b><span>' + t('order_food_sub') + '</span></button>';
        if (k.takes_rooms) c += '<button class="k-choice" type="button" data-go="rooms">' + icon('bed') + '<b>' + t('book_room') + '</b><span>' + t('book_room_sub') + '</span></button>';
        if (k.ai && !S.ai.open) c += '<button class="k-choice k-choice-ai" type="button" data-act="ai-open">' + icon('spark') + '<b>' + t('ask_ai') + '</b><span>' + t('ask_ai_sub') + '</span></button>';
        var h = S.data.hotel;
        return '<div class="k-home"><div class="k-home-hero"><p class="k-eyebrow">ATIÉRA Hotel &amp; Restaurant</p><h1>' + t('welcome') + ' <em class="k-gold">ATIÉRA</em></h1><p>' + t('tagline') + '</p></div>'
            + '<div class="k-choices">' + c + '</div>'
            + '<div class="k-home-foot"><span>' + icon('info') + ' ' + t('pay_counter') + '</span>'
            + (S.data.outlet ? '<span>' + esc(S.data.outlet.name) + ' · ' + esc(S.data.outlet.hours) + '</span>' : '')
            + (k.takes_rooms ? '<span>Check-in ' + esc(time12(h.checkin)) + ' · Check-out ' + esc(time12(h.checkout)) + '</span>' : '') + '</div></div>';
    }
    function time12(hms) { if (!hms) return ''; var p = hms.split(':'), h = +p[0]; return ((h % 12) || 12) + ':' + p[1] + (h < 12 ? ' AM' : ' PM'); }

    function typeScreen() {
        return '<div class="k-center"><h2>' + t('how_eat') + '</h2><div class="k-pair">'
            + '<button class="k-choice" type="button" data-type="Dine-in">' + icon('plate') + '<b>' + t('dine_in') + '</b><span>' + t('dine_in_sub') + '</span></button>'
            + '<button class="k-choice" type="button" data-type="Take-out">' + icon('bag') + '<b>' + t('take_out') + '</b><span>' + t('take_out_sub') + '</span></button>'
            + '</div><div><button class="ui-button ui-button-secondary ui-button-touch k-back" type="button" data-go="home">' + icon('back') + t('back') + '</button></div></div>';
    }

    function qtyOf(id) { var l = S.cart.lines.filter(function (x) { return x.menu_item_id === id; })[0]; return l ? l.qty : 0; }

    function menuScreen() {
        var menu = S.data.menu, cats = [];
        menu.forEach(function (m) { if (cats.indexOf(m.category) < 0) cats.push(m.category); });
        if (!S.cat || cats.indexOf(S.cat) < 0) S.cat = cats[0];
        var outlet = S.data.outlet;
        var head = !outlet.open ? '<p class="k-error">' + esc(outlet.name) + ' ' + t('closed') + ' · ' + esc(outlet.hours) + '</p>' : '';
        var dishes = menu.filter(function (m) { return m.category === S.cat; }).map(function (m) {
            var q = qtyOf(m.id);
            return '<div class="k-dish' + (q ? ' is-picked' : '') + '">' + (q ? '<span class="k-badge">' + q + '</span>' : '')
                + (m.photo ? '<img class="k-dish-photo" src="' + esc(m.photo) + '" alt="" loading="lazy">' : '<span class="k-mono" aria-hidden="true">' + esc(m.name.charAt(0)) + '</span>') + '<b>' + esc(m.name) + '</b>'
                + (m.description ? '<small>' + esc(m.description) + '</small>' : '')
                + '<div class="k-dish-foot"><span class="k-price">' + peso(m.price) + '</span>'
                + '<button class="k-add" type="button" data-add="' + esc(m.id) + '" aria-label="Add ' + esc(m.name) + '"' + (outlet.open ? '' : ' disabled') + '>' + icon('plus') + '</button></div></div>';
        }).join('');
        return '<div class="k-menu"><nav class="k-cats" aria-label="Menu">' + cats.map(function (c) {
            return '<button class="k-cat" type="button" data-cat="' + esc(c) + '" aria-pressed="' + (c === S.cat) + '">' + esc(c) + '</button>';
        }).join('') + '</nav><div class="k-scroll">' + head + '<div class="k-dishes"><h2 class="k-group-title">' + esc(S.cat || '') + '</h2>' + (dishes || '<p class="k-muted">—</p>') + '</div></div></div>'
            + cartBar(t('review'), 'cart');
    }

    function cartBar(label, go) {
        return '<div class="k-bar"><div class="k-bar-sum"><b>' + peso(S.cart.total) + '</b><span>' + S.cart.count + ' ' + t('items') + ' · ' + (S.orderType === 'Dine-in' ? t('dine_in') : t('take_out')) + '</span></div>'
            + '<button class="ui-button ui-button-secondary ui-button-touch k-btn" type="button" data-go="type">' + t('back') + '</button>'
            + '<button class="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn" type="button" data-go="' + go + '"' + (S.cart.count ? '' : ' disabled') + '>' + label + '</button></div>';
    }

    function cartScreen() {
        var c = S.cart, open = S.data.outlet.open;
        var lines = c.lines.length ? '<ul class="k-lines">' + c.lines.map(function (l) {
            return '<li class="k-line"><div><b>' + esc(l.name) + '</b><small>' + peso(l.unit_price) + '</small>'
                + '<input data-note="' + esc(l.menu_item_id) + '" maxlength="120" value="' + esc(l.notes || '') + '" placeholder="' + esc(t('note_ph')) + '" aria-label="' + esc(t('note_ph')) + '"></div>'
                + '<div class="k-qty"><button type="button" data-qty="' + esc(l.menu_item_id) + '" data-step="-1" aria-label="−">−</button><output>' + l.qty + '</output><button type="button" data-qty="' + esc(l.menu_item_id) + '" data-step="1" aria-label="+">+</button></div>'
                + '<b>' + peso(l.qty * l.unit_price) + '</b></li>';
        }).join('') + '</ul>' : '<p class="k-muted">' + t('empty_cart') + '</p>';
        var totals = '<div class="k-totals"><div><span>' + t('subtotal') + '</span><span>' + peso(c.subtotal) + '</span></div>'
            + (c.service_charge > 0 ? '<div><span>' + t('service') + '</span><span>' + peso(c.service_charge) + '</span></div>' : '')
            + '<div class="k-grand"><span>' + t('total') + '</span><span>' + peso(c.total) + '</span></div><p class="k-muted k-small">' + t('vat') + '</p></div>';
        var side = '<div><p class="k-eyebrow">' + t('how_eat') + '</p><div class="k-chips" style="margin-bottom:18px">'
            + '<button class="k-chip" type="button" data-type-only="Dine-in" aria-pressed="' + (S.orderType === 'Dine-in') + '">' + t('dine_in') + '</button>'
            + '<button class="k-chip" type="button" data-type-only="Take-out" aria-pressed="' + (S.orderType === 'Take-out') + '">' + t('take_out') + '</button></div>'
            + (S.error ? '<p class="k-error" role="alert">' + esc(S.error) + '</p>' : '')
            + (!open ? '<p class="k-error">' + t('closed_long') + ' ' + esc(S.data.outlet.hours) + '</p>' : '')
            + '<label class="k-field"><span>' + t('your_name') + ' <small>(' + t('name_hint') + ')</small></span><input class="k-input" data-form="name" maxlength="60" autocomplete="off" value="' + esc(S.form.name) + '" placeholder="' + esc(t('name_ph')) + '"></label>'
            + '<label class="k-field"><span>' + t('order_note') + ' <small>(' + t('optional') + ')</small></span><input class="k-input" data-form="note" maxlength="200" autocomplete="off" value="' + esc(S.form.note) + '"></label>'
            + '<input class="k-honey" data-form="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
            + '<p class="k-note">' + icon('info') + '<span>' + t('pay_note') + '</span></p>'
            + '<button class="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn k-btn-wide" type="button" data-act="send-order" style="margin-top:18px"' + (c.count && open && S.form.name.trim() && !S.busy ? '' : ' disabled') + '>' + (S.busy ? t('sending') : t('send_order') + ' · ' + peso(c.total)) + '</button></div>';
        return '<div class="k-scroll"><button class="ui-button ui-button-secondary ui-button-touch k-back" type="button" data-go="menu">' + icon('back') + t('add_more') + '</button>'
            + '<div class="k-two"><div><h2 style="margin:8px 0 18px">' + t('your_order') + '</h2>' + lines + totals + '</div>' + side + '</div></div>';
    }

    function doneOrder() {
        var d = S.done;
        return '<div class="k-done"><div class="k-check-mark">' + icon('check') + '</div><h2>' + t('order_sent') + '</h2>'
            + '<div class="k-ticket"><span>' + t('your_no') + '</span><strong>' + esc(d.ref_no) + '</strong><span>' + esc(d.name) + ' · ' + esc(d.type) + '</span></div>'
            + '<p style="font-size:24px;margin:0">' + t('pay_at_counter') + ' <b>' + peso(d.total) + '</b></p>'
            + '<div class="k-qr" data-qr><span>' + t('scan_follow') + '</span></div>'
            + '<div><button class="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn" type="button" data-act="restart">' + t('new_order') + '</button></div></div>';
    }
    function drawQr() {
        var box = root.querySelector('[data-qr]');
        if (!box || !window.qrcode) { if (box) box.remove(); return; }
        var qr = window.qrcode(0, 'M'); qr.addData(S.done.status_url); qr.make();
        box.insertAdjacentHTML('afterbegin', qr.createImgTag(5, 4));
        var img = box.querySelector('img'); if (img) img.alt = t('scan_follow');
    }

    function roomsScreen() {
        var s = S.stay, today = S.data.hotel.today;
        var stay = '<div class="k-stay">'
            + '<label class="k-field"><span>' + t('arrive') + '</span><input class="k-input" type="date" data-stay="arrival" min="' + esc(today) + '" value="' + esc(s.arrival) + '"></label>'
            + '<label class="k-field"><span>' + t('leave') + '</span><input class="k-input" type="date" data-stay="departure" min="' + esc(addDays(today, 1)) + '" value="' + esc(s.departure) + '"></label>'
            + '<div class="k-field"><span>' + t('guests') + '</span><div class="k-qty"><button type="button" data-guests="-1" aria-label="−">−</button><output>' + s.guests + '</output><button type="button" data-guests="1" aria-label="+">+</button></div></div>'
            + '<button class="ui-button ui-button-primary ui-button-touch k-btn" type="button" data-act="find-rooms"' + (S.busy ? ' disabled' : '') + '>' + t('find_rooms') + '</button>'
            + '<div class="k-chips" style="grid-column:1/-1"><button class="k-chip" type="button" data-quick="0,1">' + t('tonight') + '</button><button class="k-chip" type="button" data-quick="1,1">' + t('tomorrow') + '</button><button class="k-chip" type="button" data-quick="0,2">' + t('two_nights') + '</button></div></div>';
        var list = '';
        if (S.rooms) {
            list = '<div class="k-rooms">' + S.rooms.rooms.map(function (r) {
                var off = r.state !== 'open';
                return '<div class="k-room' + (off ? ' is-off' : '') + '">' + (r.photo ? '<img src="' + esc(r.photo) + '" alt="" loading="lazy">' : '')
                    + '<div class="k-room-body"><h3>' + esc(r.name) + '</h3><span class="k-muted">' + t('sleeps') + ' ' + r.max_guests + (r.amenities ? ' · ' + esc(r.amenities) : '') + '</span>'
                    + (r.state === 'open' ? '<span class="k-stamp">' + peso(r.total) + ' · ' + r.nights + ' ' + t('nights') + '</span><span class="k-tag">' + r.free + ' ' + t('free') + '</span>'
                        : '<span class="k-tag is-off">' + (r.state === 'full' ? t('full') : t('too_small') + ' ' + r.max_guests) + '</span>')
                    + (off ? '' : '<button class="ui-button ui-button-primary ui-button-touch k-btn k-btn-wide" type="button" data-room="' + esc(r.type_id) + '">' + t('choose') + '</button>') + '</div></div>';
            }).join('') + '</div>';
        }
        return '<div class="k-scroll"><button class="ui-button ui-button-secondary ui-button-touch k-back" type="button" data-go="home">' + icon('back') + t('back') + '</button><h2 style="margin:8px 0 18px">' + t('stay_title') + '</h2>'
            + (S.error ? '<p class="k-error" role="alert">' + esc(S.error) + '</p>' : '') + stay + list + '</div>';
    }

    function roomForm() {
        var d = S.roomDraft, f = S.form;
        if (!d) { S.screen = 'rooms'; return roomsScreen(); }
        var ok = f.first_name.trim() && f.last_name.trim() && f.phone.trim() && f.consent && !S.busy;
        return '<div class="k-scroll"><button class="ui-button ui-button-secondary ui-button-touch k-back" type="button" data-go="rooms">' + icon('back') + t('change_room') + '</button>'
            + '<div class="k-two"><div><h2 style="margin:8px 0 18px">' + t('your_details') + '</h2>'
            + (S.error ? '<p class="k-error" role="alert">' + esc(S.error) + '</p>' : '')
            + '<div class="k-grid2"><label class="k-field"><span>' + t('first') + '</span><input class="k-input" data-form="first_name" maxlength="80" autocomplete="off" value="' + esc(f.first_name) + '"></label>'
            + '<label class="k-field"><span>' + t('last') + '</span><input class="k-input" data-form="last_name" maxlength="80" autocomplete="off" value="' + esc(f.last_name) + '"></label></div>'
            + '<div class="k-grid2"><label class="k-field"><span>' + t('mobile') + '</span><input class="k-input" data-form="phone" type="tel" inputmode="tel" maxlength="16" placeholder="09171234567" autocomplete="off" value="' + esc(f.phone) + '"></label>'
            + '<label class="k-field"><span>' + t('email') + ' <small>(' + t('optional') + ')</small></span><input class="k-input" data-form="email" type="email" inputmode="email" maxlength="120" autocomplete="off" value="' + esc(f.email) + '"></label></div>'
            + '<label class="k-field"><span>' + t('requests') + ' <small>(' + t('optional') + ')</small></span><textarea class="k-input" data-form="requests" maxlength="400">' + esc(f.requests) + '</textarea></label>'
            + '<input class="k-honey" data-form="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
            + '<label class="k-check"><input type="checkbox" data-form="consent"' + (f.consent ? ' checked' : '') + '><span>' + t('consent') + '</span></label></div>'
            + '<div class="k-room"><div class="k-room-body"><p class="k-eyebrow">' + t('book_room') + '</p><h3>' + esc(d.name) + '</h3>'
            + '<span>' + esc(niceDate(d.arrival)) + ' → ' + esc(niceDate(d.departure)) + '</span><span class="k-muted">' + d.nights + ' ' + t('nights') + ' · ' + d.guests + ' ' + t('guests').toLowerCase() + '</span>'
            + '<span class="k-stamp">' + peso(d.total) + ' ' + t('for_stay') + '</span><p class="k-note">' + icon('info') + '<span>' + t('go_desk') + '</span></p>'
            + '<button class="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn k-btn-wide" type="button" data-act="send-room"' + (ok ? '' : ' disabled') + '>' + (S.busy ? t('sending') : t('send_request')) + '</button></div></div></div></div>';
    }

    function doneRoom() {
        var d = S.done;
        return '<div class="k-done"><div class="k-check-mark">' + icon('check') + '</div><h2>' + t('request_sent') + '</h2>'
            + '<div class="k-ticket"><span>' + t('your_ref') + '</span><strong>' + esc(d.res_no) + '</strong><span>' + esc(d.room) + ' · ' + esc(niceDate(d.arrival)) + ' → ' + esc(niceDate(d.departure)) + '</span></div>'
            + '<p style="font-size:24px;margin:0">' + peso(d.total) + ' · ' + d.nights + ' ' + t('nights') + '</p><p class="k-muted" style="max-width:36ch;margin:0 auto">' + t('go_desk') + '</p>'
            + '<div><button class="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn" type="button" data-act="restart">' + t('new_order') + '</button></div></div>';
    }

    /* ---------- AI helper ---------- */
    var Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
    function aiHtml() {
        var chips = [];
        if (S.data.kiosk.takes_food) chips.push('chip1', 'chip2', 'chip4');
        if (S.data.kiosk.takes_rooms) chips.push('chip3');
        return '<aside class="k-ai" aria-label="' + esc(t('ai_title')) + '"><div class="k-ai-head"><img class="k-ai-logo' + (S.ai.busy ? ' is-busy' : '') + '" src="' + esc(BRAND || LOGO) + '" alt="ATIÉRA"><span><b>' + t('ai_title') + '</b><small>' + t('ai_sub') + '</small></span>'
            + ('speechSynthesis' in window ? '<button class="k-round' + (S.ai.speak ? ' is-gold' : '') + '" type="button" data-act="ai-speak" aria-pressed="' + S.ai.speak + '" title="' + esc(t('ai_voice')) + '">' + icon('speaker') + '<span class="sr-only">' + t('ai_voice') + '</span></button>' : '')
            + '<button class="k-round" type="button" data-act="ai-close" title="' + esc(t('close')) + '">' + icon('x') + '<span class="sr-only">' + t('close') + '</span></button></div>'
            + '<div class="k-msgs" role="log" aria-live="polite"></div>'
            + '<div class="k-ai-chips">' + chips.map(function (c) { return '<button class="k-chip" type="button" data-say="' + esc(t(c)) + '">' + esc(t(c)) + '</button>'; }).join('') + '</div>'
            + '<form class="k-ai-form" data-ai-form>' + (Speech ? '<button class="k-round" type="button" data-act="ai-mic" title="' + esc(t('ai_listen')) + '">' + icon('mic') + '<span class="sr-only">' + t('ai_listen') + '</span></button>' : '')
            + '<input class="k-input" name="message" maxlength="500" autocomplete="off" placeholder="' + esc(t('ai_ph')) + '" aria-label="' + esc(t('ai_ph')) + '">'
            + '<button class="k-round is-gold" type="submit" title="' + esc(t('ai_send')) + '">' + icon('send') + '<span class="sr-only">' + t('ai_send') + '</span></button></form></aside>';
    }
    function renderMsgs() {
        var box = root.querySelector('.k-msgs');
        if (!box) return;
        var msgs = [{ who: 'bot', text: t('ai_hello') }].concat(S.ai.msgs);
        box.innerHTML = msgs.map(function (m) { return '<div class="k-msg k-msg-' + m.who + '">' + esc(m.text) + '</div>'; }).join('')
            + (S.ai.busy ? '<div class="k-msg k-msg-bot"><span class="k-typing"><i></i><i></i><i></i></span></div>' : '');
        box.scrollTop = box.scrollHeight;
        var logo = root.querySelector('.k-ai .k-ai-logo');
        if (logo) logo.classList.toggle('is-busy', S.ai.busy);
    }
    function openAi() {
        if (!S.ai.open) { S.ai.open = true; render(); }
        var input = root.querySelector('.k-ai-form input');
        if (input) input.focus({ preventScroll: true });
    }
    function closeAi() {
        S.ai.open = false;
        var p = root.querySelector('.k-ai'); if (p) p.remove();
        if (window.speechSynthesis) speechSynthesis.cancel();
        render();
    }
    function askAi(text) {
        text = String(text || '').trim();
        if (!text || S.ai.busy) return;
        if (S.ai.retryAt > Date.now()) { S.ai.msgs.push({ who: 'err', text: t('offline') }); renderMsgs(); return; }
        S.ai.msgs.push({ who: 'me', text: text });
        S.ai.busy = true;
        renderMsgs();
        api('ai', { message: text }).then(function (json) {
            S.ai.busy = false;
            if (!json.ok) {
                if (json.retry_after) S.ai.retryAt = Date.now() + json.retry_after * 1000;
                S.ai.msgs.push({ who: 'err', text: json.error || t('offline') });
                renderMsgs();
                return;
            }
            S.ai.msgs.push({ who: 'bot', text: json.reply });
            applyAi(json);
            speak(json.reply);
        });
    }
    function applyAi(json) {
        var ev = json.events || {};
        if (json.room_draft) S.roomDraft = json.room_draft;
        if (ev.rooms) { S.rooms = ev.rooms; S.stay = { arrival: ev.rooms.arrival, departure: ev.rooms.departure, guests: ev.rooms.guests }; }
        var next = S.screen;
        if (ev.screen === 'room_form' && S.roomDraft) next = 'room_form';
        else if (ev.screen === 'rooms') next = 'rooms';
        else if (ev.screen === 'cart') next = 'cart';
        else if (ev.cart && ['home', 'type', 'rooms', 'room_form'].indexOf(S.screen) >= 0) next = 'menu';
        S.error = '';
        S.screen = next;
        render();
    }
    function speak(text) {
        if (!S.ai.speak || !window.speechSynthesis) return;
        speechSynthesis.cancel();
        var u = new SpeechSynthesisUtterance(text);
        u.lang = S.lang === 'fil' ? 'fil-PH' : 'en-PH';
        u.rate = 1.02;
        speechSynthesis.speak(u);
    }
    var listening = null;
    function listen(btn) {
        if (!Speech) return;
        if (listening) { listening.stop(); return; }
        var rec = new Speech();
        rec.lang = S.lang === 'fil' ? 'fil-PH' : 'en-PH';
        rec.interimResults = true;
        rec.maxAlternatives = 1;
        var input = root.querySelector('.k-ai-form input');
        rec.onresult = function (e) {
            var said = Array.prototype.map.call(e.results, function (r) { return r[0].transcript; }).join(' ');
            if (input) input.value = said;
            if (e.results[e.results.length - 1].isFinal) { rec.stop(); if (input) input.value = ''; askAi(said); }
        };
        rec.onend = function () { listening = null; btn.classList.remove('is-live'); };
        rec.onerror = function () { listening = null; btn.classList.remove('is-live'); };
        listening = rec;
        btn.classList.add('is-live');
        try { rec.start(); } catch (e) { listening = null; btn.classList.remove('is-live'); }
    }

    /* ---------- Actions ---------- */
    function go(screen) { S.error = ''; S.screen = screen; render(); }
    function restart() {
        if (window.speechSynthesis) speechSynthesis.cancel();
        api('reset', {});
        var keep = { token: S.token, data: S.data, lang: S.lang, speak: S.ai.speak };
        S = fresh(); S.token = keep.token; S.data = keep.data; S.lang = 'en'; S.ai.speak = keep.speak;
        if (S.data) { S.stay.arrival = S.data.hotel.today; S.stay.departure = addDays(S.data.hotel.today, 1); }
        hideIdle();
        render();
        load(); // pick up menu and setting changes between guests
    }
    function setQty(id, qty, note) {
        var body = { id: id, qty: Math.max(0, Math.min(20, qty)) };
        if (note !== undefined) body.note = note;
        return api('cart', body).then(function (json) { if (!json.ok) toast(json.error, true); render(); });
    }
    function sendOrder() {
        if (S.busy) return;
        S.busy = true; S.error = ''; render();
        var honey = root.querySelector('[data-form="website"]');
        api('order', { name: S.form.name, note: S.form.note, website: honey ? honey.value : '' }).then(function (json) {
            S.busy = false;
            if (!json.ok) { S.error = json.error || t('offline'); render(); return; }
            S.done = json.order; S.screen = 'done_order'; S.ai.open = false; render();
        });
    }
    function findRooms() {
        S.busy = true; S.error = ''; render();
        api('rooms', S.stay).then(function (json) {
            S.busy = false;
            if (!json.ok) { S.error = json.error || t('offline'); S.rooms = null; } else { S.rooms = json.rooms; }
            render();
        });
    }
    function sendRoom() {
        if (S.busy) return;
        var d = S.roomDraft, f = S.form, honey = root.querySelector('[data-form="website"]');
        S.busy = true; S.error = ''; render();
        api('room', { type_id: d.type_id, arrival: d.arrival, departure: d.departure, guests: d.guests, first_name: f.first_name, last_name: f.last_name,
            phone: f.phone, email: f.email, requests: f.requests, consent: f.consent ? '1' : '', website: honey ? honey.value : '' }).then(function (json) {
            S.busy = false;
            if (!json.ok) { S.error = json.error || t('offline'); render(); return; }
            S.done = json.request; S.screen = 'done_room'; S.ai.open = false; render();
        });
    }

    root.addEventListener('click', function (e) {
        var el = e.target.closest('button');
        if (!el || el.disabled) return;
        var d = el.dataset;
        if (d.go) { go(d.go); return; }
        if (d.lang) { S.lang = d.lang; var p = root.querySelector('.k-ai'); if (p) p.remove(); render(); return; }
        if (d.type || d.typeOnly) {
            S.orderType = d.type || d.typeOnly;
            api('type', { type: S.orderType }).then(function () { if (d.type) go('menu'); else render(); });
            return;
        }
        if (d.cat) { S.cat = d.cat; var sc = root.querySelector('.k-scroll'); if (sc) sc.scrollTop = 0; render(); return; }
        if (d.add) { setQty(d.add, qtyOf(d.add) + 1).then(function () { toast(t('added')); }); return; }
        if (d.qty) { setQty(d.qty, qtyOf(d.qty) + parseInt(d.step, 10)); return; }
        if (d.guests) { S.stay.guests = Math.max(1, Math.min(12, S.stay.guests + parseInt(d.guests, 10))); S.rooms = null; render(); return; }
        if (d.quick) { var q = d.quick.split(','); S.stay.arrival = addDays(S.data.hotel.today, +q[0]); S.stay.departure = addDays(S.stay.arrival, +q[1]); findRooms(); return; }
        if (d.room) {
            var r = S.rooms.rooms.filter(function (x) { return x.type_id === d.room; })[0];
            S.roomDraft = { type_id: r.type_id, name: r.name, arrival: S.rooms.arrival, departure: S.rooms.departure, guests: S.rooms.guests, nights: r.nights, total: r.total };
            go('room_form'); return;
        }
        if (d.say) { askAi(d.say); return; }
        switch (d.act) {
            case 'restart': restart(); break;
            case 'ai-open': openAi(); break;
            case 'ai-close': closeAi(); break;
            case 'ai-mic': listen(el); break;
            case 'ai-speak': S.ai.speak = !S.ai.speak; if (!S.ai.speak && window.speechSynthesis) speechSynthesis.cancel(); el.classList.toggle('is-gold', S.ai.speak); el.setAttribute('aria-pressed', S.ai.speak); break;
            case 'send-order': sendOrder(); break;
            case 'find-rooms': findRooms(); break;
            case 'send-room': sendRoom(); break;
        }
    });

    root.addEventListener('input', function (e) {
        var el = e.target;
        if (el.dataset.form && el.dataset.form !== 'website') {
            S.form[el.dataset.form] = el.type === 'checkbox' ? el.checked : el.value;
            var btn = root.querySelector('[data-act="send-order"], [data-act="send-room"]');
            if (btn) {
                var f = S.form;
                btn.disabled = S.busy || (btn.dataset.act === 'send-order'
                    ? !(S.cart.count && S.data.outlet.open && f.name.trim())
                    : !(f.first_name.trim() && f.last_name.trim() && f.phone.trim() && f.consent));
            }
        }
        if (el.dataset.stay) { S.stay[el.dataset.stay] = el.value; S.rooms = null; }
    });
    root.addEventListener('change', function (e) {
        var el = e.target;
        if (el.dataset.form === 'consent') { S.form.consent = el.checked; render(); }
        if (el.dataset.note) { setQty(el.dataset.note, qtyOf(el.dataset.note), el.value); }
        if (el.dataset.stay === 'arrival' && S.stay.departure <= S.stay.arrival) { S.stay.departure = addDays(S.stay.arrival, 1); render(); }
    });
    root.addEventListener('submit', function (e) {
        if (!e.target.matches('[data-ai-form]')) return;
        e.preventDefault();
        var input = e.target.querySelector('input');
        askAi(input.value);
        input.value = '';
    });

    /* ---------- Toasts ---------- */
    var toastTimer;
    function toast(text, error) {
        var old = document.querySelector('.k-toast'); if (old) old.remove();
        if (!text) return;
        document.body.insertAdjacentHTML('beforeend', '<div class="k-toast' + (error ? ' is-error' : '') + '" role="status">' + esc(text) + '</div>');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { var el = document.querySelector('.k-toast'); if (el) el.remove(); }, error ? 4500 : 1400);
    }

    /* ---------- Start over when the guest walks away ---------- */
    var last = Date.now(), counting = null;
    ['pointerdown', 'keydown', 'input'].forEach(function (type) {
        document.addEventListener(type, function () { last = Date.now(); }, true);
    });
    function busyScreen() { return S.screen !== 'home' || S.ai.msgs.length > 0 || S.cart.count > 0; }
    function hideIdle() { if (counting) { clearInterval(counting); counting = null; } var o = document.querySelector('.k-overlay'); if (o) o.remove(); }
    setInterval(function () {
        if (counting || S.screen === 'not_set') return;
        var idle = Date.now() - last;
        if ((S.screen === 'done_order' || S.screen === 'done_room') && idle > DONE_MS) { restart(); return; }
        if (!busyScreen() || idle < IDLE_MS || S.busy || S.ai.busy) return;
        var left = IDLE_COUNT;
        document.body.insertAdjacentHTML('beforeend', '<div class="k-overlay" role="alertdialog" aria-modal="true"><div class="k-dialog"><h2>' + t('still') + '</h2><p class="k-muted">' + t('still_sub') + '</p><div class="k-count">' + left + '</div><button class="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn" type="button" data-still>' + t('still_yes') + '</button></div></div>');
        var overlay = document.querySelector('.k-overlay');
        overlay.querySelector('[data-still]').addEventListener('click', function () { last = Date.now(); hideIdle(); });
        counting = setInterval(function () {
            left--;
            var c = overlay.querySelector('.k-count'); if (c) c.textContent = left;
            if (left <= 0) restart();
        }, 1000);
    }, 1000);

    // Keep the kiosk's menu and settings fresh while nobody is using it.
    setInterval(function () { if (!busyScreen() && !counting && S.screen !== 'not_set') load(); }, 5 * 60 * 1000);
    document.addEventListener('contextmenu', function (e) { e.preventDefault(); });

    load();
})();
