(() => {
    const $ = (s, from = document) => from.querySelector(s);
    const $$ = (s, from = document) => Array.from(from.querySelectorAll(s));

    const burger = $('.burger');
    if (burger) burger.addEventListener('click', () => burger.setAttribute('aria-expanded', $('.top').classList.toggle('open')));

    document.addEventListener('click', event => {
        const menu = $('.usermenu[open]');
        if (menu && !menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('submit', event => {
        const question = (event.submitter && event.submitter.getAttribute('data-confirm')) || event.target.getAttribute('data-confirm');
        if (question && !window.confirm(question)) { event.preventDefault(); return; }
        const button = event.submitter;
        if (button && event.target.hasAttribute('data-draft')) setTimeout(() => { button.disabled = true; }, 0);
    });

    function insert(area, before, after = '') {
        const start = area.selectionStart, end = area.selectionEnd;
        const picked = area.value.slice(start, end);
        area.value = area.value.slice(0, start) + before + picked + after + area.value.slice(end);
        area.focus();
        const at = picked || !after ? start + before.length + picked.length + after.length : start + before.length;
        area.setSelectionRange(at, at);
        area.dispatchEvent(new Event('input', { bubbles: true }));
    }

    async function send(page, data) {
        const form = new FormData();
        const csrf = $('input[name=csrf]');
        form.append('csrf', csrf ? csrf.value : '');
        Object.keys(data).forEach(key => form.append(key, data[key]));
        const answer = await fetch('?p=' + page, { method: 'POST', body: form, credentials: 'same-origin' });
        if (!answer.ok) throw new Error(answer.status);
        return answer;
    }

    $$('.editor').forEach(editor => {
        const area = $('textarea', editor), preview = $('.preview', editor), see = $('[data-preview]', editor);
        $$('[data-tag]', editor).forEach(button => button.addEventListener('click', () => {
            const tag = button.dataset.tag;
            if (tag === 'url') {
                const link = window.prompt('Адрес ссылки', 'https://');
                if (link && link !== 'https://') insert(area, '[url=' + link.trim() + ']', '[/url]');
            } else if (tag === 'img' || tag === 'video') {
                const link = window.prompt(tag === 'img' ? 'Адрес картинки' : 'Ссылка на видео YouTube', 'https://');
                if (link && link !== 'https://') insert(area, '[' + tag + ']' + link.trim() + '[/' + tag + ']');
            } else if (tag === 'list') insert(area, '[list]\n[*]', '\n[/list]');
            else insert(area, '[' + tag + ']', '[/' + tag + ']');
        }));

        const file = $('[data-upload]', editor), status = $('.uploading', editor), max = Number(file.dataset.max);
        let queue = Promise.resolve(), waiting = 0;
        function upload(picked) {
            Array.from(picked).forEach(one => {
                if (one.size > max) { window.alert('«' + one.name + '» слишком большой: до ' + Math.floor(max / 1048576) + ' МБ. Длинное видео вставьте ссылкой.'); return; }
                waiting++;
                queue = queue.then(() => new Promise(done => {
                    const request = new XMLHttpRequest(), form = new FormData();
                    form.append('csrf', ($('input[name=csrf]') || {}).value || '');
                    form.append('file', one, one.name || 'screenshot.png');
                    const finish = message => {
                        waiting--; status.hidden = waiting === 0;
                        if (message) window.alert(message);
                        done();
                    };
                    status.hidden = false;
                    status.textContent = 'Загружается «' + one.name + '»…';
                    request.upload.onprogress = event => { if (event.lengthComputable) status.textContent = 'Загружается «' + one.name + '»: ' + Math.round(event.loaded / event.total * 100) + '%'; };
                    request.onerror = () => finish('Файл не загрузился: проверьте соединение.');
                    request.onload = () => {
                        let result = null;
                        try { result = JSON.parse(request.responseText.slice(Math.max(0, request.responseText.indexOf('{"')))); } catch (error) { result = null; }
                        if (!result || result.error) return finish(result ? result.error : 'Файл не загрузился. Возможно, он слишком большой.');
                        const tag = { image: 'img', video: 'video', audio: 'audio', file: 'file' }[result.kind];
                        area.hidden = false;
                        insert(area, (tag === 'file' ? '[file=' + result.name.replace(/[\[\]]/g, '') + ']' : '[' + tag + ']') + result.url + '[/' + tag + ']\n');
                        finish();
                    };
                    request.open('POST', '?p=upload');
                    request.send(form);
                }));
            });
        }
        file.addEventListener('change', () => { upload(file.files); file.value = ''; });
        area.addEventListener('paste', event => {
            const pasted = event.clipboardData ? Array.from(event.clipboardData.files) : [];
            if (pasted.length) { event.preventDefault(); upload(pasted); }
        });
        const dragged = event => event.dataTransfer && Array.from(event.dataTransfer.types).includes('Files');
        editor.addEventListener('dragover', event => { if (dragged(event)) { event.preventDefault(); editor.classList.add('drop'); } });
        editor.addEventListener('dragleave', event => { if (!editor.contains(event.relatedTarget)) editor.classList.remove('drop'); });
        editor.addEventListener('drop', event => {
            if (!dragged(event)) return;
            event.preventDefault();
            editor.classList.remove('drop');
            upload(event.dataTransfer.files);
        });
        const owner = editor.closest('form');
        if (owner) owner.addEventListener('submit', event => {
            if (waiting) { event.preventDefault(); event.stopPropagation(); window.alert('Подождите: файл ещё загружается.'); }
        });

        see.addEventListener('click', async () => {
            if (!preview.hidden) { preview.hidden = true; area.hidden = false; see.classList.remove('on'); return; }
            try {
                preview.innerHTML = await (await send('preview', { message: area.value })).text();
                preview.hidden = false; area.hidden = true; see.classList.add('on');
            } catch (error) { window.alert('Предпросмотр сейчас недоступен.'); }
        });
    });

    function say(text) {
        let toast = $('.toast');
        if (!toast) { toast = document.createElement('div'); toast.className = 'toast'; toast.setAttribute('role', 'status'); document.body.appendChild(toast); }
        toast.textContent = text;
        toast.classList.add('on');
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => toast.classList.remove('on'), 2200);
    }

    document.addEventListener('click', async event => {
        const source = event.target.closest('[data-copy]');
        if (!source || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const link = source.dataset.copy;
        try {
            await navigator.clipboard.writeText(link);
            say('Ссылка скопирована');
        } catch (error) { window.prompt('Скопируйте ссылку', link); }
    });

    document.addEventListener('click', event => {
        const button = event.target.closest('.add-r');
        $$('.picker.open').forEach(p => { if (!button || !p.contains(button)) p.classList.remove('open'); });
        if (button) button.parentElement.classList.toggle('open');
    });

    const award = $('.award');
    if (award) { setTimeout(() => award.classList.add('on'), 300); setTimeout(() => award.classList.remove('on'), 7000); }

    const find = $('[data-find]');
    if (find) find.addEventListener('input', () => {
        const q = find.value.trim().toLowerCase();
        $$('.picks .pick').forEach(p => { p.hidden = !!q && !p.dataset.title.includes(q); });
    });

    const showcase = $('#showcase');
    if (showcase) {
        const max = Number(showcase.dataset.max), order = $('input[name=order]', showcase), slots = $('.slots', showcase), pool = $$('[data-pool]');
        let chosen = order.value ? order.value.split(',') : [], dragged = null;
        const pictures = {}, names = {};
        pool.forEach(p => { pictures[p.dataset.pool] = $('img', p).getAttribute('src'); names[p.dataset.pool] = p.dataset.title; });
        const note = on => { $('.full-note', showcase).hidden = !on; };
        function draw() {
            slots.textContent = '';
            for (let n = 0; n < max; n++) {
                const key = chosen[n], slot = document.createElement('div');
                slot.className = 'slot' + (key ? ' full' : '');
                slot.dataset.n = n;
                if (!key) slot.textContent = n + 1;
                else {
                    slot.draggable = true;
                    slot.title = names[key] || '';
                    const img = document.createElement('img');
                    img.src = pictures[key]; img.alt = names[key] || '';
                    slot.appendChild(img);
                    const controls = document.createElement('div');
                    controls.className = 'ctl';
                    [['‹', 'left'], ['×', 'out'], ['›', 'right']].forEach(([text, act]) => {
                        const b = document.createElement('button');
                        b.type = 'button'; b.textContent = text; b.dataset.act = act;
                        controls.appendChild(b);
                    });
                    slot.appendChild(controls);
                }
                slots.appendChild(slot);
            }
            order.value = chosen.join(',');
            $('[data-used]', showcase).textContent = chosen.length;
            pool.forEach(p => p.classList.toggle('on', chosen.includes(p.dataset.pool)));
        }
        function place(key, at) {
            const was = chosen.indexOf(key);
            if (was >= 0) { chosen.splice(was, 1); chosen.splice(Math.min(at, chosen.length), 0, key); }
            else if (chosen.length >= max && at >= chosen.length) { note(true); return; }
            else if (chosen.length >= max) chosen.splice(at, 1, key);
            else chosen.splice(Math.min(at, chosen.length), 0, key);
            draw();
        }
        slots.addEventListener('click', event => {
            const button = event.target.closest('[data-act]');
            if (!button) return;
            const n = Number(button.closest('.slot').dataset.n), act = button.dataset.act;
            if (act === 'out') { chosen.splice(n, 1); note(false); }
            else {
                const to = n + (act === 'left' ? -1 : 1);
                if (to >= 0 && to < chosen.length) [chosen[n], chosen[to]] = [chosen[to], chosen[n]];
            }
            draw();
        });
        pool.forEach(p => p.addEventListener('click', () => {
            const at = chosen.indexOf(p.dataset.pool);
            if (at >= 0) { chosen.splice(at, 1); note(false); }
            else if (chosen.length >= max) { note(true); return; }
            else chosen.push(p.dataset.pool);
            draw();
        }));
        document.addEventListener('dragstart', event => {
            const from = event.target.closest && event.target.closest('.slot.full, [data-pool]');
            if (!from) return;
            dragged = from.dataset.pool || chosen[from.dataset.n];
            from.classList.add('drag');
            event.dataTransfer.setData('text/plain', dragged);
        });
        slots.addEventListener('dragover', event => {
            const slot = event.target.closest('.slot');
            if (!slot || !dragged) return;
            event.preventDefault();
            $$('.slot', slots).forEach(s => s.classList.toggle('over', s === slot));
        });
        slots.addEventListener('drop', event => {
            const slot = event.target.closest('.slot');
            if (!slot || !dragged) return;
            event.preventDefault();
            place(dragged, Number(slot.dataset.n));
            dragged = null;
        });
        document.addEventListener('dragend', () => { dragged = null; $$('.drag, .over').forEach(x => x.classList.remove('drag', 'over')); });
        draw();
    }

    const strip = $('.strip[data-sort]');
    if (strip) {
        const items = () => $$('.tro', strip);
        const keys = () => items().map(t => t.dataset.key);
        const restore = order => order.forEach(key => strip.appendChild(items().find(t => t.dataset.key === key)));
        let held = null, saved = keys(), queue = Promise.resolve(), swallow = false;
        const release = () => setTimeout(() => { swallow = false; }, 80);

        function lift() {
            const picture = $('img', held.el), box = picture.getBoundingClientRect();
            held.on = true;
            held.start = keys();
            held.dx = held.x - box.left;
            held.dy = held.y - box.top;
            held.ghost = picture.cloneNode();
            held.ghost.className = 'tro-ghost';
            held.ghost.style.width = box.width + 'px';
            held.ghost.style.height = box.height + 'px';
            document.body.appendChild(held.ghost);
            held.el.classList.add('drag');
            strip.classList.add('sorting');
            document.documentElement.classList.add('grabbing');
            follow(held.x, held.y);
        }
        function follow(x, y) {
            held.ghost.style.transform = 'translate(' + (x - held.dx) + 'px,' + (y - held.dy) + 'px)';
            const list = items(), box = strip.getBoundingClientRect();
            const px = x - box.left - strip.clientLeft, py = y - box.top - strip.clientTop;
            let to = 0, near = Infinity;
            list.forEach((t, i) => {
                const away = Math.hypot(t.offsetLeft + t.offsetWidth / 2 - px, t.offsetTop + t.offsetHeight / 2 - py);
                if (away < near) { near = away; to = i; }
            });
            const from = list.indexOf(held.el);
            if (to === from) return;
            const was = list.map(t => [t, t.offsetLeft, t.offsetTop]);
            strip.insertBefore(held.el, to > from ? list[to].nextSibling : list[to]);
            was.forEach(([t, left, top]) => {
                const mx = left - t.offsetLeft, my = top - t.offsetTop;
                if (t !== held.el && (mx || my) && t.animate) t.animate([{ transform: 'translate(' + mx + 'px,' + my + 'px)' }, { transform: 'none' }], 160);
            });
        }
        function save() {
            const order = keys();
            queue = queue.then(async () => {
                if (order.join() === saved.join()) return;
                try {
                    const answer = await send('showcase', { do: 'sort', order: order.join(',') });
                    if (answer.status !== 204) throw new Error(answer.status);
                    saved = order;
                    say('Порядок сохранён');
                } catch (error) {
                    restore(saved);
                    say('Не сохранилось: обновите страницу');
                }
            });
        }
        function finish(keep, stillPressed) {
            if (!held) return;
            clearTimeout(held.timer);
            if (held.on) {
                held.ghost.remove();
                held.el.classList.remove('drag');
                strip.classList.remove('sorting');
                document.documentElement.classList.remove('grabbing');
                swallow = true;
                if (stillPressed) window.addEventListener('pointerup', release, { once: true }); else release();
                if (keep) save(); else restore(held.start);
            }
            held = null;
        }

        strip.addEventListener('pointerdown', event => {
            const el = event.target.closest('.tro');
            if (!el || held || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey) return;
            held = { el, id: event.pointerId, x: event.clientX, y: event.clientY, touch: event.pointerType === 'touch', on: false };
            if (held.touch) held.timer = setTimeout(lift, 300);
        });
        window.addEventListener('pointermove', event => {
            if (!held || event.pointerId !== held.id) return;
            if (!held.touch && !(event.buttons & 1)) { finish(true); return; }
            if (!held.on) {
                const gone = Math.hypot(event.clientX - held.x, event.clientY - held.y);
                if (held.touch) { if (gone > 10) finish(false); return; }
                if (gone < 6) return;
                lift();
            }
            follow(event.clientX, event.clientY);
        });
        window.addEventListener('pointerup', event => { if (held && event.pointerId === held.id) finish(true); });
        window.addEventListener('pointercancel', event => { if (held && event.pointerId === held.id) finish(false); });
        window.addEventListener('keydown', event => { if (event.key === 'Escape' && held && held.on) finish(false, true); });
        strip.addEventListener('touchmove', event => { if (held && held.on) event.preventDefault(); }, { passive: false });
        strip.addEventListener('contextmenu', event => { if (held && held.touch) event.preventDefault(); });
        strip.addEventListener('dragstart', event => event.preventDefault());
        document.addEventListener('click', event => {
            if (swallow && strip.contains(event.target)) { event.preventDefault(); event.stopPropagation(); }
        }, true);
    }

    $$('[data-quote]').forEach(button => button.addEventListener('click', () => {
        const area = $('#reply textarea');
        if (!area) return;
        area.hidden = false;
        insert(area, button.dataset.quote);
        area.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }));

    const store = (action, key, value) => { try { return localStorage[action + 'Item']('onyx-' + key, value); } catch (error) { return null; } };
    const done = document.cookie.match(/(?:^|; )onyxd=([^;]+)/);
    if (done) { store('remove', decodeURIComponent(done[1])); document.cookie = 'onyxd=; Max-Age=0; path=/'; }
    $$('form[data-draft]').forEach(form => {
        const key = form.dataset.draft;
        const fields = () => $$('input[name]:not([type=hidden]):not([type=file]), textarea[name]', form);
        let saved = null;
        try { saved = JSON.parse(store('get', key) || 'null'); } catch (error) { saved = null; }
        if (saved) fields().forEach(field => { if (!field.value && typeof saved[field.name] === 'string') field.value = saved[field.name]; });
        form.addEventListener('input', () => {
            const values = {};
            fields().forEach(field => { if (field.value) values[field.name] = field.value; });
            if (Object.keys(values).length) store('set', key, JSON.stringify(values)); else store('remove', key);
        });
    });
})();
