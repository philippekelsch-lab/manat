<?php
/* Billets Wallet & Cie : à chaque inscription à l'agenda, le client reçoit un billet pour son téléphone
   (Apple Wallet ou Google Wallet) avec la date, l'heure et l'adresse, et un rappel la veille.
   Réglages (code de la carte Billet et clé du site) : /var/lib/manat/wallet.json, saisis dans le back-office.
   Sans réglage, ou sans date précise dans l'agenda, rien ne change : l'inscription marche comme avant. */
declare(strict_types=1);

define('WALLET_APP', getenv('WALLET_APP') ?: 'https://app.walletcie.com');

/* Réglages complets, sinon null */
function manat_wallet(): ?array {
  $w = manat_lire('wallet');
  $code = (string)($w['code'] ?? ''); $cle = (string)($w['cle'] ?? '');
  return preg_match('/^[a-z0-9]{6,16}$/', $code) && preg_match('/^wcp_[A-Za-z0-9]{20,80}$/', $cle) ? ['code' => $code, 'cle' => $cle] : null;
}

/* Appel de l'API Billets. Renvoie [code HTTP, réponse JSON] ; [0, []] si Wallet & Cie ne répond pas. */
function manat_wallet_api(string $methode, string $chemin, ?array $corps = null): array {
  $w = manat_wallet();
  if (!$w) return [0, []];
  $url = WALLET_APP . '/api/v1/partner/programs/' . $w['code'] . '/tickets' . $chemin;
  $ctx = stream_context_create(['http' => [
    'method' => $methode, 'timeout' => 8, 'ignore_errors' => true,
    'header' => "Authorization: Bearer {$w['cle']}\r\nAccept: application/json\r\nContent-Type: application/json\r\nUser-Agent: MaNat\r\n",
    'content' => $corps === null ? '' : json_encode($corps, JSON_UNESCAPED_UNICODE),
  ]]);
  $rep = @file_get_contents($url, false, $ctx);
  $code = 0;
  foreach ($http_response_header ?? [] as $l) if (preg_match('#^HTTP/\S+ (\d{3})#', $l, $m)) $code = (int)$m[1];
  return [$code, is_string($rep) ? (array)(json_decode($rep, true) ?: []) : []];
}

/* Date précise d'un atelier de l'agenda : [début « AAAA-MM-JJ HH:MM », fin ou null], null sans date précise */
function manat_wallet_horaire(array $evt): ?array {
  $debut = (string)($evt['debut'] ?? '');
  if (!preg_match('/^(\d{4}-\d{2}-\d{2}) \d{2}:\d{2}$/', $debut, $m)) return null;
  $fin = (string)($evt['fin'] ?? '');
  return [$debut, preg_match('/^\d{2}:\d{2}$/', $fin) && $fin > substr($debut, 11) ? $m[1] . ' ' . $fin : null];
}

/* Crée (ou met à jour) le billet d'une inscription. Renvoie [lien du billet ou null, message d'erreur ou null]. */
function manat_wallet_billet(string $id, array $d, array $evt): array {
  if (!manat_wallet()) return [null, null];
  $h = manat_wallet_horaire($evt);
  if (!$h) return [null, 'pas de date et heure précises pour cet atelier dans l\'agenda'];
  $n = max(1, (int)($d['personnes'] ?? 1));
  [$code, $rep] = manat_wallet_api('POST', '', array_filter([
    'reference' => 'manat-' . $id,
    'first_name' => mb_substr((string)$d['nom'], 0, 60),
    'email' => (string)$d['email'],
    'phone' => (string)($d['telephone'] ?? ''),
    'title' => mb_substr((string)$evt['titre'], 0, 80),
    'starts_at' => $h[0], 'ends_at' => $h[1],
    'place' => mb_substr((string)($evt['lieu'] ?? ''), 0, 80),
    'address' => mb_substr((string)($evt['adresse'] ?? ''), 0, 200),
    'details' => 'Pour ' . $n . ' personne' . ($n > 1 ? 's' : '') . '.' . (($evt['prix'] ?? '') !== '' ? ' Tarif : ' . $evt['prix'] . '.' : ''),
  ], fn($v) => $v !== null && $v !== ''));
  if (in_array($code, [200, 201], true) && !empty($rep['card_url'])) return [(string)$rep['card_url'], null];
  return [null, match (true) {
    $code === 0 => 'Wallet & Cie ne répond pas',
    $code === 401 => 'la clé du site n\'est pas bonne (ou a été coupée)',
    $code === 404 => 'le code de la carte Billet n\'est pas bon',
    $code === 409 => (string)($rep['error']['message'] ?? 'carte Billet désactivée ou nombre de clients atteint'),
    $code === 422 => 'informations refusées : ' . implode(' ', array_map(fn($e) => implode(' ', (array)$e), (array)($rep['errors'] ?? []))),
    default => "erreur $code",
  }];
}

