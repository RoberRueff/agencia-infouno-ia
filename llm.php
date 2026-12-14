<?php
/* =====================================================================
   Infouno — Llamada única al LLM (API compatible con OpenAI: OpenAI / Gemini).
   La usan chat.php y los dos diagnósticos. Proveedor, modelo y key salen de config.php:
   cambiar timeout, proveedor o logging se hace acá, una sola vez.
   ===================================================================== */

/**
 * POST a Chat Completions. Devuelve el JSON decodificado o null si falló (red, HTTP != 200
 * o body ilegible). Siempre deja el motivo del fallo en el log del server.
 * $opts: max_tokens (int), tools (array), label (string para el log).
 */
function infouno_llm(array $cfg, array $messages, array $opts = []): ?array {
  if (empty($cfg['openai_key'])) return null;
  $body = [
    'model'       => $cfg['openai_model'] ?? 'gpt-4o-mini',
    'temperature' => 0.3,
    'max_tokens'  => (int) ($opts['max_tokens'] ?? 450),
    'messages'    => $messages,
  ];
  if (!empty($opts['tools'])) $body['tools'] = $opts['tools'];

  $endpoint = !empty($cfg['api_base']) ? $cfg['api_base'] : 'https://api.openai.com/v1/chat/completions';
  $ch = curl_init($endpoint);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $cfg['openai_key']],
    CURLOPT_POSTFIELDS     => json_encode($body),
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT        => 30,
  ]);
  $raw  = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $cerr = curl_error($ch);
  curl_close($ch);

  $label = $opts['label'] ?? 'llm';
  if ($raw === false || $code !== 200) {
    error_log("infouno $label: code=$code curlerr=$cerr body=" . substr((string) $raw, 0, 400));
    return null;
  }
  $data = json_decode($raw, true);
  if (!is_array($data)) {
    error_log("infouno $label: 200 pero JSON ilegible. body=" . substr($raw, 0, 400));
    return null;
  }
  return $data;
}

/** Variante de una sola vuelta (system + user) que devuelve solo el texto, o null si vino vacío. */
function infouno_llm_text(array $cfg, string $system, string $user, array $opts = []): ?string {
  $data = infouno_llm($cfg, [
    ['role' => 'system', 'content' => $system],
    ['role' => 'user',   'content' => $user],
  ], $opts);
  if ($data === null) return null;
  $text = $data['choices'][0]['message']['content'] ?? '';
  if (!is_string($text) || trim($text) === '') {
    // gemini-2.5-flash "piensa" y puede gastar los tokens razonando: queda vacío o truncado.
    error_log('infouno ' . ($opts['label'] ?? 'llm') . ': content vacío. finish=' . ($data['choices'][0]['finish_reason'] ?? '?'));
    return null;
  }
  return trim($text);
}
