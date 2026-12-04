<?php
/* MaNat : contenu du site (JSON) et génération des pages publiques.
   Utilisé par le back-office et par le formulaire public (envoyer.php).
   En ligne de commande, « php render.php --init » crée le contenu de départ ou régénère les pages. */
declare(strict_types=1);

// Données (textes, demandes, bons…) hors de la partie publique :
// le dossier « manat-donnees » à côté du dossier du site s'il existe, sinon /var/lib/manat (VPS).
// Sur l'hébergement OVH : ~/manat-donnees, à côté de ~/www.
define('MANAT_DATA', getenv('MANAT_DATA') ?: (is_dir(dirname(__DIR__, 2) . '/manat-donnees') ? dirname(__DIR__, 2) . '/manat-donnees' : '/var/lib/manat'));
if (!is_dir(MANAT_DATA . '/demandes')) foreach (['sauvegardes', 'demandes', 'limites'] as $d) @mkdir(MANAT_DATA . "/$d", 0750, true);
define('MANAT_WEB', dirname(__DIR__));
const MANAT_PHOTOS = [
  'logo-manat'       => ['Logo', 'png', 600],
  'palettes-et-vase' => ['Accueil : grande photo du haut', 'jpg', 1600],
  'nathalie-tablier' => ['Accueil : photo « À propos »', 'jpg', 1400],
  'atelier-1'        => ['Accueil : galerie, photo 1', 'jpg', 1400],
  'atelier-2'        => ['Accueil : galerie, photo 2', 'jpg', 1400],
  'atelier-3'        => ['Accueil : galerie, photo 3 (facultative)', 'jpg', 1400],
  'atelier-4'        => ['Accueil : galerie, photo 4 (facultative)', 'jpg', 1400],
  'pa-1'             => ['Particuliers : photo du haut', 'jpg', 1600],
  'pa-2'             => ['Particuliers : photo « Les bienfaits »', 'jpg', 1400],
  'pa-3'             => ['Particuliers : photo « Pour quels évènements »', 'jpg', 1400],
  'pa-4'             => ['Particuliers : photo « Où et comment »', 'jpg', 1400],
  'ep-1'             => ['Entreprises : photo du haut', 'jpg', 1600],
  'ep-2'             => ['Entreprises : photo « Les bienfaits »', 'jpg', 1400],
  'ep-3'             => ['Entreprises : photo « Pour quels évènements »', 'jpg', 1400],
  'ep-4'             => ['Entreprises : photo « Où et comment »', 'jpg', 1400],
];
/* Pages publiques : clé => [fichier, libellé du menu]. L'accueil est toujours affiché. */
const MANAT_PAGES = [
  'accueil'   => ['index.html', 'Accueil'],
  'pa'        => ['particuliers.html', 'Particuliers'],
  'ep'        => ['entreprises.html', 'Entreprises'],
  'agenda'    => ['agenda.html', 'Agenda'],
  'cadeaux'   => ['bons-cadeaux.html', 'Bons cadeaux'],
  'galerie'   => ['galerie.html', 'Galerie'],
  'plaquette' => ['plaquette.html', 'Plaquette'],
  'devis'     => ['devis.html', 'Demander un devis'],
  'mentions'  => ['mentions-legales.html', 'Mentions légales'],
];
/* Mentions légales : informations obligatoires que seule Nathalie peut donner (vides au départ, signalées dans le back-office) */
const MANAT_MENTIONS_REQUIS = ['nom' => 'Nom et prénom', 'statut' => 'Statut', 'adresse' => 'Adresse', 'siret' => 'Numéro SIRET', 'directeur' => 'Directrice de la publication'];
/* Listes de blocs : section => clé de la liste */
/* Pages « Particuliers » (pa) et « Entreprises » (ep) : mêmes 7 blocs de texte et 4 photos */
const MANAT_OFFRES = ['pa' => 'Particuliers', 'ep' => 'Entreprises'];
const MANAT_BLOCS = ['entete', 'formules', 'bienfaits', 'evenements', 'ou', 'faq', 'contact'];
/* Textes de départ de l'ancienne page commune, pour les distinguer d'un texte modifié */
const MANAT_ANCIEN = ['titre' => 'Des ateliers céramique pour vos équipes et vos proches', 'lien_accueil' => 'Découvrir les formules entreprises et particuliers'];
const MANAT_ENTETE = [
  'pa' => ['titre' => 'Des ateliers céramique pour vos proches', 'lien_accueil' => 'Ateliers pour les particuliers'],
  'ep' => ['titre' => 'Des ateliers céramique pour vos équipes', 'lien_accueil' => 'Ateliers pour les entreprises']];
const MANAT_LISTES = ['pourqui' => 'cartes', 'ateliers' => 'cartes', 'deroule' => 'etapes', 'avis' => 'liste',
  'ep_formules' => 'cartes', 'ep_bienfaits' => 'liste', 'ep_faq' => 'liste',
  'pa_formules' => 'cartes', 'pa_bienfaits' => 'liste', 'pa_faq' => 'liste', 'agenda' => 'liste', 'cadeaux' => 'offres'];

