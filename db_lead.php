<?php
/* =====================================================================
   Infouno — Persistencia compartida de leads (usada por lead.php y chat.php)
   Sanitización + mapeo a taxonomía + scoring/VIP (R3) + upsert (R4) + email.
   ===================================================================== */

// PHP 8.1+ pone mysqli en modo "throw" por defecto; este código está escrito para
// chequear errores con returns (connect_errno, prepare()===false). Lo volvemos al
// modo silencioso para que un problema de DB degrade con gracia y no tire un fatal.
mysqli_report(MYSQLI_REPORT_OFF);

require_once __DIR__ . '/ratelimit.php';   // infouno_gc_dir() para limpiar los candados por sesión

if (!function_exists('s')) {
  function s($v, $max = 190) {
    $v = is_string($v) ? trim($v) : '';
    $v = strip_tags($v);
    $v = preg_replace('/[\r\n]+/', ' ', $v);   // anti header-injection (email) + normaliza saltos
    if (mb_strlen($v) > $max) $v = mb_substr($v, 0, $max);
    return $v;
  }
}
if (!function_exists('nn')) {
  function nn($v) { return ($v === '' || $v === null) ? null : $v; }
}

/**
 * Arma y envía el aviso de lead por email. Lo usan los dos caminos: el normal (lead ya
 * guardado) y el degradado ($degraded = la DB no respondió, así que este mail es el ÚNICO
 * registro del lead). Devuelve true si mail() aceptó el mensaje.
 */
function infouno_notify_lead($cfg, $c, $degraded = false) {
  $subject = ($degraded ? '[LEAD SIN GUARDAR] ' : ($c['vip'] ? '[LEAD VIP] ' : '[Lead] '))
    . ($c['name'] !== '' ? $c['name'] : 'Nuevo contacto')
    . ($c['rubro'] !== '' ? ' — ' . $c['rubro'] : '');

  $lines = [
    'Nombre:        ' . $c['name'],
    'Rubro/Interés: ' . $c['rubro'],
    'Empresa:       ' . $c['company'],
    'WhatsApp:      ' . $c['phone'],
    'Email:         ' . $c['email'],
    'Web:           ' . $c['webTxt'],
    'Equipo:        ' . $c['eqTxt'],
    'Scoring:       ' . $c['score'] . ($c['vip'] ? '  (VIP)' : ''),
    'Origen:        ' . $c['source'] . ' · ' . $c['page'],
    'UTM:           ' . trim($c['utm_s'] . ' / ' . $c['utm_m'] . ' / ' . $c['utm_c'], ' /'),
    'Mensaje:       ' . $c['message'],
  ];
  if ($degraded) {
    array_unshift($lines,
      '*** LA BASE DE DATOS NO RESPONDIÓ — ESTE LEAD NO QUEDÓ GUARDADO ***',
      'Este email es el único registro. Cargalo a mano en wp_infouno_leads si hace falta.',
      'session_id: ' . $c['session'],
      ''
    );
  }

  $headers = 'From: ' . $cfg['from_email'] . "\r\n" . 'Content-Type: text/plain; charset=utf-8';
  return @mail($cfg['notify_email'], $subject, implode("\n", $lines), $headers);
}

/**
 * Copia del informe de diagnóstico (Método UNO/DOS) a info@ como email HTML: el "PDF"
 * lo genera el navegador (window.print), el server nunca lo tiene. $text llega sin escapar.
 */
function infouno_mail_report($cfg, $subject, $text) {
  $to = ($cfg['report_email'] ?? 'info@infouno.com.ar') . ', ' . $cfg['notify_email'];
  $subject = '=?UTF-8?B?' . base64_encode(s($subject, 190)) . '?=';
  $html = '<html><body style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#111">'
    . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</body></html>';
  $headers = 'From: ' . $cfg['from_email'] . "\r\n" . 'MIME-Version: 1.0' . "\r\n"
    . 'Content-Type: text/html; charset=utf-8';
  return @mail($to, $subject, $html, $headers);
}

/**
 * Candado de "ya avisamos por esta sesión" para el camino degradado: sin DB no podemos
 * leer lead_notified, y el bot llama a save_lead en cada paso (nos llenaría la casilla).
 * Archivo por sesión fuera del webroot, igual que ratelimit.php. Modo 'x' = creación
 * atómica, así dos requests simultáneos no mandan dos mails.
 * Si el temp dir no fuese escribible, preferimos avisar de más antes que perder el lead.
 */
