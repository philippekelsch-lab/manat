#!/usr/bin/env bash
# Installation du site MaNat sur le VPS (Ubuntu 22.04 + nginx).
# Ne touche à aucun autre site : ajoute seulement /var/www/manat,
# /etc/nginx/sites-available/manat et PHP-FPM (absent jusqu'ici).
# Relançable sans risque : les photos et textes déjà saisis par Nathalie sont conservés.
set -euo pipefail

SRC="$(cd "$(dirname "$0")" && pwd)"
WEB=/var/www/manat
IP4="$(hostname -I | tr ' ' '\n' | grep -E '^[0-9]+(\.[0-9]+){3}$' | grep -vE '^(10|127|172\.(1[6-9]|2[0-9]|3[01])|192\.168)\.' | head -1)"
IP6="$(hostname -I | tr ' ' '\n' | grep ':' | grep -viE '^fe80' | head -1)"
PHPV=""

# Mise à jour : le domaine est repris de la config nginx existante, sans question.
# Pour changer le mot de passe de Nathalie : bash installer.sh --mdp
DOMAINE="$(awk '$1=="server_name"{gsub(";","",$2);print $2;exit}' /etc/nginx/sites-available/manat 2>/dev/null || true)"
if [ -z "$DOMAINE" ]; then
  read -rp "Sous-domaine du site [Entrée = manat.honfleurinsider.com] : " DOMAINE
  DOMAINE="${DOMAINE:-manat.honfleurinsider.com}"
