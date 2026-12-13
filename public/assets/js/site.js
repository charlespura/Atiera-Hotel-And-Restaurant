/* ATIERA guest website (/booking/): menu, header shadow, photo galleries, date pairs and table times. */
(function () {
    'use strict';

    // Guest mobile numbers: keep digits and one leading +, so a pasted "+63 917-123-4567" becomes "+639171234567".
    // The server accepts 09XXXXXXXXX, +639XXXXXXXXX, or + and 8 to 15 digits for a number abroad.
    document.querySelectorAll('[data-mobile]').forEach(function (input) {
        var clean = function () {
            var raw = input.value;
            var next = (raw.trim().charAt(0) === '+' ? '+' : '') + raw.replace(/\D/g, '').slice(0, 15);
            if (next !== raw) input.value = next; // only rewrite when needed, so the cursor does not jump
        };
        input.addEventListener('input', clean);
        clean();
    });

    // Mobile menu.
    var menu = document.querySelector('[data-site-menu]');
    var nav = document.getElementById('site-nav');
    if (menu && nav) {
        menu.addEventListener('click', function () {
            var open = menu.getAttribute('aria-expanded') !== 'true';
            menu.setAttribute('aria-expanded', String(open));
            nav.classList.toggle('is-open', open);
        });
        nav.addEventListener('click', function (event) {
            if (event.target.closest('a')) {
                menu.setAttribute('aria-expanded', 'false');
                nav.classList.remove('is-open');
            }
        });
    }

    // Header line once the page scrolls.
    var header = document.querySelector('.site-header');
    if (header) {
        var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 8); };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    // Photo galleries: a thumbnail shows its photo in the main frame.
    document.querySelectorAll('[data-gallery]').forEach(function (gallery) {
        var main = gallery.querySelector('[data-gallery-main]');
        gallery.addEventListener('click', function (event) {
            var thumb = event.target.closest('button[data-src]');
            if (!thumb || !main) return;
            main.src = thumb.getAttribute('data-src');
            main.alt = thumb.getAttribute('data-alt') || '';
            gallery.querySelectorAll('button[data-src]').forEach(function (b) { b.classList.toggle('is-active', b === thumb); });
        });
    });

    // Departure is always after arrival.
    function nextDay(value) {
        var d = new Date(value + 'T00:00:00');
        d.setDate(d.getDate() + 1);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    document.querySelectorAll('[data-arrival]').forEach(function (arrival) {
        var form = arrival.closest('form');
        var departure = form && form.querySelector('[data-departure]');
        if (!departure) return;
        var sync = function () {
            if (!arrival.value) return;
            var min = nextDay(arrival.value);
            departure.min = min;
            if (!departure.value || departure.value < min) departure.value = min;
        };
        arrival.addEventListener('change', sync);
        sync();
    });

    // Table request: the times follow the chosen restaurant; today's past times are hidden.
    var tableForm = document.querySelector('[data-table-form]');
    if (tableForm) {
        var outlet = tableForm.querySelector('[data-outlet]');
        var date = tableForm.querySelector('[data-table-date]');
        var time = tableForm.querySelector('[data-table-time]');
        var label = function (slot) {
            var parts = slot.split(':');
            var h = Number(parts[0]);
            return ((h % 12) || 12) + ':' + parts[1] + ' ' + (h < 12 ? 'AM' : 'PM');
        };
        var rebuild = function () {
            var option = outlet.options[outlet.selectedIndex];
            var slots = [];
            try { slots = JSON.parse(option.getAttribute('data-slots') || '[]'); } catch (e) { slots = []; }
            var now = new Date();
            var today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
            var earliest = new Date(now.getTime() + 60 * 60 * 1000);
            var keep = time.value || '19:00';
            time.innerHTML = '';
            slots.forEach(function (slot) {
                if (date.value === today) {
                    var at = new Date(date.value + 'T' + slot + ':00');
                    if (at < earliest) return;
                }
                var o = document.createElement('option');
                o.value = slot;
                o.textContent = label(slot);
                if (slot === keep) o.selected = true;
                time.appendChild(o);
            });
            if (!time.options.length) {
                var none = document.createElement('option');
                none.value = '';
                none.textContent = 'No times left that day';
                time.appendChild(none);
            }
        };
        outlet.addEventListener('change', rebuild);
        date.addEventListener('change', rebuild);
        rebuild();
    }
})();
