#!/bin/bash
# Puts the panel on panel.pagalhaikya.com on the shared server. Run as root in WHM Terminal, after cloning:
#   su -s /bin/bash bookmyvessel -c 'git clone https://github.com/aroraayan01/shop-panel.git ~/public_html/panel.pagalhaikya.com'
#   bash /home/bookmyvessel/public_html/panel.pagalhaikya.com/bin/install.sh
# Safe to run again: it backs up, updates, and skips what is already done.
set -euo pipefail
trap 'echo "!! Stopped at line $LINENO of bin/install.sh. Send these lines to whoever set this up."' ERR
PHP=/opt/cpanel/ea-php82/root/usr/bin/php
ACCOUNT=bookmyvessel
SUB=panel.pagalhaikya.com
PANEL_DIR=/home/$ACCOUNT/public_html/$SUB
XO_DB=/home/grapme/xomexo-data/xomexo.sqlite
PHK_DB=/home/bookmyvessel/phk-data/phk.sqlite
STAMP=$(date +%Y%m%d-%H%M)

echo "== 1. Backing up both shop databases"
for db in "$XO_DB" "$PHK_DB"; do
  out="${db%.sqlite}-before-panel-$STAMP.sqlite"
  "$PHP" -d display_errors=stderr "$PANEL_DIR/bin/backup-db.php" "$db" "$out"
  chown "$(stat -c %U "$db"):$(stat -c %U "$db")" "$out"; chmod 600 "$out"
done

echo "== 2. Updating both shops"
su - grapme -c 'cd ~/public_html/xomexo.com && git checkout -- .htaccess && git pull -q && git log --oneline -1'
su -s /bin/bash bookmyvessel -c 'cd ~/public_html/pagalhaikya.com && git pull -q && git log --oneline -1'
su -s /bin/bash "$ACCOUNT" -c "cd $PANEL_DIR && git checkout -- public/.htaccess && git pull -q && git log --oneline -1"   # cPanel rewrites its PHP block in there; the repo copy has the same one

echo "== 3. The $SUB subdomain"
if uapi --user=$ACCOUNT DomainInfo list_domains | grep -q "$SUB"; then echo "   already there"
else uapi --user=$ACCOUNT SubDomain addsubdomain domain=panel rootdomain=pagalhaikya.com dir=public_html/$SUB/public | grep -E "status|errors" ; fi
uapi --user=$ACCOUNT LangPHP php_set_vhost_versions version=ea-php82 vhost=$SUB | grep -E "status|errors" || true

echo "== 4. Keys, config and your login"
bash "$PANEL_DIR/bin/setup.sh" "$ACCOUNT" "$PANEL_DIR"

echo "== 5. HTTPS certificate (can take a few minutes to show up)"
/usr/local/cpanel/bin/autossl_check --user=$ACCOUNT >/dev/null 2>&1 || true
sleep 5
echo "   https://$SUB/login.php answers: $(curl -s -o /dev/null -w '%{http_code}' https://$SUB/login.php || true) (000 = HTTPS not ready yet)"
echo "Done. Sign in at https://$SUB with the email and password printed above."