function manat_defaut(string $dates = 'dates à venir'): array {
  $d = manat_defaut_base($dates);
  // la page Particuliers part des mêmes textes que la page Entreprises
  foreach (MANAT_BLOCS as $b) $d["pa_$b"] = $d["ep_$b"];
  foreach (MANAT_ENTETE as $k => $v) $d["{$k}_entete"] = array_replace($d["{$k}_entete"], $v);
  return $d;
}
function manat_defaut_base(string $dates): array {
  return [
    'site' => ['titre' => 'MaNat, Terre et liens · Ateliers céramique à Honfleur et Deauville',
               'description' => 'Ateliers de peinture sur céramique artisanale entre proches ou en équipe, à Honfleur, à Deauville ou chez vous. Devis sur demande.'],
    'hero' => ['titre' => 'Un moment de créativité, de détente et de liens autour de la céramique',
               'texte' => 'Ateliers de peinture sur céramique artisanale pour vos moments entre proches ou avec vos équipes, à Honfleur, à Deauville ou directement chez vous.',
               'bouton' => 'Demander un devis'],
    'pourqui' => ['titre' => 'Pour qui ?', 'cartes' => [
      ['titre' => 'Particuliers', 'texte' => 'Anniversaire, EVJF, mariage… Peignez votre pièce, repartez avec un souvenir unique et partagez un vrai moment de complicité.'],
      ['titre' => 'Entreprises', 'texte' => "Teambuilding, inauguration, séminaire, journée QVT. Un format ludique et accessible à tous, qui favorise l'engagement et la communication."],
    ]],
    'ateliers' => ['titre' => 'Mes ateliers', 'cartes' => [
      ['titre' => 'Atelier de décor sur céramique', 'prix' => '', 'texte' => 'Personnalisez une création originale et artisanale MaNat, seul(e) ou en équipe, dans mon lieu à Honfleur ou Deauville, ou chez vous.', 'mention' => ''],
      ['titre' => 'Œuvre collective', 'prix' => '', 'texte' => 'Décorez ensemble un grand vase réalisé par mes soins, aux couleurs de votre entreprise ou de votre événement. Il reste ensuite chez vous, symbole de votre moment partagé.', 'mention' => ''],
      ['titre' => 'Journée bien-être QVT', 'prix' => '245 € / personne · 15 max', 'texte' => "4 ateliers sensoriels avec Agathe Vastel Paris, docteur en pharmacie : cohérence cardiaque, olfaction aromatique, sculpture d'un galet relaxant, puis décor collectif d'un vase. Chaque participant repart avec sa signature olfactive et son galet ; l'entreprise garde une œuvre collective.", 'mention' => ''],
      ['titre' => 'Échappées (ré)créatives', 'prix' => '', 'texte' => "Séjours 100 % féminins pour s'amuser, créer et découvrir : poterie et céramique, théâtre, écriture créative, balades et dégustations.", 'mention' => 'Prochain séjour : ' . $dates],
    ]],
    'deroule' => ['titre' => 'Comment ça se passe ?', 'etapes' => [
      ['gras' => 'Vous me contactez.', 'texte' => 'On échange sur votre envie, votre groupe, votre date.'],
      ['gras' => 'Je vous envoie un devis sur mesure.', 'texte' => ''],
      ['gras' => "L'atelier a lieu", 'texte' => 'à Honfleur, à Deauville ou dans vos locaux.'],
      ['gras' => 'Vous repartez avec votre création', 'texte' => 'ou, pour une entreprise, avec votre œuvre collective.'],
    ]],
    'apropos' => ['titre' => 'À propos',
      'texte' => "Je suis Nathalie, animatrice événementielle et céramiste. Forte de plus de 15 ans d'animation de séminaires, j'accompagne vos événements à travers une activité ludique et accessible à tous.\n\nPas besoin de savoir dessiner : juste l'envie de s'amuser et de se retrouver.",
      'citation' => "Avant que les enfants parlent, ils chantent, avant qu'ils écrivent, ils peignent, avant qu'ils se tiennent debout, ils dansent. L'art est la base de l'expression humaine."],
    'avis' => ['titre' => "Ils m'ont fait confiance", 'liste' => []],
    'contact' => ['titre' => 'Parlons de votre projet', 'texte' => 'Devis sur demande, réponse rapide.',
      'telephone' => '06 42 55 83 79', 'email' => 'manat.poterie@gmail.com', 'instagram' => 'manat.poterie',
      'zones' => 'Honfleur · Deauville · ou dans vos locaux'],
    /* Page « Entreprises et particuliers » : textes de départ, à compléter par Nathalie */
    'ep_entete' => ['titre' => 'Des ateliers céramique pour vos équipes et vos proches',
      'texte' => "Un moment de créativité, de détente et de liens, en équipe ou entre proches. Je m'occupe de tout : le matériel, les pièces en céramique et l'animation.\n\nPas besoin de savoir dessiner : juste l'envie de s'amuser et de se retrouver.",
      'lien_accueil' => 'Découvrir les formules entreprises et particuliers',
      'description' => 'Ateliers de peinture sur céramique pour entreprises (teambuilding, séminaire, QVT) et particuliers (anniversaire, EVJF, mariage), à Honfleur, Deauville ou chez vous.'],
    'ep_formules' => ['titre' => 'Les formules', 'texte' => '', 'cartes' => [
      ['titre' => 'Atelier de décor sur céramique', 'prix' => '', 'texte' => 'Chacun personnalise une création originale et artisanale MaNat, et repart avec.'],
      ['titre' => 'Œuvre collective', 'prix' => '', 'texte' => 'Ensemble, vous décorez un grand vase réalisé par mes soins, aux couleurs de votre entreprise ou de votre événement. Il reste ensuite chez vous.'],
      ['titre' => 'Journée bien-être QVT', 'prix' => '245 € / personne · 15 max', 'texte' => "4 ateliers sensoriels avec Agathe Vastel Paris, docteur en pharmacie : cohérence cardiaque, olfaction aromatique, sculpture d'un galet relaxant, puis décor collectif d'un vase."],
    ]],
    'ep_bienfaits' => ['titre' => 'Les bienfaits', 'texte' => '', 'liste' => [
      ['titre' => 'Créativité', 'texte' => "Chacun s'exprime librement, sans pression ni compétition."],
      ['titre' => 'Détente', 'texte' => 'Un moment calme, les mains occupées et l’esprit libre.'],
      ['titre' => 'Liens', 'texte' => 'On échange, on rit, on crée ensemble : idéal pour souder une équipe ou un groupe d’amis.'],
    ]],
    'ep_evenements' => ['titre' => 'Pour quels évènements ?',
      'texte' => "Entreprises : teambuilding, séminaire, inauguration, journée QVT.\n\nParticuliers : anniversaire, EVJF, mariage, ou simplement un moment entre proches."],
    'ep_ou' => ['titre' => 'Où et comment ?',
      'texte' => "À Honfleur, à Deauville, ou directement dans vos locaux ou chez vous.\n\nVous me contactez, on échange sur votre envie, votre groupe et votre date, puis je vous envoie un devis sur mesure."],
    'ep_faq' => ['titre' => 'Questions fréquentes', 'liste' => [
      ['question' => 'Faut-il savoir dessiner ?', 'reponse' => "Non, pas du tout. L'atelier est accessible à tous, il suffit d'avoir envie de s'amuser."],
      ['question' => 'Où ont lieu les ateliers ?', 'reponse' => 'À Honfleur, à Deauville, ou directement dans vos locaux ou chez vous.'],
      ['question' => 'Repart-on avec sa création ?', 'reponse' => 'Oui. Pour une entreprise, l’œuvre collective reste dans vos locaux.'],
    ]],
    'ep_contact' => ['titre' => 'Parlons de votre projet', 'texte' => 'Devis sur demande, réponse rapide.', 'bouton' => 'Demander un devis'],
    /* Pages affichées (interrupteurs du back-office) */
    'pages' => ['pa' => true, 'ep' => true, 'agenda' => false, 'cadeaux' => false, 'galerie' => false, 'plaquette' => true, 'devis' => true],
    'avis_google' => ['lien' => '', 'bouton' => 'Laisser un avis Google'],
    'agenda' => ['titre' => 'Prochains ateliers et séjours',
      'texte' => "Inscrivez-vous en quelques clics. Je vous recontacte pour confirmer votre place.", 'liste' => []],
    'cadeaux' => ['titre' => 'Offrez un atelier céramique',
      'texte' => "Un cadeau original et créatif : un moment de détente et de création, et une pièce unique à rapporter chez soi.",
      'comment' => "1. Choisissez un bon et réglez-le en ligne.\n2. Je vous envoie le bon cadeau par e-mail, prêt à imprimer ou à transférer.\n3. La personne choisit sa date en me contactant.",
      'validite' => '12', 'offres' => []],
    'galerie' => ['titre' => 'Les créations des participants',
      'texte' => "Quelques pièces décorées lors des ateliers. Chacune est unique, comme le moment partagé."],
    'devis' => ['titre' => 'Demander un devis',
      'texte' => "Quelques questions pour préparer une proposition adaptée à votre projet. Je vous réponds rapidement.",
      'occasions' => "Teambuilding\nSéminaire\nJournée QVT\nInauguration\nAnniversaire\nEVJF\nMariage\nAutre",
      'lieux' => "À Honfleur\nÀ Deauville\nDans vos locaux ou chez vous\nÀ définir ensemble",
      'merci' => "Merci, votre demande est bien envoyée. Je vous réponds très vite."],
    'mentions' => ['v' => 2, 'titre' => 'Mentions légales',
      'nom' => 'Nathalie GUERIN (EI)', 'nom_commercial' => 'MaNat Terre et Liens', 'statut' => 'Entreprise individuelle', 'adresse' => '',
      'siret' => '920 906 567 00010', 'tva' => 'TVA non applicable, article 293 B du CGI', 'directeur' => 'Nathalie GUERIN',
      'hebergeur' => "OVH SAS, 2 rue Kellermann, BP 80157, 59100 Roubaix, France\nRCS Lille Métropole 424 761 419, au capital de 50 000 000 euros\nSite : www.ovhcloud.com",
      'propriete' => "Les textes, photographies, logo et créations présents sur ce site sont la propriété de MaNat, sauf mention contraire. Toute reproduction sans autorisation écrite est interdite.",
      'donnees' => "Les informations transmises via le formulaire de contact servent uniquement à répondre à votre demande. Elles ne sont ni vendues ni cédées. Vous pouvez demander leur accès, rectification ou suppression à manat.poterie@gmail.com.",
      'cookies' => "Ce site n'utilise pas de cookies de mesure d'audience ou publicitaires.",
      'autres' => ''],
    'plaquette' => ['titre' => 'Ateliers céramique pour les entreprises',
      'accroche' => "Teambuilding, séminaire, journée QVT : un moment de créativité, de détente et de liens pour vos équipes."],
  ];
}

