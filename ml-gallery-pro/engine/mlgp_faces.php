<?php exit; ?>
#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""ML Gallery Pro - motor de reconhecimento facial (YuNet + SFace via OpenCV).

Comandos:
  index  --data DIR           indexa as galerias listadas em DIR/manifest.json (retomavel, incremental)
  search --data DIR --out F   compara selfies (arquivos) com o indice; grava JSON em F
  check  --data DIR           valida modelos e bibliotecas (stdout: JSON)

Vetores ficam em DIR/idx/<id-da-galeria>.npz (nunca no banco de dados).
Nenhuma foto e copiada ou alterada. A selfie e apagada pelo PHP apos a consulta.
"""
import argparse, fcntl, json, os, sys, time

MIN_FACE = 40
MAX_SIDE = 1280
EXT = ('.jpg', '.jpeg', '.png', '.webp')


def load_models(data):
    import cv2
    cv2.setNumThreads(int(os.environ.get('MLGP_FACES_THREADS', '2')))
    det = cv2.FaceDetectorYN.create(os.path.join(data, 'models', 'yunet.onnx'), '', (320, 320), 0.75, 0.3, 5000)
    rec = cv2.FaceRecognizerSF.create(os.path.join(data, 'models', 'sface.onnx'), '')
    return cv2, det, rec


def faces_of(cv2, det, rec, np, path):
    """Retorna lista de (embedding L2, linha YuNet reescalada p/ tamanho original).
    None quando a foto nao abre (arquivo ausente ou formato que o OpenCV nao le)."""
    img = cv2.imread(path)
    if img is None:
        return None
    h, w = img.shape[:2]
    sc = min(1.0, MAX_SIDE / max(h, w))
    im = cv2.resize(img, (int(w * sc), int(h * sc))) if sc < 1 else img
    det.setInputSize((im.shape[1], im.shape[0]))
    _, res = det.detect(im)
    out = []
    if res is None:
        return out
    for r in res:
        if r[2] < MIN_FACE * sc:
            continue
        e = rec.feature(rec.alignCrop(im, r)).flatten()
        e = e / np.linalg.norm(e)
        rr = r.copy()
        rr[:14] = rr[:14] / sc
        out.append((e, rr))
    return out


def write_json(path, obj):
    tmp = path + '.tmp'
    with open(tmp, 'w', encoding='utf-8') as fh:
        json.dump(obj, fh, ensure_ascii=False)
    os.replace(tmp, path)


def list_photos(folder):
    try:
        names = os.listdir(folder)
    except OSError:
        return []
    fs = [n for n in names if n.lower().endswith(EXT)]
    stem = lambda n: n.lower().rsplit('.', 1)[0]
    large = [n for n in fs if stem(n).endswith('-large')]
    if large:
        return sorted(large)
    return sorted(n for n in fs if not stem(n).endswith(('-medium', '-thumb', '-small')))


def cmd_index(a):
    try:
        return _cmd_index(a)
    except Exception as ex:
        try:
            write_json(os.path.join(a.data, 'state.json'), {'status': 'error', 'error': str(ex)[:300], 'updated': int(time.time()), 'total': 0, 'done': 0, 'faces': 0})
        except Exception:
            pass
        raise


def indexed_faces(manifest, idx_dir):
    """Total de rostos ja guardados no indice dos albuns do manifesto (contador acumulado entre rodadas)."""
    import numpy as np
    total = 0
    for g in manifest:
        p = os.path.join(idx_dir, str(g["id"]) + ".npz")
        if os.path.exists(p):
            try:
                total += int(np.load(p, allow_pickle=False)["e"].shape[0])
            except Exception:
                pass
    return total


def _cmd_index(a):
    import numpy as np
    data = a.data
    lock = open(os.path.join(data, 'lock'), 'a')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        print('JA_EM_EXECUCAO')
        return 0
    lock.seek(0); lock.truncate(); lock.write(str(os.getpid())); lock.flush()
    cv2, det, rec = load_models(data)
    manifest = json.load(open(os.path.join(data, 'manifest.json'), encoding='utf-8'))
    idx_dir = os.path.join(data, 'idx'); os.makedirs(idx_dir, exist_ok=True)
    state_path = os.path.join(data, 'state.json')
    max_load = float(os.environ.get('MLGP_FACES_MAXLOAD', '4'))
    # Lista as fotos de todos os albuns antes de comecar: o total de fotos e o denominador do progresso.
    # 'files' = fotos exatas do manifesto (inclui anexos da biblioteca fora da pasta). Sem 'files': varredura da pasta (formato antigo).
    plan = []
    for g in manifest:
        plan.append([os.path.relpath(p, g['dir']) for p in g['files']] if g.get('files') else list_photos(g['dir']))
    t0 = time.time()
    pause_t = [0.0]   # segundos parados (pausa manual ou carga alta): fora da conta de velocidade
    last_write = [0.0]
    st = {'status': 'running', 'total': len(manifest), 'done': 0, 'photos': 0, 'faces': indexed_faces(manifest, idx_dir),
          'albums_total': len(manifest), 'album_index': 0,
          'photos_total': sum(len(p) for p in plan), 'photos_done': 0,
          'current': '', 'started': int(t0), 'updated': int(t0), 'pid': os.getpid(), 'errors': 0,
          'rate_per_min': 0.0, 'eta_sec': None, 'active_sec': 0,
          'unreadable': 0, 'nofaces': 0, 'unreadable_examples': []}

    def save(force=False):
        now = time.time()
        if not force and now - last_write[0] < 1.0:
            return
        active = max(now - t0 - pause_t[0], 1e-6)
        st['updated'] = int(now)
        st['active_sec'] = int(active)
        st['rate_per_min'] = round(st['photos'] * 60.0 / active, 1)
        rest = st['photos_total'] - st['photos_done']
        if rest <= 0:
            st['eta_sec'] = 0
        elif st['photos']:
            st['eta_sec'] = int(rest * active / st['photos'])
        else:
            st['eta_sec'] = None
        write_json(state_path, st)
        last_write[0] = now

    save(True)
    stop = os.path.join(data, 'stop'); pause = os.path.join(data, 'pause')
    for n, g in enumerate(manifest, 1):
        gid, folder = str(g['id']), g['dir']
        dest = os.path.join(idx_dir, gid + '.npz')
        photos = plan[n - 1]
        st['album_index'] = n; st['current'] = gid; save(True)
        E = np.zeros((0, 128), np.float16); R = np.zeros((0, 15), np.float32); A = np.array([], dtype='<U1')
        known = set()
        if os.path.exists(dest):
            try:
                z = np.load(dest, allow_pickle=False)
                E, R, A = z['e'], z['r'], z['a']
                known = set(z['p'].tolist()) if 'p' in z.files else set(A.tolist())
                if 'v' not in z.files:
                    # Indice antigo guardava como pronta tambem a foto que nao abriu. Mantem so as que tem rosto; as outras sao lidas de novo, uma vez.
                    with_face = set(A.tolist())
                    known = set(p for p in known if os.path.basename(p) in with_face)
            except Exception:
                known = set()
        # Foto que so mudou de extensao (x.jpg que virou x.webp) aproveita a leitura ja feita: troca o nome no indice em vez de ler
        # de novo. So quando o nome antigo saiu do album e o par e unico (x.jpg e x.png juntos sao lidos de novo, por seguranca).
        renamed = {}
        if g.get('by_name') and known:
            # So liga a leitura antiga ao arquivo novo quando o par e unico dos dois lados, o nome e unico no indice e o arquivo antigo
            # continua no disco: a conversao nunca apaga o original. Qualquer outro caso (foto trocada, subpastas) e lido de novo.
            stem = lambda n: n.rsplit('.', 1)[0].lower()
            now = set(photos); old = {}; new = {}; bases = {}
            for k in known:
                if k not in now: old.setdefault(stem(k), []).append(k)
            for p in photos:
                if p not in known: new.setdefault(stem(p), []).append(p)
            for k in list(known) + [p for p in photos if p not in known]:
                b = os.path.basename(k); bases[b] = bases.get(b, 0) + 1
            for s, ps in new.items():
                ks = old.get(s, [])
                if len(ps) == 1 and len(ks) == 1:
                    k, p = ks[0], ps[0]
                    if bases[os.path.basename(k)] == 1 and bases[os.path.basename(p)] == 1 and os.path.isfile(os.path.join(folder, k)):
                        renamed[k] = p
            if renamed:
                known = set(renamed.get(k, k) for k in known)
                names = dict((os.path.basename(a), os.path.basename(b)) for a, b in renamed.items())
                if len(A):
                    A = np.array([names.get(x, x) for x in A.tolist()])
        todo = [p for p in photos if p not in known]
        st['photos_done'] += len(photos) - len(todo)   # fotos ja indexadas em rodada anterior contam no progresso
        if not todo and not renamed and os.path.exists(dest):
            st['done'] += 1; save(True); continue
        newE, newR, newA, processed = [], [], [], []

        def flush():
            E2 = np.concatenate([E, np.array(newE, np.float16).reshape(-1, 128)]) if newE else E
            R2 = np.concatenate([R, np.array(newR, np.float32).reshape(-1, 15)]) if newR else R
            A2 = np.concatenate([A, np.array(newA)]) if newA else A
            P = np.array(sorted(known | set(processed)))
            tmp = dest + '.tmp.npz'
            np.savez(tmp, e=E2, r=R2, a=A2, p=P, v=np.array([2]))
            os.replace(tmp, dest)

        last_flush = time.time()
        for f in todo:
            while os.path.exists(pause) and not os.path.exists(stop):
                p0 = time.time(); st['status'] = 'paused'; save(True)
                time.sleep(5); pause_t[0] += time.time() - p0
            if os.path.exists(stop):
                break
            try:
                while os.getloadavg()[0] > max_load and not os.path.exists(stop):
                    w0 = time.time(); st['status'] = 'waiting_load'; save(True)
                    time.sleep(10); pause_t[0] += time.time() - w0
                res = faces_of(cv2, det, rec, np, os.path.join(folder, f))
                if res is None:
                    st['unreadable'] += 1
                    if len(st['unreadable_examples']) < 5:
                        st['unreadable_examples'].append(os.path.join(folder, f))
                    # Nao entra em 'processed': sera tentada de novo na proxima rodada.
                    st['photos'] += 1; st['photos_done'] += 1
                    save()
                    continue
                elif not res:
                    st['nofaces'] += 1
                for e, r in (res or []):
                    newE.append(e.astype(np.float16)); newR.append(r.astype(np.float32)); newA.append(os.path.basename(f))
            except Exception:
                # Foto com erro nao entra em 'processed': fica pendente e e tentada de novo na proxima rodada.
                st['errors'] += 1
                save()
                continue
            processed.append(f)
            st['photos'] += 1; st['photos_done'] += 1
            st['status'] = 'running'
            save()
            if len(processed) % 200 == 0 or time.time() - last_flush > 120:
                flush(); last_flush = time.time()
        flush()
        st['faces'] += len(newE)
        if os.path.exists(stop):
            break
        st['done'] += 1; save(True)
    st['status'] = 'stopped' if os.path.exists(stop) else 'finished'
    save(True)
    for f in (stop, ):
        try: os.remove(f)
        except OSError: pass
    return 0


def _mem_free():
    """Memoria disponivel no servidor, em bytes (None quando nao da para saber)."""
    try:
        with open('/proc/meminfo') as fh:
            for ln in fh:
                if ln.startswith('MemAvailable:'):
                    return int(ln.split()[1]) * 1024
    except Exception:
        pass
    return None


def _gid_ok(fn):
    return fn.endswith('.npz') and not fn.endswith('.tmp.npz') and fn[:-4].isdigit()


class Index(object):
    """Indice de rostos pronto na memoria. Antes, cada busca relia do disco o indice inteiro.
    So o album que mudou e relido. Se a memoria livre for pouca, guarda ate o limite e le o resto do disco."""

    def __init__(self, data, np, keep=True):
        self.data = data; self.np = np; self.keep = keep
        self.dir = os.path.join(data, 'idx')
        self.mem = {}      # arquivo -> (mtime, tamanho, vetores, nomes, caixas)
        self.used = 0
        self.valid = None; self.valid_mt = -1
        self.names = []; self.dir_at = 0
        try:
            self.max_mb = float(os.environ.get('MLGP_FACES_MAXMEM', '0'))
        except ValueError:
            self.max_mb = 0

    def room(self, size):
        """Cabe mais este album? Nunca usa mais que um terco da memoria livre nem deixa menos de 400 MB livres."""
        if not self.keep:
            return False
        if self.max_mb and self.used + size > self.max_mb * 1048576:
            return False
        free = _mem_free()
        return free is None or (free - size > 400 * 1048576 and self.used + size < (free + self.used) / 3)

    def read(self, fn, st):
        np = self.np
        with np.load(os.path.join(self.dir, fn), allow_pickle=False) as z:
            e = z['e']
            if len(e) == 0:
                return (st.st_mtime_ns, st.st_size, None, None, None)
            a = np.char.encode(z['a'], 'utf-8')          # um quarto do tamanho do texto do numpy
            r = np.array(z['r'][:, :4], dtype=np.float32)
            return (st.st_mtime_ns, st.st_size, np.asarray(e, dtype=np.float16), a, r)

    @staticmethod
    def size(it):
        return 0 if it[2] is None else it[2].nbytes + it[3].nbytes + it[4].nbytes

    def refresh_names(self):
        """Lista de albuns validos: o manifesto e a pasta so sao relidos quando mudam."""
        man = os.path.join(self.data, 'manifest.json')
        try:
            mt = os.stat(man).st_mtime_ns
        except OSError:
            mt = 0
        if mt != self.valid_mt:
            try:
                with open(man, encoding='utf-8') as fh:
                    self.valid = set(str(g['id']) for g in json.load(fh))
            except Exception:
                self.valid = None
            self.valid_mt = mt
        self.names = sorted(fn for fn in os.listdir(self.dir) if _gid_ok(fn) and (self.valid is None or fn[:-4] in self.valid))

    def albums(self):
        """Percorre os albuns na mesma ordem de sempre, com o que esta na memoria ou, se nao couber, lendo do disco."""
        self.refresh_names()
        now = set(self.names)
        for fn in list(self.mem):
            if fn not in now:
                self.used -= self.size(self.mem.pop(fn))
        for fn in self.names:
            try:
                st = os.stat(os.path.join(self.dir, fn))
            except OSError:
                continue
            it = self.mem.get(fn)
            if it is None or it[0] != st.st_mtime_ns or it[1] != st.st_size:
                if it is not None:
                    self.used -= self.size(self.mem.pop(fn))
                try:
                    it = self.read(fn, st)
                except Exception:
                    continue
                sz = self.size(it)
                if self.room(sz):
                    self.mem[fn] = it; self.used += sz
            if it[2] is not None:
                yield int(fn[:-4]), it[2], it[3], it[4]

    def warm(self):
        """Prepara o indice antes de alguem buscar."""
        n = 0
        for _ in self.albums():
            n += 1
        return n


def search_core(data, cv2, det, rec, np, files, floor, limit, index=None):
    """Compara as selfies com o indice. Retorna dict pronto para JSON."""
    t0 = time.time()
    Q = []
    for f in files:
        fs = faces_of(cv2, det, rec, np, f)
        if not fs:
            continue
        best = max(fs, key=lambda x: x[1][2] * x[1][3])
        Q.append(best[0])
    if not Q:
        return {'ok': False, 'error': 'no_face'}
    t1 = time.time()
    Qm = np.stack(Q).astype(np.float32).T
    best = {}
    n_faces = 0; n_gal = 0
    if index is None:
        index = Index(data, np, keep=False)
    for gid, e, names, rows in index.albums():
        n_gal += 1; n_faces += len(e)
        S = e.astype(np.float32) @ Qm
        m = S.max(1)
        hits = np.where(m >= floor)[0]
        if len(hits) == 0:
            continue
        for i in hits:
            key = (gid, names[i].decode('utf-8'))
            sc = float(m[i])
            if key not in best or sc > best[key][0]:
                best[key] = (sc, [round(float(v), 1) for v in rows[i][:4]])
    # Limite por ALBUM (nao global): antes, um corte global de 'limit' fotos por score
    # apagava os albuns antigos (scores mais baixos). Cada album guarda suas melhores 'limit'.
    por_album = {}
    for kv in best.items():
        por_album.setdefault(kv[0][0], []).append(kv)
    top = []
    for lst in por_album.values():
        lst.sort(key=lambda kv: -kv[1][0])
        top.extend(lst[:int(limit)])
    return {'ok': True, 'galleries': n_gal, 'faces': n_faces, 'selfies': len(Q),
            'ms': [int((t1 - t0) * 1000), int((time.time() - t1) * 1000)],
            'results': [{'gallery_id': k[0], 'file': k[1], 'score': round(v[0], 4), 'box': v[1]} for k, v in top]}


def cmd_search(a):
    import numpy as np
    cv2, det, rec = load_models(a.data)
    det.setScoreThreshold(0.6)
    write_json(a.out, search_core(a.data, cv2, det, rec, np, a.files, float(a.floor), a.limit))
    return 0


def cmd_serve(a):
    """Servidor de busca residente. O PHP grava queue/<id>.req.json; aqui sai queue/<id>.res.json.
    Encerra se 'enabled' sumir. Quando o script muda (plugin atualizado), a versao nova prepara o indice em separado
    e so entao assume: ninguem espera a preparacao."""
    data = a.data
    ready = os.path.join(data, 'serve.ready')
    lock = open(os.path.join(data, 'serve.lock'), 'a')
    if not a.next:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            return 0
        try: os.remove(ready)
        except OSError: pass
    import glob, subprocess
    import numpy as np
    me = os.path.abspath(__file__)

    def _mt():
        try:
            return os.path.getmtime(me)
        except OSError:
            return -1

    mtime = _mt()
    cv2, det, rec = load_models(data)
    det.setScoreThreshold(0.6)
    index = Index(data, np)
    t0 = time.time()
    n = index.warm()
    if a.next:
        # Pronto: pede a vez. A versao antiga solta a trava assim que ve este arquivo.
        turn = os.path.join(data, 'serve.next')
        open(turn, 'w').close()
        end = time.time() + 120
        while True:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB); break
            except OSError:
                if time.time() > end:
                    return 0
                time.sleep(0.1)
        try: os.remove(turn)
        except OSError: pass
    write_json(ready, {'pid': os.getpid(), 'albums': n, 'mem_albums': len(index.mem), 'mem_mb': round(index.used / 1048576, 1), 'warm_s': round(time.time() - t0, 1), 'at': int(time.time())})
    qdir = os.path.join(data, 'queue'); os.makedirs(qdir, exist_ok=True)
    enabled = os.path.join(data, 'enabled'); turn = os.path.join(data, 'serve.next')
    heir = None; tick = 0; rc = 0
    while os.path.exists(enabled):
        if heir is None and _mt() != mtime:
            if _mt() == -1:
                break  # plugin removido
            try: os.remove(turn)
            except OSError: pass
            heir = subprocess.Popen([sys.executable, me, 'serve', '--data', data, '--next'], stdin=subprocess.DEVNULL, start_new_session=True)
        if heir is not None and (os.path.exists(turn) or heir.poll() is not None):
            break  # a versao nova esta pronta (ou falhou: o runner liga de novo)
        jobs = sorted(glob.glob(os.path.join(qdir, '*.req.json')), key=lambda f: os.path.getmtime(f) if os.path.exists(f) else 0)
        for req in jobs:
            res = req[:-len('.req.json')] + '.res.json'
            try:
                with open(req, encoding='utf-8') as fh:
                    job = json.load(fh)
                out = search_core(data, cv2, det, rec, np, job['files'], float(job.get('floor', 0.40)), job.get('limit', 400), index)
            except Exception as ex:
                out = {'ok': False, 'error': 'internal', 'detail': str(ex)[:200]}
                job = {'files': []}
            write_json(res, out)
            for f in job.get('files', []):
                try:
                    if os.path.dirname(os.path.abspath(f)) == os.path.join(data, 'tmp'):
                        os.remove(f)
                except OSError:
                    pass
            try: os.remove(req)
            except OSError: pass
        tick += 1
        if not jobs and tick % 50 == 0:
            # Sem ninguem buscando: apaga resposta velha e rele so o album que mudou.
            for old in glob.glob(os.path.join(qdir, '*.res.json')):
                try:
                    if time.time() - os.path.getmtime(old) > 600:
                        os.remove(old)
                except OSError: pass
            index.warm()
        time.sleep(0.2)
    try: os.remove(ready)
    except OSError: pass
    return rc


def cmd_check(a):
    out = {'python': sys.version.split()[0]}
    try:
        import cv2, numpy as np
        out['opencv'] = cv2.__version__; out['numpy'] = np.__version__
        load_models(a.data); out['models'] = True
    except Exception as ex:
        out['error'] = str(ex)
    print(json.dumps(out))
    return 0 if 'error' not in out else 1


def main():
    ap = argparse.ArgumentParser()
    sub = ap.add_subparsers(dest='cmd', required=True)
    p = sub.add_parser('index'); p.add_argument('--data', required=True); p.set_defaults(fn=cmd_index)
    p = sub.add_parser('search'); p.add_argument('--data', required=True); p.add_argument('--out', required=True)
    p.add_argument('--floor', default='0.40'); p.add_argument('--limit', default='400'); p.add_argument('files', nargs='+'); p.set_defaults(fn=cmd_search)
    p = sub.add_parser('serve'); p.add_argument('--data', required=True); p.add_argument('--next', action='store_true'); p.set_defaults(fn=cmd_serve)
    p = sub.add_parser('check'); p.add_argument('--data', required=True); p.set_defaults(fn=cmd_check)
    a = ap.parse_args()
    sys.exit(a.fn(a))


if __name__ == '__main__':
    main()
