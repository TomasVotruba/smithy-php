<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Codegen\CodeGenerator;
use Smithy\Codegen\CodegenContext;
use Smithy\Codegen\CodegenSettings;
use Smithy\Codegen\Generator\GeneratedFile;
use Smithy\Codegen\Integration\AbstractCodegenIntegration;
use Smithy\Codegen\Model\SmithyModel;
use Smithy\Codegen\PhpSymbolProviderInterface;
use Smithy\Codegen\PhpType;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\Utils\ArrayShapeSerializer;
use Smithy\Core\Unit;
use Smithy\Tests\Codegen\Integration\Utils\{
    CollidingIntegration,
    LifecycleIntegration,
    NamespaceChangingIntegration,
    NormalizedCollidingIntegration,
    PosixDistinctPathIntegration,
    PropertyNameIntegration,
    SchemaAccessorCollisionIntegration,
    UnitNameIntegration
};

#[CoversClass(CodeGenerator::class)]
#[CoversClass(CodegenContext::class)]
final class CodegenIntegrationTest extends TestCase
{
    public function testAppliesEveryIntegrationPhase(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Original',
            outputDir: '/tmp/integration-output',
            organization: 'flat'
        );
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );

        $files = (new CodeGenerator(
            $settings,
            $model,
            [new LifecycleIntegration()]
        ))->generate();
        $filesByName = [];
        foreach ($files as $file) {
            $filesByName[\basename($file->path)] = $file;
        }

        $this->assertArrayHasKey('Human.php', $filesByName);
        $this->assertStringContainsString(
            'namespace Smithy\\Integrated;',
            $filesByName['Human.php']->content
        );
        $this->assertStringContainsString(
            'Integration documentation',
            $filesByName['Human.php']->content
        );
        $this->assertStringContainsString(
            '$integratedName',
            $filesByName['Human.php']->content
        );
        $this->assertArrayHasKey('IntegrationMetadata.php', $filesByName);
        $this->assertStringContainsString(
            'built-in files: ',
            $filesByName['IntegrationMetadata.php']->content
        );
    }

    public function testRejectsAdditionalFilePathCollisions(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/integration-output',
            organization: 'flat'
        );
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Multiple generators emitted /tmp/integration-output/Human.php'
        );

        (new CodeGenerator(
            $settings,
            $model,
            [new CollidingIntegration()]
        ))->generate();
    }

    public function testRejectsNormalizedAdditionalFilePathCollisions(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/integration-output',
            organization: 'flat'
        );
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Multiple generators emitted '
                . '/tmp/integration-output/./Human.php'
        );

        (new CodeGenerator(
            $settings,
            $model,
            [new NormalizedCollidingIntegration()]
        ))->generate();
    }

    public function testPreservesPosixBackslashesInAdditionalFilePaths(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped(
                'Backslashes are directory separators on Windows.'
            );
        }

        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/integration-output',
            organization: 'flat'
        );
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );

        $files = (new CodeGenerator(
            $settings,
            $model,
            [new PosixDistinctPathIntegration()]
        ))->generate();
        $paths = \array_map(
            static fn(GeneratedFile $file): string => $file->path,
            $files
        );

        $this->assertContains(
            '/tmp/integration-output/meta\\index.php',
            $paths
        );
        $this->assertContains(
            '/tmp/integration-output/meta/index.php',
            $paths
        );
    }

    public function testRejectsGeneratedShapeNamespaceChanges(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/integration-output',
            organization: 'flat'
        );
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Codegen integration moved smithy.example#Human outside '
                . 'the configured Smithy\\Example namespace: '
                . 'Vendor\\Dto\\Human'
        );

        new CodeGenerator(
            $settings,
            $model,
            [new NamespaceChangingIntegration()]
        );
    }

    public function testRejectsDuplicateSchemaAccessorNames(): void
    {
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#ExampleService' => [
                    'type' => 'service',
                    'version' => '1.0',
                    'operations' => [
                        ['target' => 'smithy.example#GetRecord']
                    ]
                ],
                'smithy.example#GetRecord' => [
                    'type' => 'operation',
                    'input' => [
                        'target' => 'smithy.example#GetRecordInput'
                    ],
                    'output' => [
                        'target' => 'smithy.example#GetRecordOutput'
                    ]
                ],
                'smithy.example#GetRecordInput' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.example#GetRecordOutput' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Codegen integrations assigned schema accessor Record to both '
                . 'smithy.example#GetRecordInput and '
                . 'smithy.example#GetRecordOutput'
        );

        (new CodeGenerator(
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/integration-output'
            ),
            $model,
            [new SchemaAccessorCollisionIntegration()]
        ))->generate();
    }

    public function testDecoratedPropertiesWorkWithRuntimeArrayHelpers(): void
    {
        $namespace = 'Smithy\\Tests\\Codegen\\Integration\\RuntimeGenerated';
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Human' => [
                    'type' => 'structure',
                    'members' => [
                        'name' => ['target' => 'smithy.api#String']
                    ]
                ]
            ]
        ]);
        $files = (new CodeGenerator(
            new CodegenSettings(
                namespace: $namespace,
                outputDir: '/tmp/integration-runtime-output',
                organization: 'flat',
                arrayAccess: [
                    'enabled' => true,
                    'categories' => ['all']
                ]
            ),
            $model,
            [new PropertyNameIntegration()]
        ))->generate();
        $filesByName = [];
        foreach ($files as $file) {
            $filesByName[\basename($file->path)] = $file;
        }
        foreach (['Schemas.php', 'Human.php'] as $fileName) {
            eval($this->evalSource($filesByName[$fileName]->content));
        }

        $className = self::generatedClass($namespace, 'Human');
        self::assertTrue(\is_a(
            $className,
            SerializableStructInterface::class,
            true
        ));
        $human = ArrayShapeSerializer::fromArray(
            $className,
            ['name' => 'Sam']
        );

        $this->assertSame('Sam', \get_object_vars($human)['integratedName']);
        $this->assertInstanceOf(\ArrayAccess::class, $human);
        $this->assertArrayHasKey('name', $human);
        $this->assertSame('Sam', $human['name']);
    }

    public function testImplicitUnitReferencesUseTheRuntimeClass(): void
    {
        $namespace =
            'Smithy\\Tests\\Codegen\\Integration\\UnitRuntimeGenerated';
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Ping' => [
                    'type' => 'operation'
                ]
            ]
        ]);
        $files = (new CodeGenerator(
            new CodegenSettings(
                namespace: $namespace,
                outputDir: '/tmp/integration-output',
                organization: 'flat'
            ),
            $model,
            [new PropertyNameIntegration()]
        ))->generate();
        $filesByName = [];
        foreach ($files as $file) {
            $filesByName[\basename($file->path)] = $file;
        }

        $this->assertArrayNotHasKey('Unit.php', $filesByName);
        eval($this->evalSource($filesByName['PingOperation.php']->content));

        $operationClass = $namespace . '\\PingOperation';
        $operation = $operationClass::instance();

        $this->assertSame(Unit::class, $operation::INPUT_CLASS);
        $this->assertSame(Unit::class, $operation::OUTPUT_CLASS);
        $this->assertInstanceOf(Unit::class, $operation->createInput([]));
        $this->assertInstanceOf(Unit::class, $operation->createOutput([]));
    }

    /**
     * @param array<string, array<string, mixed>> $shapes
     */
    #[DataProvider('modelsForUnitSymbols')]
    public function testRejectsSymbolProvidersThatMoveTheUnitClass(
        array $shapes
    ): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Codegen integration moved smithy.api#Unit away from the '
                . 'runtime class ' . Unit::class . ': Smithy\\Core\\EmptyShape '
                . '(short name EmptyShape). Map smithy.api#Unit to '
                . Unit::class . ' with the short name Unit: generated code '
                . 'has no Unit class.'
        );

        new CodeGenerator(
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/integration-output',
                organization: 'flat'
            ),
            SmithyModel::fromArray(['smithy' => '2.0', 'shapes' => $shapes]),
            [new UnitNameIntegration()]
        );
    }

    public function testRejectsSymbolProvidersThatRenameOnlyTheUnitShortName(): void
    {
        $integration = new class extends AbstractCodegenIntegration {
            public function decorateSymbolProvider(
                PhpSymbolProviderInterface $symbolProvider,
                SmithyModel $model,
                CodegenSettings $settings
            ): PhpSymbolProviderInterface
            {
                return new class ($symbolProvider) implements
                    PhpSymbolProviderInterface
                {
                    public function __construct(
                        private readonly PhpSymbolProviderInterface $delegate
                    ) {}

                    public function toPhpType(string $shapeId): PhpType
                    {
                        return $this->delegate->toPhpType($shapeId);
                    }

                    public function toMemberType(
                        string $parentShapeId,
                        string $memberName
                    ): PhpType
                    {
                        return $this->delegate->toMemberType(
                            $parentShapeId,
                            $memberName
                        );
                    }

                    public function toPropertyName(string $memberName): string
                    {
                        return $this->delegate->toPropertyName($memberName);
                    }

                    public function toClassName(string $shapeId): string
                    {
                        return $this->delegate->toClassName($shapeId);
                    }

                    public function toShortClassName(string $shapeId): string
                    {
                        return $shapeId === 'smithy.api#Unit'
                            ? 'EmptyShape'
                            : $this->delegate->toShortClassName($shapeId);
                    }
                };
            }
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'runtime class ' . Unit::class . ': ' . Unit::class . ' '
                . '(short name EmptyShape)'
        );

        new CodeGenerator(
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/integration-output',
                organization: 'flat'
            ),
            SmithyModel::fromArray([
                'smithy' => '2.0',
                'shapes' => [
                    'smithy.example#Ping' => ['type' => 'operation']
                ]
            ]),
            [$integration]
        );
    }

    /**
     * @return array<string, array{array<string, array<string, mixed>>}>
     */
    public static function modelsForUnitSymbols(): array
    {
        return [
            'operation without input or output' => [[
                'smithy.example#Ping' => ['type' => 'operation']
            ]],
            'union variant of the unit type' => [[
                'smithy.example#Choice' => [
                    'type' => 'union',
                    'members' => [
                        'none' => ['target' => 'smithy.api#Unit']
                    ]
                ]
            ]],
            'no reference to the unit type' => [[
                'smithy.example#Human' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]]
        ];
    }

    public function testDoesNotValidateUnusedSyntheticUnit(): void
    {
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Unit' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.api#Unit' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ]);

        $files = (new CodeGenerator(
            new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: '/tmp/integration-output',
                organization: 'flat'
            ),
            $model
        ))->generate();

        $this->assertNotEmpty($files);
    }

    public function testDecoratedErrorMessagePropertyPopulatesExceptionMessage(): void
    {
        $namespace =
            'Smithy\\Tests\\Codegen\\Integration\\ErrorRuntimeGenerated';
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#BadRequest' => [
                    'type' => 'structure',
                    'members' => [
                        'Message' => ['target' => 'smithy.api#String']
                    ],
                    'traits' => [
                        'smithy.api#error' => 'client'
                    ]
                ]
            ]
        ]);
        $files = (new CodeGenerator(
            new CodegenSettings(
                namespace: $namespace,
                outputDir: '/tmp/integration-output',
                organization: 'flat'
            ),
            $model,
            [new PropertyNameIntegration()]
        ))->generate();
        $filesByName = [];
        foreach ($files as $file) {
            $filesByName[\basename($file->path)] = $file;
        }

        $this->assertStringContainsString(
            'parent::__construct($errorMessage ?? \'\', ErrorFault::Client);',
            $filesByName['BadRequestException.php']->content
        );
        eval($this->evalSource($filesByName['Schemas.php']->content));
        eval($this->evalSource($filesByName['BadRequestException.php']->content));

        $className = self::generatedClass($namespace, 'BadRequestException');
        $error = new $className(errorMessage: 'Invalid request');

        $this->assertInstanceOf(\Throwable::class, $error);
        $this->assertSame('Invalid request', $error->getMessage());
    }

    /**
     * Name a class that an earlier eval() declared.
     *
     * @return class-string
     */
    /**
     * @return class-string
     */
    private static function generatedClass(
        string $namespace,
        string $name
    ): string
    {
        $class = $namespace . '\\' . $name;
        self::assertTrue(\class_exists($class));

        return $class;
    }

    private function evalSource(string $source): string
    {
        return (string) \preg_replace(
            '/^<\?php\s+(?:\/\*.*?\*\/\s+)?'
            . 'declare\(strict_types=1\);\s*/s',
            '',
            $source
        );
    }
}
