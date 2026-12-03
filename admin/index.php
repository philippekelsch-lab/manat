<?php
/* Back-office MaNat : tous les textes, photos, ateliers, étapes, avis et coordonnées du site. */
declare(strict_types=1);
require __DIR__ . '/render.php';
require __DIR__ . '/wallet.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$config = require __DIR__ . '/config.php';           // ['password_hash' => '...']
$msg = []; $err = [];
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

/* Champs autorisés : [section][champ] => longueur maxi ; listes : [section] => [liste, [champ => longueur]] */
const CHAMPS = [
  'site' => ['titre' => 200, 'description' => 300],
  'hero' => ['titre' => 200, 'texte' => 1500, 'bouton' => 60],
  'pourqui' => ['titre' => 120], 'ateliers' => ['titre' => 120], 'deroule' => ['titre' => 120],
  'apropos' => ['titre' => 120, 'texte' => 4000, 'citation' => 600],
  'avis' => ['titre' => 120],
  'contact' => ['titre' => 120, 'texte' => 1000, 'telephone' => 30, 'email' => 120, 'instagram' => 60, 'zones' => 200],
  'ep_entete' => ['titre' => 200, 'texte' => 2000, 'lien_accueil' => 100, 'description' => 300],
  'ep_formules' => ['titre' => 120, 'texte' => 1500], 'ep_bienfaits' => ['titre' => 120, 'texte' => 1500],
  'ep_evenements' => ['titre' => 120, 'texte' => 3000], 'ep_ou' => ['titre' => 120, 'texte' => 3000],
  'ep_faq' => ['titre' => 120], 'ep_contact' => ['titre' => 120, 'texte' => 1000, 'bouton' => 60],
  'pa_entete' => ['titre' => 200, 'texte' => 2000, 'lien_accueil' => 100, 'description' => 300],
  'pa_formules' => ['titre' => 120, 'texte' => 1500], 'pa_bienfaits' => ['titre' => 120, 'texte' => 1500],
  'pa_evenements' => ['titre' => 120, 'texte' => 3000], 'pa_ou' => ['titre' => 120, 'texte' => 3000],
  'pa_faq' => ['titre' => 120], 'pa_contact' => ['titre' => 120, 'texte' => 1000, 'bouton' => 60],
  'avis_google' => ['lien' => 400, 'bouton' => 60],
  'agenda' => ['titre' => 120, 'texte' => 1500],
  'cadeaux' => ['titre' => 120, 'texte' => 1500, 'comment' => 1500, 'validite' => 3],
  'galerie' => ['titre' => 120, 'texte' => 1500],
  'devis' => ['titre' => 120, 'texte' => 1500, 'occasions' => 800, 'lieux' => 500, 'merci' => 600],
  'plaquette' => ['titre' => 150, 'accroche' => 800],
  'mentions' => ['titre' => 120, 'nom' => 120, 'nom_commercial' => 120, 'statut' => 200, 'adresse' => 300, 'siret' => 40, 'tva' => 200, 'directeur' => 120,
    'hebergeur' => 600, 'propriete' => 3000, 'donnees' => 5000, 'cookies' => 2000, 'autres' => 4000],
];
const LISTES = [
  'pourqui' => ['cartes', ['titre' => 120, 'texte' => 1500]],
  'ateliers' => ['cartes', ['titre' => 120, 'prix' => 80, 'texte' => 2000, 'mention' => 200]],
  'deroule' => ['etapes', ['gras' => 150, 'texte' => 400]],
  'avis' => ['liste', ['texte' => 1000, 'auteur' => 120]],
  'ep_formules' => ['cartes', ['titre' => 120, 'prix' => 80, 'texte' => 2000]],
  'ep_bienfaits' => ['liste', ['titre' => 120, 'texte' => 600]],
  'ep_faq' => ['liste', ['question' => 200, 'reponse' => 1500]],
  'pa_formules' => ['cartes', ['titre' => 120, 'prix' => 80, 'texte' => 2000]],
  'pa_bienfaits' => ['liste', ['titre' => 120, 'texte' => 600]],
  'pa_faq' => ['liste', ['question' => 200, 'reponse' => 1500]],
  'agenda' => ['liste', ['id' => 12, 'titre' => 120, 'date' => 120, 'debut' => 20, 'fin' => 5, 'lieu' => 120, 'adresse' => 200, 'prix' => 80, 'places' => 4, 'paiement' => 400, 'texte' => 1500]],
  'cadeaux' => ['offres', ['titre' => 120, 'prix' => 80, 'texte' => 1000, 'paiement' => 400]],
];
const MAXI = ['pourqui' => 3, 'ateliers' => 6, 'deroule' => 6, 'avis' => 4, 'ep_formules' => 6, 'ep_bienfaits' => 6, 'ep_faq' => 10, 'pa_formules' => 6, 'pa_bienfaits' => 6, 'pa_faq' => 10, 'agenda' => 12, 'cadeaux' => 6];
const ETATS = ['nouvelle' => 'Nouvelle', 'traitee' => 'Traitée', 'annulee' => 'Annulée'];
function retirable(string $n): bool { return str_starts_with($n, 'atelier-') || str_starts_with($n, 'ep-') || str_starts_with($n, 'pa-'); }

/* Lignes d'envoi de photos (partie Photos et pages Particuliers / Entreprises) */
function photos_bloc(array $noms): string {
  $o = '';
  foreach ($noms as $n) {
    [$label] = MANAT_PHOTOS[$n]; $s = photo($n);
    $o .= '<div class="photo">' . ($s ? '<img class="' . ($n === 'logo-manat' ? 'logo' : '') . '" src="../' . e($s) . '" alt="">' : '<span class="rien">Aucune photo</span>')
        . '<div><label for="p-' . e($n) . '">' . e($label) . '</label>'
        . '<input id="p-' . e($n) . '" type="file" name="photo[' . e($n) . ']" accept="image/jpeg,image/png,image/webp">'
        . ($s && retirable($n) ? '<label class="coche"><input type="checkbox" name="suppr[' . e($n) . ']" value="1"> Retirer cette photo du site</label>' : '')
        . '</div></div>';
  }
  return $o;
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function propre($v, int $max): string {
  $v = str_replace("\r", '', is_string($v) ? $v : '');
  $v = preg_replace('/[^\P{C}\n]/u', '', $v) ?? '';
  return mb_substr(trim($v), 0, $max);
}

/* Enregistre une photo : redressée, réduite et ré-encodée */
function saveImage(array $f, string $dest, string $ext, int $maxW): ?string {
  if ($f['error'] !== UPLOAD_ERR_OK) return 'le fichier n\'a pas pu être envoyé (trop lourd ?).';
  if ($f['size'] > 15 * 1024 * 1024) return 'fichier trop lourd (15 Mo maximum).';
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
  if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return 'ce fichier n\'est pas une photo JPG, PNG ou WebP.';
  $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
  if (!$src) return 'photo illisible.';
  if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
    $o = @exif_read_data($f['tmp_name'])['Orientation'] ?? 1;
    $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
    if ($rot) $src = imagerotate($src, $rot, 0);
  }
  $w = imagesx($src); $h = imagesy($src);
  if ($w > $maxW) { $nh = (int)round($h * $maxW / $w); $dst = imagecreatetruecolor($maxW, $nh);
    if ($ext === 'png') { imagealphablending($dst, false); imagesavealpha($dst, true); }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxW, $nh, $w, $h); $src = $dst; }
  if ($ext === 'png') { imagesavealpha($src, true); $ok = imagepng($src, $dest . '.tmp', 8); }
  else {
    $bg = imagecreatetruecolor(imagesx($src), imagesy($src));
    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
    imagecopy($bg, $src, 0, 0, 0, 0, imagesx($src), imagesy($src));
    $ok = imagejpeg($bg, $dest . '.tmp', 82);
  }
  return ($ok && rename($dest . '.tmp', $dest)) ? null : 'impossible d\'enregistrer la photo.';
}