function manat_charger(): array {
  $f = MANAT_DATA . '/content.json';
  $c = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  if (!is_array($c)) $c = manat_defaut();
  // ancienne page commune « Entreprises et particuliers » : ses textes servent de départ aux deux pages
  if (isset($c['ep_entete']) && !isset($c['pa_entete'])) {
    foreach (MANAT_BLOCS as $b) if (isset($c["ep_$b"])) $c["pa_$b"] = $c["ep_$b"];
    foreach (MANAT_ENTETE as $k => $v) foreach ($v as $ch => $t)
      if (($c["{$k}_entete"][$ch] ?? null) === MANAT_ANCIEN[$ch]) $c["{$k}_entete"][$ch] = $t;
    if (isset($c['pages']['ep'])) $c['pages']['pa'] = $c['pages']['ep'];
  }
  // mentions légales de la première version (modèle vide) : remplacées par les informations de Nathalie
  if (isset($c['mentions']) && (int)($c['mentions']['v'] ?? 0) < 2) unset($c['mentions']);
  $r = array_replace_recursive(manat_defaut(), $c);
  foreach (MANAT_LISTES as $sec => $l)
    if (isset($c[$sec][$l]) && is_array($c[$sec][$l])) $r[$sec][$l] = array_values($c[$sec][$l]);
  return $r;
}

function manat_ecrire(string $f, $data): void {
  file_put_contents($f . '.tmp', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
  rename($f . '.tmp', $f);
}
function manat_lire(string $nom): array {
  $f = MANAT_DATA . "/$nom.json";
  $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  return is_array($d) ? $d : [];
}

function manat_sauver(array $c): void {
  $f = MANAT_DATA . '/content.json';
  if (is_file($f)) {
    copy($f, MANAT_DATA . '/sauvegardes/' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4) . '.json');
    $old = glob(MANAT_DATA . '/sauvegardes/*.json'); sort($old);
    foreach (array_slice($old, 0, max(0, count($old) - 30)) as $o) unlink($o);
  }
  manat_ecrire($f, $c);
  manat_generer($c);
}

