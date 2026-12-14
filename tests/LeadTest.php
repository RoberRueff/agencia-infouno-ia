<?php
declare(strict_types=1);

// Solo por línea de comandos: nunca ejecutable vía web.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("403 — este archivo solo corre por CLI.\n");
}

// Tests de la parte pura del guardado de leads (db_lead.php): sin DB, mail ni red.
// Correr: php tests/LeadTest.php
require_once __DIR__ . '/../db_lead.php';

$tests = 0; $failures = 0;
function check(string $name, $expected, $actual): void {
    global $tests, $failures;
    $tests++;
    if ($expected === $actual) { echo "PASS: $name\n"; return; }
    $failures++;
    echo "FAIL: $name — esperado " . var_export($expected, true) . ", obtuvo " . var_export($actual, true) . "\n";
}
function lead(array $over = []): array {
    return infouno_lead_prepare(array_merge(['session_id' => 's1'], $over));
}

check('sin session_id no se guarda', null, infouno_lead_prepare(['name' => 'Ana']));

// Web: el caso que tenía el bug ("no tengo web" contiene "tengo").
check('web: "ya tengo web" => has_web', 'has_web',  lead(['web' => 'Ya tengo web'])['infra']);
check('web: "quiero rehacerla" => has_web', 'has_web', lead(['web' => 'quiero rehacerla'])['infra']);
check('web: "arranco de cero" => no_web', 'no_web',  lead(['web' => 'arranco de cero'])['infra']);
check('web: "no tengo web" => no_web', 'no_web',   lead(['web' => 'no tengo web'])['infra']);
check('web: vacío => null', null, lead()['infra']);

// Equipo
check('equipo grande (+5)', 'team_large', lead(['equipo' => 'equipo grande (+5)'])['size']);
check('equipo chico (2 a 5)', 'team_small', lead(['equipo' => 'equipo chico (2 a 5)'])['size']);
check('solo', 'solo', lead(['equipo' => 'solo'])['size']);
check('"no tengo equipo" => solo', 'solo', lead(['equipo' => 'no tengo equipo'])['size']);

// Scoring y VIP
$vip = lead(['web' => 'ya tengo web', 'equipo' => 'equipo grande (+5)', 'whatsapp' => '11 5939-7079']);
check('VIP: web + equipo grande', 1, $vip['vip']);
check('score VIP = 40 + 50 + 20', 110, $vip['score']);
$falso = lead(['web' => 'no tengo web', 'equipo' => 'equipo grande (+5)', 'whatsapp' => '11 5939-7079']);
check('"no tengo web" + equipo grande NO es VIP', 0, $falso['vip']);
check('score sin web = 50 + 20', 70, $falso['score']);
check('equipo chico + web, sin teléfono', 70, lead(['web' => 'ya tengo web', 'equipo' => 'equipo chico (2 a 5)'])['score']);

// Teléfono
check('teléfono: se quedan solo los dígitos', '1159397079', lead(['whatsapp' => '+11 5939-7079'])['phone']);
check('teléfono: saca el 0 inicial', '1159397079', lead(['whatsapp' => '01159397079'])['phone']);
check('teléfono corto es inválido', false, lead(['whatsapp' => '1234'])['phoneValid']);
check('teléfono de 10 dígitos es válido', true, lead(['whatsapp' => '1159397079'])['phoneValid']);

// Email
check('email válido se conserva', 'ana@empresa.com', lead(['email' => 'ana@empresa.com'])['email']);
check('email inválido se descarta', '', lead(['email' => 'ana@@x'])['email']);
check('email descartable se descarta', '', lead(['email' => 'ana@mailinator.com'])['email']);

// Anti header-injection y tags
check('saltos de línea fuera del nombre', 'Ana Bcc: x@y.com', lead(['name' => "Ana\r\nBcc: x@y.com"])['name']);
check('tags fuera', 'Ana', lead(['name' => '<b>Ana</b>'])['name']);

// ¿Hay que avisar?
check('bot solo con nombre: no avisa', false, lead(['name' => 'Ana'])['actionable']);
check('bot con teléfono pero sin nombre/rubro: no avisa', false, lead(['whatsapp' => '1159397079'])['actionable']);
check('bot con nombre + teléfono: avisa', true, lead(['name' => 'Ana', 'whatsapp' => '1159397079'])['actionable']);
check('bot con rubro + email: avisa', true, lead(['rubro' => 'gimnasio', 'email' => 'ana@empresa.com'])['actionable']);
check('formulario con nombre avisa (sin teléfono ni email)', true, lead(['source' => 'form', 'name' => 'Ana'])['actionable']);
check('formulario vacío NO avisa', false, lead(['source' => 'form'])['actionable']);
check('formulario con solo mensaje NO avisa', false, lead(['source' => 'form', 'mensaje' => 'hola'])['actionable']);

// Límites de largo
check('nombre recortado a 120', 120, mb_strlen(lead(['name' => str_repeat('a', 500)])['name']));

echo "\n$tests corridos, $failures fallos\n";
exit($failures === 0 ? 0 : 1);
