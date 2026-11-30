<?php
/* Actions du back-office hors textes : demandes reçues, bons cadeaux, galerie.
   Inclus par index.php une fois la connexion et le jeton vérifiés. */
declare(strict_types=1);

$action = (string)$_POST['action'];
$id = (string)($_POST['id'] ?? '');

switch ($action) {
  /* ----- Demandes reçues ----- */
  case 'demande_statut':
  case 'demande_suppr':
    $f = MANAT_DATA . "/demandes/$id.json";
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id) || !is_file($f)) { $err[] = 'Demande introuvable.'; break; }
    if ($action === 'demande_suppr') { unlink($f); $msg[] = 'Demande supprimée.'; }
    else {
      $st = (string)($_POST['statut'] ?? '');
      if (!isset(ETATS[$st])) { $err[] = 'Statut inconnu.'; break; }
      $d = json_decode((string)file_get_contents($f), true); $d['statut'] = $st; manat_ecrire($f, $d);
      $msg[] = 'Demande marquée « ' . ETATS[$st] . ' ».';
    }
    manat_generer(manat_charger());   // les places restantes de l'agenda peuvent changer
    break;

  /* ----- Bons cadeaux ----- */
  case 'bon_creer':
    $c0 = manat_charger();
    $offre = propre($_POST['offre'] ?? '', 160); $montant = propre($_POST['montant'] ?? '', 40);
    if ($offre === '') { $err[] = 'Indiquez ce que le bon permet de faire (l\'offre).'; break; }
    $mois = max(1, (int)($c0['cadeaux']['validite'] ?: 12));
    $bons = manat_lire('bons');
    do { $code = 'MANAT-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4) . '-' . substr(bin2hex(random_bytes(3)), 0, 4)); } while (isset($bons[$code]));
    $bons[$code] = ['offre' => $offre, 'montant' => $montant, 'pour' => propre($_POST['pour'] ?? '', 120), 'de' => propre($_POST['de'] ?? '', 120),
      'message' => propre($_POST['message'] ?? '', 500), 'cree' => date('Y-m-d'), 'valide' => date('Y-m-d', strtotime("+$mois months")), 'utilise' => ''];
    manat_ecrire(MANAT_DATA . '/bons.json', $bons);
    $msg[] = "Bon $code créé. Cliquez sur « Imprimer » dans la liste pour l'imprimer ou l'enregistrer en PDF.";
    break;
  case 'bon_utilise':
  case 'bon_suppr':
    $bons = manat_lire('bons');
    if (!isset($bons[$id])) { $err[] = 'Bon introuvable.'; break; }
    if ($action === 'bon_suppr') { unset($bons[$id]); $msg[] = "Bon $id supprimé."; }
    else { $bons[$id]['utilise'] = $bons[$id]['utilise'] ? '' : date('Y-m-d'); $msg[] = "Bon $id : " . ($bons[$id]['utilise'] ? 'marqué comme utilisé.' : 'de nouveau valable.'); }
    manat_ecrire(MANAT_DATA . '/bons.json', $bons);
    break;

  /* ----- Galerie des créations ----- */
  case 'galerie_ajout':
    $gal = manat_lire('galerie'); $leg = propre($_POST['legende'] ?? '', 160); $n = 0;
    @mkdir(MANAT_WEB . '/images/galerie', 0755, true);
    $files = $_FILES['photos'] ?? null;
    if (!$files || !is_array($files['name'])) { $err[] = 'Choisissez au moins une photo.'; break; }
    foreach ($files['name'] as $i => $nom) {
      if ($nom === '' || count($gal) >= 120) continue;
      $pid = bin2hex(random_bytes(6));
      $r = saveImage(['error' => $files['error'][$i], 'size' => $files['size'][$i], 'tmp_name' => $files['tmp_name'][$i]], MANAT_WEB . "/images/galerie/$pid.jpg", 'jpg', 1200);
      if ($r) { $err[] = e($nom) . ' : ' . $r; continue; }
      array_unshift($gal, ['id' => $pid, 'legende' => $leg]); $n++;
    }
    manat_ecrire(MANAT_DATA . '/galerie.json', $gal);
    if ($n) $msg[] = "$n photo(s) ajoutée(s) à la galerie.";
    manat_generer(manat_charger());
    break;
  case 'galerie_legende':
  case 'galerie_suppr':
    $gal = manat_lire('galerie'); $ok = false;
    foreach ($gal as $i => $p) if ($p['id'] === $id) {
      $ok = true;
      if ($action === 'galerie_suppr') { @unlink(MANAT_WEB . "/images/galerie/$id.jpg"); unset($gal[$i]); $msg[] = 'Photo retirée de la galerie.'; }
      else { $gal[$i]['legende'] = propre($_POST['legende'] ?? '', 160); $msg[] = 'Légende enregistrée.'; }
    }
    if (!$ok) { $err[] = 'Photo introuvable.'; break; }
    manat_ecrire(MANAT_DATA . '/galerie.json', array_values($gal));
    manat_generer(manat_charger());
    break;

  default:
    $err[] = 'Action inconnue.';
}
