<?php
declare(strict_types=1);

// Solo por línea de comandos: nunca ejecutable vía web (evita exponer la lógica interna).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("403 — este archivo solo corre por CLI.\n");
}

require_once __DIR__ . '/../src/Scoring/IOIEngine.php';

$tests = 0; $failures = 0;

function check(string $name, $expected, $actual): void {
    global $tests, $failures;
    $tests++;
    if ($expected === $actual) { echo "PASS: $name\n"; return; }
    $failures++;
    echo "FAIL: $name — esperado " . var_export($expected, true) . ", obtuvo " . var_export($actual, true) . "\n";
}

function check_close(string $name, float $expected, float $actual, float $eps = 0.001): void {
    global $tests, $failures;
    $tests++;
    if (abs($expected - $actual) < $eps) { echo "PASS: $name\n"; return; }
    $failures++;
    echo "FAIL: $name — esperado ~$expected, obtuvo $actual\n";
}

// --- calculatePhaseScore ---
check_close('phase: 3 respuestas perfectas → 100',
    100.0,
    IOIEngine::calculatePhaseScore([
        ['points' => 5, 'max' => 5],
        ['points' => 3, 'max' => 3],
        ['points' => 2, 'max' => 2],
    ]));

check_close('phase: mitad de puntos → 50',
    50.0,
    IOIEngine::calculatePhaseScore([
        ['points' => 5, 'max' => 10],
        ['points' => 0, 'max' => 0],
    ]));

check_close('phase: distinta cantidad de preguntas normaliza igual',
    75.0,
    IOIEngine::calculatePhaseScore([
        ['points' => 3, 'max' => 4],
        ['points' => 3, 'max' => 4],
    ]));

check('phase: máximo 0 → 0.0 (sin división por cero)',
    0.0,
    IOIEngine::calculatePhaseScore([['points' => 0, 'max' => 0]]));

// --- computeIOI ---
check_close('ioi: caso conocido 88/75/90/60 → 80.3',
    80.3,
    IOIEngine::computeIOI(['A' => 88.0, 'B' => 75.0, 'C' => 90.0, 'D' => 60.0]));

check_close('ioi: todo 100 → 100',
    100.0,
    IOIEngine::computeIOI(['A' => 100.0, 'B' => 100.0, 'C' => 100.0, 'D' => 100.0]));

check_close('ioi: todo 0 → 0',
    0.0,
    IOIEngine::computeIOI(['A' => 0.0, 'B' => 0.0, 'C' => 0.0, 'D' => 0.0]));

// --- calculateLoss ---
check('loss: 12h/sem → 12 × 48 × 7000 = 4.032.000',
    4032000,
    IOIEngine::calculateLoss(12.0));

check('loss: 0h → 0',
    0,
    IOIEngine::calculateLoss(0.0));

// --- resolveVerdict (bordes inclusivos) ---
$vt = static fn(float $x): string => IOIEngine::resolveVerdict($x)['titulo'];
check('verdict: 100 → Transformación Inmediata', 'Transformación Inmediata', $vt(100.0));
check('verdict: 90 → Transformación Inmediata',  'Transformación Inmediata', $vt(90.0));
check('verdict: 89 → Alto Potencial',            'Alto Potencial',            $vt(89.0));
check('verdict: 80.3 redondea a 80 → Alto Potencial', 'Alto Potencial',       $vt(80.3));
check('verdict: 75 → Alto Potencial',            'Alto Potencial',            $vt(75.0));
check('verdict: 74 → Potencial Progresivo',      'Potencial Progresivo',      $vt(74.0));
check('verdict: 60 → Potencial Progresivo',      'Potencial Progresivo',      $vt(60.0));
check('verdict: 59 → Ordenamiento Estructural',  'Ordenamiento Estructural',  $vt(59.0));
check('verdict: 40 → Ordenamiento Estructural',  'Ordenamiento Estructural',  $vt(40.0));
check('verdict: 39 → Baja Prioridad',            'Baja Prioridad',            $vt(39.0));
check('verdict: 0 → Baja Prioridad',             'Baja Prioridad',            $vt(0.0));

