<?php
/* =====================================================================
   Infouno — Arma la carpeta subir-donweb/ con TODO lo que hay que subir a producción.
   Copia (con su ruta) los archivos que cambiaron desde el último deploy y que se publican;
   deja un LEEME.txt con la lista, lo que hay que borrar en el server y lo que requiere acción manual.
   Sin dependencias; solo CLI. subir-donweb/ y .ultimo-deploy están en .gitignore.

     php scripts/preparar-subida.php            cambios desde el commit guardado en .ultimo-deploy
     php scripts/preparar-subida.php <ref>      cambios desde otro commit/rama/tag
     php scripts/preparar-subida.php --listo    marca HEAD como "ya desplegado" (la próxima subida parte de acá)
   ===================================================================== */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("403 — solo CLI.\n"); }

$root = dirname(__DIR__);
chdir($root);
$marker = $root . '/.ultimo-deploy';
$sh = function (string $cmd): array { exec($cmd . ' 2>&1', $out, $rc); return [$rc, $out]; };

if (in_array('--listo', $argv, true)) {
  [, $h] = $sh('git rev-parse --short HEAD');
  file_put_contents($marker, trim($h[0]) . "\n");
  exit("Marcado como desplegado: {$h[0]}. La próxima subida parte de acá.\n");
}

$base = '';
foreach (array_slice($argv, 1) as $a) { if ($a[0] !== '-') $base = $a; }
if ($base === '' && is_file($marker)) $base = trim(file_get_contents($marker));
if ($base === '') exit("No sé desde cuándo armar la subida. Corré: php scripts/preparar-subida.php <commit>\n");
[$rc] = $sh('git rev-parse --verify ' . escapeshellarg($base . '^{commit}'));
if ($rc !== 0) exit("Commit/ref inválido: $base\n");

// Cambios entre $base y el árbol de trabajo (incluye lo no commiteado) + archivos nuevos sin trackear.
[, $diff] = $sh('git diff --name-status --no-renames ' . escapeshellarg($base));
[, $untracked] = $sh('git ls-files --others --exclude-standard');
$changed = []; $deleted = [];
foreach ($diff as $line) {
  [$st, $path] = array_pad(explode("\t", $line, 2), 2, '');
  if ($path === '') continue;
  if ($st === 'D') $deleted[] = $path; else $changed[] = $path;
}
foreach ($untracked as $p) { if ($p !== '') $changed[] = $p; }

// ¿Se publica? Raíz del sitio y los diagnósticos; cartera/ (portal) va aparte pero también se sube.
function se_publica(string $p): bool {
  if (preg_match('~^(ai|ai-kb/\.|seo|docs|db|tests|scripts|partials|sin-publicar|\.superpowers|\.claude|subir-donweb|metodo-dos/tests|cartera/database/migrations|cartera/config/config\.example\.php)(/|$)~', $p)) return false;
  if (preg_match('~(^|/)(README|CLAUDE)\.md$|^config\.sample\.php$|^\.gitignore$|^\.ultimo-deploy$~', $p)) return false;
  return (bool) preg_match('~^(ai-kb/|assets/|metodo-uno/public/|metodo-dos/(public|src)/|cartera/)|^[^/]+\.(html|php|xml|txt)$|^\.htaccess$|(^|/)\.htaccess$~', $p);
}
$subir = array_values(array_unique(array_filter($changed, 'se_publica')));
sort($subir);
$borrar = array_values(array_filter($deleted, 'se_publica'));

// Aviso de pasos manuales (no se pueden "subir").
$manual = [];
foreach (array_merge($changed, $deleted) as $p) {
  if ($p === 'db/schema.sql') $manual['sql'] = 'db/schema.sql cambió: correr el SQL a mano en phpMyAdmin (tabla wp_infouno_leads).';
  if (str_starts_with($p, 'cartera/database/migrations/')) $manual['mig'][] = $p;
  if ($p === 'config.sample.php') $manual['cfg'] = 'config.sample.php cambió: revisá que el config.php del SERVER tenga las claves nuevas (no se sube; se edita en el server).';
  if ($p === 'cartera/config/config.example.php') $manual['cfgc'] = 'cartera/config/config.example.php cambió: revisá cartera/config/config.php en el server.';
}

// Armar la carpeta desde cero.
$dest = $root . '/subir-donweb';
if (is_dir($dest)) {
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
} else { mkdir($dest, 0755, true); }
foreach ($subir as $p) {
  if (!is_file($root . '/' . $p)) continue;
  @mkdir(dirname("$dest/$p"), 0755, true);
  copy($root . '/' . $p, "$dest/$p");
}

[, $head] = $sh('git rev-parse --short HEAD');
[, $dirty] = $sh('git status --short');
$txt = "SUBIR A DONWEB — armado " . date('Y-m-d H:i') . "\nDesde: $base  ·  Hasta: HEAD {$head[0]}" . ($dirty ? " + cambios sin commitear" : '') . "\n\n";
$txt .= "Esta carpeta replica la estructura del servidor. Subí el CONTENIDO a public_html respetando las rutas.\n";
$txt .= "Lo que está bajo cartera/ es el portal de clientes: se sube a SU carpeta en el server, no a la raíz del sitio.\n\n";
$txt .= "== SUBIR (" . count($subir) . " archivos) ==\n" . ($subir ? implode("\n", $subir) : '(nada)') . "\n";
if ($borrar) $txt .= "\n== BORRAR EN EL SERVER (ya no existen) ==\n" . implode("\n", $borrar) . "\n";
if ($manual) {
  $txt .= "\n== ACCIÓN MANUAL (no se sube) ==\n";
  foreach ($manual as $k => $v) $txt .= '- ' . (is_array($v) ? "Migraciones nuevas/modificadas, correr el SQL a mano en producción:\n    " . implode("\n    ", $v) : $v) . "\n";
}
$txt .= "\nNunca se sube: config.php (se edita en el server), ai/, seo/, docs/, tests/, scripts/, partials/, README.md, CLAUDE.md.\n";
$txt .= "Después de subir: probá el sitio y corré  php scripts/preparar-subida.php --listo  para marcar este punto como desplegado.\n";
file_put_contents($dest . '/LEEME.txt', $txt);
echo $txt;
