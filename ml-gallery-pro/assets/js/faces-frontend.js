(function () {
	'use strict';
	var C = window.MLGPFaces;
	var roots = document.querySelectorAll('[data-mlgp-face-search]');
	if (!C || !roots.length) { return; }
	Array.prototype.forEach.call(roots, init);

	function init(root) {
		var form = root.querySelector('form');
		var input = form.querySelector('input[type=file]');
		var prev = root.querySelector('.mlgp-fs__previews');
		var msg = root.querySelector('.mlgp-fs__msg');
		var out = root.querySelector('.mlgp-fs__results');
		var btn = form.querySelector('.mlgp-fs__btn');
		var blobs = [];
		var LABEL = { alta: 'Alta semelhança', boa: 'Boa semelhança', possivel: 'Semelhança possível' };
		msg.setAttribute('tabindex', '-1');

		function say(t, err) {
			msg.textContent = t || '';
			msg.className = 'mlgp-fs__msg' + (err ? ' is-error' : '');
			msg.setAttribute('role', err ? 'alert' : 'status');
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

		function clearSelfies() {
			prev.querySelectorAll('img').forEach(function (i) { URL.revokeObjectURL(i.src); });
			prev.textContent = ''; blobs = []; input.value = '';
		}

		input.addEventListener('change', function () {
			clearSelfies();
			var files = Array.prototype.slice.call(input.files, 0, C.max);
			Promise.all(files.map(shrink)).then(function (list) {
				var bad = 0;
				list.forEach(function (b, i) {
					if (!b) { bad++; return; }
					blobs.push(b);
					var im = document.createElement('img'); im.alt = 'Selfie ' + (blobs.length); im.src = URL.createObjectURL(b); prev.appendChild(im);
				});
				if (bad) { say(bad + (bad === 1 ? ' arquivo não pôde ser lido' : ' arquivos não puderam ser lidos') + '. Use fotos JPG, PNG ou WEBP.', true); }
				else if (blobs.length) { say(blobs.length + (blobs.length === 1 ? ' selfie selecionada.' : ' selfies selecionadas.')); }
			});
		});

		function lightbox(p, g, opener) {
			var lb = document.createElement('div'); lb.className = 'mlgp-fs__lb';
			lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', 'Foto ampliada de ' + g.title);
			var im = document.createElement('img'); im.alt = 'Foto do álbum ' + g.title; im.src = p.full;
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
						b.appendChild(im); b.appendChild(t); b.addEventListener('click', function () { lightbox(p, g, b); }); grid.appendChild(b);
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
			if (!blobs.length) { say('Escolha ao menos uma selfie.', true); msg.focus(); return; }
			if (!form.consent.checked) { say('Marque a concordância para continuar.', true); msg.focus(); return; }
			var fd = new FormData();
			fd.append('action', 'mlgp_face_search'); fd.append('consent', '1');
			blobs.forEach(function (b, i) { fd.append('selfie[]', b, 'selfie' + i + '.jpg'); });
			btn.disabled = true; out.textContent = ''; say('Procurando nas fotos... pode levar alguns segundos.');
			fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (r) {
					clearSelfies();
					if (r && r.success) { render(r.data); } else { say((r && r.data && r.data.message) || 'Erro na busca.', true); msg.focus(); }
				})
				.catch(function () { say('Falha de conexão. Tente novamente.', true); msg.focus(); })
				.then(function () { btn.disabled = false; });
		});
	}
})();