// --- detectCriticalPoints ---
$crit = IOIEngine::detectCriticalPoints([
    ['label' => 'Canales', 'score' => 2, 'max' => 10],   // 0.20  (peor)
    ['label' => 'CRM',     'score' => 9, 'max' => 10],   // 0.90
    ['label' => 'Procesos','score' => 4, 'max' => 10],   // 0.40
    ['label' => 'Errores', 'score' => 3, 'max' => 10],   // 0.30
]);
check('critical: devuelve exactamente 3', 3, count($crit));
check('critical: ordenados por mayor brecha',
    ['Canales', 'Errores', 'Procesos'],
    $crit);

// --- diagnose (integración del motor) ---
$out = IOIEngine::diagnose([
    'phases' => [
        'A' => [['points' => 88, 'max' => 100]],
        'B' => [['points' => 75, 'max' => 100]],
        'C' => [['points' => 90, 'max' => 100]],
        'D' => [['points' => 60, 'max' => 100]],
    ],
    'hours_per_week' => 12.0,
    'critical_items' => [
        ['label' => 'B', 'score' => 75, 'max' => 100],
        ['label' => 'D', 'score' => 60, 'max' => 100],
        ['label' => 'A', 'score' => 88, 'max' => 100],
        ['label' => 'C', 'score' => 90, 'max' => 100],
    ],
]);
check('diagnose: ioi_final = 80', 80, $out['ioi_final']);
check('diagnose: veredicto Alto Potencial', 'Alto Potencial', $out['veredicto']['titulo']);
check('diagnose: costo anual 4.032.000', 4032000, $out['costo_inaccion']['anual_ars']);
check('diagnose: 3 puntos críticos', 3, count($out['puntos_criticos']));
check('diagnose: peor fase primero (D)', 'D', $out['puntos_criticos'][0]);
check('diagnose: fases normalizadas', ['A' => 88, 'B' => 75, 'C' => 90, 'D' => 60], $out['fases']);

// --- fromAnswers (el puntaje lo resuelve el server, no el navegador) ---
$resp = ['a2' => 4, 'a3' => 4, 'b1' => 4, 'b2' => 4, 'b3' => 4, 'c1' => 4, 'c2' => 4, 'c3' => 4, 'd1' => 4, 'd2' => 4, 'd3' => 4];
$in = IOIEngine::fromAnswers($resp, 10);
check('fromAnswers: devuelve input', true, $in !== null);
check('fromAnswers: 4 fases con sus preguntas', [2, 3, 3, 3], array_map('count', array_values($in['phases'])));
check('fromAnswers: 8 ítems críticos (sin fase D)', 8, count($in['critical_items']));
check('fromAnswers: IOI máximo = 100', 100, IOIEngine::diagnose($in)['ioi_final']);
$resp0 = array_merge($resp, ['a2' => '0', 'a3' => '0', 'b1' => '1', 'b2' => '1', 'b3' => '1', 'c1' => '0', 'c2' => '0', 'c3' => '0', 'd1' => '0', 'd2' => '1', 'd3' => '0']);
check('fromAnswers: acepta strings numéricos', true, IOIEngine::fromAnswers($resp0, '5') !== null);
check('fromAnswers: falta una pregunta => null', null, IOIEngine::fromAnswers(array_diff_key($resp, ['d3' => 1]), 10));
check('fromAnswers: opción inexistente (a3=3) => null', null, IOIEngine::fromAnswers(array_merge($resp, ['a3' => 3]), 10));
check('fromAnswers: puntaje inventado (99) => null', null, IOIEngine::fromAnswers(array_merge($resp, ['b1' => 99]), 10));
check('fromAnswers: decimal (2.5) => null', null, IOIEngine::fromAnswers(array_merge($resp, ['b1' => 2.5]), 10));
check('fromAnswers: horas acotadas a 168', 168.0, IOIEngine::fromAnswers($resp, 99999)['hours_per_week']);
check('fromAnswers: horas negativas => 0', 0.0, IOIEngine::fromAnswers($resp, -5)['hours_per_week']);

echo "\n$tests corridos, $failures fallos\n";
exit($failures === 0 ? 0 : 1);
