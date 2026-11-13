<?php
/**
 * Copies the provider-neutral payment Kit into another Facilo payment plugin, under that plugin's own namespace,
 * so two Facilo payment plugins on one site never load clashing versions of the same class.
 *
 *   php tools/sync-kit.php <other-plugin-dir> <Other\Namespace>          writes <other-plugin-dir>/src/Core/Kit
 *   php tools/sync-kit.php <other-plugin-dir> <Other\Namespace> --check  exits 1 if that copy differs from this Kit
 *
 * The other plugin's CI runs --check against the tagged cobro-redsys release it copied from.
 */

const SOURCE_NAMESPACE = 'facilo\\cobroredsys\\Core\\Kit';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php tools/sync-kit.php <other-plugin-dir> <Other\\Namespace> [--check]\n");
    exit(2);
}
[, $target, $namespace] = $argv;
$check = in_array('--check', $argv, true);
$namespace = trim($namespace, '\\');
if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $namespace)) {
    fwrite(STDERR, "Not a PHP namespace: $namespace\n");
    exit(2);
}

$source = dirname(__DIR__) . '/src/Core/Kit';
$dest = rtrim($target, '/') . '/src/Core/Kit';
$version = json_decode((string)file_get_contents(dirname(__DIR__) . '/composer.json'), true)['version'] ?? 'dev';

$expected = [];
foreach (glob("$source/*.php") as $file) {
    $code = (string)file_get_contents($file);
    $code = str_replace(SOURCE_NAMESPACE, $namespace . '\\Core\\Kit', $code);
    $code = preg_replace('/^<\?php\n/', "<?php\n\n// Copied from facilo/cobro-redsys $version by tools/sync-kit.php. Change it there, not here.\n", $code, 1);
    $expected[basename($file)] = $code;
}

$actual = [];
foreach (glob("$dest/*.php") ?: [] as $file) {
    $actual[basename($file)] = (string)file_get_contents($file);
}

if ($check) {
    $problems = [];
    foreach ($expected as $name => $code) {
        if (!isset($actual[$name])) {
            $problems[] = "missing $name";
        } elseif ($actual[$name] !== $code) {
            $problems[] = "changed $name";
        }
    }
    foreach (array_diff_key($actual, $expected) as $name => $_) {
        $problems[] = "extra $name";
    }
    if ($problems) {
        fwrite(STDERR, "Kit copy differs from cobro-redsys $version: " . implode(', ', $problems) . "\n");
        exit(1);
    }
    echo 'Kit copy matches cobro-redsys ' . $version . ' (' . count($expected) . " files)\n";
    exit(0);
}

if (!is_dir($dest) && !mkdir($dest, 0775, true)) {
    fwrite(STDERR, "Can't create $dest\n");
    exit(1);
}
foreach (array_diff_key($actual, $expected) as $name => $_) {
    unlink("$dest/$name");
}
foreach ($expected as $name => $code) {
    file_put_contents("$dest/$name", $code);
}
echo 'Copied ' . count($expected) . " Kit files to $dest as $namespace\\Core\\Kit\n";
