<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen;

use PHPUnit\Framework\TestCase;
use Smithy\Codegen\CodegenSettings;
use Smithy\Codegen\Model\SmithyModel;
use Smithy\Codegen\PhpSymbolProvider;

/**
 * Focused unit tests for {@see PhpSymbolProvider} - specifically the
 * reserved-word rewriting rule.
 *
 * These tests build a tiny in-memory Smithy AST model (via
 * {@see SmithyModel::fromJson}) and assert that shape names which
 * would otherwise collide with PHP reserved identifiers get
 * prefixed with the service short name.
 */
final class PhpSymbolProviderTest extends TestCase
{
    public function testReservedShapeNameGetsServicePrefix(): void
    {
        $provider = $this->buildProvider(['Object']);
        self::assertSame(
            'S3Object',
            $provider->toShortClassName('com.amazonaws.s3#Object')
        );
        self::assertSame(
            'Aws\\S3\\Shape\\S3Object',
            $provider->toClassName('com.amazonaws.s3#Object')
        );
    }

    public function testNonReservedShapeNameIsUnchanged(): void
    {
        $provider = $this->buildProvider(['Object', 'Bucket']);
        self::assertSame(
            'Bucket',
            $provider->toShortClassName('com.amazonaws.s3#Bucket')
        );
    }

    public function testAllReservedClassNamesAreRewritten(): void
    {
        $names = [
            '__halt_compiler',
            'abstract', 'and', 'array', 'as',
            'break',
            'callable', 'case', 'catch', 'class', 'clone', 'const',
            'continue',
            'declare', 'default', 'die', 'do',
            'echo', 'else', 'elseif', 'empty',
            'enddeclare', 'endfor', 'endforeach', 'endif',
            'endswitch', 'endwhile', 'eval', 'exit', 'extends',
            'final', 'finally', 'fn', 'for', 'foreach', 'function',
            'global', 'goto',
            'if', 'implements', 'include', 'include_once',
            'instanceof', 'insteadof', 'interface', 'isset',
            'list',
            'match',
            'namespace', 'new',
            'or',
            'print', 'private', 'protected', 'public',
            'readonly', 'require', 'require_once', 'return',
            'static', 'switch',
            'throw', 'trait', 'try',
            'unset', 'use',
            'var',
            'while',
            'xor',
            'yield',
            '__class__', '__dir__', '__file__', '__function__', '__line__',
            '__method__', '__namespace__', '__property__', '__trait__',
            'parent', 'self',
            'int', 'float', 'bool', 'string', 'true', 'false', 'null',
            'void', 'iterable', 'object', 'mixed', 'never',
            'enum', 'resource', 'numeric'
        ];
        $provider = $this->buildProvider($names);
        foreach ($names as $name) {
            self::assertSame(
                'S3' . $name,
                $provider->toShortClassName('com.amazonaws.s3#' . $name),
                "Reserved name '{$name}' should be prefixed"
            );
        }
    }

    public function testReservedNameMatchingIsCaseInsensitive(): void
    {
        $provider = $this->buildProvider(['cLaSs']);

        self::assertSame(
            'S3cLaSs',
            $provider->toShortClassName('com.amazonaws.s3#cLaSs')
        );
    }

    public function testErrorShapeGetsExceptionSuffix(): void
    {
        // Error shapes must render with an `Exception` suffix on the PHP
        // class name - every downstream consumer relies on this being
        // handled centrally in `toShortClassName()`. Without it the
        // operation-level error class list, structure `extends`, and
        // schema registry each spelled the name differently and blew up
        // at first-fault dispatch (see BucketAlreadyExists regression).
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.amazonaws.s3#BucketAlreadyExists' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );

        self::assertSame(
            'BucketAlreadyExistsException',
            $provider->toShortClassName('com.amazonaws.s3#BucketAlreadyExists')
        );
        self::assertSame(
            'Aws\\S3\\Exception\\BucketAlreadyExistsException',
            $provider->toClassName('com.amazonaws.s3#BucketAlreadyExists')
        );
    }

    public function testErrorSuffixIsIdempotent(): void
    {
        // An error shape that already ends in `Exception` (e.g. a hand-
        // authored `AwsException`) must not double-suffix into
        // `AwsExceptionException`. The rule lives on `toShortClassName`
        // itself so any downstream `str_ends_with` guard the callers
        // used to carry can be safely removed.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.amazonaws.s3#AlreadySuffixedException' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );
        self::assertSame(
            'AlreadySuffixedException',
            $provider->toShortClassName(
                'com.amazonaws.s3#AlreadySuffixedException'
            )
        );
    }

