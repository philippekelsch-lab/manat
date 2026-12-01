#!/usr/bin/env bash
# Passe le site MaNat sur son propre nom de domaine.
#   bash changer-domaine.sh manat.fr [manat.com ...]
# Le premier domaine est l'adresse principale. Les autres, et les versions « www »,
# renvoient vers elle. L'ancienne adresse (ex. manat.honfleurinsider.com) renvoie
# aussi vers la nouvelle, page par page. Aucun autre site du serveur n'est touché.
# Rien n'est modifié tant que le DNS du domaine principal ne pointe pas ici.
set -euo pipefail

WEB=/var/www/manat
CONF=/etc/nginx/sites-available/manat
ANCIEN=/etc/nginx/sites-available/manat-ancien
IP4="$(hostname -I | tr ' ' '\n' | grep -E '^[0-9]+(\.[0-9]+){3}$' | grep -vE '^(10|127|172\.(1[6-9]|2[0-9]|3[01])|192\.168)\.' | head -1)"
IP6="$(hostname -I | tr ' ' '\n' | grep ':' | grep -viE '^fe80' | head -1)"
PHPV="$(ls /etc/php 2>/dev/null | sort -V | tail -1)"

[ $# -ge 1 ] || { echo "Usage : bash changer-domaine.sh manat.fr [manat.com]"; exit 1; }
[ -f "$CONF" ] && [ -n "$PHPV" ] || { echo "Lance d'abord installer.sh."; exit 1; }
for d in "$@"; do [[ "${d,,}" =~ ^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$ ]] || { echo "Nom de domaine invalide : $d"; exit 1; }; done
PRINCIPAL="${1,,}"
ACTUEL="$(awk '$1=="server_name"{gsub(";","",$2);print $2;exit}' "$CONF")"

pointe_ici() { [ "$(getent ahostsv4 "$1" | awk '{print $1; exit}' || true)" = "$IP4" ]; }

echo "== 1/4 Vérification du DNS"
NOMS=()
for d in "$@"; do
  d="${d,,}"
  for n in "$d" "www.$d"; do
    if pointe_ici "$n"; then NOMS+=("$n"); echo "  $n : OK"
    else echo "  $n : ne pointe pas encore vers ce serveur ($IP4)"; fi
  done
done
if ! pointe_ici "$PRINCIPAL"; then
  echo
  echo "Rien n'a été modifié. Dans la zone DNS de $PRINCIPAL chez OVH, il faut :"
  echo "   (sous-domaine vide)   A      $IP4"
  echo "   (sous-domaine vide)   AAAA   $IP6"
  echo "   www                   CNAME  $PRINCIPAL."
  echo "Attends 15 à 60 minutes, puis relance la même commande."
  exit 0
fi

if [ "$ACTUEL" = "$PRINCIPAL" ] && grep -q "managed by Certbot" "$CONF"; then
  echo "Le site est déjà sur $PRINCIPAL. On ajoute seulement les autres noms s'il y en a."
fi

STAMP="$(date +%Y%m%d-%H%M%S)"
sudo cp "$CONF" "/root/manat-nginx-$STAMP.conf"
echo "  (copie de la configuration actuelle : /root/manat-nginx-$STAMP.conf)"

remettre() {
  sudo cp "/root/manat-nginx-$STAMP.conf" "$CONF"
  if [ -f "/root/manat-ancien-$STAMP.conf" ]; then sudo cp "/root/manat-ancien-$STAMP.conf" "$ANCIEN"; else sudo rm -f "$ANCIEN" /etc/nginx/sites-enabled/manat-ancien; fi
  sudo nginx -t 2>/dev/null && sudo systemctl reload nginx
  echo "Problème : configuration d'avant remise, le site marche comme avant. Envoie-moi le message ci-dessus."
  exit 1
}

echo "== 2/4 Configuration nginx pour $PRINCIPAL"
# l'ancienne adresse garde son certificat le temps de la redirection
if [ -n "$ACTUEL" ] && [ "$ACTUEL" != "$PRINCIPAL" ]; then
  [ -f "$ANCIEN" ] && sudo cp "$ANCIEN" "/root/manat-ancien-$STAMP.conf"
  sudo cp "$CONF" "$ANCIEN"
  sudo ln -sf "$ANCIEN" /etc/nginx/sites-enabled/manat-ancien
fi
sudo tee "$CONF" >/dev/null <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name ${NOMS[*]};
    root $WEB;
    index index.html;
    client_max_body_size 80M;
    add_header X-Content-Type-Options nosniff always;
    if (\$host != $PRINCIPAL) { return 301 https://$PRINCIPAL\$request_uri; }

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
sudo nginx -t || remettre
sudo systemctl reload nginx

echo "== 3/4 Certificat HTTPS pour ${NOMS[*]}"
ARGS=(); for n in "${NOMS[@]}"; do ARGS+=(-d "$n"); done
sudo certbot --nginx "${ARGS[@]}" --cert-name "$PRINCIPAL" --non-interactive --redirect --keep-until-expiring --expand --register-unsafely-without-email || remettre

echo "== 4/4 Redirection de l'ancienne adresse"
if [ -f "$ANCIEN" ] && [ -n "$ACTUEL" ] && [ "$ACTUEL" != "$PRINCIPAL" ]; then
  CERT="$(awk '$1=="ssl_certificate"{gsub(";","",$2);print $2;exit}' "$ANCIEN")"
  CLE="$(awk '$1=="ssl_certificate_key"{gsub(";","",$2);print $2;exit}' "$ANCIEN")"
  {
    echo "server {"
    echo "    listen 80;"
    echo "    listen [::]:80;"
    echo "    server_name $ACTUEL;"
    echo "    return 301 https://$PRINCIPAL\$request_uri;"
    echo "}"
    if [ -n "$CERT" ] && [ -n "$CLE" ]; then
      echo "server {"
      echo "    listen 443 ssl;"
      echo "    listen [::]:443 ssl;"
      echo "    server_name $ACTUEL;"
      echo "    ssl_certificate $CERT;"
      echo "    ssl_certificate_key $CLE;"
      [ -f /etc/letsencrypt/options-ssl-nginx.conf ] && echo "    include /etc/letsencrypt/options-ssl-nginx.conf;"
      [ -f /etc/letsencrypt/ssl-dhparams.pem ] && echo "    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;"
      echo "    return 301 https://$PRINCIPAL\$request_uri;"
      echo "}"
    fi
  } | sudo tee "$ANCIEN" >/dev/null
  sudo nginx -t || remettre
  sudo systemctl reload nginx
  echo "  $ACTUEL renvoie maintenant vers https://$PRINCIPAL"
fi

echo
echo "Terminé !"
echo "  Site        : https://$PRINCIPAL"
echo "  Back-office : https://$PRINCIPAL/admin"