/* Annule le billet d'une inscription (il s'affiche « Annulé » dans le téléphone du client) */
function manat_wallet_annuler(string $id): void {
  if (manat_wallet()) manat_wallet_api('DELETE', '/manat-' . $id);
}

/* Envoie au client le lien de son billet (si le serveur sait envoyer des e-mails) */
function manat_wallet_mail(array $c, array $d, array $evt, string $lien): void {
  if (!function_exists('mail') || !filter_var($d['email'] ?? '', FILTER_VALIDATE_EMAIL)) return;
  $hote = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
  $corps = "Bonjour {$d['nom']},\n\nMerci pour votre inscription : {$evt['titre']}, {$evt['date']}"
         . (($evt['lieu'] ?? '') !== '' ? ", {$evt['lieu']}" : '') . ".\n\n"
         . "Ajoutez votre billet à votre téléphone (Apple Wallet ou Google Wallet) :\n$lien\n\n"
         . "Il s'affichera le jour de l'atelier, avec l'adresse, et vous recevrez un rappel la veille.\n\n"
         . "À bientôt,\nNathalie, MaNat\n" . trim(($c['contact']['telephone'] ?? '') . ' · ' . ($c['contact']['email'] ?? ''), ' ·') . "\n";
  $de = trim((string)($c['contact']['email'] ?? ''));
  @mail((string)$d['email'], '=?UTF-8?B?' . base64_encode('Votre billet : ' . $evt['titre']) . '?=', $corps,
    "From: MaNat <site@$hote>\r\n" . ($de !== '' ? "Reply-To: $de\r\n" : '') . "Content-Type: text/plain; charset=UTF-8");
}

/* Atelier de l'agenda par son identifiant */
function manat_evenement(array $c, string $id): ?array {
  foreach ($c['agenda']['liste'] as $e) if ((string)$e['id'] === $id) return $e;
  return null;
}

/* « 13/12/2026 14h00 », « 2026-12-13T14:00 »… → « 2026-12-13 14:00 » ; '' si illisible */
function manat_wallet_date(string $s): string {
  $s = trim($s);
  if ($s === '') return '';
  if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})\D+(\d{1,2})\s*[:hH]\s*(\d{2})?$#', $s, $m)) $s = sprintf('%04d-%02d-%02d %02d:%02d', $m[3], $m[2], $m[1], $m[4], $m[5] ?? 0);
  elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})[ T](\d{1,2})[:hH](\d{2})$#', $s, $m)) $s = sprintf('%04d-%02d-%02d %02d:%02d', $m[1], $m[2], $m[3], $m[4], $m[5]);
  else return '';
  [$date, $heure] = explode(' ', $s);
  return checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4)) && $heure <= '23:59' && (int)substr($heure, 3) < 60 ? $s : '';
}
function manat_wallet_heure(string $s): string {
  return preg_match('/^(\d{1,2})\s*[:hH]\s*(\d{2})?$/', trim($s), $m) && (int)$m[1] < 24 ? sprintf('%02d:%02d', $m[1], $m[2] ?? 0) : '';
}
