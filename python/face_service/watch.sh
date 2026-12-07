#!/bin/sh
# The helper behind the ON/OFF switch on Settings → System Health → Face recognition.
# macOS runs it in the background from the moment you sign in (install-autostart.sh sets that up once); you never
# run it yourself. Every 5 seconds it asks tools/face-service-switch.php whether the switch is ON or OFF and starts
# start.sh or stops the service to match. It runs as you, so the .venv and models work exactly as in Terminal.
# What start.sh and the service print goes to storage/logs/face_service.log.
cd "$(dirname "$0")"
root=$(cd ../.. && pwd)
php=${ATIERA_PHP:-/Applications/XAMPP/xamppfiles/bin/php}
log="$root/storage/logs/face_service.log"
port=$(grep -E '^FACE_SERVICE_PORT=' ../../.env 2>/dev/null | tail -1 | cut -d= -f2 | tr -d '"'"'"' ')
port=${port:-5001}
child=""

say() { echo "$(date '+%Y-%m-%d %H:%M:%S') watch.sh: $*" >> "$log"; }

# The service answers /health with 401 without its token: that is how start.sh knows it is ours and running.
is_up() {
    [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 2 "http://127.0.0.1:$port/health" 2>/dev/null)" = "401" ]
}

stop_service() {
    if [ -n "$child" ] && kill -0 "$child" 2>/dev/null; then
        kill "$child" 2>/dev/null
        wait "$child" 2>/dev/null
    fi
    child=""
    if is_up; then # started by hand in Terminal: stop that copy too, the switch says OFF
        pids=$(lsof -ti "tcp:$port" -sTCP:LISTEN 2>/dev/null)
        [ -n "$pids" ] && kill $pids 2>/dev/null
    fi
}

# Signing out, or uninstall-autostart.sh, stops the helper: the service stops with it.
trap 'say "stopping (helper ended)"; stop_service; exit 0' TERM INT HUP

# Keep the log small: start a new one past 5 MB.
if [ -f "$log" ] && [ "$(wc -c < "$log")" -gt 5000000 ]; then
    mv "$log" "$log.old"
fi
say "helper started (port $port)"

while true; do
    wanted=$("$php" "$root/tools/face-service-switch.php" 2>>"$log")
    case "$wanted" in
        on)
            if [ -n "$child" ] && kill -0 "$child" 2>/dev/null; then
                : # running, or still starting (the first start installs packages)
            elif is_up; then
                : # already running from Terminal
            else
                say "switch is ON: starting the face service"
                ./start.sh >> "$log" 2>&1 &
                child=$!
            fi
            ;;
        off)
            if [ -n "$child" ] || is_up; then
                say "switch is OFF: stopping the face service"
                stop_service
            fi
            ;;
        *)
            : # database not reachable: leave the service as it is
            ;;
    esac
    sleep 5 &
    wait $! # so Ctrl+C / sign-out is handled at once, not after the sleep
done