    public function testErrorKeepsItsNameWhenTheSuffixedNameIsTaken(): void
    {
        // The two not-found errors of the CloudWatch model. With the
        // suffix, `ResourceNotFound` would take the class name of
        // `ResourceNotFoundException`, and the two shapes would share
        // one class and one schema registry property.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.amazonaws.cloudwatch#ResourceNotFound' => [
                    'type' => 'structure',
                    'traits' => [
                        'aws.protocols#awsQueryError' => [
                            'code' => 'ResourceNotFound',
                            'httpResponseCode' => 404
                        ],
                        'smithy.api#error' => 'client',
                        'smithy.api#httpError' => 404
                    ]
                ],
                'com.amazonaws.cloudwatch#ResourceNotFoundException' => [
                    'type' => 'structure',
                    'traits' => [
                        'aws.protocols#awsQueryError' => [
                            'code' => 'ResourceNotFoundException',
                            'httpResponseCode' => 404
                        ],
                        'smithy.api#error' => 'client',
                        'smithy.api#httpError' => 404
                    ]
                ],
                'com.amazonaws.cloudwatch#InvalidNextToken' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(
                namespace: 'Aws\\CloudWatch',
                outputDir: '/tmp/out'
            )
        );

        self::assertSame(
            'ResourceNotFound',
            $provider->toShortClassName(
                'com.amazonaws.cloudwatch#ResourceNotFound'
            )
        );
        self::assertSame(
            'Aws\\CloudWatch\\Exception\\ResourceNotFound',
            $provider->toClassName('com.amazonaws.cloudwatch#ResourceNotFound')
        );
        self::assertSame(
            'ResourceNotFoundException',
            $provider->toShortClassName(
                'com.amazonaws.cloudwatch#ResourceNotFoundException'
            )
        );
        // An error with no such neighbor gets the suffix as before.
        self::assertSame(
            'InvalidNextTokenException',
            $provider->toShortClassName(
                'com.amazonaws.cloudwatch#InvalidNextToken'
            )
        );
    }

    public function testErrorSuffixClashCountsEachShapeWithAClass(): void
    {
        // A structure, an enum and a union each get a class and a schema
        // registry property. The class of a shape that is not an error
        // is in another namespace, but the registry has one property for
        // each class name, and PHP class names ignore case.
        $others = [
            'structure' => ['type' => 'structure'],
            'enum' => [
                'type' => 'enum',
                'members' => ['A' => [
                    'target' => 'smithy.api#Unit',
                    'traits' => ['smithy.api#enumValue' => 'a']
                ]]
            ],
            'intEnum' => [
                'type' => 'intEnum',
                'members' => ['A' => [
                    'target' => 'smithy.api#Unit',
                    'traits' => ['smithy.api#enumValue' => 1]
                ]]
            ],
            'union' => [
                'type' => 'union',
                'members' => ['a' => ['target' => 'smithy.api#String']]
            ]
        ];
        foreach ($others as $kind => $other) {
            $model = SmithyModel::fromJson(\json_encode([
                'smithy' => '2.0',
                'shapes' => [
                    'com.example#ItemMissing' => [
                        'type' => 'structure',
                        'traits' => ['smithy.api#error' => 'client']
                    ],
                    'com.example#ITEMMISSINGEXCEPTION' => $other
                ]
            ], JSON_THROW_ON_ERROR));
            $provider = new PhpSymbolProvider(
                $model,
                new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
            );

            self::assertSame(
                'ItemMissing',
                $provider->toShortClassName('com.example#ItemMissing'),
                $kind
            );
            self::assertSame(
                'ITEMMISSINGEXCEPTION',
                $provider->toShortClassName(
                    'com.example#ITEMMISSINGEXCEPTION'
                ),
                $kind
            );
        }
    }

    public function testErrorSuffixClashIgnoresAMixin(): void
    {
        // A mixin gets no class, so its name is free for the error.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.example#ItemMissing' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ],
                'com.example#ItemMissingException' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#mixin' => (object) []]
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );

        self::assertSame(
            'ItemMissingException',
            $provider->toShortClassName('com.example#ItemMissing')
        );
    }

    public function testErrorGetsTheSuffixBesideNearNames(): void
    {
        // Only a class with the whole suffixed name takes it. Each name
        // here starts with it, ends with it, or is a part of it.
        $shapes = [
            'com.example#ItemMissing' => [
                'type' => 'structure',
                'traits' => ['smithy.api#error' => 'client']
            ]
        ];
        $near = [
            'ItemMissingExceptions',
            'AnItemMissingException',
            'MissingException',
            'ItemMissingExcept',
            'Missing'
        ];
        foreach ($near as $name) {
            $shapes['com.example#' . $name] = ['type' => 'structure'];
        }
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => $shapes
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );

        self::assertSame(
            'ItemMissingException',
            $provider->toShortClassName('com.example#ItemMissing')
        );
        foreach ($near as $name) {
            self::assertSame(
                $name,
                $provider->toShortClassName('com.example#' . $name)
            );
        }
    }

    public function testErrorSuffixClashUsesTheNamesOfTheMap(): void
    {
        // Two shapes named `ItemException` share a short name, so the
        // second one gets the class name `BItemException`. That is the
        // suffixed name of the error `BItem`.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.example.a#ItemException' => ['type' => 'structure'],
                'com.example.b#ItemException' => ['type' => 'structure'],
                'com.example.c#BItem' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );

        self::assertSame(
            'BItemException',
            $provider->toShortClassName('com.example.b#ItemException')
        );
        self::assertSame(
            'BItem',
            $provider->toShortClassName('com.example.c#BItem')
        );
    }

    public function testErrorSuffixClashCountsOnlyGeneratedShapes(): void
    {
        // `FooException` is in the model, but the operation set leaves it
        // out of the client. The error `Foo` gets the class name
        // `FooException`, so a caller of the trimmed client that catches
        // `FooException` still catches the error.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.example#Service' => [
                    'type' => 'service',
                    'version' => '2026-12-12',
                    'operations' => [
                        ['target' => 'com.example#GetThing'],
                        ['target' => 'com.example#PutThing']
                    ]
                ],
                'com.example#GetThing' => [
                    'type' => 'operation',
                    'errors' => [['target' => 'com.example#Foo']]
                ],
                'com.example#PutThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'com.example#FooException']
                ],
                'com.example#FooException' => ['type' => 'structure'],
                'com.example#Foo' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $trimmed = new PhpSymbolProvider(
            $model,
            new CodegenSettings(
                namespace: 'Aws\\S3',
                outputDir: '/tmp/out',
                operationSet: ['GetThing']
            )
        );
        $full = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );

        self::assertSame(
            'FooException',
            $trimmed->toShortClassName('com.example#Foo')
        );
        // The full client generates both shapes, so the error keeps its
        // own name there.
        self::assertSame('Foo', $full->toShortClassName('com.example#Foo'));
        self::assertSame(
            'FooException',
            $full->toShortClassName('com.example#FooException')
        );
    }

    public function testNonErrorStructureDoesNotGetExceptionSuffix(): void
    {
        // Regression guard: only the `error`-trait carriers pick up the
        // suffix. Any plain structure that happens to be named `Error`
        // (or `Exception`) stays as-is.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.amazonaws.s3#PlainStruct' => ['type' => 'structure']
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(namespace: 'Aws\\S3', outputDir: '/tmp/out')
        );
        self::assertSame(
            'PlainStruct',
            $provider->toShortClassName('com.amazonaws.s3#PlainStruct')
        );
    }

    public function testReservedNamePreEmptsCollisionResolution(): void
    {
        // Two shapes both bare-named `Object` in different namespaces -
        // both should end up prefixed with the service short name and
        // the second one should acquire the standard collision suffix.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'com.amazonaws.s3#Object' => ['type' => 'structure'],
                'com.amazonaws.s3.sub#Object' => ['type' => 'structure']
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Aws\\S3',
            outputDir: '/tmp/out'
        );
        $provider = new PhpSymbolProvider($model, $settings);

        // First (alphabetical) shape keeps `S3Object`, the second gets
        // the namespace-derived prefix on top.
        self::assertSame(
            'S3Object',
            $provider->toShortClassName('com.amazonaws.s3#Object')
        );
        self::assertSame(
            'SubS3Object',
            $provider->toShortClassName('com.amazonaws.s3.sub#Object')
        );
    }

    public function testReservedRewriteParticipatesInCollisionResolution(): void
    {
        $provider = $this->buildProvider(['Class', 'S3Class']);

        self::assertSame(
            'S3Class',
            $provider->toShortClassName('com.amazonaws.s3#Class')
        );
        self::assertSame(
            'S3S3Class',
            $provider->toShortClassName('com.amazonaws.s3#S3Class')
        );
    }

    public function testUnitResolvesToTheRuntimeClass(): void
    {
        $provider = $this->buildProvider(['Bucket']);

        self::assertSame(
            'Smithy\\Core\\Unit',
            $provider->toClassName('smithy.api#Unit')
        );
        self::assertSame(
            'Unit',
            $provider->toShortClassName('smithy.api#Unit')
        );
        $type = $provider->toPhpType('smithy.api#Unit');
        self::assertSame('Unit', $type->typeHint);
        self::assertSame('Smithy\\Core\\Unit', $type->fqcn);
    }

    public function testModelShapeNamedUnitKeepsItsName(): void
    {
        $provider = $this->buildProvider(['Unit']);

        self::assertSame(
            'Unit',
            $provider->toShortClassName('com.amazonaws.s3#Unit')
        );
        self::assertSame(
            'Aws\\S3\\Shape\\Unit',
            $provider->toClassName('com.amazonaws.s3#Unit')
        );
        self::assertSame(
            'Smithy\\Core\\Unit',
            $provider->toClassName('smithy.api#Unit')
        );
    }

    public function testPreludeUnitInTheModelLeavesShapeNamesAlone(): void
    {
        // `software.example#Unit` sorts after `smithy.api#Unit`, so a
        // prelude entry in the model would otherwise take the bare name.
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.api#Unit' => ['type' => 'structure'],
                'software.example#Unit' => ['type' => 'structure']
            ]
        ], JSON_THROW_ON_ERROR));
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/out'
            )
        );

        self::assertSame(
            'Unit',
            $provider->toShortClassName('software.example#Unit')
        );
        self::assertSame(
            'Smithy\\Core\\Unit',
            $provider->toClassName('smithy.api#Unit')
        );
    }

    public function testSparseCollectionDocTypesAllowNullValues(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#SparseList": {
            "type": "list",
            "member": {"target": "smithy.api#String"},
            "traits": {"smithy.api#sparse": {}}
        },
        "smithy.example#SparseMap": {
            "type": "map",
            "key": {"target": "smithy.api#String"},
            "value": {"target": "smithy.api#String"},
            "traits": {"smithy.api#sparse": {}}
        },
        "smithy.example#DenseList": {
            "type": "list",
            "member": {"target": "smithy.api#String"}
        },
        "smithy.example#DenseMap": {
            "type": "map",
            "key": {"target": "smithy.api#String"},
            "value": {"target": "smithy.api#String"}
        }
    }
}
JSON);
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/out'
            )
        );

        self::assertSame(
            'list<string|null>',
            $provider->toPhpType('smithy.example#SparseList')->docType
        );
        self::assertSame(
            'list<string|null>|null',
            $provider->toPhpType(
                'smithy.example#SparseList'
            )->nullableDocType()
        );
        self::assertSame(
            'array<string, string|null>',
            $provider->toPhpType('smithy.example#SparseMap')->docType
        );
        self::assertSame(
            'array<string, string|null>|null',
            $provider->toPhpType(
                'smithy.example#SparseMap'
            )->nullableDocType()
        );
        self::assertSame(
            'list<string>',
            $provider->toPhpType('smithy.example#DenseList')->docType
        );
        self::assertSame(
            'array<string, string>',
            $provider->toPhpType('smithy.example#DenseMap')->docType
        );
    }

    public function testCollectionDocTypesFullyQualifyNestedClasses(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Child": {"type": "structure"},
        "smithy.example#Children": {
            "type": "list",
            "member": {"target": "smithy.example#Child"}
        },
        "smithy.example#ChildrenByName": {
            "type": "map",
            "key": {"target": "smithy.api#String"},
            "value": {"target": "smithy.example#Children"}
        }
    }
}
JSON);
        $provider = new PhpSymbolProvider(
            $model,
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/out'
            )
        );

        $type = $provider->toPhpType('smithy.example#ChildrenByName');
        self::assertSame(
            'array<string, list<\\Smithy\\Example\\Shape\\Child>>',
            $type->docType
        );
    }

    /**
     * Build a provider whose model contains one empty structure per
     * given short name, all in the `com.amazonaws.s3` namespace,
     * configured for the `Aws\S3` output namespace.
     *
     * @param list<string> $names
     */
    private function buildProvider(array $names): PhpSymbolProvider
    {
        $shapes = [];
        foreach ($names as $name) {
            $shapes['com.amazonaws.s3#' . $name] = ['type' => 'structure'];
        }
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => $shapes
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Aws\\S3',
            outputDir: '/tmp/out'
        );
        return new PhpSymbolProvider($model, $settings);
    }
}