function infouno_mail_once($session) {
  $dir = sys_get_temp_dir() . '/infouno_leadmail';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  infouno_gc_dir($dir);
  $file = $dir . '/' . md5($session) . '.txt';
  if (is_file($file)) return false;
  if ($fh = @fopen($file, 'x')) { fwrite($fh, '1'); fclose($fh); return true; }
  return !is_file($file);
}

/**
 * Parte PURA del guardado (sin DB, sin mail, sin red): sanitiza el input, valida teléfono y
 * email, mapea a la taxonomía y calcula scoring/VIP y si el lead es "accionable".
 * Devuelve el contexto con el que trabaja el resto, o null si falta session_id.
 * Se testea en tests/LeadTest.php.
 */
function infouno_lead_prepare($in) {
  $session = s($in['session_id'] ?? '', 64);
  if ($session === '') return null;

  $source  = s($in['source']  ?? 'bot', 20);
  $name    = s($in['name']    ?? '', 120);
  $rubro   = s($in['rubro']   ?? ($in['interes'] ?? ''), 150);
  $company = s($in['empresa'] ?? '', 150);
  $message = s($in['mensaje'] ?? '', 1000);
  $webTxt  = mb_strtolower(s($in['web']    ?? '', 60));
  $eqTxt   = mb_strtolower(s($in['equipo'] ?? '', 60));
  $page    = s($in['page'] ?? '', 190);
  $utm_s   = s($in['utm_source']   ?? '', 120);
  $utm_m   = s($in['utm_medium']   ?? '', 120);
  $utm_c   = s($in['utm_campaign'] ?? '', 150);

  // Check de sintaxis telefónica (Argentina)
  $phone = preg_replace('/\D+/', '', s($in['whatsapp'] ?? ($in['phone'] ?? ''), 30));
  $phone = preg_replace('/^0/', '', $phone);
  $phoneValid = strlen($phone) >= 8;

  // Check de dominio de email
  $email = s($in['email'] ?? '', 150);
  $disposable = ['mailinator.com','trashmail.com','10minutemail.com','guerrillamail.com','tempmail.com','yopmail.com','trash-mail.com'];
  $emailValid = false;
  if ($email !== '') {
    $emailValid = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    $dom = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
    if (in_array($dom, $disposable, true)) $emailValid = false;
  }
  if ($email !== '' && !$emailValid) $email = '';

  // Mapeo a la taxonomía. Ojo con las negaciones: "no tengo web" contiene "tengo".
  $infra = null;
  if ($webTxt !== '') {
    if (preg_match('/\b(no tengo|no tiene|sin web|arranco)\b/u', $webTxt)) $infra = 'no_web';
    else $infra = (strpos($webTxt, 'tengo') !== false || strpos($webTxt, 'rehacer') !== false) ? 'has_web' : 'no_web';
  }
  $size = null;
  if ($eqTxt !== '') {
    if (strpos($eqTxt, 'grande') !== false || strpos($eqTxt, '+5') !== false) $size = 'team_large';
    elseif (preg_match('/\b(solo|sola|sin equipo|no tengo equipo)\b/u', $eqTxt)) $size = 'solo';
    elseif (strpos($eqTxt, 'chico') !== false || strpos($eqTxt, 'equipo') !== false) $size = 'team_small';
    else $size = 'solo';
  }

  // Lead scoring (R3)
  $score = 0;
  if ($infra === 'has_web')       $score += 40;
  if ($size === 'team_large')     $score += 50;
  elseif ($size === 'team_small') $score += 30;
  if ($phoneValid)                $score += 20;
  $vip = ($infra === 'has_web' && $size === 'team_large') ? 1 : 0;

  // ¿El lead tiene sustancia como para avisar? Bot: contacto válido + identidad (nombre o rubro),
  // así no notifica en pasos parciales. Formulario: no trae teléfono ni email (coordina por
  // WhatsApp), pero sí exige nombre: un POST vacío no genera aviso.
  $actionable = ($source === 'form')
    ? ($name !== '')
    : (($phoneValid || $emailValid) && ($name !== '' || $rubro !== ''));

  return [
    'session' => $session, 'name'  => $name,  'rubro'  => $rubro,  'company' => $company,
    'phone'   => $phone,   'email' => $email, 'webTxt' => $webTxt, 'eqTxt'   => $eqTxt,
    'score'   => $score,   'vip'   => $vip,   'source' => $source, 'page'    => $page,
    'utm_s'   => $utm_s,   'utm_m' => $utm_m, 'utm_c'  => $utm_c,  'message' => $message,
    'infra'   => $infra,   'size'  => $size,  'phoneValid' => $phoneValid, 'actionable' => $actionable,
  ];
}

