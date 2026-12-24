(function () {
	'use strict';
	var md = document.querySelector('.mlgp-md');
	if (!md) { return; }
	document.body.appendChild(md); // fora de qualquer container do tema (position:fixed sem surpresa)
	var box = md.querySelector('.mlgp-md__box');
	var ajax = md.getAttribute('data-ajax');
	var tsKey = md.getAttribute('data-ts');
	var tsIds = {}, lastFocus = null;

	function panel(n) { return md.querySelector('[data-mlgp-panel="' + n + '"]'); }
	function show(n) {
		var ps = md.querySelectorAll('[data-mlgp-panel]');
		for (var i = 0; i < ps.length; i++) { ps[i].hidden = ps[i].getAttribute('data-mlgp-panel') !== n; }
		var ts = md.querySelectorAll('[data-mlgp-tab]');
		for (var j = 0; j < ts.length; j++) {
			if (ts[j].getAttribute('role') === 'tab') { ts[j].setAttribute('aria-selected', ts[j].getAttribute('data-mlgp-tab') === n ? 'true' : 'false'); }
		}
		renderTs(n);
		var f = panel(n).querySelector('input:not([type=hidden]):not([tabindex="-1"])');
		if (f) { setTimeout(function () { f.focus(); }, 30); }
	}
	function renderTs(n) {
		var form = panel(n);
		if (!tsKey || tsIds[n] !== undefined || form.tagName !== 'FORM') { return; }
		var holder = form.querySelector('.mlgp-md__ts');
		if (!holder) { // pagina guardada em cache antes da atualizacao
			holder = document.createElement('div');
			holder.className = 'mlgp-md__ts';
			form.insertBefore(holder, form.querySelector('.mlgp-md__msg'));
		}
		var tries = 0;
		tsIds[n] = null;
		(function go() {
			if (window.turnstile) { tsIds[n] = window.turnstile.render(holder, { sitekey: tsKey, language: 'pt-br', size: 'flexible' }); return; }
			if (++tries < 60) { setTimeout(go, 150); } else { delete tsIds[n]; }
		})();
	}
	function resetTs(n) {
		if (window.turnstile && tsIds[n]) { window.turnstile.reset(tsIds[n]); } // cada resposta vale uma vez so
	}
	function open(n) {
		lastFocus = document.activeElement;
		md.hidden = false;
		document.documentElement.classList.add('mlgp-md-on');
		show(n);
	}
	function close() {
		md.hidden = true;
		document.documentElement.classList.remove('mlgp-md-on');
		if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
	}
	function msg(form, text, ok) {
		var m = form.querySelector('.mlgp-md__msg');
		if (!m) { return; }
		m.textContent = text || '';
		m.className = 'mlgp-md__msg' + (ok ? ' is-ok' : '');
	}

	document.addEventListener('click', function (e) {
		var o = e.target.closest ? e.target.closest('[data-mlgp-open]') : null;
		if (o) { e.preventDefault(); open(o.getAttribute('data-mlgp-open')); return; }
		var t = e.target.closest ? e.target.closest('[data-mlgp-tab]') : null;
		if (t && md.contains(t)) { e.preventDefault(); show(t.getAttribute('data-mlgp-tab')); return; }
		var c = e.target.closest ? e.target.closest('[data-mlgp-close]') : null;
		if (c && md.contains(c)) { e.preventDefault(); close(); }
	});
	document.addEventListener('keydown', function (e) {
		if (md.hidden) { return; }
		if (e.key === 'Escape') { close(); return; }
		if (e.key === 'Tab') { // prende o foco dentro do pop-up
			var f = box.querySelectorAll('button,input,a[href]');
			var vis = [];
			for (var i = 0; i < f.length; i++) { if (f[i].offsetParent !== null && f[i].tabIndex !== -1) { vis.push(f[i]); } }
			if (!vis.length) { return; }
			var first = vis[0], last = vis[vis.length - 1];
			if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
			else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
		}
	});

	var forms = md.querySelectorAll('form[data-mlgp-panel]');
	Array.prototype.forEach.call(forms, function (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var name = form.getAttribute('data-mlgp-panel');
			var btn = form.querySelector('.mlgp-md__go');
			var fd = new FormData(form);
			fd.append('action', 'mlgp_m_' + name);
			if (name === 'login' || name === 'register') { fd.append('mlgp_back', md.getAttribute('data-back') || ''); }
			msg(form, '');
			btn.disabled = true;
			var label = btn.textContent;
			btn.textContent = 'Aguarde...';
			var ask = new FormData();
			ask.append('action', 'mlgp_m_code');
			// O codigo de seguranca e pedido na hora: a pagina pode ter vindo do cache.
			fetch(ajax, { method: 'POST', body: ask, credentials: 'same-origin', cache: 'no-store' })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					fd.append('code', j && j.data ? j.data.code || '' : '');
					return fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' });
				})
				.then(function (r) { return r.json(); })
				.then(function (j) {
					btn.disabled = false;
					btn.textContent = label;
					var d = j && j.data ? j.data : {};
					if (!j || !j.success) {
						msg(form, d.message || 'Não foi possível concluir. Tente de novo.');
						resetTs(name);
						return;
					}
					if (name === 'login' || (d && d.reload)) { window.location.reload(); return; }
					var done = panel('done');
					done.querySelector('.mlgp-md__note').textContent = d.message || '';
					resetTs(name);
					show('done');
				})
				.catch(function () {
					btn.disabled = false;
					btn.textContent = label;
					msg(form, 'Sem conexão com o servidor. Tente de novo.');
					resetTs(name);
				});
		});
	});
	var hash = window.location.hash;
	if (hash === '#mlgp-entrar') { open('login'); }
	if (hash === '#mlgp-cadastro' && panel('register')) { open('register'); }
})();
