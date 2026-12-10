<?php
// Hook PostToolUse de Claude Code: corre `php -l` sobre cada .php editado.
// Si hay error de sintaxis, sale con código 2 para que Claude lo vea y lo corrija.

$input = json_decode(stream_get_contents(STDIN), true);
$file  = $input['tool_input']['file_path'] ?? '';

if ($file === '' || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php' || !is_file($file)) {
    exit(0);
}

exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);

if ($code !== 0) {
    fwrite(STDERR, "Error de sintaxis PHP en $file:\n" . implode("\n", $out) . "\n");
    exit(2);
}
exit(0);
