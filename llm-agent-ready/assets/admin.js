(function () {
	'use strict';
	var C = window.AgentReady, wrap = document.querySelector('.ar-wrap');
	if (!wrap || !C) return;
	var $ = function (id) { return document.getElementById(id); };
	var FORM = ['identity', 'usage', 'skill', 'schema', 'llms', 'features'];

	/* Tabs */
	var tabs = [].slice.call(document.querySelectorAll('.ar-tabs [data-tab]'));
	function show(name) {
		tabs.forEach(function (t) { var on = t.dataset.tab === name; t.classList.toggle('nav-tab-active', on); t.setAttribute('aria-selected', on); });
		document.querySelectorAll('.ar-panel').forEach(function (p) { p.classList.toggle('is-on', p.dataset.panel === name); });
		var s = document.querySelector('.ar-save'); if (s) s.classList.toggle('is-on', FORM.indexOf(name) > -1);
	}
	if (tabs.length) {
		wrap.classList.add('ar-js');
		tabs.forEach(function (t) { t.addEventListener('click', function (e) { e.preventDefault(); history.replaceState(null, '', '#' + t.dataset.tab); show(t.dataset.tab); }); });
		var bad = document.querySelector('.ar-panel .ar-error'), h = location.hash.slice(1);
		show(bad ? bad.closest('.ar-panel').dataset.panel : (tabs.some(function (t) { return t.dataset.tab === h; }) ? h : tabs[0].dataset.tab));
	}

	/* Repeating rows */
	document.querySelectorAll('.ar-rep').forEach(function (rep) {
		var tpl = rep.querySelector('template'), n = Date.now();
		rep.addEventListener('click', function (e) {
			var b = e.target.closest('button'); if (!b) return;
			var row = b.closest('.ar-row');
			if (b.classList.contains('ar-add')) {
				var d = document.createElement('div'); d.innerHTML = tpl.innerHTML.replace(/__i__/g, n++);
				var r = d.firstElementChild; rep.insertBefore(r, tpl); r.querySelector('input').focus();
			} else if (b.classList.contains('ar-del')) { row.remove(); }
			else if (b.classList.contains('ar-up') && row.previousElementSibling) { rep.insertBefore(row, row.previousElementSibling); }
		});
	});

	/* llms.txt: only what differs from the default is written to the hidden fields */
	function llms() {
		var ui = $('ar-llms-ui'), fs = $('ar-llms-sections'), fi = $('ar-llms-items'); if (!ui) return;
		var secs = JSON.parse(fs.value || '{}'), items = JSON.parse(fi.value || '{}'), PAGE = 40, started = false;
		var el = function (tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; };
		var write = function () { fs.value = JSON.stringify(secs); fi.value = JSON.stringify(items); };
		var send = function (what, more) { var d = {}; new FormData($('ar-form')).forEach(function (v, k) { if (k.indexOf('ar[') === 0) d[k] = v; }); return ajax(what, Object.assign(d, more || {})); };
		function row(it) {
			var r = el('div', 'ar-item'), e = items[it.key] || {}, c = el('input'), t = el('input'), d = el('textarea'), side = el('div', 'ar-item-text'), link = el('a', 'ar-item-url', it.url), back = el('button', 'button-link', 'חזרה לברירת המחדל'), why = el('span', 'ar-item-why', it.why);
			var auto = !it.why;
			c.type = 'checkbox'; c.checked = 'on' in e ? e.on : auto; c.setAttribute('aria-label', 'הצגה בקובץ: ' + it.title);
			t.type = 'text'; t.dir = d.dir = 'auto'; t.value = 'title' in e ? e.title : it.title; d.rows = 2; d.value = 'desc' in e ? e.desc : it.desc; t.setAttribute('aria-label', 'כותרת'); d.setAttribute('aria-label', 'תיאור'); d.placeholder = 'ללא תיאור';
			link.href = it.url; link.target = '_blank'; link.rel = 'noopener'; link.dir = 'ltr'; back.type = 'button';
			var sync = function () {
				var n = {}, tv = t.value.trim(), dv = d.value.replace(/\s*\n\s*/g, ' ').trim();
				if (c.checked !== auto) n.on = c.checked;
				if (tv && tv !== it.title) n.title = tv;
				if (dv !== it.desc) n.desc = dv;
				if (Object.keys(n).length) items[it.key] = n; else delete items[it.key];
				back.hidden = !items[it.key]; r.classList.toggle('is-off', !c.checked); write();
			};
			[c, t, d].forEach(function (x) { x.addEventListener('input', sync); });
			back.addEventListener('click', function () { c.checked = auto; t.value = it.title; d.value = it.desc; sync(); });
			back.hidden = !items[it.key]; r.classList.toggle('is-off', !c.checked);
			var foot = el('div', 'ar-item-foot'); foot.append(link, why, back); side.append(t, d, foot); r.append(c, side); return r;
		}
		function list(host, all) {
			host.textContent = ''; var find = el('input', 'ar-find'), box = el('div'), more = el('button', 'button', 'הצגת עוד'), info = el('p', 'description'), n = PAGE; find.type = 'search'; find.placeholder = 'חיפוש לפי כותרת או כתובת'; find.setAttribute('aria-label', find.placeholder); more.type = 'button';
			var draw = function () {
				var q = find.value.trim().toLowerCase(), hit = all.filter(function (i) { return !q || (i.title + ' ' + i.text[0] + ' ' + i.url).toLowerCase().indexOf(q) > -1; });
				box.textContent = ''; hit.slice(0, n).forEach(function (i) { box.appendChild(row(i)); });
				more.hidden = hit.length <= n; info.textContent = 'מוצגים ' + Math.min(n, hit.length) + ' מתוך ' + hit.length + '.';
			};
			find.addEventListener('input', function () { n = PAGE; draw(); }); find.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
			more.addEventListener('click', function () { n += PAGE; draw(); }); host.append(find, info, box, more); draw();
		}
		function section(key, s, base) {
			var w = el('div', 'ar-sec'), h = el('div', 'ar-row'), c = el('input'), t = el('input'), b = el('button', 'button', 'עמודים'), body = el('div', 'ar-sec-body'); if (key.indexOf('tax:') === 0) b.textContent = 'קטגוריות';
			c.type = 'checkbox'; c.checked = s.on; c.setAttribute('aria-label', 'הצגת האזור ' + s.title); t.type = 'text'; t.dir = 'auto'; t.value = s.title; t.setAttribute('aria-label', 'כותרת האזור'); b.type = 'button'; body.hidden = true; b.setAttribute('aria-expanded', 'false');
			var sync = function () { var tv = t.value.trim(); if (tv === base.title) tv = ''; if (c.checked === base.on && !tv) delete secs[key]; else secs[key] = { on: c.checked, title: tv }; write(); };
			[c, t].forEach(function (x) { x.addEventListener('input', sync); });
			b.addEventListener('click', async function () {
				body.hidden = !body.hidden; b.setAttribute('aria-expanded', String(!body.hidden)); if (body.dataset.ok) return; body.dataset.ok = 1; body.textContent = 'טוען...';
				try { list(body, await send('llms_items', { section: key })); } catch (e) { body.textContent = e.message; delete body.dataset.ok; }
			});
			h.append(c, t, b); w.append(h, body); return w;
		}
		async function start() {
			if (started) return; started = true;
			try {
				var now = await send('llms_sections'), base = await ajax('llms_sections'); ui.textContent = '';
				Object.keys(now).forEach(function (k) { ui.appendChild(section(k, now[k], base[k])); });
			} catch (e) { ui.textContent = e.message; started = false; }
		}
		tabs.forEach(function (t) { if (t.dataset.tab === 'llms') { t.addEventListener('click', start); if (t.classList.contains('nav-tab-active')) start(); } });
		var only = document.querySelector('input[type=checkbox][name="ar[llms][only_lang]"]'); if (only) only.addEventListener('change', function () { if (started) { started = false; start(); } });
		$('ar-llms-preview').addEventListener('click', function () { busy(this, async function () { var o = $('ar-llms-out'); o.hidden = false; o.textContent = 'טוען...'; o.textContent = await send('llms_preview'); }, $('ar-llms-out')); });
	}

	/* Results table */
	function table(host) {
		host.textContent = '';
		var t = document.createElement('table'); t.className = 'widefat ar-res'; var b = document.createElement('tbody'); t.appendChild(b); host.appendChild(t);
		var words = { pass: 'תקין', fail: 'נכשל', warn: 'לתשומת לב' };
		return function (state, text, detail, word) {
			var tr = document.createElement('tr'); tr.className = 'ar-' + state;
			var a = document.createElement('td'), c = document.createElement('td'); a.textContent = word || words[state]; c.textContent = text;
			if (detail) { var p = document.createElement('pre'); p.textContent = detail; c.appendChild(p); }
			tr.appendChild(a); tr.appendChild(c); b.appendChild(tr);
		};
	}
	function ajax(what, more) {
		var f = new FormData(); f.append('action', 'agent_ready'); f.append('_ajax_nonce', C.nonce); f.append('do', what);
		Object.keys(more || {}).forEach(function (k) { f.append(k, more[k]); });
		return fetch(C.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
			if (!j || !j.success) throw new Error((j && j.data) || 'הפעולה נכשלה.'); return j.data;
		});
	}
	/* Always as an anonymous visitor */
	async function get(url, headers) {
		var r = await fetch(url, { cache: 'no-store', credentials: 'omit', headers: headers || {} });
		return { status: r.status, type: r.headers.get('content-type') || '', cf: (r.headers.get('cf-cache-status') || '').toUpperCase(), link: r.headers.get('link') || '', body: await r.text() };
	}
	var HTML = { Accept: 'text/html,application/xhtml+xml,*/*;q=0.8' };
	var abs = function (p) { return C.base + encodeURI(p); };
	var ltr = function (t) { return '\u2066' + t + '\u2069'; };
	var nice = function (u) { try { return ltr(decodeURI(u)); } catch (e) { return ltr(u); } };
	var busy = async function (btn, fn, host) {
		btn.disabled = true; var t = btn.textContent; btn.textContent = 'רץ...';
		try { await fn(); } catch (e) { table(host)('fail', e.message || 'הבדיקה נכשלה.'); }
		btn.disabled = false; btn.textContent = t;
	};
	if (location.origin !== new URL(C.home).origin && ($('ar-check') || $('ar-compare'))) {
		var w = document.createElement('div'); w.className = 'notice notice-warning inline'; w.textContent = 'כתובת הניהול שונה מכתובת האתר, ולכן הבדיקות מהדפדפן עלולות להיכשל. כדאי להיכנס לניהול דרך ' + C.home; $('ar-check').parentNode.before(w);
	}

	llms();

	/* ---- Compare old and new ---- */
	function lineDiff(a, b) {
		var x = a.split('\n'), y = b.split('\n'), count = function (l) { var m = new Map(); l.forEach(function (s) { m.set(s, (m.get(s) || 0) + 1); }); return m; };
		var cx = count(x), cy = count(y), take = function (l, other) { var m = new Map(other); return l.filter(function (s) { var n = m.get(s) || 0; if (n) { m.set(s, n - 1); return false; } return true; }); };
		var out = take(x, cy).map(function (s) { return '- ' + s; }).concat(take(y, cx).map(function (s) { return '+ ' + s; }));
		return out.length ? out.slice(0, 60).join('\n') + (out.length > 60 ? '\n…' : '') : 'אותן שורות בסדר אחר, או הבדל ברווחים.';
	}
	function sorted(v) { if (Array.isArray(v)) return v.map(sorted); if (v && typeof v === 'object') { var o = {}; Object.keys(v).sort().forEach(function (k) { o[k] = sorted(v[k]); }); return o; } return v; }
	var pretty = function (v) { return JSON.stringify(sorted(v), null, 1); };
	function inner(html, id) { var m = html.match(new RegExp('<script[^>]*id="' + id + '"[^>]*>([\\s\\S]*?)<\\/script>')); return m ? m[1] : ''; }
	function entity(html, id) {
		var re = /<script[^>]*type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g, m, hit = null;
		while ((m = re.exec(html))) { try { var j = JSON.parse(m[1]); [].concat(j['@graph'] || j).forEach(function (n) { if (n && n['@id'] === id) hit = n; }); } catch (e) { /* not ours */ } }
		return hit;
	}
	function balanced(s, from) { var i = s.indexOf('{', from), d = 0, q = false; for (var j = i; i > -1 && j < s.length; j++) { var c = s[j]; if (q) { if (c === '\\') j++; else if (c === '"') q = false; } else if (c === '"') q = true; else if (c === '{') d++; else if (c === '}' && !--d) return s.slice(i, j + 1); } return ''; }
	function mcp(js) {
		if (!js) return '';
		var o = { info: null, tools: [] };
		try {
			if (js.indexOf('var c=') > -1) { var c = JSON.parse(balanced(js, js.indexOf('var c='))); o.info = c.info; Object.keys(c.tools).forEach(function (k) { o.tools.push(c.tools[k].name + ' | ' + c.tools[k].description); }); }
			else { o.info = JSON.parse(balanced(js, js.indexOf('var info'))); var re = /name:\s*'([a-z0-9_]+)',\s*description:\s*'((?:[^'\\]|\\.)*)'/g, m; while ((m = re.exec(js))) o.tools.push(m[1] + ' | ' + m[2].replace(/\\(.)/g, '$1')); }
		} catch (e) { return js; }
		return pretty(o);
	}
	async function compare() {
		var add = table($('ar-compare-out')), token = await ajax('token'), diffs = 0, n = 0;
		var fresh = function (p) { return get(C.home + '?ar_preview_path=' + encodeURIComponent(p) + '&ar_assume_negotiation=1&r=' + Math.random(), { 'X-Agent-Ready-Token': token }); };
		var put = function (name, a, b) { n++; if (a === b) add('pass', name, '', 'זהה'); else { diffs++; add('warn', name, lineDiff(a, b), 'שונה'); } };
		for (var i = 0; i < C.paths.length; i++) {
			var p = C.paths[i], o = await get(abs(p)), w = await fresh(p);
			if (w.status !== 200) { diffs++; add('fail', ltr(p) + ': הגרסה החדשה לא החזירה תוכן (' + w.status + ').'); continue; }
			if (o.status !== 200 || o.type.indexOf('text/html') > -1) { add('warn', ltr(p) + ': לא קיים בגרסה הישנה, ויתווסף.', '', 'חדש'); continue; }
			put(ltr(p), o.body, w.body);
		}
		var home = await get(C.home, HTML), a = inner(home.body, 'ar-store-schema'), b = inner((await fresh('@schema')).body, 'ar-store-schema');
		if (b) {
			var next = JSON.parse(b), prev = a ? JSON.parse(a) : null;
			if (!prev) {
				/* The older version may have extended the entity of the SEO plugin: compare the same fields there. */
				var node = entity(home.body, next['@id']);
				if (node) { prev = {}; Object.keys(next).forEach(function (k) { if (k in node) prev[k] = node[k]; }); delete next['@context']; delete prev['@context']; }
			}
			put('נתונים מובנים' + (a ? ' בדף הבית' : ' בתוך הישות של תוסף ה-SEO'), prev ? pretty(prev) : '', pretty(next));
		} else if (a) put('נתונים מובנים בדף הבית', pretty(JSON.parse(a)), '');
		var rb = await get(abs('/robots.txt')); var tidy = function (t) { return t.replace(/\r/g, '').replace(/\n{2,}/g, '\n').trim(); }; put('קובץ robots.txt', tidy(rb.body), tidy((await fresh('@robots')).body));
		put('כלי WebMCP', mcp(inner(home.body, '[a-z]+-webmcp')), mcp(inner((await fresh('@webmcp')).body, 'ar-webmcp')));
		add(diffs ? 'warn' : 'pass', diffs ? 'נמצאו ' + diffs + ' הבדלים. שורה עם מינוס קיימת היום, ושורה עם פלוס תופיע אחרי המעבר.' : 'כל ' + n + ' הפלטים זהים.', '', 'סיכום');
	}
	if ($('ar-compare')) $('ar-compare').addEventListener('click', function () { busy(this, compare, $('ar-compare-out')); });

	/* ---- Checks ---- */
	async function htmlPages(add) {
		var bad = [];
		for (var i = 0; i < C.samples.length; i++) {
			var u = C.samples[i], r = await get(u, HTML);
			if (r.type.indexOf('markdown') > -1) { bad.push(u); add('fail', 'עמוד שמוגש לגולשים כ-Markdown: ' + nice(u)); continue; }
			var miss = [];
			if (C.live && C.on.webmcp && r.body.indexOf('ar-webmcp') < 0) miss.push('כלי WebMCP');
			if (C.live && C.on.links && C.on.md && !/rel="alternate" type="text\/markdown"/.test(r.body)) miss.push('קישור לגרסת Markdown');
			if (r.status !== 200) add('fail', 'עמוד שחזר עם קוד ' + r.status + ': ' + nice(u));
			else if (miss.length) add('warn', 'עמוד תקין, אבל חסר בו ' + miss.join(' ו') + '. ייתכן שזה עותק ישן מהמטמון: ' + nice(u));
			else add('pass', 'עמוד HTML תקין: ' + nice(u));
			if (i === 0 && C.live && C.on.links) {
				/* Ask again: only the copy from the cache shows whether visitors' pages carry the headers. */
				var has = function (x) { return /rel="?describedby|rel="?sitemap/.test(x.link); }, again = await get(u, HTML); again = await get(u, HTML);
				if (has(r) && has(again)) add('pass', 'כותרות Link מופיעות בדף הבית.');
				else if (has(r)) add('warn', 'כותרות Link נעלמות כשדף הבית מגיע מהמטמון. כדאי להפעיל "כותרות Link דרך htaccess" בלשונית היכולות.');
				else add('warn', 'כותרות Link לא מופיעות בדף הבית. אם יש WP Rocket, אפשר להפעיל "כותרות Link דרך htaccess" בלשונית היכולות.');
			}
		}
		return bad;
	}
	async function check() {
		var add = table($('ar-check-out')), bad = await htmlPages(add);
		if (C.live) {
			for (var i = 0; i < C.paths.length; i++) {
				var p = C.paths[i], r = await get(abs(p));
				if (r.status === 200 && r.type.indexOf('text/html') < 0) {
					var now = await get(abs(p) + '?ar_check=' + Math.random().toString(36).slice(2));
					if (now.status === 200 && now.body !== r.body) add('warn', 'קובץ זמין, אבל השרת מגיש עותק ישן מהמטמון: ' + ltr(p) + '. צריך לנקות את המטמון של השרת (Engintron או Nginx) או של Cloudflare.');
					else add('pass', 'קובץ זמין: ' + ltr(p));
				} else add('fail', 'קובץ לא זמין (' + r.status + '): ' + ltr(p));
			}
			if (C.llmsFile) add('fail', 'קובץ llms.txt פיזי בשרת מוגש במקום הקובץ של התוסף. צריך לכבות את יצירת llms.txt בתוסף ה-SEO, או למחוק את הקובץ.');
			if (C.on.llms) { var l = await get(abs('/llms.txt')); if (l.status === 200 && l.type.indexOf('text/html') < 0) add('pass', 'קובץ llms.txt קיים.'); else add('fail', 'קובץ llms.txt לא קיים. יש להפעיל אותו בתוסף ה-SEO, או לכבות את ההפניה אליו.'); }
			var s = await get(abs(C.sitemap)); add(s.status === 200 ? 'pass' : 'fail', 'מפת האתר ' + ltr(C.sitemap) + (s.status === 200 ? ' זמינה.' : ' לא זמינה (' + s.status + ').'));
		} else add('warn', 'התוסף עדיין לא פעיל באתר, ולכן נבדקו רק עמודי ה-HTML.');
		if (C.negotiation && C.live && !bad.length) {
			for (var j = 0; j < C.samples.length; j++) {
				var u = C.samples[j], m = await get(u, { Accept: 'text/markdown' }), h = await get(u, HTML);
				if (h.type.indexOf('markdown') > -1) { bad.push(u); add('fail', 'הרעלת מטמון: בקשת HTML קיבלה Markdown: ' + nice(u)); }
				else if (m.type.indexOf('markdown') < 0) add('warn', 'בקשת Markdown קיבלה HTML מהמטמון. הגולשים לא מושפעים: ' + nice(u));
				else if (m.cf && ['DYNAMIC', 'BYPASS'].indexOf(m.cf) < 0) { bad.push(u); add('fail', 'תגובת Markdown נשמרת ב-Cloudflare (מצב ' + m.cf + '): ' + nice(u)); }
				else add('pass', 'הגשת Markdown בטוחה: ' + nice(u));
			}
		}
		if (bad.length && C.negotiation) {
			await ajax('disable', { why: 'הבדיקה מהדפדפן מצאה בעיית מטמון בעמודים: ' + bad.map(nice).join(' , ') });
			add('fail', 'הגשת Markdown לפי Accept כובתה. צריך לנקות עכשיו את המטמון של Cloudflare או של השרת.');
		}
	}
	if ($('ar-check')) $('ar-check').addEventListener('click', function () { busy(this, check, $('ar-check-out')); });

	/* ---- Negotiation: probe on random URLs, then enable, then verify real pages ---- */
	async function probe() {
		var host = $('ar-neg-out'), add = table(host);
		if ($('ar-ack') && !$('ar-ack').checked) { add('fail', 'צריך לסמן שחוק העקיפה קיים ב-Cloudflare.'); return; }
		var token = await ajax('token');
		for (var i = 0; i < C.samples.length; i++) {
			var u = new URL(C.samples[i]); u.searchParams.set('ar_check', Math.random().toString(36).slice(2));
			var m = await get(u.href, { Accept: 'text/markdown', 'X-Agent-Ready-Token': token }), h = await get(u.href, HTML), h2 = await get(u.href, HTML);
			if (h.type.indexOf('markdown') > -1 || h2.type.indexOf('markdown') > -1) { add('fail', 'שכבת מטמון שמרה Markdown והגישה אותו לבקשת HTML. היכולת נשארת כבויה. הבדיקה נעשתה על כתובת אקראית, והגולשים לא הושפעו.'); return; }
			if (m.type.indexOf('markdown') < 0) { add('fail', 'בקשת Markdown לא הגיעה לתוסף: ' + nice(C.samples[i]) + '. היכולת נשארת כבויה.'); return; }
			if (m.cf && ['DYNAMIC', 'BYPASS'].indexOf(m.cf) < 0) { add('fail', 'מערכת Cloudflare עלולה לשמור את התגובה (מצב ' + m.cf + '). צריך לתקן את חוק העקיפה.'); return; }
			add('pass', 'בדיקה מקדימה עברה: ' + nice(C.samples[i]));
		}
		await ajax('enable', { ack: '1' });
		for (i = 0; i < C.samples.length; i++) {
			await get(C.samples[i], { Accept: 'text/markdown' });
			var r = await get(C.samples[i], HTML);
			if (r.type.indexOf('markdown') > -1) {
				await ajax('disable', { why: 'מיד אחרי ההפעלה, עמוד הוגש לגולשים כ-Markdown: ' + nice(C.samples[i]) });
				add('fail', 'אחרי ההפעלה נמצאה הרעלת מטמון, והיכולת כובתה. צריך לנקות עכשיו את המטמון של Cloudflare או של השרת.'); return;
			}
		}
		add('pass', 'הגשת Markdown לפי Accept פעילה, והעמודים ממשיכים להגיע לגולשים כ-HTML.');
	}
	if ($('ar-neg-on')) $('ar-neg-on').addEventListener('click', function () { busy(this, probe, $('ar-neg-out')); });
	if ($('ar-neg-off')) $('ar-neg-off').addEventListener('click', function () { busy(this, async function () { await ajax('disable'); location.reload(); }, $('ar-neg-out')); });
})();
