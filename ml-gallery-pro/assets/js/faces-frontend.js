(function () {
	// Mobile: deixa os blocos do recurso a 16px das bordas da tela, qualquer que seja o recuo do tema.
	function fit() {
		var els = document.querySelectorAll('.mlgp-fs');
		var vw = document.documentElement.clientWidth;
		for (var i = 0; i < els.length; i++) {
			var el = els[i];
			el.style.marginLeft = el.style.marginRight = '';
			if (vw > 720) { continue; }
			var r = el.getBoundingClientRect();
			var l = Math.max(0, r.left - 16), rt = Math.max(0, vw - r.right - 16);
			if (l) { el.style.marginLeft = '-' + l + 'px'; }
			if (rt) { el.style.marginRight = '-' + rt + 'px'; }
		}
	}
	fit();
	window.addEventListener('resize', fit);
	window.addEventListener('load', fit);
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
			shot.parentNode.focus({ preventScroll: true });
			// celular: leva a foto + caixa de concordancia para a tela
			try { form.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e1) { form.scrollIntoView(); }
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

		function blockBox(b) {
			var box = document.createElement('div'); box.className = 'mlgp-fs__block';
			var h = document.createElement('strong'); h.textContent = 'Não quer aparecer nesta busca?';
			var p = document.createElement('p'); p.textContent = 'Se essas fotos são suas, você mesmo(a) pode bloqueá-las: ' + b.count + (b.count === 1 ? ' foto deixa' : ' fotos deixam') + ' de aparecer na busca por rosto. As fotos continuam nos álbuns do site.';
			var lab = document.createElement('label'); lab.className = 'mlgp-fs__consent';
			var cb = document.createElement('input'); cb.type = 'checkbox';
			var sp = document.createElement('span'); sp.textContent = 'Confirmo que sou eu nas fotos encontradas e quero bloqueá-las.';
			lab.appendChild(cb); lab.appendChild(sp);
			var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'mlgp-fs__btn mlgp-fs__btn--block'; bt.textContent = 'Bloquear minhas fotos'; bt.disabled = true;
			function okb() { bt.disabled = !cb.checked; }
			cb.addEventListener('change', okb);
			bt.addEventListener('click', function () {
				if (bt.disabled) { return; }
				bt.disabled = true; bt.textContent = 'Bloqueando...';
				var fd = new FormData(); fd.append('action', 'mlgp_face_block'); fd.append('token', b.token); fd.append('confirm', '1');
				fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
					if (r && r.success) {
						out.textContent = '';
						say('Pronto. ' + r.data.count + (r.data.count === 1 ? ' foto sua não aparece' : ' fotos suas não aparecem') + ' mais na busca por rosto.');
						var ck = document.createElement('div'); ck.className = 'mlgp-fs__block';
						var cp = document.createElement('p'); cp.textContent = 'Seu código de bloqueio é ' + (r.data.code || '') + '. Ele e o botão de desbloquear ficam na sua área, logo abaixo.';
						var rb = document.createElement('button'); rb.type = 'button'; rb.className = 'mlgp-fs__btn mlgp-fs__btn--block'; rb.textContent = 'Ver minha área'; rb.addEventListener('click', function () { window.location.hash = 'mlgp-conta'; window.location.reload(); });
						ck.appendChild(cp); ck.appendChild(rb); out.appendChild(ck);
						msg.focus();
					} else {
						say((r && r.data && r.data.message) || 'Não foi possível bloquear agora. Tente de novo.', true); okb(); bt.textContent = 'Bloquear minhas fotos'; msg.focus();
					}
				}).catch(function () { say('Falha de conexão. Tente de novo.', true); okb(); bt.textContent = 'Bloquear minhas fotos'; });
			});
			box.appendChild(h); box.appendChild(p); box.appendChild(lab); box.appendChild(bt);
			return box;
		}

		// Ordena os albuns pela data (ts). Sem data vai para o fim, em qualquer ordem.
			function sortGroups(list, asc) {
				return list.slice().sort(function (a, b) {
					if (!a.ts || !b.ts) { return (a.ts ? 0 : 1) - (b.ts ? 0 : 1) || b.best - a.best; }
					var c = asc ? a.ts - b.ts : b.ts - a.ts;
					return c || b.best - a.best;
				});
			}

			function render(data) {
				var asc = render.asc === true;
				data.groups = sortGroups(data.groups, asc);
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
			var ordBox = document.createElement('div'); ordBox.className = 'mlgp-fs__order';
				var ordLbl = document.createElement('label'); ordLbl.textContent = 'Ordem dos álbuns: ';
				var ordSel = document.createElement('select'); ordSel.className = 'mlgp-fs__select';
				[['desc', 'Mais novos primeiro'], ['asc', 'Mais antigos primeiro']].forEach(function (o) {
					var op = document.createElement('option'); op.value = o[0]; op.textContent = o[1];
					op.selected = (o[0] === 'asc') === asc; ordSel.appendChild(op);
				});
				ordSel.addEventListener('change', function () { render.asc = ordSel.value === 'asc'; render(data); });
				ordLbl.appendChild(ordSel); ordBox.appendChild(ordLbl); out.appendChild(ordBox);
				if (data.block && data.block.token && data.block.count) { out.appendChild(blockBox(data.block)); }
			data.groups.forEach(function (g) {
				var sec = document.createElement('section'); sec.className = 'mlgp-fs__group';
				var h = document.createElement('h4'), l = document.createElement('a'); l.href = g.url; l.textContent = g.title;
				var c = document.createElement('small'); c.textContent = g.photos.length + (g.photos.length === 1 ? ' foto' : ' fotos') + (g.date ? ' · ' + g.date : '');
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

		// 0.37.3: envia a selfie e acompanha até o resultado. Enquanto o servidor procura, a tela continua em "procurando".
		var busyText = panels.busy.querySelector('p'), busyFirst = busyText ? busyText.textContent : '', slow = null;
		function ask(body) {
			return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
				return r.text().then(function (t) {
					try { return JSON.parse(t); } catch (e) { var x = new Error('resposta'); x.http = r.status; throw x; }
				});
			});
		}
		function wait(ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); }
		function follow(job, fails) {
			var fd = new FormData(); fd.append('action', 'mlgp_face_result'); fd.append('job', job);
			return ask(fd).then(function (r) {
				if (r && r.success && r.data && r.data.pending) { return wait(700).then(function () { return follow(job, 0); }); }
				return r;
			}, function (e) {
				// Oscilação da rede ou do servidor: a busca continua lá, então pergunta de novo.
				if (fails >= 10) { throw e; }
				return wait(1500).then(function () { return follow(job, fails + 1); });
			});
		}
		function search(body) {
			if (busyText) {
				busyText.textContent = busyFirst; clearTimeout(slow);
				slow = setTimeout(function () { busyText.textContent = 'Ainda procurando. São muitas fotos, só mais um pouco...'; }, 9000);
			}
			return ask(body).then(function (r) { return (r && r.success && r.data && r.data.pending) ? follow(r.data.job, 0) : r; });
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (!blobs.length) { show('intro'); say('Tire uma selfie para continuar.', true); msg.focus(); return; }
			if (!form.consent.checked) {
				var lbl = form.consent.parentNode;
				say('Marque a caixa de concordância para continuar.', true);
				lbl.classList.remove('is-error'); void lbl.offsetWidth; lbl.classList.add('is-error');
				try { lbl.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e2) { lbl.scrollIntoView(); }
				form.consent.focus({ preventScroll: true });
				return;
			}
			var fd = new FormData();
			fd.append('action', 'mlgp_face_search'); fd.append('consent', '1');
			blobs.forEach(function (b, i) { fd.append('selfie[]', b, 'selfie' + i + '.jpg'); });
			btn.disabled = true; out.textContent = ''; say(''); show('busy');
			search(fd)
				.then(function (r) {
					dropShot(); form.consent.checked = false; form.consent.parentNode.classList.remove('is-error'); show('intro');
					if (r && r.success) { render(r.data); } else { say((r && r.data && r.data.message) || 'A busca não terminou desta vez. Tente novamente em alguns instantes.', true); msg.focus(); }
				})
				.catch(function () { show('review'); say('Falha de conexão. Tente novamente.', true); msg.focus(); })
				.then(function () { clearTimeout(slow); btn.disabled = false; });
		});
	}
})();
