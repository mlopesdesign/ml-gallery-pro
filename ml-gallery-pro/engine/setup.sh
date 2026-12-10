#!/bin/bash
# Prepara o motor facial: venv Python + OpenCV + modelos. Idempotente. Uso: setup.sh <DATA_DIR>
D="$1"; [ -n "$D" ] || exit 2
SELF_DIR="$(cd "$(dirname "$0")" && pwd)"
mkdir -p "$D/models" "$D/idx"; cd "$D" || exit 2
exec 9>"$D/setup.lock"; flock -n 9 || exit 0
exec >> "$D/setup.log" 2>&1
touch "$D/setup.running"
trap 'rm -f "$D/setup.running"' EXIT
rm -f "$D/setup.fail"
echo "== setup $(date)"
if [ ! -x venv/bin/python ] || ! venv/bin/python -m pip --version >/dev/null 2>&1; then
  rm -rf venv
  python3 -m venv venv || { rm -rf venv; python3 -m venv --without-pip venv && curl -fsS https://bootstrap.pypa.io/get-pip.py | venv/bin/python; }
fi
venv/bin/python -m pip install -q "opencv-python-headless>=4.8" numpy || { echo FALHA_PIP; touch "$D/setup.fail"; exit 1; }
M=https://media.githubusercontent.com/media/opencv/opencv_zoo/main/models
fetch() { # arquivo url sha256
  if [ -f "$1" ] && echo "$3  $1" | sha256sum -c --quiet 2>/dev/null; then return 0; fi
  curl -fsSLo "$1.part" "$2" && echo "$3  $1.part" | sha256sum -c --quiet && mv "$1.part" "$1" || { rm -f "$1.part"; echo "FALHA_MODELO $1"; touch "$D/setup.fail"; exit 1; }
}
fetch models/yunet.onnx $M/face_detection_yunet/face_detection_yunet_2023mar.onnx 8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4
fetch models/sface.onnx $M/face_recognition_sface/face_recognition_sface_2021dec.onnx 0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79
venv/bin/python "$SELF_DIR/mlgp_faces.py" check --data "$D" && echo SETUP_OK > "$D/setup.ok" || touch "$D/setup.fail"
echo "== fim $(date)"
