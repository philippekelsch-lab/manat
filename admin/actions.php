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
    if ($action === 'demande_suppr') {
      $d = json_decode((string)file_get_contents($f), true);
      if (!empty($d['billet']) && ($d['statut'] ?? '') !== 'annulee') manat_wallet_annuler($id);
      unlink($f); $msg[] = 'Demande supprimée.';
    }
    else {
      $st = (string)($_POST['statut'] ?? '');
      if (!isset(ETATS[$st])) { $err[] = 'Statut inconnu.'; break; }
      $d = json_decode((string)file_get_contents($f), true); $avant = $d['statut'] ?? 'nouvelle'; $d['statut'] = $st;
      $msg[] = 'Demande marquée « ' . ETATS[$st] . ' ».';
      /* Billet Wallet : annulé avec l'inscription, de nouveau valable si elle est rétablie */
      if (!empty($d['billet']) && $st === 'annulee') { manat_wallet_annuler($id); $msg[] = 'Le billet Wallet est annulé dans le téléphone du client.'; }
      elseif (!empty($d['billet']) && $avant === 'annulee' && ($evt = manat_evenement(manat_charger(), (string)($d['evenement'] ?? '')))) {
        [$lien, $pb] = manat_wallet_billet($id, $d, $evt);
        $lien ? $msg[] = 'Le billet Wallet est de nouveau valable.' : $err[] = "Billet Wallet : $pb.";
      }
      manat_ecrire($f, $d);
    }
    manat_generer(manat_charger());   // les places restantes de l'agenda peuvent changer
    break;

  /* Inscription saisie par Nathalie elle-même (client au téléphone, sur place…) */
  case 'demande_ajout':
    $c0 = manat_charger();
    $evt = manat_evenement($c0, propre($_POST['p_evenement'] ?? '', 40));
    $d = ['type' => 'inscription', 'date_envoi' => date('Y-m-d H:i'), 'statut' => 'traitee', 'ajout' => 1,
          'nom' => propre($_POST['p_nom'] ?? '', 120), 'email' => propre($_POST['p_email'] ?? '', 120),
          'telephone' => propre($_POST['p_telephone'] ?? '', 30), 'message' => propre($_POST['p_note'] ?? '', 3000),
          'personnes' => max(1, min(500, (int)($_POST['p_personnes'] ?? 1)))];
    if (!$evt) { $err[] = 'Choisissez l\'atelier dans la liste.'; break; }
    if ($d['nom'] === '') { $err[] = 'Indiquez le nom du participant.'; break; }
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $err[] = 'L\'adresse e-mail ne semble pas bonne : corrigez-la, ou laissez la case vide.'; break; }
    $reste = manat_places_restantes($evt);
    if ($reste !== null && $d['personnes'] > $reste && empty($_POST['p_forcer'])) {
      $err[] = ($reste === 0 ? 'Cet atelier est complet.' : "Il ne reste que $reste place(s) pour cet atelier.") . ' Pour l\'inscrire quand même, cochez « Inscrire même si c\'est complet ».';
      break;
    }
    $d['evenement'] = (string)$evt['id']; $d['evenement_titre'] = $evt['titre'] . ' · ' . $evt['date'];
    $did = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $f = MANAT_DATA . "/demandes/$did.json";
    manat_ecrire($f, $d);
    manat_generer($c0);   // places restantes de l'agenda
    $msg[] = $d['nom'] . ' est inscrit(e) : ' . $d['evenement_titre'] . '.';
    if (manat_wallet()) {
      if ($d['email'] === '') $msg[] = 'Pas d\'e-mail : pas de billet Wallet (il faut l\'e-mail du client pour le créer).';
      elseif (!manat_wallet_horaire($evt)) $msg[] = 'Pas de billet Wallet : cet atelier n\'a pas de date et heure précises dans l\'agenda.';
      else {
        [$lien, $pb] = manat_wallet_billet($did, $d, $evt);
        if ($lien) {
          $d['billet'] = $lien;
          if (!empty($_POST['p_mail'])) { manat_wallet_mail($c0, $d, $evt, $lien); $msg[] = 'Billet Wallet envoyé par e-mail à ' . $d['email'] . '. Vous pouvez aussi copier son lien (« voir le billet ») pour l\'envoyer par SMS ou WhatsApp.'; }
          else $msg[] = 'Billet Wallet créé, sans e-mail : copiez son lien (« voir le billet ») pour l\'envoyer par SMS ou WhatsApp.';
        } else { $d['billet_erreur'] = $pb; $err[] = "Billet Wallet : $pb."; }
        manat_ecrire($f, $d);
      }
    }
    break;

  /* ----- Billets Wallet & Cie ----- */
  case 'demande_billet':
    $f = MANAT_DATA . "/demandes/$id.json";
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id) || !is_file($f)) { $err[] = 'Demande introuvable.'; break; }
    $d = json_decode((string)file_get_contents($f), true);
    $evt = manat_evenement(manat_charger(), (string)($d['evenement'] ?? ''));
    if (!$evt) { $err[] = 'Cet atelier n\'est plus dans l\'agenda : impossible de faire le billet.'; break; }
    [$lien, $pb] = manat_wallet_billet($id, $d, $evt);
    if ($lien) {
      $nouveau = empty($d['billet']);
      $d['billet'] = $lien; unset($d['billet_erreur']); manat_ecrire($f, $d);
      if ($nouveau) manat_wallet_mail(manat_charger(), $d, $evt, $lien);
      $msg[] = $nouveau ? 'Billet Wallet créé et envoyé par e-mail à ' . $d['email'] . '.' : 'Billet Wallet mis à jour (date, heure, lieu de l\'agenda).';
    } else { $d['billet_erreur'] = $pb; manat_ecrire($f, $d); $err[] = "Billet Wallet : $pb."; }
    break;
  case 'wallet_reglages':
    $w = manat_lire('wallet');
    if (!empty($_POST['wallet_couper'])) { manat_ecrire(MANAT_DATA . '/wallet.json', []); $msg[] = 'Billets Wallet arrêtés.'; break; }
    $code = strtolower(propre($_POST['wallet_code'] ?? '', 16)); $cle = propre($_POST['wallet_cle'] ?? '', 100);
    if (!preg_match('/^[a-z0-9]{6,16}$/', $code)) { $err[] = 'Le code de la carte ne semble pas bon (lettres minuscules et chiffres, comme « a1b2c3d4e5 »).'; break; }
    if ($cle !== '' && !preg_match('/^wcp_[A-Za-z0-9]{20,80}$/', $cle)) { $err[] = 'La clé du site commence par « wcp_ » : copiez-la en entier depuis Wallet & Cie.'; break; }
    $w = ['code' => $code, 'cle' => $cle !== '' ? $cle : (string)($w['cle'] ?? '')];
    manat_ecrire(MANAT_DATA . '/wallet.json', $w);
    /* Vérification : la clé et le code sont acceptés si une réservation inconnue répond « introuvable » avec la bonne carte */
    [$st, $rep] = manat_wallet_api('GET', '/verification-manat');
    $msg[] = match (true) {
      $st === 404 && ($rep['error']['code'] ?? '') === 'ticket_not_found' => 'C\'est relié ! Les billets partiront tout seuls à chaque inscription.',
      $st === 404 => 'Réglages enregistrés, mais Wallet & Cie ne trouve pas de carte Billet avec ce code : vérifiez-le.',
      $st === 401 => 'Réglages enregistrés, mais Wallet & Cie refuse la clé : recopiez-la, ou créez-en une nouvelle.',
      $st === 0 => 'Réglages enregistrés, mais Wallet & Cie ne répond pas pour le moment.',
      default => "Réglages enregistrés (réponse de Wallet & Cie : $st).",
    };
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
