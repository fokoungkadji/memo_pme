<?php

/**
 * Chargement des classes du banc d'évaluation (sans toucher à l'autoload de composer).
 */

declare(strict_types=1);

spl_autoload_register(function (string $class): void {
    $prefix = 'Scripts\\RagEval\\';

    if (str_starts_with($class, $prefix)) {
        $file = __DIR__.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        if (is_file($file)) {
            require $file;
        }
    }
});
