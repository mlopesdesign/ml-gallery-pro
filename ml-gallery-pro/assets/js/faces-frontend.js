(function () {
	'use strict';
	var C = window.MLGPFaces;
	var roots = document.querySelectorAll('[data-mlgp-face-search]');
	if (!C || !roots.length) { return; }
	Array.prototype.forEach.call(roots, init);

	function init(root) {
		var form = root.querySelector('form');
		var fallback = root.querySelector('input[data-role=fallback]');
		var msg = root.querySelector('.mlgp-fs__msg');
		var out = root.querySelector('.mlgp-fs__results');
		var btn = form.querySelector('.mlgp-fs__btn');
		var video = root.querySelector('video');
		var shot = root.querySelector('.mlgp-fs__shot img');
		var panels = {
			intro: root.querySelector('.mlgp-fs__panel--intro'),
			cam: root.querySelector('.mlgp-fs__panel--cam'),
			review: root.querySelector('.mlgp-fs__panel--review'),
			busy: root.querySelector('.mlgp-fs__panel--busy')
		};
		var blobs = [], stream = null;
		var LABEL = { alta: 'Alta semelhança', boa: 'Boa semelhança', possivel: 'Semelhança possível' };
		msg.setAttribute('tabindex', '-1');

		function say(t, err) {
			msg.textContent = t || '';
			msg.className = 'mlgp-fs__msg' + (err ? ' is-error' : '');
			msg.setAttribute('role', err ? 'alert' : 'status');
		}

		function show(name) {
			Object.keys(panels).forEach(function (k) { panels[k].hidden = (k !== name); });
			root.setAttribute('data-state', name);
		}

		function stopCam() {
			if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
			video.srcObject = null;
		}

		function dropShot() {
			if (shot.src && shot.src.indexOf('blob:') === 0) { URL.revokeObjectURL(shot.src); }
			shot.removeAttribute('src'); blobs = []; fallback.value = '';
		}

		// Reduz a selfie no navegador (máx. 1024 px, JPEG): menos envio e menos CPU no servidor.
		function shrink(file) {
			return new Promise(function (resolve) {
				var img = new Image(), url = URL.createObjectURL(file);
				img.onload = function () {
					var s = Math.min(1, 1024 / Math.max(img.width, img.height));
					var c = document.createElement('canvas');
					c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
					c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
					URL.revokeObjectURL(url);
					c.toBlob(function (b) { resolve(b || null); }, 'image/jpeg', 0.9);
				};
				img.onerror = function () { URL.revokeObjectURL(url); resolve(null); };
				img.src = url;
			});
		}

		function review(blob, mirror) {
			dropShot(); blobs = [blob]; shot.src = URL.createObjectURL(blob);
			shot.parentNode.classList.toggle('is-mirror', !!mirror);
			show('review'); say('');
			shot.parentNode.focus();
		}

		function openCam() {
			say(''); out.textContent = '';
			if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { fallback.click(); return; }
			navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false })
				.then(function (st) {
					stream = st; video.srcObject = st; show('cam');
					var pl = video.play(); if (pl && pl.catch) { pl.catch(function () {}); }
					root.querySelector('.mlgp-fs__shutter').focus();
				})
				.catch(function (e) {
					show('intro');
					if (e && e.name === 'NotAllowedError') { say('A câmera está bloqueada. Permita o acesso no ícone de cadeado do navegador ou use "Escolher da galeria".', true); }
					else if (e && e.name === 'NotFoundError') { say('Nenhuma câmera encontrada neste aparelho. Use "Escolher da galeria".', true); }
					else { say('Não foi possível abrir a câmera. Use "Escolher da galeria".', true); }
					msg.focus();
				});
		}

		function shoot() {
			var w = video.videoWidth, h = video.videoHeight;
			if (!w || !h) { return; }
			var s = Math.min(1, 1024 / Math.max(w, h));
			var c = document.createElement('canvas');
			c.width = Math.round(w * s); c.height = Math.round(h * s);
			c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
			c.toBlob(function (b) {
				if (!b) { say('Não foi possível capturar a foto. Tente novamente.', true); return; }
				stopCam(); review(b, true);
			}, 'image/jpeg', 0.9);
		}

		root.addEventListener('click', function (e) {
			var t = e.target.closest('[data-act]');
			if (!t || !root.contains(t)) { return; }
			var act = t.getAttribute('data-act');
			if (act === 'open') { openCam(); }
			else if (act === 'shoot') { shoot(); }
			else if (act === 'cancel') { stopCam(); show('intro'); }
			else if (act === 'retake') { dropShot(); out.textContent = ''; say(''); openCam(); }
		});
		window.addEventListener('pagehide', stopCam);

		fallback.addEventListener('change', function () {
			var f = fallback.files && fallback.files[0];
			if (!f) { return; }
			shrink(f).then(function (b) {
				if (!b) { say('Não foi possível ler a imagem. Use JPG, PNG ou WEBP.', true); msg.focus(); return; }
				review(b, false);
			});
		});

		function lightbox(p, g, opener) {
			var lb = document.createElement('div'); lb.className = 'mlgp-fs__lb'; lb.setAttribute('data-mllbp-ignore', '1');
			lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', 'Foto ampliada de ' + g.title);
			var im = document.createElement('img'); im.alt = 'Foto do álbum ' + g.title; im.setAttribute('data-mllbp-ignore', '1'); im.src = p.full;
			var a = document.createElement('a'); a.href = g.url; a.textContent = 'Ver álbum completo';
			var x = document.createElement('button'); x.type = 'button'; x.textContent = 'Fechar';
			function close() { document.removeEventListener('keydown', key); lb.remove(); if (opener) { opener.focus(); } }
			function key(e) {
				if (e.key === 'Escape') { close(); return; }
				if (e.key === 'Tab') {
					e.preventDefault();
					(document.activeElement === x ? a : x).focus();
				}
			}
			x.addEventListener('click', close); lb.addEventListener('click', function (e) { if (e.target === lb) { close(); } });
			document.addEventListener('keydown', key);
			lb.appendChild(im); lb.appendChild(a); lb.appendChild(x); document.body.appendChild(lb); x.focus();
		}

		var ul = root.querySelector('.mlgp-fs__unlock-link');
		if (ul) {
			ul.addEventListener('click', function () {
				if (root.querySelector('.mlgp-fs__unlock')) { root.querySelector('.mlgp-fs__unlock input').focus(); return; }
				var f = document.createElement('form'); f.className = 'mlgp-fs__unlock';
				var lb = document.createElement('label'); lb.textContent = 'Código de desbloqueio';
				var inp = document.createElement('input'); inp.type = 'text'; inp.autocomplete = 'off'; inp.maxLength = 9; inp.placeholder = 'XXXX-XXXX'; inp.setAttribute('aria-label', 'Código de desbloqueio');
				var bt = document.createElement('button'); bt.type = 'submit'; bt.className = 'mlgp-fs__btn mlgp-fs__btn--block'; bt.textContent = 'Desbloquear minhas fotos';
				var lost = document.createElement('button'); lost.type = 'button'; lost.className = 'mlgp-fs__unlock-link'; lost.textContent = 'Perdi meu código';
				f.appendChild(lb); f.appendChild(inp); f.appendChild(bt); f.appendChild(lost);
				lost.addEventListener('click', function () {
					if (f.querySelector('.mlgp-fs__lost')) { return; }
					var w = document.createElement('div'); w.className = 'mlgp-fs__lost';
					var ni = document.createElement('input'); ni.type = 'text'; ni.placeholder = 'Nome usado no bloqueio'; ni.setAttribute('aria-label', 'Nome usado no bloqueio'); w.appendChild(ni);
					var ei = document.createElement('input'); ei.type = 'email'; ei.placeholder = 'E-mail usado no bloqueio'; ei.setAttribute('aria-label', 'E-mail usado no bloqueio');
					var eb = document.createElement('button'); eb.type = 'button'; eb.className = 'mlgp-fs__btn mlgp-fs__btn--block'; eb.textContent = 'Enviar código para o e-mail';
					w.appendChild(ei); w.appendChild(eb); f.appendChild(w); ni.focus();
					eb.addEventListener('click', function () {
						if (ni.value.trim().length < 3 || !/^\S+@\S+\.\S+$/.test(ei.value.trim())) { say('Informe o nome e o e-mail usados no bloqueio.', true); msg.focus(); return; }
						eb.disabled = true;
						var fd = new FormData(); fd.append('action', 'mlgp_face_resend'); fd.append('email', ei.value.trim()); fd.append('name', ni.value.trim());
						fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
							eb.disabled = false;
							say((r && r.data && r.data.message) || 'Não foi possível enviar agora.', !(r && r.success)); msg.focus();
						}).catch(function () { eb.disabled = false; say('Falha de conexão. Tente de novo.', true); });
					});
				});
				ul.parentNode.parentNode.insertBefore(f, ul.parentNode.nextSibling);
				inp.focus();
				f.addEventListener('submit', function (e) {
					e.preventDefault();
					if (!inp.value.trim()) { return; }
					bt.disabled = true;
					var fd = new FormData(); fd.append('action', 'mlgp_face_unblock'); fd.append('code', inp.value);
					fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
						bt.disabled = false;
						if (r && r.success) { f.remove(); say('Pronto. ' + r.data.count + (r.data.count === 1 ? ' foto sua voltou' : ' fotos suas voltaram') + ' a aparecer na busca por rosto.'); }
						else { say((r && r.data && r.data.message) || 'Não foi possível desbloquear agora.', true); }
						msg.focus();
					}).catch(function () { bt.disabled = false; say('Falha de conexão. Tente de novo.', true); });
				});
			});
		}

		function blockBox(b) {
			var box = document.createElement('div'); box.className = 'mlgp-fs__block';
			var h = document.createElement('strong'); h.textContent = 'Não quer aparecer nesta busca?';
			var p = document.createElement('p'); p.textContent = 'Se essas fotos são suas, você mesmo(a) pode bloqueá-las: ' + b.count + (b.count === 1 ? ' foto deixa' : ' fotos deixam') + ' de aparecer na busca por rosto. As fotos continuam nos álbuns do site.';
			var lab = document.createElement('label'); lab.className = 'mlgp-fs__consent';
			var cb = document.createElement('input'); cb.type = 'checkbox';
			var sp = document.createElement('span'); sp.textContent = 'Confirmo que sou eu nas fotos encontradas e quero bloqueá-las.';
			lab.appendChild(cb); lab.appendChild(sp);
			var el = document.createElement('label'); el.className = 'mlgp-fs__emaillab'; el.textContent = 'Seu e-mail (para recuperar o código)';
			var em = document.createElement('input'); em.type = 'email'; em.required = true; em.autocomplete = 'email'; em.placeholder = 'voce@email.com'; em.className = 'mlgp-fs__email';
			el.appendChild(em);
			var nl = document.createElement('label'); nl.className = 'mlgp-fs__emaillab'; nl.textContent = 'Seu nome completo';
			var nm = document.createElement('input'); nm.type = 'text'; nm.required = true; nm.autocomplete = 'name'; nm.placeholder = 'Nome e sobrenome'; nm.className = 'mlgp-fs__email';
			nl.appendChild(nm);
			var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'mlgp-fs__btn mlgp-fs__btn--block'; bt.textContent = 'Bloquear minhas fotos'; bt.disabled = true;
			function okb() { bt.disabled = !(cb.checked && nm.value.trim().length >= 3 && /^\S+@\S+\.\S+$/.test(em.value.trim())); }
			cb.addEventListener('change', okb); em.addEventListener('input', okb); nm.addEventListener('input', okb);
			bt.addEventListener('click', function () {
				if (bt.disabled) { return; }
				bt.disabled = true; bt.textContent = 'Bloqueando...';
				var fd = new FormData(); fd.append('action', 'mlgp_face_block'); fd.append('token', b.token); fd.append('confirm', '1'); fd.append('email', em.value.trim()); fd.append('name', nm.value.trim());
				fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
					if (r && r.success) {
						out.textContent = '';
						say('Pronto. ' + r.data.count + (r.data.count === 1 ? ' foto sua não aparece' : ' fotos suas não aparecem') + ' mais na busca por rosto.');
						var ck = document.createElement('div'); ck.className = 'mlgp-fs__block';
						var ct = document.createElement('strong'); ct.textContent = 'Guarde este código para desbloquear depois';
						var cc = document.createElement('p'); cc.className = 'mlgp-fs__code'; cc.textContent = r.data.code || '';
						var cp = document.createElement('p'); cp.textContent = (r.data.mailed ? 'Também enviamos para o seu e-mail. ' : 'Não conseguimos enviar o e-mail agora, anote o código. ') + 'Se perder, use "Perdi meu código" para receber de novo. Com ele você desbloqueia suas fotos quando quiser, em "Já bloqueou? Desbloqueie com o seu código".';
						ck.appendChild(ct); ck.appendChild(cc); ck.appendChild(cp); out.appendChild(ck);
						msg.focus();
					} else {
						say((r && r.data && r.data.message) || 'Não foi possível bloquear agora. Tente de novo.', true); okb(); bt.textContent = 'Bloquear minhas fotos'; msg.focus();
					}
				}).catch(function () { say('Falha de conexão. Tente de novo.', true); okb(); bt.textContent = 'Bloquear minhas fotos'; });
			});
			box.appendChild(h); box.appendChild(p); box.appendChild(lab); box.appendChild(nl); box.appendChild(el); box.appendChild(bt);
			return box;
		}

		function render(data) {
			out.textContent = '';
			if (!data.groups.length) { say('Não encontramos fotos parecidas. Sua selfie foi apagada. Tente outra, de frente e bem iluminada.'); msg.focus(); return; }
			var total = data.groups.reduce(function (n, g) { return n + g.photos.length; }, 0);
			say(total + ' possíveis fotos em ' + data.groups.length + (data.groups.length === 1 ? ' álbum.' : ' álbuns.') + ' Sua selfie foi apagada do servidor.');
			var cnt = { alta: 0, boa: 0, possivel: 0 };
			data.groups.forEach(function (g) { g.photos.forEach(function (p) { cnt[p.level] = (cnt[p.level] || 0) + 1; }); });
			var sum = document.createElement('p'); sum.className = 'mlgp-fs__summary';
			sum.textContent = 'Alta semelhança: ' + Math.round(100 * cnt.alta / total) + '% (' + cnt.alta + ') · Boa: ' + Math.round(100 * cnt.boa / total) + '% (' + cnt.boa + ') · Possível: ' + Math.round(100 * cnt.possivel / total) + '% (' + cnt.possivel + ')';
			out.appendChild(sum);
			var note = document.createElement('p'); note.className = 'mlgp-fs__note';
			note.textContent = 'O percentual em cada foto é a semelhança com a sua selfie, não a certeza de que é você. Quanto maior, mais provável; quanto menor, maior a chance de erro, e pessoas parecidas podem aparecer. Confira cada foto antes de considerar que é você.';
			out.appendChild(note);
			if (data.block && data.block.token && data.block.count) { out.appendChild(blockBox(data.block)); }
			data.groups.forEach(function (g) {
				var sec = document.createElement('section'); sec.className = 'mlgp-fs__group';
				var h = document.createElement('h4'), l = document.createElement('a'); l.href = g.url; l.textContent = g.title;
				var c = document.createElement('small'); c.textContent = g.photos.length + (g.photos.length === 1 ? ' foto' : ' fotos');
				h.appendChild(l); h.appendChild(c); sec.appendChild(h);
				var grid = document.createElement('div'); grid.className = 'mlgp-fs__grid'; sec.appendChild(grid);
				var shown = 0;
				var mb = document.createElement('button'); mb.type = 'button'; mb.className = 'mlgp-fs__more'; mb.textContent = 'Ver mais deste álbum';
				function more() {
					g.photos.slice(shown, shown + 12).forEach(function (p) {
						var b = document.createElement('button'); b.type = 'button'; b.className = 'mlgp-fs__ph';
						b.setAttribute('aria-label', 'Ampliar foto de ' + g.title + ' - ' + LABEL[p.level] + ', ' + Math.round(p.score * 100) + '% de semelhança');
						var im = document.createElement('img'); im.loading = 'lazy'; im.alt = ''; im.src = p.thumb;
						var t = document.createElement('span'); t.className = 'mlgp-fs__tag mlgp-fs__tag--' + p.level; t.textContent = LABEL[p.level] + ' · ' + Math.round(p.score * 100) + '%';
						b.appendChild(im); b.appendChild(t); b.setAttribute('data-mllbp-ignore', '1'); im.setAttribute('data-mllbp-ignore', '1'); b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); lightbox(p, g, b); }); grid.appendChild(b);
					});
					shown += 12;
					if (shown >= g.photos.length && mb.parentNode) { mb.remove(); }
				}
				mb.addEventListener('click', more);
				if (g.photos.length > 12) { sec.appendChild(mb); }
				more();
				out.appendChild(sec);
			});
			msg.focus();
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (!blobs.length) { show('intro'); say('Tire uma selfie para continuar.', true); msg.focus(); return; }
			if (!form.consent.checked) { say('Marque a concordância para continuar.', true); msg.focus(); return; }
			var fd = new FormData();
			fd.append('action', 'mlgp_face_search'); fd.append('consent', '1');
			blobs.forEach(function (b, i) { fd.append('selfie[]', b, 'selfie' + i + '.jpg'); });
			btn.disabled = true; out.textContent = ''; say(''); show('busy');
			fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (r) {
					dropShot(); form.consent.checked = false; show('intro');
					if (r && r.success) { render(r.data); } else { say((r && r.data && r.data.message) || 'Erro na busca.', true); msg.focus(); }
				})
				.catch(function () { show('review'); say('Falha de conexão. Tente novamente.', true); msg.focus(); })
				.then(function () { btn.disabled = false; });
		});
	}
})();
