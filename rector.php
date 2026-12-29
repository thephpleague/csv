<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\CodeQuality\Rector\Expression\InlineIfToExplicitIfRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitSelfCallRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeFromPropertyTypeRector;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src'])
    ->withPhpSets(php83: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        phpunitCodeQuality: true,
        phpunitNarrowAsserts: true,
        phpunitMockToStub: true,
    )
    ->withRules([
        PreferPHPUnitSelfCallRector::class,
    ])
    ->withSkip([
        // the opposite of PreferPHPUnitSelfCallRector
        PreferPHPUnitThisCallRector::class,
        // "condition || throw" is the preferred style
        InlineIfToExplicitIfRector::class,
        // "null === $value" is the preferred style
        ExplicitNullableObjectInstanceRector::class,
        DirnameDirConcatStringToDirectStringPathRector::class,
        // class names in the #[Deprecated] messages
        StringClassNameToClassConstantRector::class,
        // the tests set variables to null to release file handles
        RemoveUnusedVariableAssignRector::class,
        // tests a setter with an untyped parameter
        AddParamTypeFromPropertyTypeRector::class => [__DIR__.'/src/Serializer/DenormalizerTest.php'],
    ]);
