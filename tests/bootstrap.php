<?php
// Core tests need no Craft, only this package's own classes.
$autoload = getenv('COBRO_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
require $autoload;
spl_autoload_register(function (string $class) {
    $prefix = 'facilo\\cobroredsys\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