/* Connexion / déconnexion */
if (isset($_POST['logout'])) { session_destroy(); header('Location: ./'); exit; }
if (isset($_POST['password'])) {
  if (password_verify((string)$_POST['password'], $config['password_hash'])) {
    session_regenerate_id(true); $_SESSION['ok'] = true; header('Location: ./'); exit;
  }
  sleep(2); $err[] = 'Mot de passe incorrect.';
}
$logged = !empty($_SESSION['ok']);

if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['password'])) {
  if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    $err[] = 'Session expirée : rechargez la page et recommencez.';
  } elseif (isset($_POST['annuler'])) {
    $b = glob(MANAT_DATA . '/sauvegardes/*.json'); sort($b);
    if ($b) { rename(end($b), MANAT_DATA . '/content.json'); manat_generer(manat_charger()); $msg[] = 'Modification annulée : le site est revenu à la version précédente.'; }
    else $err[] = 'Il n\'y a pas de version précédente à restaurer.';
  } elseif (isset($_POST['action'])) {
    require __DIR__ . '/actions.php';
  } else {
    $in = is_array($_POST['c'] ?? null) ? $_POST['c'] : []; $avant = manat_charger(); $c = $avant;
    foreach (CHAMPS as $sec => $champs) foreach ($champs as $k => $max) if (isset($in[$sec][$k])) $c[$sec][$k] = propre($in[$sec][$k], $max);
    foreach (LISTES as $sec => [$l, $champs]) {
      if (!isset($in[$sec][$l]) || !is_array($in[$sec][$l])) continue;
      $rows = [];
      foreach (array_slice($in[$sec][$l], 0, MAXI[$sec]) as $row) {
        if (!is_array($row)) continue;
        $r = []; foreach ($champs as $k => $max) $r[$k] = propre($row[$k] ?? '', $max);
        if (implode('', array_diff_key($r, ['id' => 1])) === '') continue;
        if (isset($champs['id']) && !preg_match('/^[a-z0-9]{6,12}$/', $r['id'])) $r['id'] = bin2hex(random_bytes(4));
        /* Agenda : date et heure précises pour le billet Wallet (« 13/12/2026 14h00 » accepté) */
        if ($sec === 'agenda') {
          $saisie = $r['debut']; $r['debut'] = manat_wallet_date($saisie); $r['fin'] = manat_wallet_heure($r['fin']);
          if ($saisie !== '' && $r['debut'] === '') $err[] = '« ' . $r['titre'] . ' » : date et heure du billet illisibles (écrivez par exemple 13/12/2026 14h00).';
        }
        foreach (['paiement', 'places'] as $k) if (isset($r[$k]) && $r[$k] !== '') {
          if ($k === 'places') $r[$k] = (string)max(0, (int)$r[$k]);
          elseif (!lien_sur($r[$k])) { $err[] = 'Un lien de paiement ne commence pas par https:// : il a été retiré. Copiez-le en entier depuis votre outil de paiement.'; $r[$k] = ''; }
        }
        $rows[] = $r;
      }
      $c[$sec][$l] = $rows;
    }
    if (isset($_POST['pages_form'])) foreach (array_keys(MANAT_PAGES) as $k) if ($k !== 'accueil' && $k !== 'mentions') $c['pages'][$k] = !empty($_POST['pages'][$k]);
    if ($c['avis_google']['lien'] !== '' && !lien_sur($c['avis_google']['lien'])) { $err[] = 'Le lien « avis Google » doit commencer par https:// : il a été retiré.'; $c['avis_google']['lien'] = ''; }
    $c['cadeaux']['validite'] = (string)max(0, (int)$c['cadeaux']['validite']);
    if ($c['contact']['email'] !== '' && !filter_var($c['contact']['email'], FILTER_VALIDATE_EMAIL)) {
      $err[] = 'L\'adresse e-mail ne semble pas valide : l\'ancienne a été gardée.'; $c['contact']['email'] = $avant['contact']['email'];
    }
    foreach (MANAT_PHOTOS as $n => [$label, $ext, $maxW]) {
      $dest = MANAT_WEB . "/images/$n.$ext";
      if (!empty($_POST['suppr'][$n]) && retirable($n) && is_file($dest)) { unlink($dest); $msg[] = "$label : photo retirée."; continue; }
      if (!empty($_FILES['photo']['name'][$n])) {
        $f = ['error' => $_FILES['photo']['error'][$n], 'size' => $_FILES['photo']['size'][$n], 'tmp_name' => $_FILES['photo']['tmp_name'][$n]];
        $r = saveImage($f, $dest, $ext, $maxW);
        $r ? $err[] = "$label : $r" : $msg[] = "$label : photo mise à jour.";
      }
    }
    manat_sauver($c);
    array_unshift($msg, 'C\'est enregistré, le site est à jour.');
  }
}
$c = manat_charger();

