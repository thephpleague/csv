<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([
        \Rector\TypeDeclaration\Rector\ClassLike\OwnClassNameToSelfRector::class,
        \Rector\TypeDeclaration\Rector\ClassLike\OwnClassTypeToSelfRector::class,
    ])
    ->withPaths([__DIR__.'/src'])
    ->withPhpSets(php83: true);