/* Demandes reçues (devis et inscriptions), un fichier par demande */
function manat_demandes(): array {
  $out = [];
  foreach (glob(MANAT_DATA . '/demandes/*.json') ?: [] as $f) {
    $d = json_decode((string)file_get_contents($f), true);
    if (is_array($d)) { $d['_id'] = basename($f, '.json'); $out[] = $d; }
  }
  usort($out, fn($a, $b) => strcmp($b['_id'], $a['_id']));
  return $out;
}
function manat_inscrits(string $evt): int {
  $n = 0;
  foreach (manat_demandes() as $d)
    if (($d['type'] ?? '') === 'inscription' && ($d['evenement'] ?? '') === $evt && ($d['statut'] ?? '') !== 'annulee') $n += max(1, (int)($d['personnes'] ?? 1));
  return $n;
}
function manat_places_restantes(array $e): ?int {
  $tot = (int)($e['places'] ?? 0);
  return $tot > 0 ? max(0, $tot - manat_inscrits((string)$e['id'])) : null;
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function paras(string $s, string $cls = ''): string {
  $out = '';
  foreach (preg_split('/\n\s*\n/', trim($s)) as $p) if (trim($p) !== '') $out .= '<p' . ($cls ? " class=\"$cls\"" : '') . '>' . nl2br(h(trim($p)), false) . '</p>';
  return $out;
}
function lignes(string $s): array { return array_values(array_filter(array_map('trim', explode("\n", $s)), fn($l) => $l !== '')); }
function tel_lien(string $t): string { $d = preg_replace('/\D/', '', $t); return str_starts_with($d, '0') ? '+33' . substr($d, 1) : '+' . $d; }
function lien_sur(string $u): string { return preg_match('#^https://[^\s"<>]+$#i', trim($u)) ? trim($u) : ''; }
function photo(string $n): ?string {
  [, $ext] = MANAT_PHOTOS[$n]; $f = MANAT_WEB . "/images/$n.$ext";
  return is_file($f) ? "images/$n.$ext?v=" . filemtime($f) : null;
}
function page_active(array $c, string $k): bool { return $k === 'accueil' || $k === 'mentions' || !empty($c['pages'][$k]); }
function lien_devis(array $c): string { return page_active($c, 'devis') ? MANAT_PAGES['devis'][0] : 'index.html#contact'; }

function manat_css(): string { return <<<'CSS'
html{scroll-behavior:smooth}body{margin:0;background:#fff}
.manat{--sauge:#5f8f86;--sauge-clair:#e6eeeb;--terra:#c77b58;--terra-fonce:#a85f3f;--beige:#f6efe9;--texte:#5a3e36;font-family:"Helvetica Neue",Arial,sans-serif;color:var(--texte);line-height:1.65;font-size:17px}
.manat *{box-sizing:border-box}
.manat h1,.manat h2,.manat h3{font-family:Georgia,"Times New Roman",serif;font-weight:400;color:var(--terra);line-height:1.2;margin:0 0 .6em}
.manat h1{font-size:clamp(1.9rem,6vw,3rem)}
.manat h2{font-size:clamp(1.6rem,4.5vw,2.2rem);text-align:center}
.manat h3{font-size:1.3rem;color:var(--sauge)}
.manat p{margin:0 0 1em}
.manat img{width:100%;height:auto;display:block;border-radius:28px;object-fit:cover}
.manat .bloc{max-width:1050px;margin:0 auto;padding:56px 20px}
.manat .fond{background:var(--beige)}
.manat .fond-sauge{background:var(--sauge-clair)}
.manat .btn{display:inline-block;background:var(--terra);color:#fff!important;text-decoration:none;padding:14px 26px;border-radius:40px;font-weight:600;margin:6px 8px 6px 0;border:0;font-size:17px;font-family:inherit;cursor:pointer}
.manat .btn:hover{background:var(--terra-fonce)}
.manat .btn-contour{background:transparent;color:var(--terra)!important;border:2px solid var(--terra)}
.manat .btn-contour:hover{background:var(--terra);color:#fff!important}
.manat .hero{display:grid;gap:28px;align-items:center}
.manat .logo{max-width:220px;border-radius:0;margin-bottom:20px}
.manat .grille{display:grid;gap:22px}
.manat .carte{background:#fff;border-radius:24px;padding:26px;box-shadow:0 2px 14px rgba(90,62,54,.08)}
.manat .prix{display:inline-block;background:var(--terra);color:#fff;border-radius:20px;padding:3px 14px;font-size:.9rem;margin-bottom:10px}
.manat .etapes{counter-reset:e;list-style:none;padding:0;margin:0;display:grid;gap:18px}
.manat .etapes li{counter-increment:e;position:relative;padding-left:58px;min-height:42px}
.manat .etapes li::before{content:counter(e);position:absolute;left:0;top:0;width:42px;height:42px;border-radius:50%;background:var(--sauge);color:#fff;font-family:Georgia,serif;font-size:1.3rem;display:flex;align-items:center;justify-content:center}
.manat .citation{font-style:italic;color:var(--sauge);border-left:4px solid var(--terra);padding-left:16px;margin-top:20px}
.manat .contact{background:var(--terra);color:#fff;text-align:center}
.manat .contact h2{color:#fff}
.manat .contact a{color:#fff;font-weight:600}
.manat .contact .btn{background:#fff;color:var(--terra-fonce)!important}
.manat .contact .btn:hover{background:var(--beige)}
.manat .mini{font-size:.9rem;opacity:.85}
.manat .centre{text-align:center;margin:28px 0 0}
.manat .menu{position:sticky;top:0;z-index:10;background:rgba(255,255,255,.97);box-shadow:0 1px 10px rgba(90,62,54,.08)}
.manat .menu-in{max-width:1050px;margin:0 auto;padding:8px 20px;display:flex;align-items:center;gap:16px}
.manat .menu-logo img{width:96px;border-radius:0}
.manat .menu ul{list-style:none;margin:0 0 0 auto;padding:4px 0;display:flex;gap:4px 18px;overflow-x:auto;white-space:nowrap;align-items:center}
.manat .menu a{color:var(--texte);text-decoration:none;font-size:15px;display:inline-block;padding:8px 0}
.manat .menu a[aria-current]{color:var(--terra-fonce);font-weight:700}
.manat .menu .menu-devis{background:var(--terra);color:#fff;border-radius:30px;padding:8px 16px}
.manat .menu .menu-devis[aria-current]{color:#fff}
@media(max-width:700px){.manat .menu-in{flex-direction:column;align-items:stretch;gap:0;padding:6px 12px}.manat .menu-logo{display:none}.manat .menu ul{margin:0}}
.manat .bienfaits{list-style:none;padding:0;margin:0;display:grid;gap:14px}
.manat .bienfaits h3{margin-bottom:.2em}
.manat .faq details{background:#fff;border-radius:18px;padding:16px 20px;margin:0 0 12px;box-shadow:0 2px 14px rgba(90,62,54,.08)}
.manat .faq summary{cursor:pointer;font-weight:600;color:var(--terra-fonce)}
.manat .faq details p{margin:.6em 0 0}
.manat .faq,.manat .etroit{max-width:760px;margin:0 auto}
.manat .evt{display:grid;gap:6px 24px}
.manat .evt .quand{font-weight:700;color:var(--terra-fonce)}
.manat .places{display:inline-block;border-radius:20px;padding:3px 12px;font-size:.9rem;background:var(--sauge-clair);color:#2f5d55;font-weight:600}
.manat .places.complet{background:#f3d9cd;color:#8a3a1d}
.manat form .champ{margin:0 0 16px}
.manat label{display:block;font-weight:600;margin-bottom:6px}
.manat input[type=text],.manat input[type=email],.manat input[type=tel],.manat input[type=number],.manat select,.manat textarea{width:100%;font:16px/1.5 inherit;font-family:inherit;padding:12px 14px;border:2px solid #e2d3c8;border-radius:14px;background:#fff;color:var(--texte)}
.manat input:focus-visible,.manat select:focus-visible,.manat textarea:focus-visible,.manat .btn:focus-visible,.manat a:focus-visible,.manat summary:focus-visible{outline:3px solid var(--sauge);outline-offset:2px}
.manat fieldset{border:0;padding:0;margin:0 0 18px}
.manat legend{font-weight:600;margin-bottom:8px;padding:0}
.manat .choix{display:flex;flex-wrap:wrap;gap:10px}
.manat .choix label{font-weight:400;margin:0;border:2px solid #e2d3c8;border-radius:30px;padding:10px 16px;cursor:pointer;background:#fff;display:flex;gap:8px;align-items:center;min-height:44px}
.manat .choix label:has(input:checked){border-color:var(--terra);background:#fbeee7}
.manat .deux-col{display:grid;gap:0 18px}
.manat .piege{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.manat .aide{font-size:.9rem;opacity:.8}
.manat .galerie{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:16px}
.manat .galerie figure{margin:0}
.manat .galerie img{aspect-ratio:1;border-radius:20px}
.manat .galerie figcaption{font-size:.95rem;margin-top:6px;text-align:center}
.manat .pied{text-align:center;padding:22px 20px;font-size:.9rem}
.manat .pied a{color:var(--terra-fonce);margin:0 8px;display:inline-block;padding:6px 0}
.manat .legal a{color:var(--terra-fonce)}
@media(min-width:760px){.manat .hero{grid-template-columns:1.1fr 1fr}.manat .deux{grid-template-columns:1fr 1fr}.manat .apropos{grid-template-columns:1fr 1.2fr;align-items:center}.manat .deux-col{grid-template-columns:1fr 1fr}.manat .evt{grid-template-columns:1fr auto;align-items:center}}
CSS; }

/* En-tête commun : <head>, menu */
function manat_debut(array $c, string $page, string $titre, string $desc, string $image): string {
  $o = '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
     . '<title>' . h($titre) . '</title><meta name="description" content="' . h($desc) . '">'
     . '<meta property="og:title" content="' . h($titre) . '"><meta property="og:description" content="' . h($desc) . '">'
     . '<meta property="og:image" content="' . h($image) . '"><link rel="icon" href="images/logo-manat.png">'
     . '<style>' . manat_css() . '</style></head><body><div class="manat">';
  $liens = [];
  foreach (MANAT_PAGES as $k => [$f, $lib]) {
    if (!page_active($c, $k) || $k === 'plaquette' || $k === 'mentions') continue;
    $liens[] = '<li><a href="' . ($k === 'accueil' ? './' : $f) . '"' . ($k === 'devis' ? ' class="menu-devis"' : '') . ($k === $page ? ' aria-current="page"' : '') . '>' . h($lib) . '</a></li>';
  }
  $logo = ($s = photo('logo-manat')) ? '<a class="menu-logo" href="./"><img src="' . h($s) . '" alt="MaNat, accueil"></a>' : '';
  if (count($liens) > 1) $o .= '<nav class="menu" aria-label="Menu principal"><div class="menu-in">' . ($page !== 'accueil' ? $logo : '') . '<ul>' . implode('', $liens) . '</ul></div></nav>';
  return $o;
}
function manat_fin(array $c): string {
  $ct = $c['contact']; $mail = trim($ct['email']); $tel = trim($ct['telephone']);
  $o = '<footer class="pied">MaNat, Terre et liens';
  if ($tel !== '') $o .= ' · <a href="tel:' . h(tel_lien($tel)) . '">' . h($tel) . '</a>';
  if ($mail !== '') $o .= ' · <a href="mailto:' . h($mail) . '">' . h($mail) . '</a>';
  $o .= '<br>';
  if (page_active($c, 'plaquette')) $o .= '<a href="' . MANAT_PAGES['plaquette'][0] . '">Plaquette entreprises (PDF)</a>';
  if ($g = lien_sur($c['avis_google']['lien'])) $o .= '<a href="' . h($g) . '" target="_blank" rel="noopener">' . h($c['avis_google']['bouton']) . '</a>';
  $o .= '<a href="' . MANAT_PAGES['mentions'][0] . '">Mentions légales</a>';
  return $o . '</footer></div></body></html>';
}
/* Bloc « Contact » en bas des pages */
function manat_contact(array $c, string $titre, string $texte, string $bouton): string {
  $ct = $c['contact']; $tel = trim($ct['telephone']); $mail = trim($ct['email']); $insta = ltrim(trim($ct['instagram']), '@');
  $o = '<section class="contact" id="contact"><div class="bloc"><h2>' . h($titre) . '</h2>' . paras($texte) . '<p>';
  if (page_active($c, 'devis')) $o .= '<a class="btn" href="' . MANAT_PAGES['devis'][0] . '">' . h($bouton) . '</a>';
  elseif ($mail !== '') $o .= '<a class="btn" href="mailto:' . h($mail) . '?subject=' . rawurlencode('Demande de devis') . '">' . h($bouton) . '</a>';
  if ($tel !== '') $o .= '<a class="btn" href="tel:' . h(tel_lien($tel)) . '">Appeler le ' . h($tel) . '</a>';
  $o .= '</p><p>' . h($mail);
  if ($insta !== '') $o .= ' · Instagram : <a href="https://www.instagram.com/' . h(rawurlencode($insta)) . '" target="_blank" rel="noopener">@' . h($insta) . '</a>';
  $o .= '</p>';
  if (trim($ct['zones']) !== '') $o .= '<p class="mini">' . h($ct['zones']) . '</p>';
  return $o . '</div></section>';
}
function img_tag(string $n, string $alt, string $cls = ''): string {
  return ($s = photo($n)) ? '<img' . ($cls ? " class=\"$cls\"" : '') . ' src="' . h($s) . '" alt="' . h($alt) . '">' : '';
}
function deux(string $image, string $texte): string {
  return $image !== '' ? '<div class="grille apropos">' . $image . '<div>' . $texte . '</div></div>' : '<div class="etroit">' . $texte . '</div>';
}

/* ---------- Accueil ---------- */
function page_accueil(array $c): string {
  $tel = trim($c['contact']['telephone']);
  $o = manat_debut($c, 'accueil', $c['site']['titre'], $c['site']['description'], 'images/palettes-et-vase.jpg');
  $o .= '<section class="bloc hero"><div>' . img_tag('logo-manat', 'MaNat, Terre et liens - ateliers céramique', 'logo')
      . '<h1>' . h($c['hero']['titre']) . '</h1>' . paras($c['hero']['texte'])
      . '<a class="btn" href="' . (page_active($c, 'devis') ? MANAT_PAGES['devis'][0] : '#contact') . '">' . h($c['hero']['bouton']) . '</a>'
      . ($tel !== '' ? '<a class="btn btn-contour" href="tel:' . h(tel_lien($tel)) . '">' . h($tel) . '</a>' : '')
      . '</div>' . img_tag('palettes-et-vase', 'Atelier de peinture sur céramique MaNat') . '</section>';
  if ($c['pourqui']['cartes']) {
    $o .= '<section class="fond"><div class="bloc"><h2>' . h($c['pourqui']['titre']) . '</h2><div class="grille deux">';
    foreach ($c['pourqui']['cartes'] as $k) $o .= '<div class="carte"><h3>' . h($k['titre']) . '</h3>' . paras($k['texte']) . '</div>';
    $o .= '</div>';
    $bt = '';
    foreach (MANAT_OFFRES as $k => $lib)
      if (page_active($c, $k) && trim($c["{$k}_entete"]['lien_accueil']) !== '')
        $bt .= '<a class="btn" href="' . MANAT_PAGES[$k][0] . '">' . h($c["{$k}_entete"]['lien_accueil']) . '</a>';
    if ($bt !== '') $o .= '<p class="centre">' . $bt . '</p>';
    $o .= '</div></section>';
  }
  if ($c['ateliers']['cartes']) {
    $o .= '<section class="bloc"><h2>' . h($c['ateliers']['titre']) . '</h2><div class="grille deux">';
    foreach ($c['ateliers']['cartes'] as $k)
      $o .= '<div class="carte">' . ($k['prix'] !== '' ? '<span class="prix">' . h($k['prix']) . '</span>' : '') . '<h3>' . h($k['titre']) . '</h3>'
          . paras($k['texte']) . ($k['mention'] !== '' ? '<p><strong>' . h($k['mention']) . '</strong></p>' : '') . '</div>';
    $o .= '</div>';
    $btn = [];
    if (page_active($c, 'agenda') && $c['agenda']['liste']) $btn[] = '<a class="btn" href="' . MANAT_PAGES['agenda'][0] . '">Voir les prochaines dates</a>';
    if (page_active($c, 'cadeaux') && $c['cadeaux']['offres']) $btn[] = '<a class="btn btn-contour" href="' . MANAT_PAGES['cadeaux'][0] . '">Offrir un bon cadeau</a>';
    if ($btn) $o .= '<p class="centre">' . implode('', $btn) . '</p>';
    $o .= '</section>';
  }
  if ($c['deroule']['etapes']) {
    $o .= '<section class="fond-sauge"><div class="bloc"><h2>' . h($c['deroule']['titre']) . '</h2><ol class="etapes">';
    foreach ($c['deroule']['etapes'] as $e) $o .= '<li>' . ($e['gras'] !== '' ? '<strong>' . h($e['gras']) . '</strong> ' : '') . h($e['texte']) . '</li>';
    $o .= '</ol></div></section>';
  }
  $o .= '<section class="bloc grille apropos">' . img_tag('nathalie-tablier', 'Nathalie, animatrice événementielle et céramiste, en atelier')
      . '<div><h2 style="text-align:left">' . h($c['apropos']['titre']) . '</h2>' . paras($c['apropos']['texte'])
      . (trim($c['apropos']['citation']) !== '' ? '<p class="citation">« ' . h(trim($c['apropos']['citation'])) . ' »</p>' : '') . '</div></section>';
  $gal = array_filter(array_map(fn($n) => img_tag($n, 'Atelier céramique MaNat'), ['atelier-1', 'atelier-2', 'atelier-3', 'atelier-4']));
  if ($gal) {
    $o .= '<section class="bloc" style="padding-top:0"><div class="grille deux">' . implode('', $gal) . '</div>';
    if (page_active($c, 'galerie') && manat_lire('galerie')) $o .= '<p class="centre"><a class="btn btn-contour" href="' . MANAT_PAGES['galerie'][0] . '">Voir toutes les créations</a></p>';
    $o .= '</section>';
  }
  $g = lien_sur($c['avis_google']['lien']);
  if ($c['avis']['liste'] || $g) {
    $o .= '<section class="fond"><div class="bloc"><h2>' . h($c['avis']['titre']) . '</h2><div class="grille deux">';
    foreach ($c['avis']['liste'] as $a)
      $o .= '<div class="carte"><p>« ' . h($a['texte']) . ' »</p>' . ($a['auteur'] !== '' ? '<p><strong>' . h($a['auteur']) . '</strong></p>' : '') . '</div>';
    $o .= '</div>' . ($g ? '<p class="centre"><a class="btn btn-contour" href="' . h($g) . '" target="_blank" rel="noopener">' . h($c['avis_google']['bouton']) . '</a></p>' : '') . '</div></section>';
  }
  $o .= manat_contact($c, $c['contact']['titre'], $c['contact']['texte'], 'Demander un devis');
  return $o . manat_fin($c);
}

/* ---------- Pages Particuliers (pa) et Entreprises (ep) ---------- */
function page_offre(array $c, string $pg): string {
  $e = $c["{$pg}_entete"]; $tel = trim($c['contact']['telephone']);
  $o = manat_debut($c, $pg, $e['titre'] . ' · MaNat', $e['description'], "images/$pg-1.jpg");
  $o .= '<section class="bloc hero"><div><h1>' . h($e['titre']) . '</h1>' . paras($e['texte'])
      . '<a class="btn" href="' . h(lien_devis($c)) . '">' . h($c["{$pg}_contact"]['bouton']) . '</a>'
      . ($tel !== '' ? '<a class="btn btn-contour" href="tel:' . h(tel_lien($tel)) . '">' . h($tel) . '</a>' : '')
      . '</div>' . img_tag("$pg-1", 'Atelier céramique MaNat en groupe') . '</section>';
  $f = $c["{$pg}_formules"];
  if ($f['cartes'] || trim($f['texte']) !== '') {
    $o .= '<section class="fond"><div class="bloc"><h2>' . h($f['titre']) . '</h2>' . paras($f['texte']) . '<div class="grille deux">';
    foreach ($f['cartes'] as $k) $o .= '<div class="carte">' . ($k['prix'] !== '' ? '<span class="prix">' . h($k['prix']) . '</span>' : '') . '<h3>' . h($k['titre']) . '</h3>' . paras($k['texte']) . '</div>';
    $o .= '</div></div></section>';
  }
  $b = $c["{$pg}_bienfaits"];
  if ($b['liste'] || trim($b['texte']) !== '') {
    $t = '<h2 style="text-align:left">' . h($b['titre']) . '</h2>' . paras($b['texte']) . '<ul class="bienfaits">';
    foreach ($b['liste'] as $k) $t .= '<li>' . ($k['titre'] !== '' ? '<h3>' . h($k['titre']) . '</h3>' : '') . paras($k['texte']) . '</li>';
    $o .= '<section class="bloc">' . deux(img_tag("$pg-2", 'Les bienfaits d’un atelier céramique'), $t . '</ul>') . '</section>';
  }
  $v = $c["{$pg}_evenements"];
  if (trim($v['texte']) !== '') $o .= '<section class="fond-sauge"><div class="bloc">' . deux(img_tag("$pg-3", 'Atelier céramique lors d’un évènement'), '<h2 style="text-align:left">' . h($v['titre']) . '</h2>' . paras($v['texte'])) . '</div></section>';
  $w = $c["{$pg}_ou"];
  if (trim($w['texte']) !== '') $o .= '<section class="bloc">' . deux(img_tag("$pg-4", 'Lieu d’atelier céramique MaNat'), '<h2 style="text-align:left">' . h($w['titre']) . '</h2>' . paras($w['texte'])) . '</section>';
  if ($c["{$pg}_faq"]['liste']) {
    $o .= '<section class="fond"><div class="bloc"><h2>' . h($c["{$pg}_faq"]['titre']) . '</h2><div class="faq">';
    foreach ($c["{$pg}_faq"]['liste'] as $q) $o .= '<details><summary>' . h($q['question']) . '</summary>' . paras($q['reponse']) . '</details>';
    $o .= '</div></div></section>';
  }
  $o .= manat_contact($c, $c["{$pg}_contact"]['titre'], $c["{$pg}_contact"]['texte'], $c["{$pg}_contact"]['bouton']);
  return $o . manat_fin($c);
}

function page_pa(array $c): string { return page_offre($c, 'pa'); }
function page_ep(array $c): string { return page_offre($c, 'ep'); }

/* ---------- Agenda ---------- */
function page_agenda(array $c): string {
  $a = $c['agenda'];
  $o = manat_debut($c, 'agenda', $a['titre'] . ' · MaNat', $a['texte'], 'images/palettes-et-vase.jpg');
  $o .= '<section class="bloc"><h1 style="text-align:center">' . h($a['titre']) . '</h1><div class="etroit">' . paras($a['texte']) . '</div></section>';
  $o .= '<section class="fond"><div class="bloc etroit">';
  if (!$a['liste']) $o .= '<p class="centre">Pas de date annoncée pour le moment. <a href="' . h(lien_devis($c)) . '">Contactez-moi</a> pour organiser votre atelier.</p>';
  foreach ($a['liste'] as $e) {
    $reste = manat_places_restantes($e); $id = h((string)$e['id']);
    $o .= '<article class="carte" id="evt-' . $id . '" style="margin-bottom:22px"><div class="evt"><div>'
        . '<h2 style="text-align:left;margin-bottom:.2em">' . h($e['titre']) . '</h2>'
        . '<p class="quand">' . h($e['date']) . ($e['lieu'] !== '' ? ' · ' . h($e['lieu']) : '') . '</p></div><div>'
        . ($e['prix'] !== '' ? '<span class="prix">' . h($e['prix']) . '</span> ' : '')
        . ($reste !== null ? '<span class="places' . ($reste === 0 ? ' complet' : '') . '">' . ($reste === 0 ? 'Complet' : $reste . ' place' . ($reste > 1 ? 's' : '') . ' restante' . ($reste > 1 ? 's' : '')) . '</span>' : '')
        . '</div></div>' . paras($e['texte']);
    if ($reste === 0) {
      $o .= '<p><a class="btn btn-contour" href="' . h(lien_devis($c)) . '">Être prévenu(e) des prochaines dates</a></p>';
    } else {
      $max = $reste ?? 20;
      $o .= '<details><summary class="btn">Je m\'inscris</summary><form method="post" action="/envoyer" style="margin-top:16px">'
          . '<input type="hidden" name="type" value="inscription"><input type="hidden" name="evenement" value="' . $id . '">'
          . '<div class="piege" aria-hidden="true"><label>Ne pas remplir<input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>'
          . '<div class="deux-col"><div class="champ"><label for="n-' . $id . '">Nom et prénom</label><input id="n-' . $id . '" type="text" name="nom" required maxlength="120" autocomplete="name"></div>'
          . '<div class="champ"><label for="p-' . $id . '">Nombre de personnes</label><input id="p-' . $id . '" type="number" name="personnes" min="1" max="' . $max . '" value="1" required></div>'
          . '<div class="champ"><label for="e-' . $id . '">E-mail</label><input id="e-' . $id . '" type="email" name="email" required maxlength="120" autocomplete="email"></div>'
          . '<div class="champ"><label for="t-' . $id . '">Téléphone</label><input id="t-' . $id . '" type="tel" name="telephone" maxlength="30" autocomplete="tel"></div></div>'
          . '<div class="champ"><label for="m-' . $id . '">Un message ? (facultatif)</label><textarea id="m-' . $id . '" name="message" rows="3" maxlength="2000"></textarea></div>'
          . '<p class="aide">Vos coordonnées servent uniquement à vous recontacter pour cette inscription'
          . (is_array($w = manat_lire('wallet')) && !empty($w['cle']) && !empty($e['debut']) ? ' et à vous envoyer votre billet pour téléphone (service Wallet &amp; Cie).' : '.') . '</p>'
          . '<button class="btn" type="submit">Envoyer mon inscription</button></form></details>';
    }
    $o .= '</article>';
  }
  $o .= '</div></section>';
  return $o . manat_contact($c, $c['contact']['titre'], $c['contact']['texte'], 'Demander un devis') . manat_fin($c);
}

/* ---------- Bons cadeaux ---------- */
function page_cadeaux(array $c): string {
  $k = $c['cadeaux'];
  $o = manat_debut($c, 'cadeaux', $k['titre'] . ' · MaNat', $k['texte'], 'images/palettes-et-vase.jpg');
  $o .= '<section class="bloc hero"><div><h1>' . h($k['titre']) . '</h1>' . paras($k['texte']) . '</div>' . img_tag('palettes-et-vase', 'Bon cadeau atelier céramique MaNat') . '</section>';
  $o .= '<section class="fond"><div class="bloc"><div class="grille deux">';
  foreach ($k['offres'] as $f) {
    $p = lien_sur($f['paiement']);
    $o .= '<div class="carte">' . ($f['prix'] !== '' ? '<span class="prix">' . h($f['prix']) . '</span>' : '') . '<h3>' . h($f['titre']) . '</h3>' . paras($f['texte'])
        . ($p ? '<p><a class="btn" href="' . h($p) . '" target="_blank" rel="noopener">Offrir ce bon</a></p>'
              : '<p><a class="btn btn-contour" href="' . h(lien_devis($c)) . '">Me contacter pour l\'offrir</a></p>') . '</div>';
  }
  $o .= '</div></div></section>';
  if (trim($k['comment']) !== '') $o .= '<section class="bloc etroit"><h2>Comment ça marche ?</h2>' . paras($k['comment'])
      . ((int)$k['validite'] > 0 ? '<p class="aide">Bon valable ' . (int)$k['validite'] . ' mois à partir de la date d\'achat.</p>' : '') . '</section>';
  return $o . manat_contact($c, $c['contact']['titre'], $c['contact']['texte'], 'Demander un devis') . manat_fin($c);
}

/* ---------- Galerie ---------- */
function page_galerie(array $c): string {
  $g = $c['galerie'];
  $o = manat_debut($c, 'galerie', $g['titre'] . ' · MaNat', $g['texte'], 'images/palettes-et-vase.jpg');
  $o .= '<section class="bloc"><h1 style="text-align:center">' . h($g['titre']) . '</h1><div class="etroit">' . paras($g['texte']) . '</div></section>';
  $o .= '<section class="bloc" style="padding-top:0"><div class="galerie">';
  foreach (manat_lire('galerie') as $p) {
    $f = MANAT_WEB . '/images/galerie/' . $p['id'] . '.jpg';
    if (!is_file($f)) continue;
    $o .= '<figure><img loading="lazy" src="images/galerie/' . h($p['id']) . '.jpg?v=' . filemtime($f) . '" alt="' . h($p['legende'] !== '' ? $p['legende'] : 'Création réalisée en atelier MaNat') . '">'
        . ($p['legende'] !== '' ? '<figcaption>' . h($p['legende']) . '</figcaption>' : '') . '</figure>';
  }
  $o .= '</div></section>';
  return $o . manat_contact($c, $c['contact']['titre'], $c['contact']['texte'], 'Demander un devis') . manat_fin($c);
}

/* ---------- Demande de devis ---------- */
function page_devis(array $c): string {
  $d = $c['devis'];
  $o = manat_debut($c, 'devis', $d['titre'] . ' · MaNat', $d['texte'], 'images/palettes-et-vase.jpg');
  $radio = function (string $nom, array $opts, bool $req = true): string {
    $s = '<div class="choix">';
    foreach ($opts as $i => $v) $s .= '<label><input type="radio" name="' . $nom . '" value="' . h($v) . '"' . ($req && $i === 0 ? ' required' : '') . '> ' . h($v) . '</label>';
    return $s . '</div>';
  };
  $formules = array_values(array_unique(array_filter(array_map(fn($f) => trim($f['titre']), array_merge($c['pa_formules']['cartes'], $c['ep_formules']['cartes'])))));
  if (!$formules) $formules = array_map(fn($f) => $f['titre'], $c['ateliers']['cartes']);
  $formules[] = 'Je ne sais pas encore';
  $o .= '<section class="bloc etroit"><h1 style="text-align:center">' . h($d['titre']) . '</h1>' . paras($d['texte'])
      . '<form method="post" action="/envoyer" class="carte"><input type="hidden" name="type" value="devis">'
      . '<div class="piege" aria-hidden="true"><label>Ne pas remplir<input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>'
      . '<fieldset><legend>1. Vous êtes</legend>' . $radio('profil', ['Une entreprise', 'Un particulier']) . '</fieldset>'
      . '<fieldset><legend>2. Pour quelle occasion ?</legend>' . $radio('occasion', lignes($d['occasions'])) . '</fieldset>'
      . '<fieldset><legend>3. Quelle formule vous tente ?</legend>' . $radio('formule', $formules) . '</fieldset>'
      . '<div class="deux-col"><div class="champ"><label for="d-pers">4. Combien de personnes ?</label><input id="d-pers" type="number" name="personnes" min="1" max="500" required></div>'
      . '<div class="champ"><label for="d-date">5. Date souhaitée</label><input id="d-date" type="text" name="date" maxlength="80" placeholder="ex. mi-mars, un vendredi"></div></div>'
      . '<fieldset><legend>6. Où ?</legend>' . $radio('lieu', lignes($d['lieux'])) . '</fieldset>'
      . '<fieldset><legend>7. Vos coordonnées</legend><div class="deux-col">'
      . '<div class="champ"><label for="d-nom">Nom et prénom</label><input id="d-nom" type="text" name="nom" required maxlength="120" autocomplete="name"></div>'
      . '<div class="champ"><label for="d-ent">Entreprise (facultatif)</label><input id="d-ent" type="text" name="entreprise" maxlength="120" autocomplete="organization"></div>'
      . '<div class="champ"><label for="d-mail">E-mail</label><input id="d-mail" type="email" name="email" required maxlength="120" autocomplete="email"></div>'
      . '<div class="champ"><label for="d-tel">Téléphone</label><input id="d-tel" type="tel" name="telephone" maxlength="30" autocomplete="tel"></div></div>'
      . '<div class="champ"><label for="d-msg">Votre projet en quelques mots (facultatif)</label><textarea id="d-msg" name="message" rows="4" maxlength="3000"></textarea></div></fieldset>'
      . '<p class="aide">Vos coordonnées servent uniquement à répondre à votre demande.</p>'
      . '<button class="btn" type="submit">Envoyer ma demande</button></form></section>';
  return $o . manat_fin($c);
}

/* ---------- Plaquette imprimable ---------- */
function page_plaquette(array $c): string {
  $p = $c['plaquette']; $ct = $c['contact'];
  $o = manat_debut($c, 'plaquette', $p['titre'] . ' · MaNat', $p['accroche'], 'images/palettes-et-vase.jpg');
  $o .= '<style>@page{size:A4;margin:14mm}.manat .feuille{max-width:820px;margin:0 auto;padding:30px 20px}.manat .feuille h2{text-align:left;font-size:1.5rem;margin-top:1.2em}'
      . '.manat .feuille .carte{box-shadow:none;border:1px solid #eadcd2;padding:16px;break-inside:avoid}.manat .feuille .logo{max-width:160px}'
      . '@media print{.manat .menu,.manat .pied,.manat .imprimer{display:none!important}.manat{font-size:12pt}.manat .feuille{padding:0}.manat img{border-radius:12px}}</style>';
  $o .= '<div class="feuille"><p class="imprimer centre" style="margin:0 0 20px"><button class="btn" type="button" onclick="window.print()">Télécharger en PDF</button><br><span class="aide">Dans la fenêtre qui s\'ouvre, choisissez « Enregistrer au format PDF ».</span></p>'
      . img_tag('logo-manat', 'MaNat, Terre et liens', 'logo') . '<h1>' . h($p['titre']) . '</h1>' . paras($p['accroche'])
      . (($s = img_tag('ep-1', 'Atelier céramique en équipe')) ?: img_tag('palettes-et-vase', 'Atelier céramique MaNat'));
  if ($c['ep_formules']['cartes']) {
    $o .= '<h2>' . h($c['ep_formules']['titre']) . '</h2><div class="grille deux">';
    foreach ($c['ep_formules']['cartes'] as $k) $o .= '<div class="carte">' . ($k['prix'] !== '' ? '<span class="prix">' . h($k['prix']) . '</span>' : '') . '<h3>' . h($k['titre']) . '</h3>' . paras($k['texte']) . '</div>';
    $o .= '</div>';
  }
  if ($c['ep_bienfaits']['liste']) {
    $o .= '<h2>' . h($c['ep_bienfaits']['titre']) . '</h2><ul class="bienfaits">';
    foreach ($c['ep_bienfaits']['liste'] as $k) $o .= '<li><strong>' . h($k['titre']) . '</strong> ' . h($k['texte']) . '</li>';
    $o .= '</ul>';
  }
  if (trim($c['ep_ou']['texte']) !== '') $o .= '<h2>' . h($c['ep_ou']['titre']) . '</h2>' . paras($c['ep_ou']['texte']);
  $o .= '<h2>Contact</h2><p><strong>Nathalie, MaNat</strong><br>' . h($ct['telephone']) . ' · ' . h($ct['email']) . '<br>' . h($ct['zones']) . '</p></div>';
  return $o . manat_fin($c);
}

/* ---------- Mentions légales ---------- */
function manat_mentions_manquantes(array $c): array {
  return array_values(array_filter(MANAT_MENTIONS_REQUIS, fn($k) => trim((string)$c['mentions'][$k]) === '', ARRAY_FILTER_USE_KEY));
}
function page_mentions(array $c): string {
  $m = $c['mentions']; $ct = $c['contact']; $tel = trim($ct['telephone']); $mail = trim($ct['email']);
  $ligne = fn(string $lib, string $v) => trim($v) !== '' ? '<strong>' . h($lib) . ' :</strong> ' . nl2br(h(trim($v)), false) . '<br>' : '';
  $o = manat_debut($c, 'mentions', $m['titre'] . ' · MaNat', 'Mentions légales et données personnelles du site MaNat.', 'images/palettes-et-vase.jpg');
  $o = str_replace('</title>', '</title><meta name="robots" content="noindex">', $o);
  $o .= '<section class="bloc etroit legal"><h1 style="text-align:center">' . h($m['titre']) . '</h1>'
      . '<h2 style="text-align:left">Éditeur du site</h2><p>'
      . $ligne('Nom commercial', $m['nom_commercial']) . $ligne('Exploitante', $m['nom']) . $ligne('Statut', $m['statut'])
      . $ligne('Adresse', $m['adresse']) . $ligne('SIRET', $m['siret']) . $ligne('TVA', $m['tva'])
      . ($tel !== '' ? '<strong>Téléphone :</strong> <a href="tel:' . h(tel_lien($tel)) . '">' . h($tel) . '</a><br>' : '')
      . ($mail !== '' ? '<strong>E-mail :</strong> <a href="mailto:' . h($mail) . '">' . h($mail) . '</a><br>' : '')
      . '</p>' . (trim($m['directeur']) !== '' ? '<h2 style="text-align:left">Directrice de la publication</h2>' . paras($m['directeur']) : '')
      . '<h2 style="text-align:left">Hébergement</h2>' . paras($m['hebergeur'])
      . '<h2 style="text-align:left">Propriété intellectuelle</h2>' . paras($m['propriete'])
      . '<h2 style="text-align:left">Données personnelles</h2>' . paras($m['donnees'])
      . (trim($m['cookies']) !== '' ? '<h2 style="text-align:left">Cookies</h2>' . paras($m['cookies']) : '')
      . (trim($m['autres']) !== '' ? '<h2 style="text-align:left">Informations complémentaires</h2>' . paras($m['autres']) : '')
      . '</section>';
  return $o . manat_fin($c);
}

/* Écrit les pages affichées et retire les pages masquées */
function manat_generer(array $c): void {
  $fns = ['accueil' => 'page_accueil', 'pa' => 'page_pa', 'ep' => 'page_ep', 'agenda' => 'page_agenda', 'cadeaux' => 'page_cadeaux',
          'galerie' => 'page_galerie', 'devis' => 'page_devis', 'plaquette' => 'page_plaquette', 'mentions' => 'page_mentions'];
  foreach (MANAT_PAGES as $k => [$f]) {
    $p = MANAT_WEB . '/' . $f;
    if (page_active($c, $k)) { file_put_contents($p . '.tmp', $fns[$k]($c)); rename($p . '.tmp', $p); }
    elseif (is_file($p)) unlink($p);
  }
  // ancienne adresse de la page commune : renvoie vers l'accueil
  $old = MANAT_WEB . '/entreprise-et-particulier.html';
  if (is_file($old) || is_file(MANAT_WEB . '/index.html'))
    file_put_contents($old, '<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="refresh" content="0; url=./"><link rel="canonical" href="./"><title>MaNat</title><a href="./">MaNat</a>');
}

/* php render.php --init : crée le contenu de départ (reprend les dates déjà saisies) et génère les pages */
if (PHP_SAPI === 'cli' && realpath($_SERVER['argv'][0] ?? '') === __FILE__) {
  foreach (['sauvegardes', 'demandes', 'limites'] as $d) @mkdir(MANAT_DATA . "/$d", 0750, true);
  @mkdir(MANAT_WEB . '/images/galerie', 0755, true);
  if (!is_file(MANAT_DATA . '/content.json')) {
    $dates = 'dates à venir';
    if (preg_match('/<!--DATES-->(.*?)<!--\/DATES-->/su', (string)@file_get_contents(MANAT_WEB . '/index.html'), $m))
      $dates = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    manat_sauver(manat_defaut($dates));
    echo "Contenu de départ créé (dates : $dates).\n";
  } else {
    manat_generer(manat_charger());
    echo "Pages régénérées à partir du contenu existant.\n";
  }
}
