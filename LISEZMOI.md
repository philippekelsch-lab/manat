# Site MaNat

Site d'ateliers de peinture sur céramique (Honfleur, Deauville), avec un back-office `/admin` où Nathalie modifie textes, photos, pages affichées, agenda, bons cadeaux et galerie.

## Mise à jour du serveur

```bash
mkdir -p ~/manat && curl -fsSL https://codeload.github.com/philippekelsch-lab/manat/tar.gz/main | tar -xz -C ~/manat --strip-components=1 && bash ~/manat/installer.sh
```

L'installeur est relançable : les textes, photos, demandes et bons déjà saisis sont conservés (dans `/var/lib/manat` et `/var/www/manat/images`).
Pour changer le mot de passe du back-office : `bash installer.sh --mdp`.

## Fichiers

- `installer.sh` : installe PHP-FPM, copie le code, configure nginx et HTTPS.
- `admin/render.php` : contenu par défaut et génération des pages HTML statiques.
- `admin/index.php` : back-office (connexion, édition, annulation, suivi).
- `admin/actions.php` : actions du suivi (demandes, bons cadeaux, galerie).
- `admin/envoyer.php` : réception des formulaires publics (devis, inscriptions), adresse `/envoyer`.
- `admin/wallet.php` : billets Wallet & Cie (voir ci-dessous).

## Mentions légales

La page `mentions-legales.html` est toujours en ligne, avec un lien en bas de toutes les pages. Son contenu se modifie dans le back-office, partie « Mentions légales » (sous « Autres pages »). L'hébergeur (OVH), la propriété intellectuelle, les données personnelles (RGPD) et les cookies sont pré-remplis. Nom, statut, adresse, SIRET et directrice de la publication sont à compléter par Nathalie : tant qu'ils manquent, le back-office l'affiche en rouge.

## Billets Wallet & Cie

Chaque inscription à l'agenda peut créer un billet pour le téléphone du client (Apple Wallet ou Google Wallet), avec la date, l'heure, le lieu et l'adresse, et un rappel la veille.

Nathalie peut aussi inscrire un client elle-même (par téléphone, sur place) : « Demandes reçues » › « Ajouter un participant ». L'inscription compte dans les places restantes et le billet part par e-mail (il faut l'e-mail du client). Le lien « voir le billet » peut aussi être envoyé par SMS ou WhatsApp.

1. Nathalie crée son compte sur https://app.walletcie.com et prend l'abonnement Starter.
2. Elle crée une carte de type « Billet », puis « Créer la clé du site » dans cette carte.
3. Dans le back-office MaNat, partie « Cartes Wallet », elle colle le code de la carte et la clé (stockés dans `/var/lib/manat/wallet.json`).
4. Dans l'agenda, chaque atelier reçoit un « Début, pour le billet Wallet » (ex. 14/03/2027 14h00) et, si besoin, une heure de fin et une adresse.

Le lien du billet s'affiche après l'inscription et part par e-mail au client (si le serveur sait envoyer des e-mails). Une inscription marquée « Annulée » annule le billet. Le bouton « Gérer mes cartes Wallet » ouvre l'espace Wallet & Cie.

## Passer sur le nom de domaine de Nathalie

Après avoir pointé le DNS du domaine vers le serveur :

```bash
bash ~/manat/changer-domaine.sh manat.fr manat.com
```

Le premier domaine est l'adresse principale. Les autres, les versions www et l'ancienne adresse renvoient vers elle.

## Hébergement OVH de Nathalie (manat-event.fr)

Le site peut tourner sur un hébergement web OVH (Apache, PHP 8.3) au lieu du VPS :

- `~/www/` : la page, les photos et le back-office. `ovh/htaccess-site` (copié en `www/.htaccess`) remplace la configuration nginx : adresses `/admin` et `/envoyer`, HTTPS, et tous les autres noms branchés sur l'hébergement (www, manat-event.com, manat-poterie.fr, manat-poterie.com) renvoient en 301 vers le domaine principal ; fichiers PHP et cachés interdits. `ovh/ovhconfig` (copié en `www/.ovhconfig`) choisit PHP 8.3.
- `~/manat-donnees/` : textes, versions, demandes, bons, galerie, réglages Wallet. Hors de `www`, donc jamais visible sur le web. Le back-office le trouve tout seul (sinon il utilise `/var/lib/manat`, comme sur le VPS).

Déménagement depuis le VPS (envoi par SFTP ou FTP, le site du VPS n'est pas touché) :

```bash
mkdir -p ~/manat && curl -fsSL https://codeload.github.com/philippekelsch-lab/manat/tar.gz/main | tar -xz -C ~/manat --strip-components=1 && bash ~/manat/ovh/demenager-vers-ovh.sh
```

Puis, quand le nouveau site est vérifié : `bash ~/manat/ovh/fermer-vps.sh manat-event.fr` (sauvegarde, redirection 301 de l'ancienne adresse, suppression du site du VPS).

Mises à jour du code ensuite : envoyer les fichiers de `admin/` (sauf `config.php`) dans `www/admin/` par FTP.
