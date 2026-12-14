<?php
/* =====================================================================
   Infouno — Sincroniza las partes comunes de las páginas y versiona los assets.
   Sin dependencias; solo CLI. El resultado sigue siendo HTML estático (nada corre en producción).

     php scripts/sync-site.php            regenera header/footer desde partials/ y pone ?v=<fecha>
     php scripts/sync-site.php 20261215   idem con una versión explícita
     php scripts/sync-site.php --check    no escribe: sale con 1 si alguna página está desfasada

   Partes comunes: partials/header.html y partials/footer.html. En cada página van entre marcadores
   <!-- @header label="Casos" --> … <!-- @/header --> y <!-- @footer --> … <!-- @/footer -->.
   (index.html NO los usa: su menú y pie llevan anclas propias de la home.)
   ===================================================================== */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("403 — solo CLI.\n"); }

$root = dirname(__DIR__);
$check = in_array('--check', $argv, true);
$ver = '';
foreach (array_slice($argv, 1) as $a) { if ($a[0] !== '-') $ver = $a; }
if ($ver === '') $ver = date('Ymd');
if (!preg_match('/^[A-Za-z0-9._-]+$/', $ver)) exit("Versión inválida.\n");

$pages = array_merge(glob($root . '/*.html'), glob($root . '/metodo-*/public/*.html'));
$partial = [
  'header' => rtrim(file_get_contents($root . '/partials/header.html')),
  'footer' => rtrim(file_get_contents($root . '/partials/footer.html')),
];

$stale = 0;
foreach ($pages as $file) {
  $old = file_get_contents($file);
  $new = $old;

  // 1) Partes comunes
  foreach (['header', 'footer'] as $name) {
    $new = preg_replace_callback(
      '/<!-- @' . $name . '([^>]*?) -->\n.*?\n<!-- @\/' . $name . ' -->/s',
      function ($m) use ($partial, $name) {
        preg_match_all('/(\w+)="([^"]*)"/', $m[1], $kv);
        $vars = array_combine($kv[1], $kv[2]) ?: [];
        $html = str_replace(
          ['{{label}}', '{{contacto_active}}'],
          [$vars['label'] ?? '', ($vars['active'] ?? '') === 'contacto' ? ' class="active" aria-current="page"' : ''],
          $partial[$name]
        );
        return '<!-- @' . $name . $m[1] . ' -->' . "\n" . $html . "\n" . '<!-- @/' . $name . ' -->';
      },
      $new
    );
  }

  // 2) ?v= en CSS/JS propios (assets/ y los .js de los diagnósticos). No toca fuentes ni URLs externas.
  // En --check se respeta la versión que ya tiene cada referencia (solo importa que exista).
  $new = preg_replace_callback(
    '~((?:href|src)=")(/?(?:\.\./\.\./)?(?:assets/[^"?#]+\.(?:css|js)|metodo-[a-z]+/public/[^"?#]+\.js))(?:\?v=([^"]*))?(")~',
    function ($m) use ($check, $ver) {
      $v = ($check && ($m[3] ?? '') !== '') ? $m[3] : $ver;
      return $m[1] . $m[2] . '?v=' . $v . $m[4];
    },
    $new
  );

  if ($new !== $old) {
    $stale++;
    echo ($check ? 'DESFASADA: ' : 'actualizada: ') . substr($file, strlen($root) + 1) . "\n";
    if (!$check) file_put_contents($file, $new);
  }
}
echo $stale === 0 ? "Todo sincronizado.\n" : ($check ? "$stale página(s) desfasada(s). Corré: php scripts/sync-site.php\n" : "$stale página(s) actualizada(s) (v=$ver).\n");
exit($check && $stale ? 1 : 0);
