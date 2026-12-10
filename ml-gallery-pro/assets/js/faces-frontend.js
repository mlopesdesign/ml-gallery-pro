(function () {
	'use strict';
	var C = window.MLGPFaces;
	var root = document.querySelector('[data-mlgp-face-search]');
	if (!C || !root) { return; }
	var form = root.querySelector('form');
	var input = form.querySelector('input[type=file]');
	var prev = root.querySelector('.mlgp-fs__previews');
	var msg = root.querySelector('.mlgp-fs__msg');
	var out = root.querySelector('.mlgp-fs__results');
	var btn = form.querySelector('.mlgp-fs__btn');
	var blobs = [];
	var LABEL = { alta: 'Alta semelhanca', boa: 'Boa semelhanca', possivel: 'Semelhanca possivel' };

	function say(t, err) { msg.textContent = t || ''; msg.className = 'mlgp-fs__msg' + (err ? ' is-error' : ''); }

	// Reduz a selfie no navegador (max 1024 px, JPEG): menos envio e menos CPU no servidor.
	function shrink(file) {
		return new Promise(function (resolve) {
			var img = new Image(), url = URL.createObjectURL(file);
			img.onload = function () {
				var s = Math.min(1, 1024 / Math.max(img.width, img.height));
				var c = document.createElement('canvas');
				c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
				c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
				URL.revokeObjectURL(url);
				c.toBlob(function (b) { resolve(b || file); }, 'image/jpeg', 0.9);
			};
			img.onerror = function () { URL.revokeObjectURL(url); resolve(null); };
			img.src = url;
		});
	}

	input.addEventListener('change', function () {
		prev.textContent = ''; blobs = [];
		var files = Array.prototype.slice.call(input.files, 0, C.max);
		Promise.all(files.map(shrink)).then(function (list) {
			list.forEach(function (b) {
				if (!b) { return; }
				blobs.push(b);
				var im = document.createElement('img'); im.alt = ''; im.src = URL.createObjectURL(b); prev.appendChild(im);
			});
		});
	});

	function lightbox(p, g) {
		var lb = document.createElement('div'); lb.className = 'mlgp-fs__lb'; lb.setAttribute('role', 'dialog');
		var im = document.createElement('img'); im.alt = ''; im.src = p.full;
		var a = document.createElement('a'); a.href = g.url; a.textContent = 'Ver album completo';
		var x = document.createElement('button'); x.type = 'button'; x.textContent = 'Fechar';
		function close() { document.removeEventListener('keydown', key); lb.remove(); }
		function key(e) { if (e.key === 'Escape') { close(); } }
		x.addEventListener('click', close); lb.addEventListener('click', function (e) { if (e.target === lb) { close(); } });
		document.addEventListener('keydown', key);
		lb.appendChild(im); lb.appendChild(a); lb.appendChild(x); document.body.appendChild(lb); x.focus();
	}

	function render(data) {
		out.textContent = '';
		if (!data.groups.length) { say('Nao encontramos fotos parecidas. Tente outra selfie, de frente e bem iluminada.'); return; }
		var total = data.groups.reduce(function (n, g) { return n + g.photos.length; }, 0);
		say(total + ' possiveis fotos em ' + data.groups.length + ' albuns.');
		var note = document.createElement('p'); note.className = 'mlgp-fs__note';
		note.textContent = 'Resultados por semelhanca, do mais parecido ao menos parecido. Pessoas parecidas podem aparecer: confira cada foto antes de considerar que e voce.';
		out.appendChild(note);
		data.groups.forEach(function (g) {
			var sec = document.createElement('section'); sec.className = 'mlgp-fs__group';
			var h = document.createElement('h4'), l = document.createElement('a'); l.href = g.url; l.textContent = g.title;
			var c = document.createElement('small'); c.textContent = g.photos.length + (g.photos.length === 1 ? ' foto' : ' fotos');
			h.appendChild(l); h.appendChild(c); sec.appendChild(h);
			var grid = document.createElement('div'); grid.className = 'mlgp-fs__grid'; sec.appendChild(grid);
			var shown = 0;
			function more() {
				g.photos.slice(shown, shown + 12).forEach(function (p) {
					var b = document.createElement('button'); b.type = 'button'; b.className = 'mlgp-fs__ph';
					var im = document.createElement('img'); im.loading = 'lazy'; im.alt = 'Foto em ' + g.title; im.src = p.thumb;
					var t = document.createElement('span'); t.className = 'mlgp-fs__tag mlgp-fs__tag--' + p.level; t.textContent = LABEL[p.level];
					b.appendChild(im); b.appendChild(t); b.addEventListener('click', function () { lightbox(p, g); }); grid.appendChild(b);
				});
				shown += 12;
				if (shown >= g.photos.length && mb.parentNode) { mb.remove(); }
			}
			var mb = document.createElement('button'); mb.type = 'button'; mb.className = 'mlgp-fs__more'; mb.textContent = 'Ver mais deste album';
			mb.addEventListener('click', more); sec.appendChild(mb); more();
			if (g.photos.length <= 12 && mb.parentNode) { mb.remove(); }
			out.appendChild(sec);
		});
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		if (!blobs.length) { say('Escolha ao menos uma selfie.', true); return; }
		if (!form.consent.checked) { say('Marque a concordancia para continuar.', true); return; }
		var fd = new FormData();
		fd.append('action', 'mlgp_face_search'); fd.append('consent', '1');
		blobs.forEach(function (b, i) { fd.append('selfie[]', b, 'selfie' + i + '.jpg'); });
		btn.disabled = true; out.textContent = ''; say('Procurando nas fotos... pode levar alguns segundos.');
		fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (r) { if (r && r.success) { render(r.data); } else { say((r && r.data && r.data.message) || 'Erro na busca.', true); } })
			.catch(function () { say('Falha de conexao. Tente novamente.', true); })
			.then(function () { btn.disabled = false; });
	});
})();
