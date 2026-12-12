<?php
/* =====================================================================
   Infouno — Receptor de reportes de la CSP (hoy en modo Report-Only, ver .htaccess).
   Solo escribe una línea en el log de errores del server: sin config, sin DB, sin respuesta.
   Mirar el log unos días antes de pasar la CSP a "enforce": cada línea es algo que se hubiera
   bloqueado. Rate-limit propio para que un tercero no llene el log.
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

require_once __DIR__ . '/ratelimit.php';
$rl = infouno_rate_check([], ['bucket' => 'csp', 'per_min' => 20, 'per_hour' => 100, 'per_day_global' => 500]);
if ($rl['ok']) {
  $raw = (string) file_get_contents('php://input', false, null, 0, 4000);
  // Una sola línea y solo caracteres imprimibles (evita inyectar líneas falsas en el log).
  error_log('infouno CSP: ' . preg_replace('/[^\x20-\x7E]+/', ' ', $raw));
}
http_response_code(204);
