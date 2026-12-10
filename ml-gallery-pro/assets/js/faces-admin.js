(function () {
	'use strict';
	var C = window.MLGPFacesAdmin;
	if (!C) { return; }
	var line = document.getElementById('mlgp-faces-line');
	var fill = document.getElementById('mlgp-faces-bar-fill');
	var msg = document.getElementById('mlgp-faces-msg');

	function post(action, extra) {
		var fd = new FormData();
		fd.append('action', 'mlgp_faces_' + action);
		fd.append('nonce', C.nonce);
		if (extra) { Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); }); }
		return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
	}

	function refresh() {
		post('status').then(function (r) {
			if (!r || !r.success) { line.textContent = 'Erro ao consultar.'; return; }
			var d = r.data, s = d.state || {}, pct = s.total ? Math.round((s.done / s.total) * 100) : 0, t;
			if (d.queue && !d.runner_ok) { t = 'Falta o agendamento do servidor (cron, 1x por minuto) com este comando: ' + d.cron; }
			else if (d.setup_failed) { t = 'Falha ao preparar o motor. Veja setup.log na pasta de dados e tente de novo.'; }
			else if (d.preparing) { t = 'Preparando o motor (venv, OpenCV, modelos)...'; }
			else if (!d.ready) { t = 'Motor nao preparado. Clique em "Preparar motor".'; }
			else if (d.running) { t = (s.status === 'paused' ? 'Pausado' : 'Indexando') + ': ' + s.done + ' de ' + s.total + ' albuns (' + pct + '%) - ' + s.faces + ' rostos nesta rodada.'; }
			else if (s.status === 'finished') { t = 'Indexacao concluida: ' + s.done + ' albuns. Indice: ' + d.index_mb + ' MB.'; }
			else if (s.status) { t = 'Indexacao ' + (s.status === 'interrupted' ? 'interrompida' : 'parada') + ' em ' + s.done + ' de ' + s.total + ' albuns. Clique em "Iniciar / retomar".'; }
			else { t = 'Motor pronto. Clique em "Iniciar / retomar indexacao".'; }
			if (d.public_dir) { t += ' ATENCAO: a pasta de dados esta dentro da pasta publica; a ativacao so e aceita se o servidor bloquear o acesso a ela.'; }
			line.textContent = t;
			fill.style.width = (d.running || s.status === 'finished' ? pct : 0) + '%';
		}).catch(function () { line.textContent = 'Erro de rede.'; });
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
	setInterval(refresh, 8000);
})();
