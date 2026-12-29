<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src'])
    ->withRules([
        \Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector::class,
        \Rector\CodeQuality\Rector\Identical\SimplifyArraySearchRector::class,
    ])
    ->withPhpSets(php83: true);
