#!/bin/sh
# Removes what install-autostart.sh set up. The face service stops; the switch on System Health then has no effect
# until you install it again (or run start.sh by hand).
label=com.atiera.face-service
launchctl bootout "gui/$(id -u)/$label" 2>/dev/null || true
rm -f "$HOME/Library/LaunchAgents/$label.plist"
echo "Removed. The face service no longer starts by itself."
