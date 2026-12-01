<?php
/* Formulaire public MaNat (servi sur /envoyer) : demandes de devis et inscriptions à l'agenda.
   Les demandes sont enregistrées dans /var/lib/manat/demandes et visibles dans le back-office.
   Une copie part par e-mail si le serveur sait envoyer des e-mails (fonction mail). */
declare(strict_types=1);
require __DIR__ . '/render.php';
require __DIR__ . '/wallet.php';
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');

$c = manat_charger();
function champ_txt(string $k, int $max): string {
  $v = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
  $v = preg_replace('/[^\P{C}\n]/u', '', str_replace("\r", '', $v)) ?? '';
  return mb_substr(trim($v), 0, $max);
}
function reponse(array $c, string $titre, string $html, int $code = 200): never {
  http_response_code($code);
  echo manat_debut($c, '', $titre . ' · MaNat', '', 'images/palettes-et-vase.jpg')
     . '<section class="bloc etroit" style="text-align:center;min-height:50vh"><h1>' . h($titre) . '</h1>' . $html
     . '<p class="centre"><a class="btn btn-contour" href="./">Retour à l\'accueil</a></p></section>' . manat_fin($c);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /'); exit; }

/* Anti-robots : champ piège rempli = on fait semblant que tout va bien */
if (champ_txt('site_web', 200) !== '') reponse($c, 'Merci', paras($c['devis']['merci']));

/* Limite : 6 envois par heure et par adresse IP */
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'manat');
$lf = MANAT_DATA . '/limites/' . substr($ip, 0, 24) . '.json';
$hist = array_filter(is_file($lf) ? (array)json_decode((string)file_get_contents($lf), true) : [], fn($t) => is_int($t) && $t > time() - 3600);
if (count($hist) >= 6) reponse($c, 'Un instant', '<p>Vous avez envoyé plusieurs demandes en peu de temps. Merci de réessayer un peu plus tard, ou de m\'appeler.</p>', 429);

$type = champ_txt('type', 20);
$d = ['type' => $type, 'date_envoi' => date('Y-m-d H:i'), 'statut' => 'nouvelle',
      'nom' => champ_txt('nom', 120), 'email' => champ_txt('email', 120), 'telephone' => champ_txt('telephone', 30),
      'message' => champ_txt('message', 3000), 'personnes' => max(1, min(500, (int)champ_txt('personnes', 4)))];
$erreurs = [];
if ($d['nom'] === '') $erreurs[] = 'votre nom';
if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $erreurs[] = 'une adresse e-mail valide';

$paiement = '';
if ($type === 'inscription') {
  if (!page_active($c, 'agenda')) reponse($c, 'Page indisponible', '<p>Les inscriptions en ligne ne sont pas ouvertes pour le moment.</p>', 404);
  $evt = null;
  foreach ($c['agenda']['liste'] as $e) if ((string)$e['id'] === champ_txt('evenement', 40)) $evt = $e;
  if (!$evt) reponse($c, 'Date introuvable', '<p>Cette date n\'est plus proposée. <a href="agenda.html">Voir l\'agenda</a></p>', 404);
  $reste = manat_places_restantes($evt);
  if ($reste !== null && $d['personnes'] > $reste)
    reponse($c, 'Plus assez de places', '<p>' . ($reste === 0 ? 'Cette date est complète.' : 'Il ne reste que ' . $reste . ' place(s) pour cette date.') . ' <a href="agenda.html">Retour à l\'agenda</a></p>', 409);
  $d['evenement'] = (string)$evt['id']; $d['evenement_titre'] = $evt['titre'] . ' · ' . $evt['date'];
  $paiement = lien_sur($evt['paiement'] ?? '');
} elseif ($type === 'devis') {
  if (!page_active($c, 'devis')) reponse($c, 'Page indisponible', '<p>Merci de me contacter par téléphone ou par e-mail.</p>', 404);
  foreach (['profil' => 40, 'occasion' => 80, 'formule' => 120, 'lieu' => 80, 'date' => 80, 'entreprise' => 120] as $k => $m) $d[$k] = champ_txt($k, $m);
} else {
  header('Location: /'); exit;
}
if ($erreurs) reponse($c, 'Il manque une information', '<p>Merci d\'indiquer ' . h(implode(' et ', $erreurs)) . '. Revenez en arrière pour compléter le formulaire, rien n\'est perdu.</p>', 422);

$hist[] = time(); file_put_contents($lf, json_encode(array_values($hist)));
$did = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
manat_ecrire(MANAT_DATA . "/demandes/$did.json", $d);
if ($type === 'inscription') manat_generer($c);   // met à jour les places restantes

/* Billet Wallet & Cie pour le téléphone du client (si les billets sont activés et l'atelier a une date précise) */
$billet = null;
if ($type === 'inscription' && manat_wallet() && manat_wallet_horaire($evt)) {
  [$billet, $pb] = manat_wallet_billet($did, $d, $evt);
  if ($billet) { $d['billet'] = $billet; manat_wallet_mail($c, $d, $evt, $billet); } else $d['billet_erreur'] = $pb;
  manat_ecrire(MANAT_DATA . "/demandes/$did.json", $d);
}

/* Copie par e-mail à Nathalie (si le serveur peut envoyer des e-mails) */
$dest = trim($c['contact']['email']);
if ($dest !== '' && function_exists('mail')) {
  $lib = ['profil' => 'Profil', 'occasion' => 'Occasion', 'formule' => 'Formule', 'personnes' => 'Personnes', 'date' => 'Date souhaitée', 'lieu' => 'Lieu',
          'evenement_titre' => 'Date choisie', 'nom' => 'Nom', 'entreprise' => 'Entreprise', 'email' => 'E-mail', 'telephone' => 'Téléphone', 'message' => 'Message'];
  $corps = '';
  foreach ($lib as $k => $l) if (isset($d[$k]) && (string)$d[$k] !== '') $corps .= "$l : {$d[$k]}\n";
  $corps .= "\nÀ retrouver dans votre espace : /admin\n";
  $sujet = $type === 'devis' ? 'Nouvelle demande de devis' : 'Nouvelle inscription : ' . $d['evenement_titre'];
  $hote = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
  @mail($dest, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $corps,
    "From: Site MaNat <site@$hote>\r\nReply-To: {$d['email']}\r\nContent-Type: text/plain; charset=UTF-8");
}

$html = paras($c['devis']['merci']);
if ($billet) $html .= '<p>Votre billet est prêt : ajoutez-le à votre téléphone. Il s\'affichera le jour de l\'atelier et vous recevrez un rappel la veille.</p>'
  . '<p><a class="btn" href="' . h($billet) . '">Ajouter mon billet au téléphone</a></p>';
if ($paiement !== '') $html .= '<p>Pour confirmer votre place, vous pouvez régler l\'acompte en ligne :</p><p><a class="btn" href="' . h($paiement) . '" target="_blank" rel="noopener">Payer l\'acompte</a></p>';
reponse($c, 'Merci ' . $d['nom'] . ' !', $html);
