#!/bin/bash
# Executor sem PHP: roda pelo cron do servidor (1x por minuto). Uso: runner.sh <DATA_DIR>
# - cmd.setup  -> prepara o motor     - cmd.index -> inicia a indexacao
# - 'enabled'  -> mantem o servidor de busca (serve) ligado
D="$1"; [ -d "$D" ] || exit 0
[ -O "$D" ] || exit 0
SELF="$(cd "$(dirname "$0")" && pwd)"
touch "$D/runner.beat"
exec 8>"$D/runner.lock"; flock -n 8 || exit 0
# Filhos nao herdam o lock (8>&-): senao o serve residente prenderia o runner para sempre.
[ -f "$D/env.sh" ] && [ -O "$D/env.sh" ] && . "$D/env.sh"
PY="$D/venv/bin/python"
IONICE=""; command -v ionice >/dev/null 2>&1 && IONICE="ionice -c3"
if [ -f "$D/cmd.setup" ]; then
  rm -f "$D/cmd.setup"
  nohup nice -n 19 bash "$SELF/setup.sh" "$D" >/dev/null 2>&1 8>&- &
fi
if [ -f "$D/cmd.index" ] && [ -x "$PY" ]; then
  rm -f "$D/cmd.index"
  nohup nice -n 19 $IONICE "$PY" "$D/bin/mlgp_faces.py" index --data "$D" >> "$D/index.log" 2>&1 8>&- &
fi
if [ -f "$D/enabled" ] && [ -f "$D/setup.ok" ] && [ -x "$PY" ]; then
  # So sobe o serve se ninguem segura serve.lock; backoff de 60 s apos falha.
  if flock -n 9 9>"$D/serve.lock"; then
    if [ ! -f "$D/serve.fail" ] || [ $(( $(date +%s) - $(stat -c %Y "$D/serve.fail") )) -ge 60 ]; then
      rm -f "$D/serve.fail"
      # Se o servidor de busca cair, volta em 3 s (ou em 60 s se caiu logo depois de ligar), sem esperar o proximo minuto.
      ( trap '' HUP
        while [ -f "$D/enabled" ]; do
          T0=$(date +%s)
          nice -n 10 "$PY" "$D/bin/mlgp_faces.py" serve --data "$D" >> "$D/serve.log" 2>&1 9>&- && break
          touch "$D/serve.fail"
          if [ $(( $(date +%s) - T0 )) -lt 60 ]; then sleep 60; else sleep 3; fi
        done ) >/dev/null 2>&1 </dev/null 8>&- 9>&- &
    fi
  fi
fi
[ -f "$D/serve.log" ] && [ "$(stat -c %s "$D/serve.log")" -gt 5000000 ] && : > "$D/serve.log"
[ -f "$D/index.log" ] && [ "$(stat -c %s "$D/index.log")" -gt 5000000 ] && : > "$D/index.log"
exit 0
