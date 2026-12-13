#!/bin/sh
# Starts the ATIERA face service on 127.0.0.1:5001 (settings come from the project's .env).
# Everything runs on this computer: no Face++ or other cloud service.
# The first run makes a private Python environment in .venv, installs requirements.txt into it and downloads
# the three face models (about 43 MB) into models/; later runs start in a few seconds. Stop it with Ctrl+C.
set -e
cd "$(dirname "$0")"

port=$(grep -E '^FACE_SERVICE_PORT=' ../../.env 2>/dev/null | tail -1 | cut -d= -f2 | tr -d '"'"'"' ')
port=${port:-5001}
if [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 2 "http://127.0.0.1:$port/health" 2>/dev/null)" = "401" ]; then
    echo "The face service is already running on 127.0.0.1:$port. Nothing to do."
    echo "(To restart it, stop the other copy with Ctrl+C in its Terminal window, or: kill \$(lsof -ti tcp:$port))"
    exit 0
fi

if [ ! -x .venv/bin/python ]; then
    echo "Creating .venv (first run only)..."
    python3 -m venv .venv
fi
wanted=$(shasum requirements.txt | cut -d' ' -f1)
if [ "$(cat .venv/.requirements 2>/dev/null)" != "$wanted" ]; then
    echo "Installing Python packages (first run, or after requirements.txt changed)..."
    .venv/bin/pip install --disable-pip-version-check -q -r requirements.txt
    echo "$wanted" > .venv/.requirements
fi

exec .venv/bin/python -m atiera_face