/* Bon cadeau imprimable */
if ($logged && isset($_GET['bon'])) {
  $bons = manat_lire('bons'); $code = (string)$_GET['bon'];
  if (!isset($bons[$code])) { http_response_code(404); exit('Bon introuvable.'); }
  $b = $bons[$code]; $logo = photo('logo-manat');
  $date = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
  echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Bon cadeau ' . e($code) . '</title><style>'
     . '@page{size:A4 landscape;margin:12mm}body{margin:0;font:17px/1.5 Georgia,serif;color:#5a3e36;background:#f6efe9}'
     . '.bon{max-width:900px;margin:24px auto;background:#fff;border:3px solid #c77b58;border-radius:28px;padding:40px 48px;text-align:center}'
     . '.bon img{max-width:170px}h1{font-weight:400;color:#c77b58;font-size:44px;margin:10px 0}.offre{font-size:26px;color:#5f8f86;margin:8px 0 18px}'
     . '.qui{font-size:20px}.msg{font-style:italic;margin:18px auto;max-width:600px}.pied{font:14px Arial,sans-serif;margin-top:24px;color:#7a6158}'
     . '.code{font:700 18px monospace;letter-spacing:2px;background:#f6efe9;border-radius:10px;padding:6px 14px;display:inline-block}'
     . '.outils{text-align:center;margin:16px;font:16px Arial,sans-serif}.outils button{font:700 16px Arial;background:#c77b58;color:#fff;border:0;border-radius:30px;padding:12px 24px;cursor:pointer}'
     . '@media print{body{background:#fff}.outils{display:none}.bon{margin:0 auto}}</style></head><body>'
     . '<p class="outils"><button onclick="window.print()">Imprimer ou enregistrer en PDF</button> <a href="./#bons">Retour</a></p><div class="bon">'
     . ($logo ? '<img src="../' . e($logo) . '" alt="MaNat">' : '') . '<h1>Bon cadeau</h1><p class="offre">' . e($b['offre']) . ($b['montant'] !== '' ? ' · ' . e($b['montant']) : '') . '</p>'
     . ($b['pour'] !== '' ? '<p class="qui">Pour <b>' . e($b['pour']) . '</b>' . ($b['de'] !== '' ? ', de la part de <b>' . e($b['de']) . '</b>' : '') . '</p>' : '')
     . ($b['message'] !== '' ? '<p class="msg">« ' . nl2br(e($b['message'])) . ' »</p>' : '')
     . '<p>Code : <span class="code">' . e($code) . '</span></p><p class="pied">Valable jusqu\'au ' . e($date($b['valide'])) . '. Pour réserver votre atelier : '
     . e($c['contact']['telephone'] ?? '') . ' · ' . e($c['contact']['email'] ?? '') . '</p></div></body></html>';
  exit;
}

