(function () {
	'use strict';
	var C = window.MLGPFacesAdmin;
	if (!C) { return; }
	var line = document.getElementById('mlgp-faces-line');
	var fill = document.getElementById('mlgp-faces-bar-fill');
	var bar = fill.parentNode;
	var pctEl = document.getElementById('mlgp-faces-pct');
	var prog = document.getElementById('mlgp-faces-prog');
	var msg = document.getElementById('mlgp-faces-msg');

	function post(action, extra) {
		var fd = new FormData();
		fd.append('action', 'mlgp_faces_' + action);
		fd.append('nonce', C.nonce);
		if (extra) { Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); }); }
		return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
	}

	function num(n) { return Number(n || 0).toLocaleString('pt-BR'); }

	// Formata segundos como "2 h 05 min", "7 min 03 s" ou "42 s".
	function dur(sec) {
		if (sec === null || sec === undefined) { return 'calculando...'; }
		sec = Math.max(0, Math.round(sec));
		var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
		if (h) { return h + ' h ' + (m < 10 ? '0' : '') + m + ' min'; }
		if (m) { return m + ' min ' + (s < 10 ? '0' : '') + s + ' s'; }
		return s + ' s';
	}

	function setRows(rows) {
		while (prog.firstChild) { prog.removeChild(prog.firstChild); }
		rows.forEach(function (row) {
			var dt = document.createElement('dt'); dt.textContent = row[0];
			var dd = document.createElement('dd'); dd.textContent = row[1];
			prog.appendChild(dt); prog.appendChild(dd);
		});
	}

	function refresh() {
		post('status').then(function (r) {
			if (!r || !r.success) { line.textContent = 'Erro ao consultar o servidor.'; schedule(8000); return; }
			var d = r.data, s = d.state || {};
			var running = !!d.running;
			var st = s.status || '';
			var pT = Number(s.photos_total || 0), pD = Number(s.photos_done || 0);
			var pct = pT ? Math.min(100, Math.round(pD * 100 / pT)) : 0;
			if (st === 'finished') { pct = 100; }
			var age = (d.now && s.updated) ? Math.max(0, d.now - s.updated) : 0;
			var label;

			if (d.queue && !d.runner_ok) { label = 'Falta o agendamento do servidor (cron, 1x por minuto) com este comando: ' + d.cron; }
			else if (d.setup_failed) { label = 'Falha ao preparar o motor. Veja setup.log na pasta de dados e tente de novo.'; }
			else if (d.preparing) { label = 'Preparando o motor (venv, OpenCV, modelos)...'; }
			else if (!d.ready) { label = 'Motor nao preparado. Clique em "Preparar motor".'; }
			else if (running && st === 'paused') { label = 'Pausado pelo usuario. Clique em "Pausar / continuar" para seguir.'; }
			else if (running && st === 'waiting_load') { label = 'Pausado por carga alta do servidor. Volta sozinho quando a carga baixar.'; }
			else if (running && age > 120) { label = 'Travado ha ' + dur(age) + ' sem avancar. Confira o agendamento do servidor e o log.'; }
			else if (running) { label = 'Indexando agora.'; }
			else if (st === 'finished') { label = 'Indexacao concluida.'; }
			else if (st === 'stopped') { label = 'Parada pelo usuario. Clique em "Iniciar / retomar" para continuar de onde parou.'; }
			else if (st === 'interrupted') { label = 'Interrompida antes de terminar. Clique em "Iniciar / retomar" para continuar.'; }
			else if (st) { label = 'Parada. Clique em "Iniciar / retomar" para continuar.'; }
			else { label = 'Motor pronto. Clique em "Iniciar / retomar indexacao".'; }
			if (d.public_dir) { label += ' ATENCAO: a pasta de dados esta dentro da pasta publica; a ativacao so e aceita se o servidor bloquear o acesso a ela.'; }
			line.textContent = label;

			fill.style.width = pct + '%';
			bar.setAttribute('aria-valuenow', String(pct));
			if (!st) { pctEl.textContent = ''; }
			else if (pT) { pctEl.textContent = num(pD) + ' de ' + num(pT) + ' fotos (' + pct + '%)'; }
			else { pctEl.textContent = 'Nenhuma foto encontrada nos albuns.'; }

			if (st) {
				var rows = [];
				rows.push(['Estado', label.replace(/ ATENCAO.*$/, '')]);
				rows.push(['Album', s.albums_total ? ((s.album_index || 0) + ' de ' + num(s.albums_total) + (s.current ? ' (ID ' + s.current + ')' : '')) : '-']);
				rows.push(['Fotos', pT ? num(pD) + ' de ' + num(pT) : '-']);
				rows.push(['Velocidade', running && s.rate_per_min ? num(s.rate_per_min) + ' fotos/min' : '-']);
				rows.push(['Tempo restante', running ? dur(s.eta_sec) : (st === 'finished' ? 'concluido' : '-')]);
				rows.push(['Rostos encontrados', num(s.faces)]);
				rows.push(['Fotos com erro', num(s.errors)]);
				rows.push(['Fotos sem leitura (arquivo nao abre)', num(s.unreadable || 0)]);
				rows.push(['Fotos sem rosto', num(s.nofaces || 0)]);
				var sc = d.scan || {};
				rows.push(['Itens de galeria fora da indexacao', sc.items !== undefined ? num(sc.no_file || 0) + ' sem arquivo no disco' + ((sc.excluded || 0) ? ', ' + num(sc.excluded) + ' em galerias excluidas' : '') : '-']);
				rows.push(['Itens cadastrados no banco', sc.all_items !== undefined ? num(sc.all_items) + ' (visiveis e publicados: ' + num(sc.items || 0) + ')' : '-']);
				rows.push(['Ultima atividade', age ? 'ha ' + dur(age) : '-']);
				setRows(rows);
			} else {
				setRows([]);
			}

			if (st === 'finished') { line.textContent = label + ' ' + num(s.done) + ' albuns e ' + num(pD) + ' fotos. Indice: ' + d.index_mb + ' MB.'; }
			schedule(running ? 2000 : 8000);
		}).catch(function () { line.textContent = 'Erro de rede ao consultar o servidor.'; schedule(8000); });
	}

	var timer = null;
	function schedule(ms) {
		if (timer) { clearTimeout(timer); }
		timer = setTimeout(refresh, ms);
	}

	document.querySelectorAll('[data-faces-act]').forEach(function (b) {
		b.addEventListener('click', function () {
			post(b.getAttribute('data-faces-act')).then(function (r) {
				msg.textContent = r && r.data && r.data.message ? r.data.message : '';
				refresh();
			});
		});
	});

	var form = document.getElementById('mlgp-faces-form');
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var o = {};
		new FormData(form).forEach(function (v, k) { o[k] = v; });
		post('save', o).then(function (r) { msg.textContent = r && r.data && r.data.message ? r.data.message : ''; });
	});

	refresh();
})();
