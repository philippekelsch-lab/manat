#!/usr/bin/env bash
# Copie le site MaNat du VPS vers l'hébergement web OVH de Nathalie.
#   bash ~/manat/ovh/demenager-vers-ovh.sh
# Envoie par SFTP (ou FTP) :
#   ~/www/            la page, les photos, le back-office (avec le mot de passe actuel)
#   ~/manat-donnees/  textes, versions pour « Annuler », demandes reçues, bons cadeaux,
#                     galerie, réglages Wallet (hors de la partie publique)
# Le site du VPS n'est ni modifié ni arrêté. Relançable : chaque envoi remplace le précédent.
set -euo pipefail

SRC="$(cd "$(dirname "$0")/.." && pwd)"
WEB=/var/www/manat
DATA=/var/lib/manat

[ -f "$WEB/index.html" ] && [ -f "$WEB/admin/config.php" ] && sudo test -f "$DATA/content.json" \
  || { echo "Site MaNat introuvable sur ce serveur ($WEB, $DATA)."; exit 1; }
[ -f "$SRC/admin/render.php" ] && [ -f "$SRC/ovh/htaccess-site" ] || { echo "Fichiers du dépôt introuvables dans $SRC."; exit 1; }

echo "Les informations se trouvent dans l'espace client OVH de Nathalie :"
echo "Hébergements web > bxkzdak.cluster130.hosting.ovh.net > onglet FTP - SSH."
read -rp "Hôte [Entrée = ftp.cluster130.hosting.ovh.net] : " HOTE
HOTE="${HOTE:-ftp.cluster130.hosting.ovh.net}"
read -rp "Nom d'utilisateur FTP [Entrée = bxkzdak] : " UTIL
UTIL="${UTIL:-bxkzdak}"
read -rsp "Mot de passe FTP : " MDP; echo
read -rp "Dossier racine du site dans « Mes sites » [Entrée = www] : " RACINE
RACINE="${RACINE:-www}"; RACINE="${RACINE#./}"; RACINE="${RACINE%/}"
read -rp "Nom de domaine principal [Entrée = manat-event.fr] : " DOMAINE
DOMAINE="${DOMAINE:-manat-event.fr}"; DOMAINE="${DOMAINE,,}"; DOMAINE="${DOMAINE// /}"
[[ "$DOMAINE" =~ ^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$ ]] || { echo "Nom de domaine invalide : $DOMAINE"; exit 1; }
[[ "$RACINE" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "Le dossier racine doit être un simple nom de dossier (ex. www)."; exit 1; }

echo; echo "== 1/4 Sauvegarde complète sur le VPS"
STAMP="$(date +%Y%m%d-%H%M%S)"
SAUV="$HOME/manat-sauvegarde-$STAMP.tar.gz"
sudo tar -czf "$SAUV" -C / "${WEB#/}" "${DATA#/}"
sudo chown "$(id -u):$(id -g)" "$SAUV"
echo "  $SAUV ($(du -h "$SAUV" | cut -f1))"

echo "== 2/4 Préparation des fichiers pour l'hébergement OVH"
T="$(mktemp -d)"; trap 'sudo rm -rf "$T"' EXIT
mkdir -p "$T/www" "$T/manat-donnees"
# site public (page, photos, galerie) et données (textes, demandes, bons…),
# sans fichiers cachés ni temporaires, ni compteurs anti-robots propres à l'ancien serveur
sudo cp -a "$WEB/." "$T/www/"
sudo cp -a "$DATA/." "$T/manat-donnees/"
sudo rm -rf "$T/manat-donnees/limites"
sudo find "$T" -mindepth 2 \( -name '.*' -o -name '*.tmp' \) -exec rm -rf {} +
sudo mkdir -p "$T/manat-donnees/"{sauvegardes,demandes,limites}
# code du back-office à jour (sait trouver ~/manat-donnees), mot de passe actuel conservé
sudo cp "$SRC"/admin/{index,render,envoyer,actions,wallet}.php "$T/www/admin/"
# réglages pour l'hébergement OVH (Apache) et protection du dossier des données
sed -e "s/DOMAINE_PRINCIPAL_RE/${DOMAINE//./\\\\.}/g" -e "s/DOMAINE_PRINCIPAL/$DOMAINE/g" "$SRC/ovh/htaccess-site" | sudo tee "$T/www/.htaccess" >/dev/null
sudo cp "$SRC/ovh/ovhconfig" "$T/www/.ovhconfig"
sudo cp "$SRC/ovh/htaccess-bloque" "$T/manat-donnees/.htaccess"
sudo chown -R "$(id -u):$(id -g)" "$T"
find "$T" -type d -exec chmod 755 {} +; find "$T" -type f -exec chmod 644 {} +
echo "  $(find "$T/www" -type f | wc -l) fichiers pour le site, $(find "$T/manat-donnees" -type f | wc -l) pour les données"

echo "== 3/4 Envoi vers $HOTE"
command -v lftp >/dev/null || { sudo apt-get update -qq; sudo apt-get install -y -qq lftp >/dev/null; }
export LFTP_PASSWORD="$MDP"; unset MDP
envoi() {  # $1 = adresse (sftp://… ou ftp://…), $2 = réglages lftp
  lftp -c "set net:max-retries 2; set net:timeout 20; set net:reconnect-interval-base 2; set sftp:auto-confirm yes; $2
open --env-password -u '$UTIL' '$1'
mkdir -p -f '$RACINE' manat-donnees
mirror -R --no-perms --parallel=4 '$T/www' '$RACINE'
mirror -R --no-perms --parallel=4 '$T/manat-donnees' 'manat-donnees'"
}
if envoi "sftp://$HOTE" "" 2>/tmp/manat-lftp.log; then echo "  Envoyé par SFTP (chiffré)."
elif envoi "ftp://$HOTE" "set ftp:ssl-force yes; set ftp:passive-mode yes;" 2>>/tmp/manat-lftp.log; then echo "  Envoyé par FTP chiffré (TLS)."
elif envoi "ftp://$HOTE" "set ftp:ssl-allow no; set ftp:passive-mode yes;" 2>>/tmp/manat-lftp.log; then echo "  Envoyé par FTP."
else
  unset LFTP_PASSWORD
  echo "  Échec de l'envoi. Vérifie l'hôte, l'utilisateur et le mot de passe FTP (onglet FTP-SSH)."
  echo "  Détail : /tmp/manat-lftp.log (envoie-le moi si besoin)."
  exit 1
fi
unset LFTP_PASSWORD

echo "== 4/4 Vérification de https://$DOMAINE"
code() { curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$@" || true; }
sleep 3
ACC="$(curl -s --max-time 15 "https://$DOMAINE/" || true)"
if grep -q 'MaNat' <<<"$ACC"; then
  echo "  Page d'accueil     : OK"
  [ "$(code "https://$DOMAINE/admin/")" = 200 ] && echo "  Back-office        : OK" || echo "  Back-office        : ne répond pas encore (code $(code "https://$DOMAINE/admin/"))"
  [ "$(code "https://$DOMAINE/admin/config.php")" = 403 ] && echo "  Fichiers protégés  : OK" || echo "  ATTENTION : admin/config.php n'est pas protégé, envoie-moi ce message."
  echo
  [ "$(code "http://www.$DOMAINE/")" = 301 ] && echo "  Redirections       : OK (www et autres domaines -> https://$DOMAINE)"
  echo
  echo "Terminé ! Le site est en ligne sur https://$DOMAINE"
  echo "Back-office : https://$DOMAINE/admin (même mot de passe qu'avant)."
else
  echo "  Le site ne répond pas encore en HTTPS sur $DOMAINE (DNS ou certificat en cours ?)."
  echo "  Les fichiers sont bien envoyés. Réessaie dans un moment : https://$DOMAINE"
  echo "  Si dans 24 h ça ne marche toujours pas, regarde l'onglet « Mes sites » (dossier racine = $RACINE)."
fi
echo
echo "Quand tout est vérifié : bash $SRC/ovh/fermer-vps.sh $DOMAINE"
