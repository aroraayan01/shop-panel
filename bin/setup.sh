#!/bin/bash
# Run ONCE as root on the shared server (WHM Terminal), after the panel is cloned and both shops are updated.
#   bash bin/setup.sh <cPanel account the panel runs as> <folder of the panel checkout>
#   e.g. bash /home/grapme/shop-panel/bin/setup.sh grapme /home/grapme/shop-panel
# It makes one key per shop (keeps a key that is already there), puts a copy where each shop reads it,
# and writes the panel's app/config.php. Running it again is safe: same keys, same config.
set -euo pipefail
trap 'echo "!! Stopped at line $LINENO of bin/setup.sh."' ERR
PANEL_USER=${1:?Which cPanel account runs the panel, e.g. grapme}
PANEL_DIR=${2:?Where the panel is checked out, e.g. /home/grapme/shop-panel}
XO_DATA=${XO_DATA:-/home/grapme/xomexo-data}          # beside xomexo.sqlite (Xomexo reads hub.key next to its database)
PHK_DATA=${PHK_DATA:-/home/bookmyvessel/phk-data}     # Pagal Hai Kya reads hub.key in phk-data
XO_URL=${XO_URL:-https://au.xomexo.com}
PHK_URL=${PHK_URL:-https://pagalhaikya.com}
# This server cannot reach its own public address from inside, so the panel connects to the address Apache listens on here.
LOCAL_IP=${LOCAL_IP:-$(cat /var/cpanel/mainip 2>/dev/null || true)}

[ -d "$XO_DATA" ] || { echo "No $XO_DATA. Set XO_DATA=... to Xomexo's data folder."; exit 1; }
[ -d "$PHK_DATA" ] || { echo "No $PHK_DATA. Set PHK_DATA=... to Pagal Hai Kya's data folder."; exit 1; }
[ -f "$PANEL_DIR/app/config.sample.php" ] || { echo "No panel checkout at $PANEL_DIR."; exit 1; }

key() {   # file, owner
  if ! grep -Eq '^[a-f0-9]{64}$' "$1" 2>/dev/null; then openssl rand -hex 32 | tr -d '\n' > "$1"; fi
  chown "$2:$2" "$1"; chmod 600 "$1"; cat "$1"
}
XO_KEY=$(key "$XO_DATA/hub.key" "$(stat -c %U "$XO_DATA")")
PHK_KEY=$(key "$PHK_DATA/hub.key" "$(stat -c %U "$PHK_DATA")")

DATA="/home/$PANEL_USER/panel-data"
mkdir -p "$DATA"; chown "$PANEL_USER:$PANEL_USER" "$DATA"; chmod 700 "$DATA"
cat > "$PANEL_DIR/app/config.php" <<EOF
<?php
// Written by bin/setup.sh. The keys match hub.key in each shop's data folder.
return [
    'db_path' => '$DATA/panel.sqlite',
    'stores' => [
        'xomexo' => ['name' => 'Xomexo', 'short' => 'XO', 'url' => '$XO_URL', 'colour' => '#2340ff', 'key' => '$XO_KEY', 'ip' => '$LOCAL_IP'],
        'phk'    => ['name' => 'Pagal Hai Kya', 'short' => 'PHK', 'url' => '$PHK_URL', 'colour' => '#d3134a', 'key' => '$PHK_KEY', 'ip' => '$LOCAL_IP'],
    ],
    'production' => true,
];
EOF
chown "$PANEL_USER:$PANEL_USER" "$PANEL_DIR/app/config.php"; chmod 600 "$PANEL_DIR/app/config.php"
echo "Keys in place: $XO_DATA/hub.key, $PHK_DATA/hub.key. Panel config: $PANEL_DIR/app/config.php"

# the first panel login: owner of both shops, opened there as each shop's first owner (read from their databases)
PHP=${PHP:-/opt/cpanel/ea-php82/root/usr/bin/php}
XO_AS=$("$PHP" -d display_errors=stderr -r '$p = new PDO("sqlite:" . $argv[1]); echo $p->query("SELECT email FROM users WHERE role = '"'"'admin'"'"' AND status = '"'"'active'"'"' ORDER BY email = '"'"'admin@xomexo.com'"'"' DESC, id LIMIT 1")->fetchColumn();' "$XO_DATA/xomexo.sqlite")
PHK_AS=$("$PHP" -d display_errors=stderr -r '$p = new PDO("sqlite:" . $argv[1]); echo $p->query("SELECT email FROM users WHERE disabled = 0 AND role = '"'"'owner'"'"' ORDER BY id LIMIT 1")->fetchColumn();' "$PHK_DATA/phk.sqlite")
echo "Xomexo owner: ${XO_AS:-none found}. Pagal Hai Kya owner: ${PHK_AS:-none found}."
RUN="cd $PANEL_DIR && $PHP"
if [ -n "$PHK_AS" ] && [ -n "$XO_AS" ] && [ ! -s "$DATA/panel.sqlite" ]; then
  su -s /bin/bash "$PANEL_USER" -c "$RUN bin/add-owner.php '$PHK_AS' Owner xomexo='$XO_AS' phk='$PHK_AS'"
else
  echo "Panel login not made (it already has logins, or an owner email was not found). Make one with:"
  echo "  su -s /bin/bash $PANEL_USER -c \"$RUN bin/add-owner.php you@example.com Name xomexo=<Xomexo admin email> phk=<PHK owner email>\""
fi
echo "Network test from this server (401 = reached the shop):"
for u in "$XO_URL" "$PHK_URL"; do h=${u#https://}; echo "   $u  by name: $(curl -sS -o /dev/null -w %{http_code} --max-time 8 $u/api/hub.php 2>&1 || true)  via ${LOCAL_IP:-?}: $(curl -sS -o /dev/null -w %{http_code} --max-time 8 --resolve $h:443:$LOCAL_IP $u/api/hub.php 2>&1 || true)"; done
echo "Checking both shops from the panel:"
su -s /bin/bash "$PANEL_USER" -c "$RUN bin/check.php" || echo "Something failed above. Send me these lines."
