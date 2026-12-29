<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;

return RectorConfig::configure()
    ->withRules([
        \Rector\TypeDeclaration\Rector\ClassLike\OwnClassNameToSelfRector::class,
        \Rector\TypeDeclaration\Rector\ClassLike\OwnClassTypeToSelfRector::class,
    ])
    ->withPaths([__DIR__.'/src'])
    ->withRules([
        \Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector::class,
        \Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector::class,
        \Rector\CodeQuality\Rector\Identical\SimplifyArraySearchRector::class,
    ])
    ->withPhpSets(php83: true)
    ->withPreparedSets(
        phpunitCodeQuality: true,
        phpunitNarrowAsserts: true,
        phpunitMockToStub: true,
    )
    ->withSkip([
        // the tests use self::assert*()
        PreferPHPUnitThisCallRector::class,
    ]);
