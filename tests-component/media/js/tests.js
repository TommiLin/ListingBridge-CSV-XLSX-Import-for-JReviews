/* ListingBridge Tests: grouped AJAX runner. UI adapted from Google Auth Tests. */
(function () {
    'use strict';

    const opts = Joomla.getOptions('com_listingbridgetests') || {};
    const $ = (id) => document.getElementById(id);
    const state = { results: {}, running: false, stop: false };
    const STATUS_ICON = { pass: '✓', fail: '✗', error: '✗', warn: '!', skip: '–', running: '', idle: '' };
    const STATUS_LABEL = { pass: 'passed', fail: 'failed', error: 'error', warn: 'warning', skip: 'skipped' };

    const el = (tag, attrs, children) => {
        const node = document.createElement(tag);
        Object.entries(attrs || {}).forEach(([k, v]) => {
            if (k === 'class') node.className = v;
            else if (k === 'text') node.textContent = v;
            else node.setAttribute(k, v);
        });
        (children || []).forEach((c) => node.appendChild(c));
        return node;
    };

    const allTests = () => opts.groups.flatMap((g) => g.tests.map((t) => Object.assign({ group: g.title }, t)));

    /* ---------- environment ---------- */
    function renderEnv() {
        const grid = $('gat-env-grid');
        (opts.env || []).forEach((section) => {
            const table = el('table');
            section.rows.forEach(([label, value, level]) => {
                const tr = el('tr', {}, [el('td', { text: label }), el('td', { class: level ? 'lvl-' + level : '', text: value })]);
                table.appendChild(tr);
            });
            grid.appendChild(el('div', { class: 'gat-env-section' }, [el('h4', { text: section.title }), table]));
        });
    }

    /* ---------- test list ---------- */
    function renderTests() {
        const root = $('gat-tests');
        opts.groups.forEach((group) => {
            const groupBox = el('input', { type: 'checkbox', checked: 'checked', 'aria-label': group.title });
            const count = el('span', { class: 'gat-count', text: group.tests.length + (group.tests.length === 1 ? ' test' : ' tests') });
            const head = el('div', { class: 'gat-group-head' }, [groupBox, el('span', { text: group.title }), count]);
            const wrap = el('section', { class: 'gat-group', 'data-group': group.id }, [head]);

            groupBox.addEventListener('change', () => {
                wrap.querySelectorAll('.gat-test input[type=checkbox]').forEach((c) => { c.checked = groupBox.checked; });
            });

            group.tests.forEach((test) => {
                const cb = el('input', { type: 'checkbox', checked: 'checked', 'aria-label': test.title });
                const badge = el('span', { class: 'gat-badge idle' });
                const title = el('span', { class: 'gat-title', text: test.title });
                if (test.write) title.appendChild(el('span', { class: 'gat-tag', text: 'writes data' }));
                if (test.risky) title.appendChild(el('span', { class: 'gat-tag', text: 'risky' }));
                if (test.mode === 'browser') title.appendChild(el('span', { class: 'gat-tag', text: 'browser' }));
                const run = el('button', { type: 'button', class: 'btn btn-outline-secondary btn-sm', text: '▶', title: 'Run this test' });
                const time = el('span', { class: 'gat-time' });
                const row = el('div', { class: 'gat-test-row' }, [cb, badge, title, time, run]);
                if (test.desc) row.appendChild(el('div', { class: 'gat-desc', text: test.desc }));
                const details = el('div', { class: 'gat-details' });
                const box = el('div', { class: 'gat-test', 'data-id': test.id }, [row, details]);

                row.tabIndex=0;row.setAttribute('role','group');row.addEventListener('keydown',e=>{if(e.target===row && ['Enter',' '].includes(e.key)){e.preventDefault();box.classList.toggle('open');}});
                row.addEventListener('click', (e) => {
                    if (e.target === cb || e.target === run) return;
                    box.classList.toggle('open');
                });
                run.addEventListener('click', () => runQueue([test.id]));
                wrap.appendChild(box);
            });

            root.appendChild(wrap);
        });
    }

    const testBox = (id) => document.querySelector('.gat-test[data-id="' + id + '"]');

    function paint(id, result) {
        const box = testBox(id);
        if (!box) return;
        const badge = box.querySelector('.gat-badge');
        badge.className = 'gat-badge ' + result.status;
        badge.textContent = STATUS_ICON[result.status] || '';
        badge.title = STATUS_LABEL[result.status] || '';
        box.querySelector('.gat-time').textContent = result.duration != null ? result.duration + ' ms' : '';
        const details = box.querySelector('.gat-details');
        details.textContent = '';
        const ul = el('ul');
        (result.messages || []).forEach((m) => ul.appendChild(el('li', { class: m.level, text: m.text })));
        details.appendChild(ul);
        if (['fail', 'error', 'warn'].includes(result.status)) box.classList.add('open');
    }

    function markRunning(id) {
        const box = testBox(id);
        if (!box) return;
        const badge = box.querySelector('.gat-badge');
        badge.className = 'gat-badge running';
        badge.textContent = '';
        box.querySelector('.gat-time').textContent = '';
    }

    function summarize(total) {
        const counts = { pass: 0, fail: 0, error: 0, warn: 0, skip: 0 };
        let ms = 0;
        Object.values(state.results).forEach((r) => { counts[r.status] = (counts[r.status] || 0) + 1; ms += r.duration || 0; });
        const done = Object.keys(state.results).length;
        const box = $('gat-summary');
        box.textContent = '';
        [['✓ Passed', counts.pass], ['✗ Failed', counts.fail + counts.error], ['! Warnings', counts.warn], ['– Skipped', counts.skip]].forEach(([label, n]) => {
            box.appendChild(el('b', { text: label + ': ' + n }));
        });
        box.appendChild(el('span', { text: 'Completed ' + done + (total ? ' of ' + total : '') + ', ' + (ms / 1000).toFixed(1) + ' s' }));
    }

    /* ---------- server tests ---------- */
    async function runServer(id) {
        const body = new FormData();
        body.append('id', id);
        body.append(opts.token, '1');
        const started = performance.now();

        try {
            const response = await fetch(opts.runUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const text = await response.text();
            try {
                const data = JSON.parse(text);
                if (!data.status) throw new Error('missing status field');
                return data;
            } catch (e) {
                return { id: id, status: 'error', duration: Math.round(performance.now() - started), messages: [{ level: 'fail', text: 'Server returned non-JSON data (HTTP ' + response.status + '). This test most likely caused a fatal PHP error. Start of response: ' + text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300) }] };
            }
        } catch (e) {
            return { id: id, status: 'error', duration: Math.round(performance.now() - started), messages: [{ level: 'fail', text: 'Network error: ' + e.message }] };
        }
    }

    async function runQueue(ids) {
        if(state.running || !ids.length)return;
        state.running=true;state.stop=false;state.results={};$('gat-progress-bar').style.width='0%';document.querySelector('[role=progressbar]').setAttribute('aria-valuenow','0');summarize(ids.length);
        document.querySelectorAll('.gat-test').forEach(box=>{const badge=box.querySelector('.gat-badge');badge.className='gat-badge idle';badge.textContent='';box.querySelector('.gat-time').textContent='';box.querySelector('.gat-details').textContent='';box.classList.remove('open');});
        document.querySelectorAll('.gat-controls button,.gat-test button,.gat input[type=checkbox]').forEach(b=>{b.disabled=true;});
        $('gat-stop').disabled=false;let done=0;
        try {
            for(const id of ids){
                if(state.stop)break;
                markRunning(id);const result=await runServer(id);state.results[id]=result;paint(id,result);done++;
                const progress=Math.round(done/ids.length*100);$('gat-progress-bar').style.width=progress+'%';document.querySelector('[role=progressbar]').setAttribute('aria-valuenow',String(progress));summarize(ids.length);
                if($('gat-opt-stop').checked && ['fail','error'].includes(result.status))break;
            }
        } finally {
            state.running=false;document.querySelectorAll('.gat-controls button,.gat-test button,.gat input[type=checkbox]').forEach(b=>{b.disabled=false;});$('gat-stop').disabled=true;summarize(ids.length);
        }
    }

    const selectedIds = () => Array.from(document.querySelectorAll('.gat-test')).filter((b) => b.querySelector('.gat-test-row input').checked).map((b) => b.getAttribute('data-id'));

    /* ---------- report ---------- */
    function reportText() {
        const lines = ['ListingBridge Tests ' + opts.tool, new Date().toISOString(), ''];
        (opts.env || []).forEach((s) => { lines.push('## ' + s.title); s.rows.forEach(([l, v]) => lines.push(l + ': ' + v)); lines.push(''); });
        lines.push('## Results');
        allTests().forEach((t) => {
            const r = state.results[t.id];
            if (!r) return;
            lines.push('[' + (STATUS_LABEL[r.status] || r.status).toUpperCase() + '] ' + t.id + ' — ' + t.title + ' (' + r.duration + ' ms)');
            (r.messages || []).filter((m) => m.level !== 'ok').forEach((m) => lines.push('    ' + m.level + ': ' + m.text));
        });
        return lines.join('\n');
    }

    async function copyReport() {
        const text = reportText();
        try { await navigator.clipboard.writeText(text); } catch (e) {
            const area = el('textarea'); area.value = text; document.body.appendChild(area); area.select(); document.execCommand('copy'); area.remove();
        }
        $('gat-copy').textContent = 'Copied ✓';
        setTimeout(() => { $('gat-copy').textContent = 'Copy report'; }, 1800);
    }

    function downloadJson() {
        const blob = new Blob([JSON.stringify({ tool: opts.tool, date: new Date().toISOString(), environment: opts.env, results: state.results }, null, 2)], { type: 'application/json' });
        const a = el('a', { href: URL.createObjectURL(blob), download: 'listingbridge-tests-' + Date.now() + '.json' });
        document.body.appendChild(a); a.click(); a.remove(); setTimeout(()=>URL.revokeObjectURL(a.href),1000);
    }

    function init() {
        renderEnv();
        renderTests();
        $('gat-run-all').addEventListener('click', () => runQueue(allTests().map((t) => t.id)));
        $('gat-run-selected').addEventListener('click', () => { const ids = selectedIds(); if (ids.length) runQueue(ids); });
        $('gat-stop').addEventListener('click', () => { state.stop = true; });
        const setAll = (value) => document.querySelectorAll('.gat-group input[type=checkbox]').forEach((c) => { c.checked = value; });
        $('gat-select-all').addEventListener('click', () => setAll(true));
        $('gat-select-none').addEventListener('click', () => setAll(false));
        $('gat-select-failed').addEventListener('click', () => {
            setAll(false);
            Object.entries(state.results).forEach(([id, r]) => {
                if (['fail', 'error', 'warn'].includes(r.status)) { const box = testBox(id); if (box) box.querySelector('.gat-test-row input').checked = true; }
            });
        });
        $('gat-copy').addEventListener('click', copyReport);
        $('gat-download').addEventListener('click', downloadJson);
        summarize(0);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
