#!/bin/bash
# Prepara o motor facial: venv Python + OpenCV + modelos. Idempotente. Uso: setup.sh <DATA_DIR>
D="$1"; [ -n "$D" ] || exit 2
mkdir -p "$D/models" "$D/idx"; cd "$D" || exit 2
exec >> "$D/setup.log" 2>&1
echo "== setup $(date)"
if [ ! -x venv/bin/python ]; then
  python3 -m venv venv || { rm -rf venv; python3 -m venv --without-pip venv && curl -sS https://bootstrap.pypa.io/get-pip.py | venv/bin/python; }
fi
venv/bin/python -m pip install -q --upgrade pip
venv/bin/python -m pip install -q opencv-python-headless numpy || { echo FALHA_PIP; exit 1; }
M=https://media.githubusercontent.com/media/opencv/opencv_zoo/main/models
[ "$(stat -c%s models/yunet.onnx 2>/dev/null || echo 0)" -gt 100000 ] || curl -sSLo models/yunet.onnx $M/face_detection_yunet/face_detection_yunet_2023mar.onnx
[ "$(stat -c%s models/sface.onnx 2>/dev/null || echo 0)" -gt 1000000 ] || curl -sSLo models/sface.onnx $M/face_recognition_sface/face_recognition_sface_2021dec.onnx
venv/bin/python "$(dirname "$0")/mlgp_faces.py" check --data "$D" && echo SETUP_OK > "$D/setup.ok"
echo "== fim $(date)"
