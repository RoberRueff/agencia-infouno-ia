<?php
/* =====================================================================
   Infouno — Receptor de leads (formulario + bot scripteado)
   Delega la persistencia en db_lead.php (compartido con chat.php).
   ===================================================================== */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'method']);
  exit;
}

$cfg = require __DIR__ . '/config.php';

require_once __DIR__ . '/ratelimit.php';
$in = infouno_read_json(20000);
if ($in === null) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'json']);
  exit;
}

// 'source' lo manda el cliente: solo se aceptan los dos orígenes públicos reales (formulario y
// bot scripteado). Cualquier otro valor ('bot-ia', 'metodo-dos'…) se pisa para no falsear la base.
$in['source'] = (($in['source'] ?? '') === 'form') ? 'form' : 'bot';

// Honeypot (M2): si el campo trampa viene completo, es un bot. Devolvemos OK falso
// (no revelamos la trampa) y NO guardamos ni notificamos.
if (!empty($in['hp'])) { echo json_encode(['ok' => true]); exit; }

// Rate limiting (M2): frena flooding directo / email-bombing. Umbrales generosos:
// el bot scripteado postea ~6 pasos por lead, así que damos margen.
$rl = infouno_rate_check($cfg, ['bucket' => 'lead', 'per_min' => 30, 'per_hour' => 200, 'per_day_global' => 5000]);
if (!$rl['ok']) {
  http_response_code(429);
  $out = ['ok' => false, 'error' => 'rate'];
  // Tope diario global agotado (p. ej. rotación de IPs): un lead real no se descarta, sale solo
  // por email. Ese camino tiene su propio tope chico, así que no sirve para bombardear la casilla.
  if ($rl['reason'] === 'global') {
    $ml = infouno_rate_check($cfg, ['bucket' => 'leadmail', 'per_min' => 5, 'per_hour' => 30, 'per_day_global' => 300]);
    if ($ml['ok']) {
      require_once __DIR__ . '/db_lead.php';
      $out['mailed'] = (bool) (infouno_save_lead($cfg, $in, true)['mailed'] ?? false);
    }
  }
  echo json_encode($out);
  exit;
}

require_once __DIR__ . '/db_lead.php';
$r = infouno_save_lead($cfg, $in);

if (!($r['ok'] ?? false)) {
  $err = $r['error'] ?? 'save';
  http_response_code($err === 'session' ? 400 : 500);
}
echo json_encode($r);