/**
 * Tope de emails de aviso (anti email-bombing): un atacante puede mandar leads "válidos" con
 * session_id nuevos y disparar un mail por cada uno. Por IP 10/min y 40/h; global por día
 * 'notify_daily_global' (config.php, default 300). Pasado el tope el lead SE GUARDA igual en la
 * base; solo se omite el email (queda en el log).
 */
function infouno_notify_budget($cfg) {
  $r = infouno_rate_check($cfg, [
    'bucket' => 'notify', 'per_min' => 10, 'per_hour' => 40,
    'per_day_global' => (int) ($cfg['notify_daily_global'] ?? 300),
  ]);
  if (!$r['ok']) @error_log('infouno: aviso de lead omitido por tope (' . $r['reason'] . ')');
  return $r['ok'];
}

/**
 * Camino degradado: el lead NO quedó guardado (o no se intentó guardar), así que si es
 * accionable sale por email, una sola vez por sesión. Devuelve la respuesta de error de la API.
 */
function infouno_degraded($cfg, $ctx, $error = 'db') {
  $mailed = ($ctx['actionable'] && infouno_mail_once($ctx['session']) && infouno_notify_budget($cfg))
    ? infouno_notify_lead($cfg, $ctx, true) : false;
  return ['ok' => false, 'error' => $error, 'mailed' => (bool) $mailed];
}

/**
 * Guarda/actualiza un lead por session_id. Devuelve ['ok'=>bool,'vip'=>int,'scoring'=>int].
 * Si la DB no está disponible, el lead NO se pierde: sale por email (ver infouno_degraded).
 * $mailOnly = true: ni se intenta la DB (lo usa lead.php cuando se agotó el tope diario).
 */