function champ(string $nom, string $label, string $val, int $max, string $aide = '', bool $long = false): string {
  $id = 'f' . substr(md5($nom), 0, 10);
  $in = $long ? '<textarea id="' . $id . '" name="' . e($nom) . '" maxlength="' . $max . '" rows="' . min(10, max(3, intdiv(mb_strlen($val), 70) + 2)) . '">' . e($val) . '</textarea>'
              : '<input id="' . $id . '" type="text" name="' . e($nom) . '" maxlength="' . $max . '" value="' . e($val) . '">';
  return '<div class="champ"><label for="' . $id . '">' . e($label) . '</label>' . $in . ($aide ? '<p class="aide">' . e($aide) . '</p>' : '') . '</div>';
}
/* Une partie repliable : champs simples [clé => [libellé, long, aide]] et, si besoin, une liste de blocs */
function panneau(array $c, string $id, string $titre, string $sec, array $simples, ?array $liste = null, string $intro = ''): string {
  $o = '<details id="' . e($id) . '"><summary><h2>' . e($titre) . '</h2></summary><div class="corps">' . ($intro !== '' ? '<p class="aide">' . $intro . '</p>' : '');
  foreach ($simples as $k => [$lab, $long, $aide]) $o .= champ("c[$sec][$k]", $lab, (string)$c[$sec][$k], CHAMPS[$sec][$k], $aide, $long);
  if ($liste) {
    [$item, $champs] = $liste; [$l, $maxs] = LISTES[$sec]; $rows = $c[$sec][$l];
    for ($i = count($rows); $i < MAXI[$sec]; $i++) $rows[] = array_fill_keys(array_keys($champs), '');
    foreach ($rows as $i => $r) {
      $vide = implode('', array_map('strval', array_diff_key($r, ['id' => 1]))) === '';
      $o .= '<div class="bloc' . ($vide ? ' vide' : '') . '"><h3>' . e($item) . ' ' . ($i + 1) . ($vide ? ' (vide, à remplir si besoin)' : '') . '</h3>';
      foreach ($champs as $k => [$lab, $long, $aide])
        $o .= $long === 'cache' ? '<input type="hidden" name="' . e("c[$sec][$l][$i][$k]") . '" value="' . e((string)($r[$k] ?? '')) . '">'
                                : champ("c[$sec][$l][$i][$k]", $lab, (string)($r[$k] ?? ''), $maxs[$k], $aide, (bool)$long);
      if ($sec === 'agenda' && !$vide && ($n = manat_inscrits((string)$r['id'])) > 0) $o .= '<p class="aide"><b>' . $n . ' personne(s) inscrite(s)</b> pour cette date (voir « Demandes reçues »).</p>';
      if (!$vide) $o .= '<p class="aide">Pour supprimer ce bloc, effacez tous ses champs.</p>';
      $o .= '</div>';
    }
  }
  return $o . '</div></details>';
}
?><!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>MaNat · Mon site</title>
<style>
*{box-sizing:border-box}
body{margin:0;font:17px/1.55 "Helvetica Neue",Arial,sans-serif;color:#5a3e36;background:#f6efe9}
main{max-width:820px;margin:0 auto;padding:24px 16px 120px}
h1{font:400 clamp(28px,6vw,40px)/1.1 Georgia,serif;color:#c77b58;margin:0}
h2{font:400 24px/1.2 Georgia,serif;color:#5f8f86;margin:0}
h3{font:700 16px Arial,sans-serif;margin:14px 0 6px;color:#a85f3f}
.haut{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:8px}
nav{display:flex;flex-wrap:wrap;gap:6px;margin:14px 0}
nav a{font-size:14px;background:#fff;border-radius:20px;padding:8px 12px;color:#5a3e36;text-decoration:none}
details{background:#fff;border-radius:20px;margin:14px 0;box-shadow:0 2px 14px rgba(90,62,54,.08)}
summary{cursor:pointer;padding:18px 20px;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:10px}
summary::-webkit-details-marker{display:none}
summary::after{content:"Modifier";font-size:14px;color:#a85f3f;text-decoration:underline}
details[open] summary::after{content:"Fermer"}
.corps{padding:0 20px 20px}
.champ{margin:12px 0}
label{display:block;font-weight:700;margin-bottom:4px}
input[type=text],input[type=password],input[type=email],input[type=tel],input[type=number],select,textarea{width:100%;font:16px/1.5 Arial,sans-serif;padding:10px 12px;border:2px solid #e2d3c8;border-radius:12px;background:#fff;color:#4a332c}
textarea{resize:vertical}
input:focus-visible,textarea:focus-visible,button:focus-visible,summary:focus-visible{outline:3px solid #5f8f86;outline-offset:2px}
.aide{font-size:14px;opacity:.8;margin:4px 0 0}
.bloc{border:1px dashed #e2d3c8;border-radius:16px;padding:4px 14px 10px;margin:12px 0}
.bloc.vide{background:#fbf8f5}
.photo{display:grid;grid-template-columns:120px 1fr;gap:14px;align-items:center;padding:12px 0;border-top:1px solid #efe4dc}
.photo:first-of-type{border-top:0}
.photo img,.photo .rien{width:120px;height:90px;object-fit:cover;border-radius:12px;background:#e6eeeb;display:flex;align-items:center;justify-content:center;font-size:13px}
.photo img.logo{object-fit:contain}
input[type=file]{font-size:15px;max-width:100%}
.coche{font-weight:400;display:flex;gap:8px;align-items:center;margin-top:6px;font-size:15px}
button{font:700 17px Arial,sans-serif;background:#c77b58;color:#fff;border:0;border-radius:40px;padding:14px 30px;min-height:50px;cursor:pointer}
a.bouton{display:inline-block;font:700 17px Arial,sans-serif;background:#c77b58;color:#fff;border-radius:40px;padding:14px 30px;text-decoration:none;margin-right:12px}
button.lien{background:none;color:#a85f3f;padding:8px 0;text-decoration:underline;font-weight:400;min-height:0}
button.second{background:#fff;color:#a85f3f;border:2px solid #c77b58}
.barre{position:fixed;left:0;right:0;bottom:0;background:rgba(255,255,255,.96);box-shadow:0 -2px 14px rgba(90,62,54,.12);padding:12px 16px;display:flex;justify-content:center;gap:18px;align-items:center;flex-wrap:wrap}
.barre a{color:#a85f3f}
.ok{background:#e6eeeb;color:#2f5d55;border-radius:12px;padding:10px 14px;margin:8px 0}
.ko{background:#fbe3d8;color:#8a3a1d;border-radius:12px;padding:10px 14px;margin:8px 0}
.carte{background:#fff;border-radius:20px;padding:20px;margin:16px 0}
h2.page{font-size:28px;color:#c77b58;margin:34px 0 4px}
.interrupteur{font-size:17px;padding:8px 0;min-height:44px}.interrupteur input{width:22px;height:22px}
button.petit{font-size:14px;padding:8px 14px;min-height:40px;background:#fff;color:#a85f3f;border:2px solid #c77b58}
button.petit.lien{border:0;text-decoration:underline}
.petit-lien{color:#a85f3f;font-weight:700;margin-right:10px}
.actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
details.ajout{box-shadow:none;border:2px solid #e2d3c8;background:#fbf8f5}details.ajout summary{padding:12px 14px}details.ajout form{padding:0 4px 8px}
.demande.nouvelle{border:2px solid #c77b58;background:#fffaf7}.traitee,.annulee{opacity:.75}
.details{padding-left:1.2em;margin:6px 0 10px}
.vignettes{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px;margin-top:12px}
.vignette img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:12px}.vignette input[type=text]{margin:6px 0}
@media(max-width:520px){.photo{grid-template-columns:1fr}.photo img,.photo .rien{width:100%;height:150px}}
</style></head><body><main>
<?php foreach ($msg as $m) echo '<p class="ok">' . e($m) . '</p>'; foreach ($err as $m) echo '<p class="ko">' . e($m) . '</p>'; ?>
<?php if (!$logged): ?>
  <h1>Mon site MaNat</h1>
  <form method="post" class="carte">
    <label for="pw">Mot de passe</label><input id="pw" type="password" name="password" autocomplete="current-password" required autofocus>
    <p><button type="submit">Se connecter</button></p>
  </form>
<?php else: ?>
  <div class="haut"><h1>Mon site MaNat</h1>
    <form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><button class="lien" name="logout" value="1">Se déconnecter</button></form></div>
  <p>Ouvrez une partie, modifiez ce que vous voulez, puis cliquez sur <b>Enregistrer</b> en bas de l'écran. Un bloc laissé vide n'apparaît pas sur le site. Laissez une ligne vide entre deux paragraphes.</p>
  <?php $nouv = count(array_filter(manat_demandes(), fn($d) => ($d['statut'] ?? '') === 'nouvelle')); ?>
  <?php if ($nouv): ?><p class="ok"><a href="#demandes"><b><?= $nouv ?> nouvelle<?= $nouv > 1 ? 's' : '' ?> demande<?= $nouv > 1 ? 's' : '' ?></b> à traiter (devis ou inscriptions)</a></p><?php endif; ?>
  <nav><a href="#pages">Pages du site</a><a href="#demandes">Demandes reçues<?= $nouv ? " ($nouv)" : '' ?></a><a href="#photos">Photos</a><a href="#accueil">Accueil</a><a href="#pa">Particuliers</a><a href="#ep">Entreprises</a><a href="#p-agenda">Agenda</a><a href="#p-cadeaux">Bons cadeaux</a><a href="#bons">Bons émis</a><a href="#p-galerie">Galerie</a><a href="#p-devis">Formulaire de devis</a><a href="#p-plaquette">Plaquette</a><a href="#p-mentions">Mentions légales<?= manat_mentions_manquantes($c) ? ' (à compléter)' : '' ?></a><a href="#wallet">Cartes Wallet</a></nav>

  <form method="post" enctype="multipart/form-data" id="principal">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

  <details id="pages" open><summary><h2>Pages du site</h2></summary><div class="corps">
    <input type="hidden" name="pages_form" value="1">
    <p class="aide">Cochez les pages à afficher. Une page décochée disparaît du menu et n'est plus accessible. L'accueil est toujours affiché. Pensez à <b>Enregistrer</b>.</p>
    <?php foreach (MANAT_PAGES as $k => [$f, $lib]): if ($k === 'accueil' || $k === 'mentions') continue; ?>
      <label class="coche interrupteur"><input type="checkbox" name="pages[<?= $k ?>]" value="1"<?= !empty($c['pages'][$k]) ? ' checked' : '' ?>> <?= e($k === 'plaquette' ? 'Plaquette entreprises (PDF)' : $lib) ?>
        <?php if (!empty($c['pages'][$k])): ?> · <a href="../<?= e($f) ?>" target="_blank" rel="noopener">voir</a><?php endif; ?></label>
    <?php endforeach; ?>
  </div></details>

  <details id="photos"><summary><h2>Photos</h2></summary><div class="corps">
    <p class="aide">Choisissez une nouvelle photo pour remplacer l'actuelle. Les photos de téléphone sont réduites et redressées automatiquement.</p>
    <?= photos_bloc(array_filter(array_keys(MANAT_PHOTOS), fn($n) => !preg_match('/^(pa|ep)-/', $n))) ?>
    <p class="aide">Les photos des pages Particuliers et Entreprises se changent plus bas, dans chacune de ces pages.</p>
  </div></details>

  <details id="accueil"><summary><h2>Haut de page</h2></summary><div class="corps">
    <?= champ('c[hero][titre]', 'Grand titre', $c['hero']['titre'], 200) ?>
    <?= champ('c[hero][texte]', 'Texte sous le titre', $c['hero']['texte'], 1500, '', true) ?>
    <?= champ('c[hero][bouton]', 'Texte du bouton', $c['hero']['bouton'], 60, 'Ce bouton emmène vers la partie Contact.') ?>
  </div></details>

<?php
$sections = [
  'pourqui' => ['Pour qui ?', 'Carte', ['titre' => ['Titre', false, ''], 'texte' => ['Texte', true, '']]],
  'ateliers' => ['Ateliers', 'Atelier', ['titre' => ['Nom de l\'atelier', false, ''], 'prix' => ['Prix (pastille colorée)', false, 'Facultatif, par exemple « 245 € / personne · 15 max ».'], 'texte' => ['Description', true, ''], 'mention' => ['Ligne en gras sous la description', false, 'Facultatif, par exemple « Prochain séjour : du 12 au 14 juin 2027 ».']]],
  'deroule' => ['Comment ça se passe ?', 'Étape', ['gras' => ['Début en gras', false, ''], 'texte' => ['Suite', false, '']]],
  'avis' => ['Avis clients', 'Avis', ['texte' => ['Ce que dit le client', true, 'Uniquement de vrais avis. Sans avis, cette partie n\'apparaît pas.'], 'auteur' => ['Prénom, entreprise ou occasion', false, '']]],
];
foreach ($sections as $sec => [$titre, $item, $champs]):
  [$l, $maxs] = LISTES[$sec]; $rows = $c[$sec][$l];
  for ($i = count($rows); $i < MAXI[$sec]; $i++) $rows[] = array_fill_keys(array_keys($champs), '');
?>
  <details id="<?= $sec ?>"><summary><h2><?= e($titre) ?></h2></summary><div class="corps">
    <?= champ("c[$sec][titre]", 'Titre de la partie', $c[$sec]['titre'], 120) ?>
    <?php foreach ($rows as $i => $r): $vide = implode('', array_map('strval', $r)) === ''; ?>
      <div class="bloc<?= $vide ? ' vide' : '' ?>"><h3><?= e($item) ?> <?= $i + 1 ?><?= $vide ? ' (vide, à remplir si besoin)' : '' ?></h3>
      <?php foreach ($champs as $k => [$lab, $long, $aide]) echo champ("c[$sec][$l][$i][$k]", $lab, (string)($r[$k] ?? ''), $maxs[$k], $aide, $long); ?>
      <?php if (!$vide): ?><p class="aide">Pour supprimer ce bloc, effacez tous ses champs.</p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div></details>
<?php if ($sec === 'deroule'): ?>
  <details id="apropos"><summary><h2>À propos</h2></summary><div class="corps">
    <?= champ('c[apropos][titre]', 'Titre de la partie', $c['apropos']['titre'], 120) ?>
    <?= champ('c[apropos][texte]', 'Votre présentation', $c['apropos']['texte'], 4000, 'Laissez une ligne vide entre deux paragraphes.', true) ?>
    <?= champ('c[apropos][citation]', 'Citation (en italique)', $c['apropos']['citation'], 600, 'Sans les guillemets, ils sont ajoutés automatiquement. Laissez vide pour ne pas en mettre.', true) ?>
  </div></details>
<?php endif; endforeach; ?>

  <details id="contact"><summary><h2>Contact</h2></summary><div class="corps">
    <?= champ('c[contact][titre]', 'Titre de la partie', $c['contact']['titre'], 120) ?>
    <?= champ('c[contact][texte]', 'Texte', $c['contact']['texte'], 1000, '', true) ?>
    <?= champ('c[contact][telephone]', 'Téléphone', $c['contact']['telephone'], 30, 'Tel qu\'il doit s\'afficher, par exemple 06 42 55 83 79.') ?>
    <?= champ('c[contact][email]', 'Adresse e-mail', $c['contact']['email'], 120) ?>
    <?= champ('c[contact][instagram]', 'Compte Instagram', $c['contact']['instagram'], 60, 'Sans le @. Laissez vide si vous n\'en avez pas.') ?>
    <?= champ('c[contact][zones]', 'Lieux (petite ligne en bas)', $c['contact']['zones'], 200) ?>
  </div></details>

  <details id="google"><summary><h2>Google et partage</h2></summary><div class="corps">
    <?= champ('c[site][titre]', 'Titre affiché dans Google et l\'onglet du navigateur', $c['site']['titre'], 200) ?>
    <?= champ('c[site][description]', 'Description affichée dans Google', $c['site']['description'], 300, 'Une ou deux phrases, 160 caractères idéalement.', true) ?>
  </div></details>

  <?php foreach (MANAT_OFFRES as $k => $lib): ?>
  <h2 class="page" id="<?= $k ?>">Page « <?= $lib ?> »</h2>
  <p class="aide"><a href="../<?= MANAT_PAGES[$k][0] ?>" target="_blank" rel="noopener">Voir la page</a></p>
  <details id="<?= $k ?>-photos" open><summary><h2>Les 4 photos de la page</h2></summary><div class="corps">
    <p class="aide">Choisissez une photo pour chaque emplacement, puis cliquez sur « Enregistrer ». Tant qu'un emplacement est vide, la page s'affiche simplement sans cette photo.</p>
    <?= photos_bloc(["$k-1", "$k-2", "$k-3", "$k-4"]) ?>
  </div></details>
  <?= panneau($c, "$k-entete", 'En-tête', "{$k}_entete", [
        'titre' => ['Grand titre', false, ''], 'texte' => ['Texte sous le titre', true, 'Laissez une ligne vide entre deux paragraphes.'],
        'lien_accueil' => ['Texte du bouton sur la page d’accueil', false, 'Ce bouton, sous « Pour qui ? », mène à cette page. Laissez vide pour le retirer.'],
        'description' => ['Description affichée dans Google', true, '']]) ?>
  <?= panneau($c, "$k-formules", 'Les formules', "{$k}_formules", ['titre' => ['Titre de la partie', false, ''], 'texte' => ['Introduction (facultative)', true, '']],
        ['Formule', ['titre' => ['Nom de la formule', false, ''], 'prix' => ['Prix (pastille colorée)', false, 'Facultatif.'], 'texte' => ['Description', true, '']]]) ?>
  <?= panneau($c, "$k-bienfaits", 'Les bienfaits', "{$k}_bienfaits", ['titre' => ['Titre de la partie', false, ''], 'texte' => ['Introduction (facultative)', true, '']],
        ['Bienfait', ['titre' => ['Titre', false, ''], 'texte' => ['Texte', true, '']]]) ?>
  <?= panneau($c, "$k-evenements", 'Pour quels évènements ?', "{$k}_evenements", ['titre' => ['Titre de la partie', false, ''], 'texte' => ['Texte', true, 'Laissez une ligne vide entre deux paragraphes. Vide = partie cachée.']]) ?>
  <?= panneau($c, "$k-ou", 'Où et comment ?', "{$k}_ou", ['titre' => ['Titre de la partie', false, ''], 'texte' => ['Texte', true, 'Laissez une ligne vide entre deux paragraphes. Vide = partie cachée.']]) ?>
  <?= panneau($c, "$k-faq", 'Questions fréquentes', "{$k}_faq", ['titre' => ['Titre de la partie', false, '']],
        ['Question', ['question' => ['Question', false, ''], 'reponse' => ['Réponse', true, '']]]) ?>
  <?= panneau($c, "$k-contact", 'Contact et bouton devis', "{$k}_contact", ['titre' => ['Titre de la partie', false, ''], 'texte' => ['Texte', true, ''],
        'bouton' => ['Texte du bouton devis', false, 'Ce bouton mène au formulaire de devis (ou ouvre un e-mail si la page Devis est masquée).']]) ?>
  <?php endforeach; ?>

  <h2 class="page">Autres pages</h2>
  <?= panneau($c, 'p-agenda', 'Agenda des ateliers et séjours', 'agenda', ['titre' => ['Titre de la page', false, ''], 'texte' => ['Introduction', true, '']],
        ['Date', ['id' => ['', 'cache', ''], 'titre' => ['Nom de l\'atelier ou du séjour', false, ''], 'date' => ['Date et heure', false, 'Par exemple « Samedi 14 mars 2027, 14h-17h ».'],
          'debut' => ['Début, pour le billet Wallet', false, 'Date et heure en chiffres, par exemple 14/03/2027 14h00. Sert au billet que reçoit chaque inscrit sur son téléphone et au rappel de la veille.'],
          'fin' => ['Heure de fin (facultatif)', false, 'Par exemple 17h00.'],
          'lieu' => ['Lieu', false, ''],
          'adresse' => ['Adresse complète (facultatif)', false, 'Affichée sur le billet, par exemple « 12 rue …, 14600 Honfleur ».'], 'prix' => ['Prix', false, 'Facultatif.'], 'places' => ['Nombre de places', false, 'Le site affiche les places restantes et passe en « Complet » tout seul. Laissez vide pour ne pas limiter.'],
          'paiement' => ['Lien de paiement de l\'acompte (facultatif)', false, 'Lien SumUp, Stripe ou PayPal commençant par https://. Il est proposé après l\'inscription.'],
          'texte' => ['Description', true, '']]],
        'Les inscriptions arrivent dans « Demandes reçues ». Une date passée ? Effacez ses champs pour la retirer.') ?>
  <?= panneau($c, 'p-cadeaux', 'Bons cadeaux (page publique)', 'cadeaux', ['titre' => ['Titre de la page', false, ''], 'texte' => ['Introduction', true, ''],
        'comment' => ['Comment ça marche', true, ''], 'validite' => ['Durée de validité des bons (en mois)', false, '']],
        ['Bon proposé', ['titre' => ['Nom du bon', false, 'Par exemple « Atelier décor pour 1 personne ».'], 'prix' => ['Prix', false, ''], 'texte' => ['Description', true, ''],
          'paiement' => ['Lien de paiement', false, 'Lien SumUp, Stripe ou PayPal commençant par https://. Sans lien, le bouton propose de vous contacter.']]],
        'Après chaque paiement, créez le bon dans « Bons émis » plus bas et envoyez-le à l\'acheteur.') ?>
  <?= panneau($c, 'p-galerie', 'Galerie (textes)', 'galerie', ['titre' => ['Titre de la page', false, ''], 'texte' => ['Introduction', true, '']], null, 'Les photos de la galerie se gèrent plus bas, dans « Photos de la galerie ».') ?>
  <?= panneau($c, 'p-devis', 'Formulaire de devis', 'devis', ['titre' => ['Titre de la page', false, ''], 'texte' => ['Introduction', true, ''],
        'occasions' => ['Occasions proposées', true, 'Une par ligne.'], 'lieux' => ['Lieux proposés', true, 'Un par ligne.'],
        'merci' => ['Message affiché après l\'envoi', true, '']], null, 'Les formules proposées dans le formulaire reprennent celles de la page Entreprises et particuliers.') ?>
  <?= panneau($c, 'p-plaquette', 'Plaquette entreprises (PDF)', 'plaquette', ['titre' => ['Titre', false, ''], 'accroche' => ['Accroche', true, '']], null,
        'La plaquette reprend automatiquement les formules, les bienfaits, « Où et comment » et vos coordonnées. Les visiteurs la téléchargent en PDF depuis le bas des pages.') ?>
  <?php $manque = manat_mentions_manquantes($c); ?>
  <?= panneau($c, 'p-mentions', 'Mentions légales' . ($manque ? ' (à compléter)' : ''), 'mentions', [
        'nom' => ['Votre nom et prénom', false, 'Obligatoire : la personne qui exploite l’activité.'],
        'nom_commercial' => ['Nom commercial', false, ''],
        'statut' => ['Statut', false, 'Obligatoire. Par exemple « Entrepreneur individuel (micro-entreprise) ».'],
        'adresse' => ['Adresse de l’entreprise', true, 'Obligatoire : l’adresse déclarée à l’INSEE (celle de votre avis de situation SIRENE).'],
        'siret' => ['Numéro SIRET', false, 'Obligatoire : 14 chiffres. Ajoutez le RCS ou le RNE si vous êtes immatriculée, par exemple « 123 456 789 00012 · RNE ».'],
        'tva' => ['TVA', false, 'Votre numéro de TVA intracommunautaire, ou « TVA non applicable, article 293 B du CGI » en micro-entreprise sans TVA.'],
        'directeur' => ['Directrice de la publication', false, 'Obligatoire : en général vous-même, par exemple « Nathalie … ».'],
        'hebergeur' => ['Hébergeur du site', true, 'Déjà rempli pour OVH. À changer seulement si le site change d’hébergeur.'],
        'propriete' => ['Propriété intellectuelle', true, ''],
        'donnees' => ['Données personnelles (RGPD)', true, 'Texte de départ adapté aux formulaires du site. Laissez une ligne vide entre deux paragraphes.'],
        'cookies' => ['Cookies', true, 'Le site ne dépose aucun cookie chez les visiteurs. À modifier si vous ajoutez un outil de statistiques. Vide = partie cachée.'],
        'autres' => ['Informations complémentaires (facultatif)', true, 'Par exemple votre médiateur de la consommation, ou votre assurance professionnelle. Vide = partie cachée.']],
        null, ($manque ? '<span class="ko" style="display:block">Il manque : <b>' . e(implode(', ', $manque)) . '</b>. Ces informations sont obligatoires sur un site professionnel. Tant qu’elles sont vides, elles n’apparaissent pas sur la page.</span>' : '')
          . 'La page est toujours en ligne, avec un lien en bas de toutes les pages. Votre téléphone et votre e-mail sont repris de la partie « Contact ». <a href="../' . MANAT_PAGES['mentions'][0] . '" target="_blank" rel="noopener">Voir la page</a>') ?>
  <?= panneau($c, 'p-avis-google', 'Bouton « Laisser un avis Google »', 'avis_google', ['lien' => ['Lien vers votre fiche Google pour laisser un avis', false, 'Dans votre fiche Google, « Demander des avis » donne ce lien (https://g.page/r/...). Laissez vide pour masquer le bouton.'],
        'bouton' => ['Texte du bouton', false, '']]) ?>
  </form>

  <h2 class="page">Suivi</h2>
  <details id="demandes"<?= $nouv ? ' open' : '' ?>><summary><h2>Demandes reçues<?= $nouv ? " ($nouv nouvelle" . ($nouv > 1 ? 's' : '') . ')' : '' ?></h2></summary><div class="corps">
    <?php $wallet = manat_wallet(); $ateliers = $c['agenda']['liste'] ?? []; ?>
    <details class="bloc ajout"<?= !empty($_POST['action']) && $_POST['action'] === 'demande_ajout' && $err ? ' open' : '' ?>><summary><b>+ Ajouter un participant</b></summary>
      <?php if (!$ateliers): ?><p class="aide">Ajoutez d'abord l'atelier dans la partie « Agenda ».</p><?php else: $pv = fn($k) => e(is_string($_POST[$k] ?? null) && ($_POST['action'] ?? '') === 'demande_ajout' && $err ? $_POST[$k] : ''); ?>
      <form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="demande_ajout">
        <p class="aide">Pour un client qui s'inscrit par téléphone ou sur place. Il compte dans les places restantes de l'agenda<?= $wallet ? ' et reçoit son billet Wallet' : '' ?>.</p>
        <div class="champ"><label for="p-evt">Atelier</label><select id="p-evt" name="p_evenement" required><option value="">Choisir…</option>
          <?php foreach ($ateliers as $a): $r = manat_places_restantes($a); ?><option value="<?= e((string)$a['id']) ?>"<?= (string)$a['id'] === ($_POST['p_evenement'] ?? '') ? ' selected' : '' ?>><?= e($a['titre'] . ' · ' . $a['date']) ?><?= $r === null ? '' : ($r === 0 ? ' (complet)' : " ($r place" . ($r > 1 ? 's' : '') . ' restante' . ($r > 1 ? 's' : '') . ')') ?></option><?php endforeach; ?></select></div>
        <div class="champ"><label for="p-nom">Nom</label><input id="p-nom" type="text" name="p_nom" maxlength="120" required value="<?= $pv('p_nom') ?>"></div>
        <div class="champ"><label for="p-email">E-mail<?= $wallet ? '' : ' (facultatif)' ?></label><input id="p-email" type="email" name="p_email" maxlength="120" value="<?= $pv('p_email') ?>">
          <?php if ($wallet): ?><p class="aide">Facultatif, mais sans e-mail le client n'a pas de billet Wallet.</p><?php endif; ?></div>
        <div class="champ"><label for="p-tel">Téléphone (facultatif)</label><input id="p-tel" type="tel" name="p_telephone" maxlength="30" value="<?= $pv('p_telephone') ?>"></div>
        <div class="champ"><label for="p-pers">Nombre de personnes</label><input id="p-pers" type="number" name="p_personnes" min="1" max="500" value="<?= $pv('p_personnes') ?: '1' ?>" style="max-width:8em"></div>
        <div class="champ"><label for="p-note">Note (facultatif)</label><input id="p-note" type="text" name="p_note" maxlength="300" placeholder="Acompte réglé, vient avec sa fille…" value="<?= $pv('p_note') ?>"></div>
        <?php if ($wallet): ?><label class="coche"><input type="checkbox" name="p_mail" value="1" checked> Envoyer le billet au client par e-mail</label><?php endif; ?>
        <label class="coche"><input type="checkbox" name="p_forcer" value="1"> Inscrire même si c'est complet</label>
        <button type="submit">Inscrire</button></form>
      <?php endif; ?>
    </details>
    <?php $dem = manat_demandes(); if (!$dem): ?><p class="aide">Aucune demande pour le moment. Les demandes de devis et les inscriptions à l'agenda arriveront ici.</p><?php endif; ?>
    <?php foreach ($dem as $d): $lib = ['profil' => 'Profil', 'occasion' => 'Occasion', 'formule' => 'Formule', 'personnes' => 'Personnes', 'date' => 'Date souhaitée', 'lieu' => 'Lieu', 'entreprise' => 'Entreprise', 'telephone' => 'Téléphone', 'message' => 'Message']; ?>
      <div class="bloc demande <?= e($d['statut'] ?? '') ?>">
        <h3><?= ($d['type'] ?? '') === 'devis' ? 'Demande de devis' : 'Inscription : ' . e($d['evenement_titre'] ?? '') ?> · <?= e(ETATS[$d['statut'] ?? 'nouvelle'] ?? '') ?></h3>
        <p><b><?= e($d['nom'] ?? '') ?></b><?php if (($d['email'] ?? '') !== ''): ?> · <a href="mailto:<?= e($d['email']) ?>"><?= e($d['email']) ?></a><?php endif; ?> · <?= !empty($d['ajout']) ? 'ajoutée par vous' : 'reçue' ?> le <?= e($d['date_envoi'] ?? '') ?></p>
        <ul class="details"><?php foreach ($lib as $k => $l) if (isset($d[$k]) && (string)$d[$k] !== '') echo '<li><b>' . e($l) . ' :</b> ' . nl2br(e((string)$d[$k])) . '</li>'; ?>
          <?php if (!empty($d['billet'])): ?><li><b>Billet Wallet :</b> <?= ($d['statut'] ?? '') === 'annulee' ? 'annulé' : 'envoyé' ?> · <a href="<?= e($d['billet']) ?>" target="_blank" rel="noopener">voir le billet</a></li>
          <?php elseif (!empty($d['billet_erreur'])): ?><li><b>Billet Wallet :</b> pas envoyé (<?= e($d['billet_erreur']) ?>)</li><?php endif; ?></ul>
        <form method="post" class="actions"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= e($d['_id']) ?>">
          <?php foreach (ETATS as $k => $l) if ($k !== ($d['statut'] ?? '')) echo '<button class="petit" name="statut" value="' . $k . '" onclick="this.form.action.value=\'demande_statut\'">Marquer « ' . e($l) . ' »</button>'; ?>
          <?php if (($d['type'] ?? '') === 'inscription' && ($d['statut'] ?? '') !== 'annulee' && $wallet && ($d['email'] ?? '') !== ''): ?><button class="petit" onclick="this.form.action.value='demande_billet'"><?= empty($d['billet']) ? 'Envoyer le billet Wallet' : 'Mettre à jour le billet' ?></button><?php endif; ?>
          <button class="petit lien" onclick="this.form.action.value='demande_suppr';return confirm('Supprimer définitivement cette demande ?')">Supprimer</button>
          <input type="hidden" name="action" value="demande_statut"></form>
      </div>
    <?php endforeach; ?>
    <?php if ($dem): ?><p class="aide">Une inscription « Annulée » libère ses places dans l'agenda.</p><?php endif; ?>
  </div></details>

  <details id="bons"><summary><h2>Bons cadeaux émis</h2></summary><div class="corps">
    <form method="post" class="bloc"><h3>Créer un bon (après paiement)</h3>
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="bon_creer">
      <?= champ('offre', 'Ce que le bon permet', '', 160, 'Par exemple « Atelier décor sur céramique pour 2 personnes ».') ?>
      <?= champ('montant', 'Montant (facultatif)', '', 40) ?>
      <?= champ('pour', 'Pour (prénom de la personne qui reçoit)', '', 120) ?>
      <?= champ('de', 'De la part de', '', 120) ?>
      <?= champ('message', 'Petit message (facultatif)', '', 500, '', true) ?>
      <p class="aide">Validité : <?= (int)($c['cadeaux']['validite'] ?: 12) ?> mois (réglable dans « Bons cadeaux »).</p>
      <button type="submit">Créer le bon</button></form>
    <?php $bons = manat_lire('bons'); krsort($bons); foreach ($bons as $code => $b): ?>
      <div class="bloc <?= $b['utilise'] ? 'traitee' : '' ?>"><h3><?= e($code) ?> · <?= e($b['offre']) ?><?= $b['montant'] !== '' ? ' · ' . e($b['montant']) : '' ?></h3>
        <p>Pour <?= e($b['pour'] ?: '—') ?>, de <?= e($b['de'] ?: '—') ?> · créé le <?= e(date('d/m/Y', strtotime($b['cree']))) ?> · valable jusqu'au <?= e(date('d/m/Y', strtotime($b['valide']))) ?>
          <?= $b['utilise'] ? '· <b>utilisé le ' . e(date('d/m/Y', strtotime($b['utilise']))) . '</b>' : '' ?></p>
        <form method="post" class="actions"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= e($code) ?>"><input type="hidden" name="action" value="bon_utilise">
          <a class="petit-lien" href="?bon=<?= e(rawurlencode($code)) ?>" target="_blank">Imprimer</a>
          <button class="petit"><?= $b['utilise'] ? 'Remettre valable' : 'Marquer utilisé' ?></button>
          <button class="petit lien" onclick="this.form.action.value='bon_suppr';return confirm('Supprimer ce bon ?')">Supprimer</button></form>
      </div>
    <?php endforeach; ?>
  </div></details>

  <details id="galerie-photos"><summary><h2>Photos de la galerie</h2></summary><div class="corps">
    <form method="post" enctype="multipart/form-data" class="bloc"><h3>Ajouter des photos</h3>
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="galerie_ajout">
      <div class="champ"><label for="gal-f">Photos (vous pouvez en choisir plusieurs)</label><input id="gal-f" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"></div>
      <?= champ('legende', 'Légende commune (facultative)', '', 160) ?>
      <button type="submit">Ajouter</button></form>
    <div class="vignettes">
    <?php foreach (manat_lire('galerie') as $p): $f = MANAT_WEB . '/images/galerie/' . $p['id'] . '.jpg'; if (!is_file($f)) continue; ?>
      <form method="post" class="vignette"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><input type="hidden" name="action" value="galerie_legende">
        <img src="../images/galerie/<?= e($p['id']) ?>.jpg?v=<?= filemtime($f) ?>" alt="">
        <input type="text" name="legende" value="<?= e($p['legende']) ?>" maxlength="160" placeholder="Légende" aria-label="Légende">
        <button class="petit">Enregistrer</button> <button class="petit lien" onclick="this.form.action.value='galerie_suppr';return confirm('Retirer cette photo ?')">Retirer</button></form>
    <?php endforeach; ?>
    </div>
  </div></details>

  <?php $wr = manat_lire('wallet'); ?>
  <details id="wallet"><summary><h2>Cartes Wallet (billets des ateliers)</h2></summary><div class="corps">
    <p>Chaque personne qui s'inscrit à un atelier de l'agenda reçoit un <b>billet pour son téléphone</b> (Apple Wallet ou Google Wallet) avec la date, l'heure et l'adresse, et un <b>rappel la veille</b>. Les billets sont fournis par Wallet &amp; Cie.</p>
    <p class="<?= $wallet ? 'ok' : 'ko' ?>"><?= $wallet ? 'Billets activés : ils partent tout seuls à chaque inscription (pour les ateliers qui ont un « Début, pour le billet Wallet » dans l\'agenda).' : 'Billets pas encore activés.' ?></p>
    <p><a class="bouton" href="<?= e(WALLET_APP) ?>/cartes" target="_blank" rel="noopener">Gérer mes cartes Wallet</a>
       <a class="petit-lien" href="<?= e(WALLET_APP) ?>/abonnement" target="_blank" rel="noopener">Mon abonnement</a></p>
    <?php if (!$wallet): ?>
    <ol class="aide">
      <li>Créez votre compte sur <a href="<?= e(WALLET_APP) ?>/inscription" target="_blank" rel="noopener">Wallet &amp; Cie</a> et prenez l'abonnement Starter (15 € par mois).</li>
      <li>Dans « Mes cartes », créez une carte de type <b>Billet</b> (nom, couleurs, logo).</li>
      <li>Dans cette carte, partie « Relier votre site de réservation », cliquez sur <b>Créer la clé du site</b>.</li>
      <li>Copiez ici le code de la carte et la clé, puis enregistrez.</li>
    </ol>
    <?php endif; ?>
    <form method="post" class="bloc"><h3>Relier mon site</h3>
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="wallet_reglages">
      <?= champ('wallet_code', 'Code de la carte Billet', (string)($wr['code'] ?? ''), 16, 'Affiché dans Wallet & Cie, partie « Relier votre site de réservation ».') ?>
      <div class="champ"><label for="wallet-cle">Clé du site</label><input id="wallet-cle" type="password" name="wallet_cle" maxlength="100" autocomplete="off" placeholder="<?= !empty($wr['cle']) ? 'Clé enregistrée (laissez vide pour la garder)' : 'wcp_…' ?>"></div>
      <button type="submit">Enregistrer</button>
      <?php if (!empty($wr['cle'])): ?> <button class="petit lien" name="wallet_couper" value="1" onclick="return confirm('Arrêter les billets Wallet ? Les inscriptions continueront sans billet.')">Arrêter les billets</button><?php endif; ?>
    </form>
  </div></details>

  <form method="post" class="carte" id="retour">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <p><b>Une erreur ?</b> Ce bouton remet les textes comme avant votre dernier enregistrement. Vous pouvez cliquer plusieurs fois pour remonter plus loin. Les photos ne sont pas concernées.</p>
    <button class="second" name="annuler" value="1">Annuler la dernière modification</button>
  </form>

  <div class="barre"><button type="submit" form="principal">Enregistrer</button><a href="../" target="_blank" rel="noopener">Voir mon site</a></div>
<?php endif; ?>
</main>
<script>
{
  const ouvrir = () => { const d = document.getElementById(location.hash.slice(1)); if (d && d.tagName === 'DETAILS') d.open = true; };
  addEventListener('hashchange', ouvrir); ouvrir();
  const f = document.getElementById('principal'); let modifie = false;
  if (f) {
    f.addEventListener('input', () => modifie = true); f.addEventListener('change', () => modifie = true);
    f.addEventListener('submit', () => modifie = false);
    addEventListener('beforeunload', ev => { if (modifie) { ev.preventDefault(); ev.returnValue = ''; } });
  }
  const r = document.getElementById('retour');
  if (r) r.addEventListener('submit', ev => { if (!confirm("Revenir à la version d'avant votre dernier enregistrement ?")) ev.preventDefault(); });
}
</script>
</body></html>
