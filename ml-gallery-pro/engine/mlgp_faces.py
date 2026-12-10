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
    """Retorna lista de (embedding L2, linha YuNet reescalada p/ tamanho original)."""
    img = cv2.imread(path)
    if img is None:
        return []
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
    st = {'status': 'running', 'total': len(manifest), 'done': 0, 'photos': 0, 'faces': 0,
          'current': '', 'started': int(time.time()), 'updated': int(time.time()), 'pid': os.getpid(), 'errors': 0}
    write_json(state_path, st)
    stop = os.path.join(data, 'stop'); pause = os.path.join(data, 'pause')
    for n, g in enumerate(manifest, 1):
        gid, folder = str(g['id']), g['dir']
        dest = os.path.join(idx_dir, gid + '.npz')
        photos = list_photos(folder)
        E = np.zeros((0, 128), np.float16); R = np.zeros((0, 15), np.float32); A = np.array([], dtype='<U1')
        known = set()
        if os.path.exists(dest):
            try:
                z = np.load(dest, allow_pickle=False)
                E, R, A = z['e'], z['r'], z['a']
                known = set(z['p'].tolist()) if 'p' in z.files else set(A.tolist())
            except Exception:
                known = set()
        todo = [p for p in photos if p not in known]
        if not todo and os.path.exists(dest):
            st['done'] += 1; continue
        newE, newR, newA, processed = [], [], [], []

        def flush():
            E2 = np.concatenate([E, np.array(newE, np.float16).reshape(-1, 128)]) if newE else E
            R2 = np.concatenate([R, np.array(newR, np.float32).reshape(-1, 15)]) if newR else R
            A2 = np.concatenate([A, np.array(newA)]) if newA else A
            P = np.array(sorted(known | set(processed)))
            tmp = dest + '.tmp.npz'
            np.savez(tmp, e=E2, r=R2, a=A2, p=P)
            os.replace(tmp, dest)

        last_flush = time.time()
        for f in todo:
            while os.path.exists(pause) and not os.path.exists(stop):
                st['status'] = 'paused'; st['updated'] = int(time.time()); write_json(state_path, st); time.sleep(5)
            if os.path.exists(stop):
                break
            try:
                while os.getloadavg()[0] > max_load and not os.path.exists(stop):
                    st['status'] = 'waiting_load'; st['updated'] = int(time.time()); write_json(state_path, st)
                    time.sleep(10)
                for e, r in faces_of(cv2, det, rec, np, os.path.join(folder, f)):
                    newE.append(e.astype(np.float16)); newR.append(r.astype(np.float32)); newA.append(f)
            except Exception:
                st['errors'] += 1
            processed.append(f)
            st['photos'] += 1
            st['status'] = 'running'
            if st['photos'] % 25 == 0:
                st.update(current=gid, updated=int(time.time())); write_json(state_path, st)
            if len(processed) % 200 == 0 or time.time() - last_flush > 120:
                flush(); last_flush = time.time()
        flush()
        st['faces'] += len(newE)
        if os.path.exists(stop):
            break
        st['done'] += 1; st['current'] = gid; st['updated'] = int(time.time())
        write_json(state_path, st)
    st['status'] = 'stopped' if os.path.exists(stop) else 'finished'
    st['updated'] = int(time.time()); write_json(state_path, st)
    for f in (stop, ):
        try: os.remove(f)
        except OSError: pass
    return 0


def cmd_search(a):
    import numpy as np
    data = a.data
    cv2, det, rec = load_models(data)
    det.setScoreThreshold(0.6)
    Q, nofaces = [], 0
    for f in a.files:
        fs = faces_of(cv2, det, rec, np, f)
        if not fs:
            nofaces += 1; continue
        best = max(fs, key=lambda x: x[1][2] * x[1][3])
        Q.append(best[0])
    if not Q:
        write_json(a.out, {'ok': False, 'error': 'no_face'}); return 0
    Qm = np.stack(Q).astype(np.float32).T
    floor = float(a.floor)
    best = {}
    idx_dir = os.path.join(data, 'idx'); n_faces = 0; n_gal = 0
    try:
        valid = set(str(g['id']) for g in json.load(open(os.path.join(data, 'manifest.json'), encoding='utf-8')))
    except Exception:
        valid = set(fn[:-4] for fn in os.listdir(idx_dir) if fn[:-4].isdigit())
    for fn in sorted(os.listdir(idx_dir)):
        if not fn.endswith('.npz') or fn.endswith('.tmp.npz'):
            continue
        z = np.load(os.path.join(idx_dir, fn), allow_pickle=False)
        if len(z['e']) == 0:
            continue
        n_gal += 1; n_faces += len(z['e'])
        S = z['e'].astype(np.float32) @ Qm
        m = S.max(1)
        if fn[:-4] not in valid:
            continue
        gid = int(fn[:-4])
        hits = np.where(m >= floor)[0]
        if len(hits) == 0:
            continue
        names, rows = z['a'], z['r']
        for i in hits:
            key = (gid, str(names[i]))
            sc = float(m[i])
            if key not in best or sc > best[key][0]:
                r = rows[i]
                best[key] = (sc, [round(float(v), 1) for v in r[:4]])
    top = sorted(best.items(), key=lambda kv: -kv[1][0])[:int(a.limit)]
    write_json(a.out, {'ok': True, 'galleries': n_gal, 'faces': n_faces, 'selfies': len(Q),
                       'results': [{'gallery_id': k[0], 'file': k[1], 'score': round(v[0], 4), 'box': v[1]} for k, v in top]})
    return 0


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
    p.add_argument('--floor', default='0.38'); p.add_argument('--limit', default='400'); p.add_argument('files', nargs='+'); p.set_defaults(fn=cmd_search)
    p = sub.add_parser('check'); p.add_argument('--data', required=True); p.set_defaults(fn=cmd_check)
    a = ap.parse_args()
    sys.exit(a.fn(a))


if __name__ == '__main__':
    main()