fi
DOMAINE="${DOMAINE,,}"; DOMAINE="${DOMAINE// /}"
[[ "$DOMAINE" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "Nom de domaine invalide."; exit 1; }

echo; echo "== 1/6 Installation de PHP-FPM (pour le back-office)"
sudo apt-get update -qq
# version de PHP du système (8.1 sur Ubuntu 22.04, 8.3 sur 24.04), ou celle déjà installée
PHPV="$(ls /etc/php 2>/dev/null | sort -V | tail -1)"
[ -n "$PHPV" ] || PHPV="$(apt-cache depends php-fpm 2>/dev/null | sed -n 's/.*Depends: php\([0-9.]*\)-fpm.*/\1/p' | head -1)"
[ -n "$PHPV" ] || { echo "Version de PHP introuvable."; exit 1; }
echo "PHP $PHPV"
sudo apt-get install -y -qq php$PHPV-fpm php$PHPV-cli php$PHPV-gd php$PHPV-mbstring >/dev/null
sudo tee /etc/php/$PHPV/fpm/conf.d/99-manat.ini >/dev/null <<'INI'
upload_max_filesize = 15M
post_max_size = 80M
memory_limit = 256M
max_file_uploads = 10
expose_php = Off
INI
sudo systemctl enable --now php$PHPV-fpm >/dev/null
sudo systemctl restart php$PHPV-fpm

echo "== 2/6 Copie des fichiers dans $WEB"
sudo mkdir -p "$WEB/images" "$WEB/admin"
# la page publique est générée par le back-office ; on garde l'existante si elle est là
sudo touch "$WEB/index.html"
# le code du back-office est toujours mis à jour
for F in index.php render.php envoyer.php actions.php wallet.php; do
  sudo cp "$SRC/admin/$F" "$WEB/admin/$F"
  sudo chown root:root "$WEB/admin/$F"; sudo chmod 644 "$WEB/admin/$F"
done
sudo chown root:root "$WEB/admin"; sudo chmod 755 "$WEB/admin"
# textes du site (hors de la partie publique), 30 versions pour « Annuler »,
# demandes reçues, bons cadeaux, galerie
sudo mkdir -p /var/lib/manat/sauvegardes /var/lib/manat/demandes /var/lib/manat/limites "$WEB/images/galerie"
sudo chown -R www-data:www-data /var/lib/manat
sudo chmod 750 /var/lib/manat /var/lib/manat/sauvegardes /var/lib/manat/demandes /var/lib/manat/limites
# PHP doit pouvoir réécrire index.html (dates) et les photos
sudo chown www-data:www-data "$WEB" "$WEB/index.html"; sudo chown -R www-data:www-data "$WEB/images"
sudo chmod 755 "$WEB" "$WEB/images"
# images « Photo à venir » si les vraies photos ne sont pas encore là
sudo -u www-data php -r '
$d=$argv[1]."/images";
foreach(["palettes-et-vase"=>[1600,1100],"nathalie-tablier"=>[1200,1200],"atelier-1"=>[1200,900],"atelier-2"=>[1200,900]] as $n=>[$w,$h]){
 if(is_file("$d/$n.jpg"))continue;
 $i=imagecreatetruecolor($w,$h);imagefill($i,0,0,imagecolorallocate($i,230,238,235));
 imagefilledellipse($i,intdiv($w,2),intdiv($h,2),(int)($h*.35),(int)($h*.35),imagecolorallocate($i,246,239,233));
 imagestring($i,5,intdiv($w,2)-48,intdiv($h,2)-8,"Photo a venir",imagecolorallocate($i,95,143,134));imagejpeg($i,"$d/$n.jpg",80);}
if(!is_file("$d/logo-manat.png")){$i=imagecreatetruecolor(440,160);imagesavealpha($i,true);imagefill($i,0,0,imagecolorallocatealpha($i,0,0,0,127));
 imagestring($i,5,170,70,"MaNat",imagecolorallocate($i,199,123,88));imagepng($i,"$d/logo-manat.png");}' -- "$WEB"

echo "== 3/6 Mot de passe du back-office de Nathalie"
if sudo test -f "$WEB/admin/config.php" && [ "${1:-}" != "--mdp" ]; then
  echo "Mot de passe conservé (pour le changer : bash installer.sh --mdp)."
else
  while :; do
    read -rsp "Choisis son mot de passe (10 caractères minimum) : " P1; echo
    read -rsp "Retape-le : " P2; echo
    [ "$P1" = "$P2" ] && [ ${#P1} -ge 10 ] && break
    echo "Différents ou trop courts, recommence."
  done
  MANAT_PW="$P1" php -r 'echo "<?php return [\"password_hash\" => ".var_export(password_hash(getenv("MANAT_PW"), PASSWORD_DEFAULT), true)."];\n";' \
    | sudo tee "$WEB/admin/config.php" >/dev/null
  unset P1 P2
  sudo chown root:www-data "$WEB/admin/config.php"; sudo chmod 640 "$WEB/admin/config.php"
fi
# crée les textes de départ (en reprenant les dates déjà saisies) et génère la page
sudo -u www-data php "$WEB/admin/render.php" --init

echo "== 4/6 Configuration nginx pour $DOMAINE"
CONF=/etc/nginx/sites-available/manat
if [ -f "$CONF" ] && grep -q "managed by Certbot" "$CONF"; then
  echo "Configuration déjà en place avec HTTPS, on n'y touche pas."
else
sudo tee "$CONF" >/dev/null <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAINE;
    root $WEB;
    index index.html;
    client_max_body_size 80M;
    add_header X-Content-Type-Options nosniff always;

    location = /envoyer {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $WEB/admin/envoyer.php;
        fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;
    }
    location = /admin { return 301 /admin/; }
    location = /admin/ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $WEB/admin/index.php;
        fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;
    }
    location ^~ /admin/ { deny all; }
    location ~ \.(php|tmp)\$ { deny all; }
    location ~ /\. { deny all; }
    location /images/ { add_header Cache-Control "no-cache"; }
    location ~ \.html\$ { add_header Cache-Control "no-cache"; }
}
NGINX
fi
# ajout de l'adresse des formulaires (/envoyer) dans une configuration déjà en HTTPS
SAUVE=""
if ! grep -q "location = /envoyer" "$CONF"; then
  SAUVE="/root/manat-nginx-$(date +%Y%m%d-%H%M%S).conf"
  sudo cp "$CONF" "$SAUVE"
  sudo sed -i "s#^\([[:space:]]*\)location = /admin { return 301 /admin/; }#\1location = /envoyer {\n\1    include fastcgi_params;\n\1    fastcgi_param SCRIPT_FILENAME $WEB/admin/envoyer.php;\n\1    fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;\n\1}\n&#" "$CONF"
  echo "Formulaires ajoutés à nginx (copie de l'ancienne config : $SAUVE)."
fi
sudo ln -sf "$CONF" /etc/nginx/sites-enabled/manat
if [ -n "$SAUVE" ] && ! sudo nginx -t 2>/dev/null; then
  sudo cp "$SAUVE" "$CONF"
  echo "La modification nginx ne passe pas : ancienne configuration remise, site inchangé."
fi
if ! sudo nginx -t; then
  sudo rm -f /etc/nginx/sites-enabled/manat
  echo "Erreur de configuration nginx : site MaNat désactivé, les autres sites ne sont pas touchés. Envoie-moi le message ci-dessus."
  exit 1
fi
sudo systemctl reload nginx

echo "== 5/6 Vérification du DNS"
TROUVE="$(getent ahostsv4 "$DOMAINE" | awk '{print $1; exit}' || true)"
if [ -z "$IP4" ] || [ "$TROUVE" != "$IP4" ]; then
  echo
  echo "Le sous-domaine ne pointe pas encore vers ce serveur (trouvé : ${TROUVE:-rien})."
  echo "Dans la zone DNS du domaine (chez Gandi), ajoute :"
  echo "   ${DOMAINE%%.*}   A      $IP4"
  echo "   ${DOMAINE%%.*}   AAAA   $IP6"
  echo "Attends 5 à 30 minutes puis relance : bash $SRC/installer.sh"
  echo "(le site est déjà installé, seul le HTTPS reste à faire)"
  exit 0
fi

echo "== 6/6 Certificat HTTPS"
if grep -q "managed by Certbot" "$CONF"; then echo "HTTPS déjà en place."; else
sudo certbot --nginx -d "$DOMAINE" --non-interactive --redirect --keep-until-expiring --register-unsafely-without-email
fi

echo
echo "Terminé !"
echo "  Site        : https://$DOMAINE"
echo "  Back-office : https://$DOMAINE/admin"
