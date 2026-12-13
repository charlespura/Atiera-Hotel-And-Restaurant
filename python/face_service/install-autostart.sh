#!/bin/sh
# One-time setup for the ON/OFF switch on Settings → System Health → Face recognition.
# Installs a macOS LaunchAgent that runs watch.sh in the background whenever you are signed in to this Mac, and
# brings it back if it ever stops. After this you never need Terminal for the face service: use the switch.
#   python/face_service/install-autostart.sh      install (or reinstall after moving the project)
#   python/face_service/uninstall-autostart.sh    remove it again
set -e
cd "$(dirname "$0")"
here=$(pwd)
root=$(cd ../.. && pwd)
label=com.atiera.face-service
plist="$HOME/Library/LaunchAgents/$label.plist"

php=/Applications/XAMPP/xamppfiles/bin/php
[ -x "$php" ] || php=$(command -v php || true)
if [ -z "$php" ] || [ ! -x "$php" ]; then
    echo "PHP was not found (looked for XAMPP's /Applications/XAMPP/xamppfiles/bin/php)." >&2
    exit 1
fi
chmod +x "$here/watch.sh" "$here/start.sh"
mkdir -p "$HOME/Library/LaunchAgents" "$root/storage/logs"

cat > "$plist" <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
  <key>Label</key><string>$label</string>
  <key>ProgramArguments</key>
  <array><string>/bin/sh</string><string>$here/watch.sh</string></array>
  <key>EnvironmentVariables</key>
  <dict>
    <key>ATIERA_PHP</key><string>$php</string>
    <key>PATH</key><string>/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:/usr/sbin:/sbin</string>
  </dict>
  <key>RunAtLoad</key><true/>
  <key>KeepAlive</key><true/>
  <key>ThrottleInterval</key><integer>10</integer>
  <key>StandardOutPath</key><string>$root/storage/logs/face_service.log</string>
  <key>StandardErrorPath</key><string>$root/storage/logs/face_service.log</string>
</dict>
</plist>
PLIST

launchctl bootout "gui/$(id -u)/$label" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$plist"
echo "Installed. The face service now follows the switch on Settings → System Health (ON unless you turned it off)."
echo "Log: storage/logs/face_service.log"
