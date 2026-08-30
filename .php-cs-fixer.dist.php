<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$paths = array_values(array_filter(
    [__DIR__.'/src', __DIR__.'/tests', __DIR__.'/config'],
    static fn (string $path): bool => is_dir($path),
));

$finder = Finder::create()
    ->files()
    ->name('*.php')
    ->notName('reference.php');

if ([] !== $paths) {
    $finder->in($paths);
}

return (new Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
        ],
    ])
    ->setFinder($finder);
