<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src'])
    ->withPhpSets(php83: true)
    ->withRules([
        \Rector\PHPUnit\CodeQuality\Rector\Foreach_\SimplifyForeachInstanceOfRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\FlipAssertRector::class,
    ]);
