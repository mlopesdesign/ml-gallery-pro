/* ML Gallery Pro - Auditoria banco x disco (tela do painel). */
(function () {
	'use strict';
	var cfg = window.MLGPAudit;
	if (!cfg) { return; }

	var $ = function (id) { return document.getElementById(id); };
	var bar = document.querySelector('.mlgp-audit-bar');
	var fill = $('mlgp-audit-fill'), line = $('mlgp-audit-line'), msg = $('mlgp-audit-msg');
	var summary = $('mlgp-audit-summary'), albums = $('mlgp-audit-albums'), runsBox = $('mlgp-audit-runs');
	var backupNote = $('mlgp-audit-backup'), backupDl = $('mlgp-audit-backup-dl'), missingDl = $('mlgp-audit-missing');
	var sim = $('mlgp-audit-sim'), select = $('mlgp-audit-gallery'), cancelBtn = document.querySelector('.mlgp-audit-cancel');
	var busy = false, timer = null, filled = false, netFails = 0;

	var JOBS = { scan: 'Conferindo banco x disco', backup: 'Salvando cópia das tabelas', fix: 'Corrigindo registros', convert: 'Convertendo para WebP', thumbs: 'Criando miniaturas', undo: 'Desfazendo correção' };

	function num(n) { return Number(n || 0).toLocaleString('pt-BR'); }
	function when(ts) { return ts ? new Date(ts * 1000).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-'; }
	function el(tag, cls, text) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (text !== undefined) { e.textContent = text; } return e; }
	function clear(node) { while (node.firstChild) { node.removeChild(node.firstChild); } }

	function post(op, extra) {
		var body = new URLSearchParams();
		body.set('action', 'mlgp_audit');
		body.set('nonce', cfg.nonce);
		body.set('op', op);
		Object.keys(extra || {}).forEach(function (k) { body.set(k, String(extra[k])); });
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
	}

	function setMsg(text, isError) {
		if (!text) { msg.hidden = true; msg.textContent = ''; return; }
		msg.hidden = false;
		msg.textContent = text;
		msg.classList.toggle('is-error', !!isError);
	}

	function setBusy(on) {
		busy = on;
		document.querySelectorAll('.mlgp-audit [data-audit]').forEach(function (b) {
			if (b.getAttribute('data-audit') !== 'cancel') { b.disabled = on; }
		});
		select.disabled = on;
		cancelBtn.hidden = !on;
	}

	function stat(value, label, cls) {
		var box = el('div', 'mlgp-audit-stat' + (cls ? ' ' + cls : ''));
		box.appendChild(el('b', '', num(value)));
		box.appendChild(el('span', '', label));
		return box;
	}

	function renderJob(d) {
		var j = d.job || {};
		var running = j.job && !j.finished;
		var pct = 0;
		bar.classList.remove('is-error', 'is-done');
		if (j.job) {
			pct = j.total ? Math.min(100, Math.round((Number(j.done) || 0) * 100 / Number(j.total))) : 0;
			if (j.finished && !j.cancelled) { pct = 100; }
			if (j.finished) { bar.classList.add(Number(j.errors) > 0 && (j.job === 'backup') ? 'is-error' : 'is-done'); }
		}
		fill.style.width = pct + '%';
		bar.setAttribute('aria-valuenow', String(pct));
		if (running) {
			var unit = j.job === 'backup' ? 'tabelas' : (j.job === 'undo' ? 'do registro' : (j.job === 'scan' && j.phase === 'locate' ? 'pastas (procurando as sumidas)' : 'álbuns'));
			var extra = (j.job === 'fix' || j.job === 'convert' || j.job === 'thumbs' || j.job === 'undo') ? ' - ' + num(j.changed) + ' alterados' + (Number(j.errors) ? ', ' + num(j.errors) + ' mantidos como estavam' : '') : '';
			line.textContent = (JOBS[j.job] || j.job) + ': ' + (j.job === 'undo' ? pct + '%' : num(j.done) + ' de ' + num(j.total) + ' ' + unit + ' (' + pct + '%)') + extra;
			setMsg('');
		} else if (j.job && j.cancelled) {
			line.textContent = 'Cancelado pelo usuário em ' + when(j.updated) + '.';
		} else if (j.job) {
			line.textContent = (JOBS[j.job] || j.job) + ': terminado em ' + when(j.updated) + '.';
			setMsg(j.message || '', j.job === 'backup' && Number(j.errors) > 0);
		} else {
			line.textContent = 'Nenhum trabalho rodando. Comece por "Conferir banco x disco".';
		}
		return running;
	}

	function renderReport(d) {
		var r = d.report || {};
		clear(summary);
		clear(albums);
		if (!r.finished) {
			summary.appendChild(el('p', 'mlgp-audit-empty', 'Ainda não há conferência. Clique em "Conferir banco x disco".'));
			albums.appendChild(el('p', 'mlgp-audit-empty', 'Sem dados ainda.'));
			sim.textContent = 'Rode a conferência para ver quantos registros seriam alterados.';
			missingDl.hidden = true;
			return;
		}
		var c = r.c || {}, a = r.aux || {}, f = r.fmt || {};
		var total = el('p', 'mlgp-audit-total' + (r.closes ? '' : ' is-bad'),
			(r.closes ? 'A conta fecha: ' : 'ATENÇÃO, a conta não fecha: ') + num(r.rows) + ' fotos conferidas em ' + num(r.galleries) + ' álbuns; o banco tem ' + num(r.db_rows) + ' fotos em ' + num(r.db_galleries) + ' álbuns. Conferido em ' + when(r.at) + (r.stale ? ' (houve um desfazer depois: confira de novo).' : '.'));
		summary.appendChild(total);
		summary.appendChild(stat(c.ok, 'fotos com o nome certo', 'is-ok'));
		summary.appendChild(stat(c.ext, 'só mudou a extensão', c.ext ? 'is-warn' : ''));
		summary.appendChild(stat(c['case'], 'maiúscula/minúscula ou nome codificado', c['case'] ? 'is-warn' : ''));
		summary.appendChild(stat(c.dup, 'registro repetido da mesma foto', c.dup ? 'is-warn' : ''));
		summary.appendChild(stat(c.moved, 'mesmo nome em outra pasta', c.moved ? 'is-warn' : ''));
		summary.appendChild(stat(c.missing, 'sumidas de vez', c.missing ? 'is-bad' : ''));
		summary.appendChild(stat(r.orphans, 'arquivos no disco sem registro', r.orphans ? 'is-warn' : ''));
		summary.appendChild(stat((a.t_ext || 0) + (a.t_case || 0), 'miniaturas com nome trocado', ((a.t_ext || 0) + (a.t_case || 0)) ? 'is-warn' : ''));
		summary.appendChild(stat((a.t_missing || 0) + (a.t_none || 0), 'fotos sem miniatura no disco', ((a.t_missing || 0) + (a.t_none || 0)) ? 'is-bad' : ''));
		summary.appendChild(stat(f.f_other, 'fotos ainda em JPG/PNG', f.f_other ? 'is-warn' : 'is-ok'));
		summary.appendChild(stat((f.l_other || 0) + (f.m_other || 0), 'versões grandes ainda em JPG/PNG', ((f.l_other || 0) + (f.m_other || 0)) ? 'is-warn' : 'is-ok'));
		summary.appendChild(stat(f.t_other, 'miniaturas ainda em JPG/PNG', f.t_other ? 'is-warn' : 'is-ok'));
		if ((r.unused_dirs || []).length) {
			summary.appendChild(el('p', 'mlgp-audit-total', num(r.unused_dirs.length) + ' pastas no armazenamento não pertencem a nenhum álbum: ' + r.unused_dirs.slice(0, 12).join(', ') + (r.unused_dirs.length > 12 ? '...' : '')));
		}
		sim.textContent = 'Simulação: a correção alteraria ' + num(r.fix) + ' registros (fotos e miniaturas que só mudaram de nome) e a conversão criaria ' + num(r.conv) + ' arquivos WebP; ' + num(r.thumbs || 0) + ' fotos podem ganhar a miniatura que falta. Nenhum registro é apagado.';
		missingDl.hidden = !(Number(c.missing) + Number(c.moved) + Number(c.dup || 0));
		missingDl.href = cfg.missing;

		var list = r.albums || [];
		if (!filled || select.options.length - 1 !== list.length) {
			var keep = select.value;
			while (select.options.length > 1) { select.remove(1); }
			list.forEach(function (al) {
				var o = el('option', '', '#' + al.g + ' - ' + al.title + ' (' + num(al.fix) + ' a corrigir)');
				o.value = String(al.g);
				select.appendChild(o);
			});
			select.value = keep;
			if (!select.value) { select.value = '0'; }
			filled = true;
		}
		if (!list.length) {
			albums.appendChild(el('p', 'mlgp-audit-empty', 'Nenhum álbum com diferença entre banco e disco.'));
			return;
		}
		var table = el('table'), thead = el('thead'), tr = el('tr'), tbody = el('tbody');
		[['Álbum', ''], ['Fotos', 'num'], ['Extensão', 'num'], ['Nome', 'num'], ['Repetidas', 'num'], ['Outra pasta', 'num'], ['Sumidas', 'num'], ['Sem registro', 'num']].forEach(function (h) { tr.appendChild(el('th', h[1], h[0])); });
		thead.appendChild(tr); table.appendChild(thead);
		list.forEach(function (al) {
			var row = el('tr'), td = el('td'), link = el('a', '', '#' + al.g + ' - ' + al.title + (al.status !== 'publish' && al.status !== 'published' ? ' (rascunho)' : ''));
			link.href = cfg.editUrl + al.g;
			td.appendChild(link); row.appendChild(td);
			[al.n, al.ext, al['case'], al.dup, al.moved, al.missing, al.orphans].forEach(function (v) { row.appendChild(el('td', 'num', num(v))); });
			tbody.appendChild(row);
		});
		table.appendChild(tbody);
		albums.appendChild(table);
	}

	function renderBackup(d) {
		var b = d.backup || {};
		if (!b.file) {
			backupNote.textContent = 'Ainda não existe cópia das tabelas.';
			backupDl.hidden = true;
			return;
		}
		var rows = 0;
		Object.keys(b.rows || {}).forEach(function (t) { rows += Number((b.rows[t] || {}).read || 0); });
		backupNote.textContent = (b.verified ? 'Cópia conferida' : 'Cópia NÃO conferida (contagem diferente do banco)') + ' em ' + when(b.at) + ': ' + num(rows) + ' linhas, ' + (Number(b.bytes) / 1048576).toFixed(1).replace('.', ',') + ' MB. Assinatura: ' + String(b.sha256 || '').slice(0, 16) + '...';
		backupDl.hidden = false;
		backupDl.href = cfg.backup;
	}

	function gb(n) { return (Number(n) / 1073741824).toFixed(1).replace('.', ','); }

	function renderRestore(d) {
		var r = d.restore || {}, note = $('mlgp-restore-note'), closeBtn = document.querySelector('[data-audit="restore-close"]');
		var disk = r.disk_free ? ' Espaço livre no servidor: ' + gb(r.disk_free) + ' GB de ' + gb(r.disk_total) + ' GB.' : '';
		closeBtn.hidden = !r.open;
		if (!r.run) { note.textContent = 'Nenhuma reposição aberta.' + disk; return; }
		note.textContent = (r.open ? 'Recebendo: ' : 'Encerrada: ') + num(r.done) + ' de ' + num(r.total) + ' fotos repostas.' + (r.open ? ' Aberta até ' + when(r.until) + '.' : '') + disk;
	}

	function openRestore() {
		var f = $('mlgp-restore-file').files[0];
		if (!f) { setBusy(false); setMsg('Escolha a lista de fotos (.json).', true); return; }
		f.text().then(function (t) { return post('restore_open', { list: t }); }).then(function (r) {
			setBusy(false);
			if (!r || !r.success) { setMsg((r && r.data && r.data.message) || 'Erro ao abrir a reposição.', true); return; }
			var no = (r.data.refused || []).length;
			renderRestore({ restore: r.data });
			setMsg('Reposição aberta: ' + num(r.data.total) + ' fotos em ' + num(Object.keys(r.data.albums || {}).length) + ' álbuns.' + (no ? ' ' + num(no) + ' da lista ficaram de fora porque já estão no servidor ou não estão no cadastro.' : ''));
			$('mlgp-restore-file').value = '';
		}).catch(function () { setBusy(false); setMsg('Erro de rede ao abrir a reposição.', true); });
	}

	function renderRuns(d) {
		var runs = (d.runs || []).slice().reverse();
		clear(runsBox);
		if (!runs.length) {
			runsBox.appendChild(el('p', 'mlgp-audit-empty', 'Nenhuma correção feita ainda. Cada correção aparece aqui com um botão para desfazer.'));
			return;
		}
		var table = el('table'), thead = el('thead'), tr = el('tr'), tbody = el('tbody');
		['Quando', 'O que', 'Registros', ''].forEach(function (h) { tr.appendChild(el('th', '', h)); });
		thead.appendChild(tr); table.appendChild(thead);
		runs.forEach(function (r) {
			var row = el('tr');
			row.appendChild(el('td', '', when(r.at)));
			row.appendChild(el('td', '', (r.job === 'convert' ? 'Conversão para WebP' : (r.job === 'thumbs' ? 'Miniaturas criadas' : r.job === 'restore' ? 'Fotos sumidas repostas' : 'Correção de nomes')) + (r.gallery ? ' - álbum #' + r.gallery : ' - todos os álbuns')));
			row.appendChild(el('td', '', num(r.changed)));
			var td = el('td');
			if (r.undone) { td.textContent = 'Desfeita'; }
			else {
				var b = el('button', 'button', 'Desfazer');
				b.type = 'button';
				b.disabled = busy;
				b.setAttribute('data-audit', 'undo');
				b.setAttribute('data-run', r.run);
				td.appendChild(b);
			}
			row.appendChild(td);
			tbody.appendChild(row);
		});
		table.appendChild(tbody);
		runsBox.appendChild(table);
	}

	function render(d) {
		var running = renderJob(d);
		renderReport(d);
		renderBackup(d);
		renderRestore(d);
		setBusy(running);
		renderRuns(d);
		return running;
	}

	function loop(op, extra) {
		if (timer) { clearTimeout(timer); timer = null; }
		post(op, extra).then(function (r) {
			if (!r || !r.success) {
				setBusy(false);
				setMsg((r && r.data && r.data.message) || 'Erro ao consultar o servidor.', true);
				return post('status').then(function (s) { if (s && s.success) { var m = msg.textContent; render(s.data); setMsg(m, true); } });
			}
			netFails = 0;
			if (render(r.data)) { timer = setTimeout(function () { loop('step'); }, 250); }
		}).catch(function () {
			netFails++;
			if (netFails > 12) {
				setBusy(false);
				setMsg('O servidor não respondeu 12 vezes seguidas. O trabalho ficou parado onde estava: recarregue a página para continuar.', true);
				return;
			}
			setMsg('Erro de rede (' + netFails + ' de 12). Tentando de novo em 5 segundos...', true);
			timer = setTimeout(function () { loop('step'); }, 5000);
		});
	}

	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('.mlgp-audit [data-audit]');
		if (!b) { return; }
		var act = b.getAttribute('data-audit');
		var gid = Number(select.value || 0);
		if (act === 'cancel') { loop('cancel'); return; }
		if (busy) { return; }
		if ((act === 'fix-one' || act === 'convert-one' || act === 'thumbs-one') && !gid) { setMsg('Escolha um álbum na lista.', true); select.focus(); return; }
		setMsg('');
		setBusy(true);
		if (act === 'scan') { loop('start', { job: 'scan' }); }
		else if (act === 'backup') { loop('start', { job: 'backup' }); }
		else if (act === 'fix-one') { loop('start', { job: 'fix', gallery_id: gid }); }
		else if (act === 'fix-all') { loop('start', { job: 'fix' }); }
		else if (act === 'convert-one') { loop('start', { job: 'convert', gallery_id: gid }); }
		else if (act === 'convert-all') { loop('start', { job: 'convert' }); }
		else if (act === 'thumbs-one') { loop('start', { job: 'thumbs', gallery_id: gid }); }
		else if (act === 'thumbs-all') { loop('start', { job: 'thumbs' }); }
		else if (act === 'restore-open') { openRestore(); }
		else if (act === 'restore-close') { loop('restore_close'); }
		else if (act === 'undo') { loop('start', { job: 'undo', run: b.getAttribute('data-run') }); }
	});

	post('status').then(function (r) {
		if (!r || !r.success) { setMsg('Erro ao consultar o servidor.', true); return; }
		var j = r.data.job || {};
		var stale = j.job && !j.finished && (Number(r.data.now) - Number(j.updated || 0)) > 600;
		if (stale) {
			render(r.data);
			setBusy(false);
			cancelBtn.hidden = false;
			line.textContent = (JOBS[j.job] || j.job) + ' parou em ' + when(j.updated) + ' sem terminar.';
			setMsg('Clique em "Continuar" para seguir de onde parou ou em "Cancelar". O que já foi alterado continua na lista de desfazer.', true);
			var go = el('button', 'button button-primary', 'Continuar');
			go.type = 'button';
			go.addEventListener('click', function () { go.remove(); setMsg(''); setBusy(true); loop('step'); });
			cancelBtn.parentNode.insertBefore(go, cancelBtn);
			return;
		}
		if (render(r.data)) { timer = setTimeout(function () { loop('step'); }, 250); }
	}).catch(function () { setMsg('Erro de rede ao consultar o servidor.', true); });
})();
