/* ML Gallery Pro - instala o ML Facial Pro em etapas reais. */
(function () {
	'use strict';
	var C = window.MLGPFacesAddon, go = document.getElementById('mlgp-addon-go');
	if (!C || !go) { return; }
	var run = document.getElementById('mlgp-addon-run');
	var bar = run.querySelector('[role=progressbar]'), msg = run.querySelector('.mlgp-addon__msg');
	var steps = [['download', 'Baixando o ML Facial Pro (1 de 3)...'], ['install', 'Instalando (2 de 3)...'], ['activate', 'Ativando (3 de 3)...']];
	function pct(n) { bar.firstElementChild.style.width = n + '%'; bar.setAttribute('aria-valuenow', String(n)); }
	function fail(text) { msg.textContent = text; go.disabled = false; go.textContent = 'Tentar de novo'; }
	function next(i) {
		if (i === steps.length) { msg.textContent = 'Pronto. Abrindo a configuração...'; window.location.href = C.next; return; }
		msg.textContent = steps[i][1];
		var fd = new FormData();
		fd.append('action', 'mlgp_faces_addon'); fd.append('nonce', C.nonce); fd.append('step', steps[i][0]);
		fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); }).then(function (r) {
			if (!r.success) { fail(r.data.message); return; }
			pct(Math.round((i + 1) * 100 / steps.length)); next(i + 1);
		}).catch(function () { fail('O servidor não respondeu. Tente de novo.'); });
	}
	go.addEventListener('click', function () { go.disabled = true; run.hidden = false; pct(0); next(0); });
})();