function infouno_save_lead($cfg, $in, $mailOnly = false) {
  $ctx = infouno_lead_prepare($in);
  if ($ctx === null) return ['ok' => false, 'error' => 'session'];
  if ($mailOnly) return infouno_degraded($cfg, $ctx, 'rate');

  $session = $ctx['session']; $name = $ctx['name']; $rubro = $ctx['rubro']; $company = $ctx['company'];
  $message = $ctx['message']; $phone = $ctx['phone']; $email = $ctx['email']; $source = $ctx['source'];
  $page = $ctx['page']; $utm_s = $ctx['utm_s']; $utm_m = $ctx['utm_m']; $utm_c = $ctx['utm_c'];
  $infra = $ctx['infra']; $size = $ctx['size']; $score = $ctx['score']; $vip = $ctx['vip'];
  $phoneValid = $ctx['phoneValid']; $actionable = $ctx['actionable'];

  // Conexión
  $db = @new mysqli($cfg['db_host'], $cfg['db_user'], $cfg['db_pass'], $cfg['db_name']);
  if ($db->connect_errno) {
    @error_log('infouno DB connect: (' . $db->connect_errno . ') ' . $db->connect_error);
    return infouno_degraded($cfg, $ctx);
  }
  $db->set_charset('utf8mb4');

  // Upsert por session_id (R4)
  $vName = nn($name); $vRubro = nn($rubro); $vCompany = nn($company); $vMessage = nn($message);
  $vPhone = nn($phone); $vEmail = nn($email); $vSource = nn($source); $vPage = nn($page);
  $vUs = nn($utm_s); $vUm = nn($utm_m); $vUc = nn($utm_c);

  $sql = 'INSERT INTO wp_infouno_leads
    (session_id, lead_name, lead_rubro, lead_company, lead_message, lead_infrastructure,
     lead_size, lead_phone, lead_email, lead_source, page, utm_source, utm_medium, utm_campaign,
     lead_scoring, lead_vip)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE
     lead_name           = COALESCE(VALUES(lead_name), lead_name),
     lead_rubro          = COALESCE(VALUES(lead_rubro), lead_rubro),
     lead_company        = COALESCE(VALUES(lead_company), lead_company),
     lead_message        = COALESCE(VALUES(lead_message), lead_message),
     lead_infrastructure = COALESCE(VALUES(lead_infrastructure), lead_infrastructure),
     lead_size           = COALESCE(VALUES(lead_size), lead_size),
     lead_phone          = COALESCE(VALUES(lead_phone), lead_phone),
     lead_email          = COALESCE(VALUES(lead_email), lead_email),
     lead_source         = COALESCE(VALUES(lead_source), lead_source),
     page                = COALESCE(VALUES(page), page),
     utm_source          = COALESCE(VALUES(utm_source), utm_source),
     utm_medium          = COALESCE(VALUES(utm_medium), utm_medium),
     utm_campaign        = COALESCE(VALUES(utm_campaign), utm_campaign),
     lead_scoring        = GREATEST(lead_scoring, VALUES(lead_scoring)),
     lead_vip            = GREATEST(lead_vip, VALUES(lead_vip))';

  $stmt = $db->prepare($sql);
  if (!$stmt) {
    @error_log('infouno DB insert prepare: ' . $db->error);
    $db->close();
    return infouno_degraded($cfg, $ctx);
  }
  $stmt->bind_param(
    'ssssssssssssssii',
    $session, $vName, $vRubro, $vCompany, $vMessage, $infra, $size, $vPhone, $vEmail,
    $vSource, $vPage, $vUs, $vUm, $vUc, $score, $vip
  );
  $ok = $stmt->execute();
  if (!$ok) @error_log('infouno DB insert: ' . $stmt->error);
  $stmt->close();

  // El INSERT falló pese a haber conectado: el lead tampoco quedó guardado → email degradado.
  if (!$ok) {
    $db->close();
    return infouno_degraded($cfg, $ctx);
  }

  // "Reclamar" un aviso: el UPDATE condicional es atómico, así que de dos requests en
  // paralelo solo uno ve affected_rows = 1 y avisa. Si el envío falla, se libera la marca
  // ($release) para que el próximo paso del bot lo reintente.
  $flip = function ($col, $from, $to) use ($db, $session) {
    $u = $db->prepare("UPDATE wp_infouno_leads SET $col = $to WHERE session_id = ? AND COALESCE($col, 0) = $from");
    if (!$u) return false;
    $u->bind_param('s', $session);
    $u->execute();
    $won = $u->affected_rows === 1;
    $u->close();
    return $won;
  };
  $claim   = function ($col) use ($flip) { return $flip($col, 0, 1); };
  $release = function ($col) use ($flip) { $flip($col, 1, 0); };

  // Notificación por email (una sola vez por lead).
  if ($actionable && $claim('lead_notified')) {
    // Pasado el tope no se libera la marca: el lead ya está en la base y no se reintenta el aviso.
    if (infouno_notify_budget($cfg) && !infouno_notify_lead($cfg, $ctx, false)) $release('lead_notified');
  }

  // Alerta de lead VIP por WhatsApp (vía Make). Best-effort, NO bloqueante: nunca
  // demora ni rompe el guardado. Solo VIP + accionable, una sola vez por lead.
  if ($vip && $actionable && !empty($cfg['make_webhook_url']) && $claim('lead_vip_notified')) {
    $waLink = $phoneValid ? ('https://wa.me/' . $phone) : '';
    $payload = json_encode([
      'token'      => $cfg['make_token'] ?? '',
      'session_id' => $session,
      'name'       => $name,
      'rubro'      => $rubro,
      'company'    => $company,
      'phone'      => $phone,
      'email'      => $email,
      'web'        => $infra,
      'equipo'     => $size,
      'scoring'    => $score,
      'vip'        => $vip,
      'wa_link'    => $waLink,
      'page'       => $page,
      'utm'        => ['source' => $utm_s, 'medium' => $utm_m, 'campaign' => $utm_c],
    ]);
    $ch = curl_init($cfg['make_webhook_url']);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_POST           => true,
      CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
      CURLOPT_POSTFIELDS     => $payload,
      CURLOPT_CONNECTTIMEOUT => 2,
      CURLOPT_TIMEOUT        => 3,
    ]);
    $resp = @curl_exec($ch);
    $cerr = curl_error($ch);
    $hcode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $hcode >= 400) {
      @error_log('infouno: webhook Make fallo — ' . ($cerr !== '' ? $cerr : 'HTTP ' . $hcode));
      $release('lead_vip_notified');
    }
  }

  $db->close();
  return ['ok' => (bool) $ok, 'vip' => $vip, 'scoring' => $score];
}
