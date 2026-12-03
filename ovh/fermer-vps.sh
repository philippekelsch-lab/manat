#!/usr/bin/env bash
# Retire le site MaNat du VPS, une fois qu'il tourne sur l'hébergement OVH de Nathalie.
#   bash ~/manat/ovh/fermer-vps.sh manat-poterie.fr
# - l'ancienne adresse (ex. manat.honfleurinsider.com) renvoie vers la nouvelle, page par page (301) ;
# - une dernière sauvegarde est faite dans ~ ; puis /var/www/manat et /var/lib/manat sont supprimés.
# Aucun autre site du serveur n'est touché.
set -euo pipefail

NOUVEAU="${1:-manat-poterie.fr}"; NOUVEAU="${NOUVEAU,,}"
[[ "$NOUVEAU" =~ ^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$ ]] || { echo "Nom de domaine invalide : $NOUVEAU"; exit 1; }
WEB=/var/www/manat
DATA=/var/lib/manat
CONFS=(/etc/nginx/sites-available/manat /etc/nginx/sites-available/manat-ancien)

# (MANAT_TEST=1 saute cette vérification, pour les essais)
echo "== 1/4 Le nouveau site répond-il ?"
if [ -z "${MANAT_TEST:-}" ] && ! curl -s --max-time 15 "https://$NOUVEAU/" | grep -q 'MaNat'; then
  echo "https://$NOUVEAU ne répond pas encore avec le site MaNat. Rien n'a été modifié."
  exit 1
fi
echo "  https://$NOUVEAU : OK"
echo
echo "Le site va être SUPPRIMÉ de ce serveur (une sauvegarde est gardée dans $HOME)."
echo "Les modifications faites depuis l'envoi dans l'ancien back-office seraient perdues."
read -rp "Tape OUI pour continuer : " R
[ "$R" = "OUI" ] || { echo "Annulé, rien n'a été modifié."; exit 0; }

echo "== 2/4 Dernière sauvegarde"
STAMP="$(date +%Y%m%d-%H%M%S)"
SAUV="$HOME/manat-sauvegarde-finale-$STAMP.tar.gz"
EXISTE=(); for p in "$WEB" "$DATA" "${CONFS[@]}"; do sudo test -e "$p" && EXISTE+=("${p#/}"); done
[ ${#EXISTE[@]} -gt 0 ] && sudo tar -czf "$SAUV" -C / "${EXISTE[@]}" && sudo chown "$(id -u):$(id -g)" "$SAUV" && echo "  $SAUV"

echo "== 3/4 Redirection de l'ancienne adresse vers https://$NOUVEAU"
sudo mkdir -p /root/manat-nginx-avant-$STAMP
for CONF in "${CONFS[@]}"; do
  [ -f "$CONF" ] || continue
  sudo cp "$CONF" /root/manat-nginx-avant-$STAMP/
  # noms servis par cette configuration, sauf le nouveau domaine (désormais chez OVH)
  NOMS="$(awk '$1=="server_name"{for(i=2;i<=NF;i++){gsub(";","",$i);print $i}}' "$CONF" | sort -u | grep -vxF -e "$NOUVEAU" -e "www.$NOUVEAU" | tr '\n' ' ' || true)"
  NOMS="${NOMS% }"
  CERT="$(awk '$1=="ssl_certificate"{gsub(";","",$2);print $2;exit}' "$CONF")"
  CLE="$(awk '$1=="ssl_certificate_key"{gsub(";","",$2);print $2;exit}' "$CONF")"
  if [ -z "$NOMS" ]; then
    sudo rm -f "$CONF" "/etc/nginx/sites-enabled/$(basename "$CONF")"; continue
  fi
  {
    echo "# Ancienne adresse du site MaNat : redirection vers https://$NOUVEAU ($STAMP)"
    echo "server {"
    echo "    listen 80;"
    echo "    listen [::]:80;"
    echo "    server_name $NOMS;"
    echo "    location / { return 301 https://$NOUVEAU\$request_uri; }"
    echo "}"
    if [ -n "$CERT" ] && [ -n "$CLE" ]; then
      echo "server {"
      echo "    listen 443 ssl;"
      echo "    listen [::]:443 ssl;"
      echo "    server_name $NOMS;"
      echo "    ssl_certificate $CERT;"
      echo "    ssl_certificate_key $CLE;"
      [ -f /etc/letsencrypt/options-ssl-nginx.conf ] && echo "    include /etc/letsencrypt/options-ssl-nginx.conf;"
      [ -f /etc/letsencrypt/ssl-dhparams.pem ] && echo "    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;"
      echo "    location / { return 301 https://$NOUVEAU\$request_uri; }"
      echo "}"
    fi
  } | sudo tee "$CONF" >/dev/null
  echo "  $NOMS -> https://$NOUVEAU"
done
if ! sudo nginx -t 2>/dev/null; then
  for CONF in "${CONFS[@]}"; do
    B="/root/manat-nginx-avant-$STAMP/$(basename "$CONF")"
    sudo test -f "$B" && sudo cp "$B" "$CONF" && sudo ln -sf "$CONF" "/etc/nginx/sites-enabled/$(basename "$CONF")"
  done
  sudo nginx -t
  echo "Problème nginx : configuration d'avant remise, rien n'a été supprimé. Envoie-moi le message ci-dessus."
  exit 1
fi
sudo systemctl reload nginx

echo "== 4/4 Suppression des fichiers du site sur le VPS"
sudo rm -rf "$WEB" "$DATA"
echo "  $WEB et $DATA supprimés."
echo
echo "Terminé ! L'ancienne adresse renvoie vers https://$NOUVEAU"
echo "Sauvegarde : $SAUV (à garder quelques mois, puis tu peux la supprimer)."
echo "Pour arrêter aussi la redirection plus tard : sudo rm /etc/nginx/sites-enabled/manat && sudo systemctl reload nginx"
