<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Codec\Xml\XmlCodec;
use Smithy\Codegen\CodeGenerator;
use Smithy\Codegen\CodegenSettings;
use Smithy\Codegen\Generator\GeneratedFile;
use Smithy\Codegen\Integration\AbstractCodegenIntegration;
use Smithy\Codegen\Model\SmithyModel;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Shape\ArraySerializableTrait;
use Smithy\Core\Shape\FromMembersTrait;
use Smithy\Core\Shape\OperationInterface;
use Smithy\Core\Shape\ReadonlyArrayAccessTrait;
use Smithy\Core\Unit;
use Smithy\Http\Message\Response;
use Smithy\Protocol\Aws\{
    AwsProtocolException,
    RestXmlErrorDeserializer
};
use Smithy\Tests\Codegen\Fixtures\AutoloadedParentException;

final class CodeGeneratorTest extends TestCase
{
    private SmithyModel $model;
    private CodegenSettings $settings;

    protected function setUp(): void
    {
        $this->model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/person-model.json'
        );
        $this->settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: sys_get_temp_dir() . '/smithy-php-test-' . uniqid(),
            organization: 'flat'
        );
    }

    public function testGeneratesStructureShapes(): void
    {
        $generator = new CodeGenerator($this->settings, $this->model);
        $files = $generator->generate();

        // Should have generated files for modeled structures.
        // Plus enums: Status, Priority
        // Plus unions: Payload
        // Minus: Event (mixin), HumanList (list), OrderId (string), prelude
        // shapes
        $fileNames = array_map(fn(GeneratedFile $f): string => basename($f->path), $files);

        $this->assertContains('Human.php', $fileNames);
        $this->assertContains('Parents.php', $fileNames);
        $this->assertContains('Address.php', $fileNames);
        $this->assertContains('QueryEvent.php', $fileNames);
        $this->assertContains('NewOrderEvent.php', $fileNames);
        $this->assertContains('ReturnEvent.php', $fileNames);
        $this->assertContains('Status.php', $fileNames);
        $this->assertContains('Priority.php', $fileNames);
        $this->assertContains('Payload.php', $fileNames);
        $this->assertContains('ExampleException.php', $fileNames);

        $errorFile = $this->findFile($files, 'ComplexErrorException.php');
        $this->assertInstanceOf(GeneratedFile::class, $errorFile);
        $this->assertStringContainsString(
            'extends ExampleException',
            $errorFile->content
        );

        // Should NOT generate mixin shapes
        $this->assertNotContains('Event.php', $fileNames);
    }

    public function testGeneratesValidPhpForReservedShapeNames(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Class' => ['type' => 'structure'],
                'smithy.example#Function' => ['type' => 'structure'],
                'smithy.example#Array' => ['type' => 'structure'],
                'smithy.example#Default' => ['type' => 'structure'],
                'smithy.example#Namespace' => ['type' => 'structure']
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );

        foreach ([
            'ExampleClass.php',
            'ExampleFunction.php',
            'ExampleArray.php',
            'ExampleDefault.php',
            'ExampleNamespace.php'
        ] as $fileName) {
            $this->assertContains($fileName, $fileNames);
            $file = $this->findFile($files, $fileName);
            $this->assertInstanceOf(GeneratedFile::class, $file);
            $this->assertValidPhp($file->content);
        }
    }

    public function testStructureHasCorrectContent(): void
    {
        $generator = new CodeGenerator($this->settings, $this->model);
        $files = $generator->generate();

        $humanFile = $this->findFile($files, 'Human.php');
        $this->assertInstanceOf(GeneratedFile::class, $humanFile);

        $content = $humanFile->content;

        // Check PHP file structure
        $this->assertStringContainsString('<?php', $content);
        $this->assertStringContainsString('declare(strict_types=1);', $content);
        $this->assertStringContainsString(
            'namespace Smithy\\Example;',
            $content
        );

        // Check class declaration - current codegen implements
        // SerializableStructInterface (universal struct contract - the
        // legacy `HasSchemaInterface` was split into these two roles).
        $this->assertStringContainsString(
            'final class Human implements SerializableStructInterface',
            $content
        );

        // Every member is nullable with a `= null` default. Service-required
        // members keep their position at the front of the constructor. their
        // type-system distinction (non-nullable, no default) is gone.
        // Validation
        // lives on the service per the spec.
        $this->assertStringContainsString(
            'public readonly ?string $name = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?int $age = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?Address $address = null,',
            $content
        );
        $this->assertStringContainsString('?array $children = null,', $content);
        $this->assertStringContainsString('?Parents $parents = null', $content);

        // Check schema() method - current codegen pulls the Schema instance
        // from the centralized {@see Schemas} class with lazy caching.
        $this->assertStringContainsString('public static function schema(): Schema', $content);
        $this->assertStringContainsString('Schemas::human()', $content);

        // Codegen imports `FromMembersTrait` and emits a `use` line rather
        // than a per-shape `fromMembers()` body. The trait's implementation
        // is `return new static(...$members).` - verified by the trait's
        // own unit coverage, not by re-asserting on every generated shape.
        $this->assertStringContainsString('use FromMembersTrait;', $content);
        $this->assertStringContainsString(
            'use ' . FromMembersTrait::class . ';',
            $content
        );


    }

    public function testStructureWithDocumentation(): void
    {
        $generator = new CodeGenerator($this->settings, $this->model);
        $files = $generator->generate();

        $queryEventFile = $this->findFile($files, 'QueryEvent.php');
        $this->assertInstanceOf(GeneratedFile::class, $queryEventFile);

        $content = $queryEventFile->content;

        // Should have documentation
        $this->assertStringContainsString(
            'Request for item availability',
            $content
        );

        // Timestamp members are emitted as `float|null` (epoch seconds,
        // nullable per the every-member-optional rule) - codegen no longer
        // emits `\DateTimeImmutable`, mirroring the runtime's
        // {@see TimestampFormat} contract.
        $this->assertStringContainsString(
            'public readonly ?float $timestamp',
            $content
        );
    }

    public function testEnumGeneration(): void
    {
        $generator = new CodeGenerator($this->settings, $this->model);
        $files = $generator->generate();

        // Codegen emits enums as final classes (not native PHP `enum: string`)
        // so unknown wire values can be represented as fresh non-singleton
        // instances at runtime - important for forward-compat with newer
        // service versions that add cases this client doesn't yet know about.

        // String enum
        $statusFile = $this->findFile($files, 'Status.php');
        $this->assertInstanceOf(GeneratedFile::class, $statusFile);

        $content = $statusFile->content;
        $this->assertStringContainsString(
            'final class Status implements EnumInterface',
            $content
        );
        $this->assertStringContainsString("public static function active(): self", $content);
        $this->assertStringContainsString("new self('ACTIVE')", $content);
        $this->assertStringContainsString("new self('INACTIVE')", $content);
        $this->assertStringContainsString("new self('PENDING')", $content);
        $this->assertStringContainsString(
            'The item is pending review',
            $content
        );

        // Int enum
        $priorityFile = $this->findFile($files, 'Priority.php');
        $this->assertInstanceOf(GeneratedFile::class, $priorityFile);

        $content = $priorityFile->content;
        $this->assertStringContainsString(
            'final class Priority implements EnumInterface',
            $content
        );
        $this->assertStringContainsString(
            'public readonly int $value;',
            $content
        );
        $this->assertStringContainsString('public static function low(): self', $content);
        $this->assertStringContainsString('public static function medium(): self', $content);
        $this->assertStringContainsString('public static function high(): self', $content);
        $this->assertStringContainsString('new self(1)', $content);
        $this->assertStringContainsString('new self(2)', $content);
        $this->assertStringContainsString('new self(3)', $content);
    }

    public function testUnionGeneration(): void
    {
        $generator = new CodeGenerator($this->settings, $this->model);
        $files = $generator->generate();

        // Base class
        $payloadFile = $this->findFile($files, 'Payload.php');
        $this->assertInstanceOf(GeneratedFile::class, $payloadFile);

        $content = $payloadFile->content;

        // Check abstract base class implements UnionInterface
        $this->assertStringContainsString(
            'abstract readonly class Payload implements UnionInterface',
            $content
        );

        // Check factory methods
        $this->assertStringContainsString(
            'public static function stringValue(string $value): self',
            $content
        );
        $this->assertStringContainsString(
            'public static function intValue(int $value): self',
            $content
        );
        $this->assertStringContainsString(
            'public static function event(NewOrderEvent $value): self',
            $content
        );

        // Check unknown variant factory
        $this->assertStringContainsString(
            'public static function unknown(string $tag, mixed $value): self',
            $content
        );

        // Check documentation
        $this->assertStringContainsStringIgnoringCase(
            'tagged union',
            $content
        );

        // Check that variant classes are in separate files
        $stringValueFile = $this->findFile($files, 'PayloadStringValue.php');
        $this->assertInstanceOf(GeneratedFile::class, $stringValueFile);
        $this->assertStringContainsString(
            'final readonly class PayloadStringValue extends Payload',
            $stringValueFile->content
        );

        $intValueFile = $this->findFile($files, 'PayloadIntValue.php');
        $this->assertInstanceOf(GeneratedFile::class, $intValueFile);
        $this->assertStringContainsString(
            'final readonly class PayloadIntValue extends Payload',
            $intValueFile->content
        );

        $unknownFile = $this->findFile($files, 'PayloadUnknown.php');
        $this->assertInstanceOf(GeneratedFile::class, $unknownFile);
        $this->assertStringContainsString(
            'final readonly class PayloadUnknown extends Payload',
            $unknownFile->content
        );
    }

    public function testUnionVariantDoesNotReplaceAShapeWithTheSameClassName(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#PolicyIdentifier' => [
                    'type' => 'union',
                    'members' => [
                        'PolicyType' => [
                            'target' => 'smithy.example#PolicyIdentifierPolicyType'
                        ],
                        'PolicyArn' => ['target' => 'smithy.api#String']
                    ]
                ],
                'smithy.example#PolicyIdentifierPolicyType' => [
                    'type' => 'enum',
                    'members' => [
                        'INLINE' => [
                            'target' => 'smithy.api#Unit',
                            'traits' => ['smithy.api#enumValue' => 'INLINE']
                        ]
                    ]
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );

        $files = (new CodeGenerator($settings, $model))->generate();

        $enumFile = $this->findFile($files, 'PolicyIdentifierPolicyType.php');
        $this->assertInstanceOf(GeneratedFile::class, $enumFile);
        $this->assertStringContainsString(
            'final class PolicyIdentifierPolicyType',
            $enumFile->content
        );
        $variantFile = $this->findFile(
            $files,
            'PolicyIdentifierPolicyTypeVariant.php'
        );
        $this->assertInstanceOf(GeneratedFile::class, $variantFile);
        $this->assertStringContainsString(
            'final readonly class PolicyIdentifierPolicyTypeVariant extends PolicyIdentifier',
            $variantFile->content
        );
        $this->assertValidPhp($variantFile->content);
        $this->assertInstanceOf(
            GeneratedFile::class,
            $this->findFile($files, 'PolicyIdentifierPolicyArn.php')
        );
    }

    public function testCategorizedOrganization(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Aws\\MyService',
            outputDir: sys_get_temp_dir() . '/smithy-php-test-' . uniqid(),
            organization: 'categorized'
        );

        $generator = new CodeGenerator($settings, $this->model);
        $files = $generator->generate();

        // All shapes in the test model are "Shape" category (no operations
        // defined)
        $humanFile = $this->findFile($files, 'Human.php');
        $this->assertInstanceOf(GeneratedFile::class, $humanFile);

        $content = $humanFile->content;
        $this->assertStringContainsString(
            'namespace Aws\\MyService\\Shape;',
            $content
        );
    }

    public function testArrayAccessOnOutputShapes(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Aws\\Sts',
            outputDir: sys_get_temp_dir() . '/smithy-php-test-' . uniqid(),
            organization: 'flat',
            arrayAccess: [
                'enabled' => true,
                'categories' => ['shape']
            ]
        );

        $generator = new CodeGenerator($settings, $this->model);
        $files = $generator->generate();

        // All shapes in this model are "Shape" category (no operations)
        $humanFile = $this->findFile($files, 'Human.php');
        $this->assertInstanceOf(GeneratedFile::class, $humanFile);

        $content = $humanFile->content;

        // Should implement ArrayAccess on top of the per-direction interfaces
        // (codegen splits the old HasSchemaInterface into Serializable +
        // Deserializable. ArrayAccess is appended after both).
        $this->assertStringContainsString(
            'implements SerializableStructInterface, \\ArrayAccess',
            $content
        );
        $this->assertStringContainsString(
            'use ReadonlyArrayAccessTrait;',
            $content
        );
        $this->assertStringContainsString(
            'use ' . ReadonlyArrayAccessTrait::class . ';',
            $content
        );
    }

    public function testArraySerializationUsesQualifiedImportWhenEnabled(): void
    {
        $settings = new CodegenSettings(
            namespace: 'Aws\\Sts',
            outputDir: sys_get_temp_dir() . '/smithy-php-test-' . uniqid(),
            organization: 'flat',
            arraySerialization: [
                'enabled' => true,
                'categories' => ['shape']
            ]
        );

        $generator = new CodeGenerator($settings, $this->model);
        $files = $generator->generate();

        $humanFile = $this->findFile($files, 'Human.php');
        $this->assertInstanceOf(GeneratedFile::class, $humanFile);

        $this->assertStringContainsString(
            'use ' . ArraySerializableTrait::class . ';',
            $humanFile->content
        );
        $this->assertStringContainsString(
            'use ArraySerializableTrait;',
            $humanFile->content
        );
    }

    public function testArrayTraitImportsAvoidGeneratedSymbolCollisions(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Container' => [
                    'type' => 'structure',
                    'members' => [
                        'serializable' => [
                            'target' =>
                                'smithy.example#ArraySerializableTrait'
                        ],
                        'readonly' => [
                            'target' =>
                                'smithy.example#ReadonlyArrayAccessTrait'
                        ]
                    ]
                ],
                'smithy.example#ArraySerializableTrait' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.example#ReadonlyArrayAccessTrait' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            arrayAccess: [
                'enabled' => true,
                'categories' => ['all']
            ],
            arraySerialization: [
                'enabled' => true,
                'categories' => ['all']
            ]
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        foreach ([
            'Container.php',
            'ArraySerializableTrait.php',
            'ReadonlyArrayAccessTrait.php'
        ] as $fileName) {
            $file = $this->findFile($files, $fileName);
            $this->assertInstanceOf(GeneratedFile::class, $file);
            $this->assertValidPhp($file->content);
        }

        $container = $this->findFile($files, 'Container.php');
        $this->assertInstanceOf(GeneratedFile::class, $container);
        $this->assertStringContainsString(
            'use ' . ArraySerializableTrait::class . ' '
                . 'as SmithyArraySerializableTrait;',
            $container->content
        );
        $this->assertStringContainsString(
            'use ' . ReadonlyArrayAccessTrait::class . ' '
                . 'as SmithyReadonlyArrayAccessTrait;',
            $container->content
        );
        $this->assertStringContainsString(
            'use SmithyArraySerializableTrait;',
            $container->content
        );
        $this->assertStringContainsString(
            'use SmithyReadonlyArrayAccessTrait;',
            $container->content
        );
    }

    public function testRuntimeSchemaImportAvoidsStructureNamedSchema(): void
    {
        // Shapes of the Amazon Forecast model, trimmed. `Schema` is a
        // structure. An input member has that type, and so does a member of
        // a structure in the namespace of the generated `Schema` class.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "com.amazonaws.forecast#AmazonForecast": {
            "type": "service",
            "version": "2018-06-26",
            "operations": [
                {"target": "com.amazonaws.forecast#CreateDataset"},
                {"target": "com.amazonaws.forecast#CreateForecast"}
            ]
        },
        "com.amazonaws.forecast#CreateDataset": {
            "type": "operation",
            "input": {"target": "com.amazonaws.forecast#CreateDatasetRequest"},
            "output": {
                "target": "com.amazonaws.forecast#CreateDatasetResponse"
            }
        },
        "com.amazonaws.forecast#CreateDatasetRequest": {
            "type": "structure",
            "members": {
                "DatasetName": {
                    "target": "smithy.api#String",
                    "traits": {"smithy.api#required": {}}
                },
                "Schema": {
                    "target": "com.amazonaws.forecast#Schema",
                    "traits": {"smithy.api#required": {}}
                }
            },
            "traits": {"smithy.api#input": {}}
        },
        "com.amazonaws.forecast#CreateDatasetResponse": {
            "type": "structure",
            "members": {"DatasetArn": {"target": "smithy.api#String"}},
            "traits": {"smithy.api#output": {}}
        },
        "com.amazonaws.forecast#CreateForecast": {
            "type": "operation",
            "input": {"target": "com.amazonaws.forecast#CreateForecastRequest"}
        },
        "com.amazonaws.forecast#CreateForecastRequest": {
            "type": "structure",
            "members": {
                "ForecastName": {"target": "smithy.api#String"},
                "TimeSeriesSelector": {
                    "target": "com.amazonaws.forecast#TimeSeriesSelector"
                }
            },
            "traits": {"smithy.api#input": {}}
        },
        "com.amazonaws.forecast#TimeSeriesSelector": {
            "type": "structure",
            "members": {
                "TimeSeriesIdentifiers": {
                    "target": "com.amazonaws.forecast#TimeSeriesIdentifiers"
                }
            }
        },
        "com.amazonaws.forecast#TimeSeriesIdentifiers": {
            "type": "structure",
            "members": {
                "Schema": {"target": "com.amazonaws.forecast#Schema"},
                "Format": {"target": "smithy.api#String"}
            }
        },
        "com.amazonaws.forecast#Schema": {
            "type": "structure",
            "members": {
                "Attributes": {
                    "target": "com.amazonaws.forecast#SchemaAttributes"
                }
            }
        },
        "com.amazonaws.forecast#SchemaAttributes": {
            "type": "list",
            "member": {"target": "com.amazonaws.forecast#SchemaAttribute"}
        },
        "com.amazonaws.forecast#SchemaAttribute": {
            "type": "structure",
            "members": {
                "AttributeName": {"target": "smithy.api#String"},
                "AttributeType": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SchemaStructure' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-schema-struct-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);

        $alias = 'use ' . Schema::class . ' as SmithySchema;';
        $schema = $this->findFile($files, 'Schema.php');
        $input = $this->findFile($files, 'CreateDatasetRequest.php');
        $sibling = $this->findFile($files, 'TimeSeriesIdentifiers.php');
        $plain = $this->findFile($files, 'SchemaAttribute.php');
        $this->assertInstanceOf(GeneratedFile::class, $schema);
        $this->assertInstanceOf(GeneratedFile::class, $input);
        $this->assertInstanceOf(GeneratedFile::class, $sibling);
        $this->assertInstanceOf(GeneratedFile::class, $plain);
        $this->assertStringContainsString(
            'final class Schema implements SerializableStructInterface',
            $schema->content
        );
        $this->assertStringContainsString($alias, $schema->content);
        $this->assertStringContainsString($alias, $input->content);
        $this->assertStringContainsString($alias, $sibling->content);
        $this->assertStringContainsString(
            "use {$namespace}\\Shape\\Schema;",
            $input->content
        );
        $this->assertStringContainsString(
            'public readonly ?Schema $schema = null',
            $sibling->content
        );
        // A class that names no model class `Schema` keeps the plain import.
        $this->assertStringContainsString(
            'use ' . Schema::class . ';',
            $plain->content
        );
        $this->assertStringNotContainsString('SmithySchema', $plain->content);

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $runtime = \Smithy\Core\Serde\Schema::class;
            $struct = \Smithy\Core\Serde\SerializableStructInterface::class;
            $schemaClass = $namespace . '\\Shape\\Schema';
            $inputClass = $namespace . '\\Input\\CreateDatasetRequest';
            $siblingClass = $namespace . '\\Shape\\TimeSeriesIdentifiers';
            $this->assertTrue(\class_exists($schemaClass));
            $this->assertTrue(\class_exists($inputClass));
            $this->assertTrue(\class_exists($siblingClass));

            $value = new $schemaClass();
            $request = new $inputClass(datasetName: 'demand', schema: $value);
            $identifiers = new $siblingClass(schema: $value);
            $this->assertInstanceOf($struct, $value);
            $this->assertInstanceOf($struct, $request);
            $this->assertInstanceOf($struct, $identifiers);

            $this->assertInstanceOf($runtime, $value->getSchema());
            $this->assertSame(
                'com.amazonaws.forecast#Schema',
                $value->getSchema()->id
            );
            $member = $request->getSchema()->getMember('Schema');
            $this->assertInstanceOf($runtime, $member);
            $this->assertSame($value, $request->getMemberValue($member));
            $other = new $schemaClass();
            $copy = $request->withMemberValue($member, $other);
            $this->assertSame($other, $copy->getMemberValue($member));
            $siblingMember = $identifiers->getSchema()->getMember('Schema');
            $this->assertInstanceOf($runtime, $siblingMember);
            $this->assertSame(
                $value,
                $identifiers->getMemberValue($siblingMember)
            );
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testRuntimeSchemaImportAvoidsEnumNamedSchema(): void
    {
        // Shapes of the AWS AppFabric model, trimmed. `Schema` is an enum,
        // and a member of a structure in its namespace has that type.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "com.amazonaws.appfabric#FabricFrontEndService": {
            "type": "service",
            "version": "2023-05-19",
            "operations": [
                {
                    "target": "com.amazonaws.appfabric#CreateIngestionDestination"
                }
            ]
        },
        "com.amazonaws.appfabric#CreateIngestionDestination": {
            "type": "operation",
            "input": {
                "target": "com.amazonaws.appfabric#CreateIngestionDestinationRequest"
            }
        },
        "com.amazonaws.appfabric#CreateIngestionDestinationRequest": {
            "type": "structure",
            "members": {
                "processingConfiguration": {
                    "target": "com.amazonaws.appfabric#ProcessingConfiguration",
                    "traits": {"smithy.api#required": {}}
                }
            },
            "traits": {"smithy.api#input": {}}
        },
        "com.amazonaws.appfabric#ProcessingConfiguration": {
            "type": "union",
            "members": {
                "auditLog": {
                    "target": "com.amazonaws.appfabric#AuditLogProcessingConfiguration"
                }
            }
        },
        "com.amazonaws.appfabric#AuditLogProcessingConfiguration": {
            "type": "structure",
            "members": {
                "schema": {
                    "target": "com.amazonaws.appfabric#Schema",
                    "traits": {"smithy.api#required": {}}
                },
                "format": {
                    "target": "com.amazonaws.appfabric#Format",
                    "traits": {"smithy.api#required": {}}
                }
            }
        },
        "com.amazonaws.appfabric#Schema": {
            "type": "enum",
            "members": {
                "OCSF": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "ocsf"}
                },
                "RAW": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "raw"}
                }
            }
        },
        "com.amazonaws.appfabric#Format": {
            "type": "enum",
            "members": {
                "JSON": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "json"}
                },
                "PARQUET": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "parquet"}
                }
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SchemaEnum' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-schema-enum-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);

        $alias = 'use ' . Schema::class . ' as SmithySchema;';
        $schema = $this->findFile($files, 'Schema.php');
        $holder = $this->findFile(
            $files,
            'AuditLogProcessingConfiguration.php'
        );
        $this->assertInstanceOf(GeneratedFile::class, $schema);
        $this->assertInstanceOf(GeneratedFile::class, $holder);
        $this->assertStringContainsString(
            'final class Schema implements EnumInterface',
            $schema->content
        );
        $this->assertStringContainsString($alias, $schema->content);
        $this->assertStringContainsString($alias, $holder->content);

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $runtime = \Smithy\Core\Serde\Schema::class;
            $enumClass = $namespace . '\\Shape\\Schema';
            $holderClass = $namespace
                . '\\Shape\\AuditLogProcessingConfiguration';
            $this->assertTrue(\class_exists($enumClass));
            $this->assertTrue(\class_exists($holderClass));

            $ocsf = $enumClass::ocsf();
            $this->assertInstanceOf(
                \Smithy\Core\Shape\EnumInterface::class,
                $ocsf
            );
            $this->assertSame('ocsf', $ocsf->getValue());
            $this->assertInstanceOf($runtime, $ocsf->getSchema());
            $this->assertSame($enumClass::schema(), $ocsf->getSchema());

            $configuration = new $holderClass(schema: 'raw', format: 'json');
            $this->assertInstanceOf(
                \Smithy\Core\Serde\SerializableStructInterface::class,
                $configuration
            );
            $member = $configuration->getSchema()->getMember('schema');
            $this->assertInstanceOf($runtime, $member);
            $stored = $configuration->getMemberValue($member);
            $this->assertInstanceOf($enumClass, $stored);
            $this->assertInstanceOf(
                \Smithy\Core\Shape\EnumInterface::class,
                $stored
            );
            $this->assertSame('raw', $stored->getValue());
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testRuntimeSchemaImportAvoidsOperationOutputNamedSchema(): void
    {
        // No AWS model has these forms today: an operation output named
        // `Schema`, with each trait that an operation schema names through
        // the runtime class, and a union member with that type.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Layouts": {
            "type": "service",
            "version": "2026-12-06",
            "operations": [
                {"target": "smithy.example#DescribeLayout"},
                {"target": "smithy.example#PutLayout"}
            ]
        },
        "smithy.example#DescribeLayout": {
            "type": "operation",
            "input": {"target": "smithy.example#DescribeLayoutInput"},
            "output": {"target": "smithy.example#Schema"},
            "errors": [{"target": "smithy.example#Failure"}],
            "traits": {
                "smithy.api#readonly": {},
                "smithy.api#http": {
                    "method": "GET",
                    "uri": "/layout",
                    "code": 200
                },
                "smithy.api#paginated": {
                    "inputToken": "nextToken",
                    "outputToken": "nextToken",
                    "items": "names"
                },
                "smithy.waiters#waitable": {
                    "LayoutExists": {
                        "acceptors": [
                            {"state": "success", "matcher": {"success": true}}
                        ]
                    }
                }
            }
        },
        "smithy.example#DescribeLayoutInput": {
            "type": "structure",
            "members": {
                "nextToken": {
                    "target": "smithy.api#String",
                    "traits": {"smithy.api#httpQuery": "nextToken"}
                },
                "choice": {"target": "smithy.example#Choice"}
            }
        },
        "smithy.example#PutLayout": {
            "type": "operation",
            "input": {"target": "smithy.example#PutLayoutInput"},
            "output": {"target": "smithy.example#Schema"},
            "traits": {
                "smithy.api#idempotent": {},
                "smithy.api#httpChecksumRequired": {},
                "smithy.api#requestCompression": {"encodings": ["gzip"]},
                "smithy.api#http": {
                    "method": "PUT",
                    "uri": "/layout",
                    "code": 200
                }
            }
        },
        "smithy.example#PutLayoutInput": {
            "type": "structure",
            "members": {
                "body": {
                    "target": "smithy.example#Stream",
                    "traits": {"smithy.api#httpPayload": {}}
                }
            }
        },
        "smithy.example#Stream": {
            "type": "blob",
            "traits": {"smithy.api#streaming": {}}
        },
        "smithy.example#Choice": {
            "type": "union",
            "members": {
                "schema": {"target": "smithy.example#Schema"},
                "name": {"target": "smithy.api#String"}
            }
        },
        "smithy.example#Schema": {
            "type": "structure",
            "members": {
                "name": {"target": "smithy.api#String"},
                "nextToken": {"target": "smithy.api#String"},
                "names": {"target": "smithy.example#Names"}
            }
        },
        "smithy.example#Names": {
            "type": "list",
            "member": {"target": "smithy.api#String"}
        },
        "smithy.example#Failure": {
            "type": "structure",
            "members": {"message": {"target": "smithy.api#String"}},
            "traits": {"smithy.api#error": "client"}
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SchemaOutput' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-schema-output-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);

        $alias = 'use ' . Schema::class . ' as SmithySchema;';
        $describe = $this->findFile($files, 'DescribeLayoutOperation.php');
        $put = $this->findFile($files, 'PutLayoutOperation.php');
        $choice = $this->findFile($files, 'Choice.php');
        $this->assertInstanceOf(GeneratedFile::class, $describe);
        $this->assertInstanceOf(GeneratedFile::class, $put);
        $this->assertInstanceOf(GeneratedFile::class, $choice);
        foreach ([$describe, $put, $choice] as $file) {
            $this->assertStringContainsString($alias, $file->content);
            $this->assertStringContainsString(
                "use {$namespace}\\Output\\Schema;",
                $file->content
            );
        }
        $this->assertStringContainsString(
            'public const OUTPUT_CLASS = Schema::class;',
            $describe->content
        );
        $this->assertStringContainsString(
            'public static function schemaValue(Schema $value): self',
            $choice->content
        );

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $runtime = \Smithy\Core\Serde\Schema::class;
            $outputClass = $namespace . '\\Output\\Schema';
            $describeClass = $namespace
                . '\\Operation\\DescribeLayoutOperation';
            $putClass = $namespace . '\\Operation\\PutLayoutOperation';
            $choiceClass = $namespace . '\\Shape\\Choice';
            $this->assertTrue(\class_exists($outputClass));
            $this->assertTrue(\class_exists($describeClass));
            $this->assertTrue(\class_exists($putClass));
            $this->assertTrue(\class_exists($choiceClass));

            $operation = $describeClass::instance();
            $this->assertInstanceOf(OperationInterface::class, $operation);
            foreach ([
                \Smithy\Core\Serde\Schema::T_HTTP,
                \Smithy\Core\Serde\Schema::T_PAGINATED,
                \Smithy\Core\Serde\Schema::T_WAITABLE,
                \Smithy\Core\Serde\Schema::T_ERRORS,
                \Smithy\Core\Serde\Schema::T_READ_ONLY
            ] as $trait) {
                $this->assertTrue($operation->getSchema()->hasTrait($trait));
            }
            $this->assertSame(
                $outputClass::schema(),
                $operation->getOutputSchema()
            );
            $this->assertSame(
                'smithy.example#DescribeLayoutInput',
                $operation->getInputSchema()->id
            );
            $this->assertCount(1, $operation->getErrorSchemas());
            $this->assertInstanceOf(
                $runtime,
                $operation->resolveErrorSchema('Failure')
            );
            $this->assertNull($operation->getInputStreamMember());
            $this->assertNull($operation->getOutputStreamMember());
            $this->assertInstanceOf(
                $outputClass,
                $operation->createOutput([])
            );

            $operation = $putClass::instance();
            $this->assertInstanceOf(OperationInterface::class, $operation);
            foreach ([
                \Smithy\Core\Serde\Schema::T_HTTP,
                \Smithy\Core\Serde\Schema::T_HTTP_CHECKSUM_REQUIRED,
                \Smithy\Core\Serde\Schema::T_IDEMPOTENT,
                \Smithy\Core\Serde\Schema::T_REQUEST_COMPRESSION
            ] as $trait) {
                $this->assertTrue($operation->getSchema()->hasTrait($trait));
            }
            $this->assertNull($operation->resolveErrorSchema('Failure'));
            $this->assertInstanceOf(
                $runtime,
                $operation->getInputStreamMember()
            );

            $variant = $choiceClass::schemaValue(new $outputClass());
            $this->assertInstanceOf(
                \Smithy\Core\Shape\UnionInterface::class,
                $variant
            );
            $this->assertInstanceOf($runtime, $variant->getSchema());
            $this->assertInstanceOf($outputClass, $variant->value());
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testRuntimeSchemaImportIsPlainAfterOperationOutputNamedSchema(): void
    {
        // One generator writes the operation classes in the order of the
        // operation shapes in the model. The class of `DescribeLayout`, whose
        // output is named `Schema`, needs the alias. The class of
        // `ListLayouts` comes after it and names no model class `Schema`.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Layouts": {
            "type": "service",
            "version": "2026-12-06",
            "operations": [
                {"target": "smithy.example#DescribeLayout"},
                {"target": "smithy.example#ListLayouts"}
            ]
        },
        "smithy.example#DescribeLayout": {
            "type": "operation",
            "input": {"target": "smithy.example#DescribeLayoutInput"},
            "output": {"target": "smithy.example#Schema"}
        },
        "smithy.example#ListLayouts": {
            "type": "operation",
            "input": {"target": "smithy.example#ListLayoutsInput"},
            "output": {"target": "smithy.example#ListLayoutsOutput"}
        },
        "smithy.example#DescribeLayoutInput": {
            "type": "structure",
            "members": {"name": {"target": "smithy.api#String"}}
        },
        "smithy.example#Schema": {
            "type": "structure",
            "members": {"name": {"target": "smithy.api#String"}}
        },
        "smithy.example#ListLayoutsInput": {
            "type": "structure",
            "members": {"nextToken": {"target": "smithy.api#String"}}
        },
        "smithy.example#ListLayoutsOutput": {
            "type": "structure",
            "members": {"names": {"target": "smithy.example#Names"}}
        },
        "smithy.example#Names": {
            "type": "list",
            "member": {"target": "smithy.api#String"}
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SchemaPlain' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-schema-plain-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);

        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );
        $describePos = \array_search(
            'DescribeLayoutOperation.php',
            $fileNames,
            true
        );
        $listPos = \array_search('ListLayoutsOperation.php', $fileNames, true);
        $this->assertIsInt($describePos);
        $this->assertIsInt($listPos);
        $this->assertLessThan($listPos, $describePos);

        $describe = $files[$describePos];
        $list = $files[$listPos];
        $this->assertStringContainsString(
            'use ' . Schema::class . ' as SmithySchema;',
            $describe->content
        );
        $this->assertStringContainsString(
            'use ' . Schema::class . ';',
            $list->content
        );
        $this->assertStringContainsString(
            'public function getSchema(): Schema',
            $list->content
        );
        $this->assertStringNotContainsString('SmithySchema', $list->content);

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $listClass = $namespace . '\\Operation\\ListLayoutsOperation';
            $this->assertTrue(\class_exists($listClass));
            $operation = $listClass::instance();
            $this->assertInstanceOf(OperationInterface::class, $operation);
            $this->assertInstanceOf(
                \Smithy\Core\Serde\Schema::class,
                $operation->getSchema()
            );
            $this->assertSame(
                'smithy.example#ListLayoutsOutput',
                $operation->getOutputSchema()->id
            );
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testRuntimeSchemaImportAvoidsUnionNamedSchema(): void
    {
        // No AWS model has this form today: a union named `Schema`.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Layouts": {
            "type": "service",
            "version": "2026-12-06",
            "operations": [{"target": "smithy.example#PutLayout"}]
        },
        "smithy.example#PutLayout": {
            "type": "operation",
            "input": {"target": "smithy.example#PutLayoutInput"}
        },
        "smithy.example#PutLayoutInput": {
            "type": "structure",
            "members": {"schema": {"target": "smithy.example#Schema"}}
        },
        "smithy.example#Schema": {
            "type": "union",
            "members": {
                "name": {"target": "smithy.api#String"},
                "size": {"target": "smithy.api#Integer"}
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SchemaUnion' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-schema-union-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);

        $schema = $this->findFile($files, 'Schema.php');
        $this->assertInstanceOf(GeneratedFile::class, $schema);
        $this->assertStringContainsString(
            'abstract readonly class Schema implements UnionInterface',
            $schema->content
        );
        $this->assertStringContainsString(
            'use ' . Schema::class . ' as SmithySchema;',
            $schema->content
        );

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $unionClass = $namespace . '\\Shape\\Schema';
            $this->assertTrue(\class_exists($unionClass));
            $named = $unionClass::name('grid');
            $this->assertInstanceOf($unionClass, $named);
            $this->assertInstanceOf(
                \Smithy\Core\Shape\UnionInterface::class,
                $named
            );
            $this->assertInstanceOf(
                \Smithy\Core\Serde\Schema::class,
                $named->getSchema()
            );
            $this->assertSame('grid', $named->value());
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testRuntimeSchemaImportAvoidsUnionVariantNamedSchema(): void
    {
        // No AWS model has this form today. The variant class of the member
        // `ema` of the union `Sch` is `SchEma`, and PHP class names compare
        // without case.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Layouts": {
            "type": "service",
            "version": "2026-12-06",
            "operations": [{"target": "smithy.example#PutLayout"}]
        },
        "smithy.example#PutLayout": {
            "type": "operation",
            "input": {"target": "smithy.example#PutLayoutInput"}
        },
        "smithy.example#PutLayoutInput": {
            "type": "structure",
            "members": {"sch": {"target": "smithy.example#Sch"}}
        },
        "smithy.example#Sch": {
            "type": "union",
            "members": {"ema": {"target": "smithy.api#String"}}
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SchemaVariant' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-schema-variant-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);

        $union = $this->findFile($files, 'Sch.php');
        $this->assertInstanceOf(GeneratedFile::class, $union);
        $this->assertInstanceOf(GeneratedFile::class, $this->findFile($files, 'SchEma.php'));
        $this->assertStringContainsString(
            'use ' . Schema::class . ' as SmithySchema;',
            $union->content
        );

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $unionClass = $namespace . '\\Shape\\Sch';
            $variantClass = $namespace . '\\Shape\\SchEma';
            $this->assertTrue(\class_exists($unionClass));
            $this->assertTrue(\class_exists($variantClass));
            $variant = $unionClass::ema('grid');
            $this->assertInstanceOf($variantClass, $variant);
            $this->assertInstanceOf(
                \Smithy\Core\Shape\UnionInterface::class,
                $variant
            );
            $this->assertInstanceOf(
                \Smithy\Core\Serde\Schema::class,
                $variant->getSchema()
            );
        } finally {
            $this->removeDir($outputDir);
        }
    }

    /**
     * @param array{enabled: bool, categories: list<string>} $arrayAccess
     * @param array{enabled: bool, categories: list<string>} $arraySerialization
     */
    #[DataProvider('arrayTraitSettings')]
    public function testUnitUsesTheRuntimeClassWithAnyArrayTraitSettings(
        array $arrayAccess,
        array $arraySerialization
    ): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            arrayAccess: $arrayAccess,
            arraySerialization: $arraySerialization
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $operation = $this->findFile($files, 'UpdateSettingsOperation.php');

        $this->assertNull($this->findFile($files, 'Unit.php'));
        $this->assertInstanceOf(GeneratedFile::class, $operation);
        $this->assertStringContainsString(
            'use ' . Unit::class . ';',
            $operation->content
        );
        $this->assertStringContainsString(
            'public const OUTPUT_CLASS = Unit::class;',
            $operation->content
        );
        // The one runtime class serves every client, so it has both array
        // traits whatever a client enables.
        $this->assertContains(
            \ArrayAccess::class,
            \class_implements(Unit::class)
        );
        $this->assertSame([], (new Unit())->toArray());
    }

    /**
     * @return array<string, array{
     *     array{enabled: bool, categories: list<string>},
     *     array{enabled: bool, categories: list<string>}
     * }>
     */
    public static function arrayTraitSettings(): array
    {
        $off = ['enabled' => false, 'categories' => ['all']];
        $on = ['enabled' => true, 'categories' => ['all']];

        return [
            'both off' => [$off, $off],
            'array access' => [$on, $off],
            'array serialization' => [$off, $on],
            'both on' => [$on, $on]
        ];
    }

    public function testArrayTraitsDisabledByDefault(): void
    {
        $generator = new CodeGenerator($this->settings, $this->model);
        $files = $generator->generate();

        $humanFile = $this->findFile($files, 'Human.php');
        $this->assertInstanceOf(GeneratedFile::class, $humanFile);

        $content = $humanFile->content;

        // Should NOT have ArrayAccess when disabled
        $this->assertStringNotContainsString('\\ArrayAccess', $content);
        $this->assertStringNotContainsString(
            'ReadonlyArrayAccessTrait',
            $content
        );
        $this->assertStringNotContainsString(
            'ArraySerializableTrait',
            $content
        );
    }

    public function testWritesToDisk(): void
    {
        $outputDir = sys_get_temp_dir() . '/smithy-php-test-' . uniqid();
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: $outputDir,
            organization: 'flat'
        );

        $generator = new CodeGenerator($settings, $this->model);
        $count = $generator->generateAndWrite();

        $this->assertGreaterThan(0, $count);
        $this->assertFileExists(
            $outputDir . DIRECTORY_SEPARATOR . 'Human.php'
        );
        $this->assertFileExists(
            $outputDir . DIRECTORY_SEPARATOR . 'Address.php'
        );
        $this->assertFileExists(
            $outputDir . DIRECTORY_SEPARATOR . 'Status.php'
        );
        $this->assertFileExists(
            $outputDir . DIRECTORY_SEPARATOR . 'Priority.php'
        );
        $this->assertFileExists(
            $outputDir . DIRECTORY_SEPARATOR . 'Payload.php'
        );

        // Cleanup
        $this->removeDir($outputDir);
    }

    public function testDefaultTraitMembers(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Defaults',
            outputDir: sys_get_temp_dir() . '/smithy-php-test-' . uniqid(),
            organization: 'flat'
        );

        $generator = new CodeGenerator($settings, $model);
        $files = $generator->generate();

        $settingsFile = $this->findFile($files, 'Settings.php');
        $this->assertInstanceOf(GeneratedFile::class, $settingsFile);
        $content = $settingsFile->content;

        // Service-required member: nullable with `= null`, position first.
        // Required-ness is no longer enforced through PHP's type system.
        $this->assertStringContainsString(
            'public readonly ?string $name = null,',
            $content
        );

        // Top-level input defaults are ignored in client mode.
        $this->assertStringContainsString(
            'public readonly ?int $count = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?string $label = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?bool $enabled = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?float $ratio = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?array $tags = null,',
            $content
        );

        // Pure-optional member: nullable with `= null`.
        $this->assertStringContainsString(
            'public readonly ?string $description = null,',
            $content
        );

        // No per-shape array conversion helpers are emitted.
        $this->assertStringNotContainsString("name: \$data['name'],", $content);
        $this->assertStringNotContainsString('public function toArray()', $content);
        $this->assertStringNotContainsString(
            'public static function fromArray(array $data)',
            $content
        );

        // Input enum defaults are also ignored until explicitly provided.
        $this->assertStringContainsString(
            'public readonly ?Status $status;',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?Priority $priority;',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?Status $marker;',
            $content
        );

        $this->assertStringContainsString(
            'Status|string|null $status = null,',
            $content
        );
        $this->assertStringContainsString(
            'Priority|int|null $priority = null,',
            $content
        );
        $this->assertStringContainsString(
            'Status|string|null $marker = null',
            $content
        );

        $this->assertStringNotContainsString('if ($status !== null) {', $content);
        $this->assertStringContainsString(
            '$this->marker = $marker === null || $marker instanceof Status '
                . '? $marker : Status::fromValue($marker);',
            $content
        );



        // The runtime trait's fromArray() passes the wire scalar straight
        // through to the constructor, which normalizes via fromValue(). No
        // per-shape `$data[...]` lines are emitted any more.
        $this->assertStringNotContainsString(
            "status: \$data['status']",
            $content
        );
        $this->assertStringNotContainsString(
            "priority: \$data['priority']",
            $content
        );
        $this->assertStringNotContainsString(
            "marker: \$data['marker']",
            $content
        );

        // All input members are optional and retain model order.
        $namePos = strpos($content, 'public readonly ?string $name');
        $countPos = strpos($content, 'public readonly ?int $count');
        $descPos = strpos($content, '$description = null');
        $this->assertNotFalse($namePos);
        $this->assertNotFalse($countPos);
        $this->assertNotFalse($descPos);
        $this->assertLessThan($countPos, $namePos);
        $this->assertLessThan($descPos, $countPos);
    }

    public function testGenerateAndWriteFailsBeforeWritingAnyFiles(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#BrokenService' => [
                    'type' => 'service',
                    'version' => '2026-08-25',
                    'operations' => [],
                    'traits' => [
                        'smithy.rules#endpointBdd' => [
                            'parameters' => [],
                            'conditions' => [],
                            'results' => [],
                            'nodes' => '%',
                            'nodeCount' => 1,
                            'root' => 0
                        ]
                    ]
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $outputDirectory = \sys_get_temp_dir()
            . '/smithy-php-test-'
            . \uniqid();
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Broken',
            outputDir: $outputDirectory,
            organization: 'flat'
        );
        $generator = new CodeGenerator($settings, $model);

        try {
            $generator->generateAndWrite();
            $this->fail('Expected code generation to fail');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame(
                'Invalid base64 BDD node blob',
                $exception->getMessage()
            );
            $this->assertDirectoryDoesNotExist($outputDirectory);
        }
    }

    public function testAtomicRegenerationPreservesMemberOrder(): void
    {
        $outputDirectory = \sys_get_temp_dir()
            . '/smithy-php-test-'
            . \bin2hex(\random_bytes(8));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: $outputDirectory,
            organization: 'flat'
        );
        $modelPath = __DIR__ . '/../fixtures/defaults-model.json';

        try {
            (new CodeGenerator(
                $settings,
                SmithyModel::fromFile($modelPath)
            ))->generateAndWrite();
            $settingsPath = $outputDirectory
                . DIRECTORY_SEPARATOR
                . 'Settings.php';
            $originalSettings = \file_get_contents($settingsPath);
            $this->assertIsString($originalSettings);
            \file_put_contents(
                $outputDirectory . DIRECTORY_SEPARATOR . 'Stale.php',
                'stale'
            );

            $model = \json_decode(
                (string) \file_get_contents($modelPath),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $members = $model['shapes']['smithy.example#Settings']['members'];
            $model['shapes']['smithy.example#Settings']['members'] =
                \array_reverse($members, true);

            (new CodeGenerator(
                $settings,
                SmithyModel::fromJson(
                    \json_encode($model, JSON_THROW_ON_ERROR)
                )
            ))->generateAndWrite();

            $this->assertSame(
                $originalSettings,
                \file_get_contents($settingsPath)
            );
            $this->assertFileDoesNotExist(
                $outputDirectory
                    . DIRECTORY_SEPARATOR
                    . 'Stale.php'
            );
        } finally {
            $this->removeDir($outputDirectory);
        }
    }

    public function testExternalDriversCanOwnClientArtifactGeneration(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            generateClient: false,
            generateClientConfig: false
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );

        $this->assertNotContains('ExampleClient.php', $fileNames);
        $this->assertNotContains('ExampleClientInterface.php', $fileNames);
        $this->assertNotContains('ExampleClientConfig.php', $fileNames);
        $this->assertContains('ExampleService.php', $fileNames);
    }

    public function testClientWaiterCollisionsDoNotBlockArtifactGeneration(): void
    {
        $model = \json_decode(
            (string) \file_get_contents(
                __DIR__ . '/../fixtures/trimmed-client-model.json'
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $model['shapes']['smithy.example#ListPets']['traits'][
            'smithy.waiters#waitable'
        ] = [
            'PETEXISTS' => [
                'minDelay' => 1,
                'maxDelay' => 2,
                'acceptors' => [
                    [
                        'state' => 'success',
                        'matcher' => ['success' => true]
                    ]
                ]
            ]
        ];
        $settings = new CodegenSettings(
            namespace: 'Smithy\\PetStore',
            outputDir: '/tmp/out',
            organization: 'flat',
            generateClient: false,
            generateClientConfig: false
        );

        $files = (new CodeGenerator(
            $settings,
            SmithyModel::fromJson(\json_encode(
                $model,
                JSON_THROW_ON_ERROR
            ))
        ))->generate();
        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );

        $this->assertNotContains('PetStoreClient.php', $fileNames);
        $this->assertContains('GetPetOperation.php', $fileNames);
        $this->assertContains('ListPetsOperation.php', $fileNames);
    }

    public function testGeneratesOnlySelectedOperationClosure(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/trimmed-client-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\PetStore',
            outputDir: '/tmp/out',
            organization: 'flat',
            operationSet: ['GetPet']
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );

        $this->assertContains('GetPetOperation.php', $fileNames);
        $this->assertContains('GetPetInput.php', $fileNames);
        $this->assertContains('GetPetOutput.php', $fileNames);
        $this->assertContains('Pet.php', $fileNames);
        $this->assertContains('PetDetails.php', $fileNames);
        $this->assertNotContains('Unit.php', $fileNames);
        $this->assertContains('CommonErrorException.php', $fileNames);
        $this->assertContains('ServiceErrorException.php', $fileNames);
        $this->assertNotContains('ListPetsOperation.php', $fileNames);
        $this->assertNotContains('ListPetsInput.php', $fileNames);
        $this->assertNotContains('ListPetsOutput.php', $fileNames);
        $this->assertNotContains('DeletePetOperation.php', $fileNames);
        $this->assertNotContains('DeletePetInput.php', $fileNames);
        $this->assertNotContains('DeleteOnlyErrorException.php', $fileNames);
        $this->assertNotContains('UnusedShape.php', $fileNames);
        $client = $this->findFile($files, 'PetStoreClient.php');
        $clientInterface = $this->findFile(
            $files,
            'PetStoreClientInterface.php'
        );
        $operation = $this->findFile($files, 'GetPetOperation.php');
        $service = $this->findFile($files, 'PetStoreService.php');
        $registry = $this->findFile($files, 'PetStoreTypeRegistry.php');
        $schemas = $this->findFile($files, 'Schemas.php');
        $this->assertInstanceOf(GeneratedFile::class, $client);
        $this->assertInstanceOf(GeneratedFile::class, $clientInterface);
        $this->assertInstanceOf(GeneratedFile::class, $operation);
        $this->assertInstanceOf(GeneratedFile::class, $service);
        $this->assertInstanceOf(GeneratedFile::class, $registry);
        $this->assertInstanceOf(GeneratedFile::class, $schemas);

        $this->assertStringContainsString(
            'public function getPet(',
            $client->content
        );
        $this->assertStringContainsString(
            'public function getPet(',
            $clientInterface->content
        );
        $this->assertStringContainsString(
            'public function waitUntilPetExists(',
            $client->content
        );
        $this->assertStringNotContainsString(
            'public function listPets(',
            $client->content
        );
        $this->assertStringNotContainsString(
            'public function listPets(',
            $clientInterface->content
        );
        $this->assertStringNotContainsString(
            'public function deletePet(',
            $client->content
        );
        $this->assertStringContainsString(
            'Schema::T_REQUEST_COMPRESSION',
            $operation->content
        );
        $this->assertStringContainsString(
            'GetPetOperation::class',
            $service->content
        );
        $this->assertStringNotContainsString(
            'ListPetsOperation::class',
            $service->content
        );
        $this->assertStringNotContainsString(
            'smithy.example#DeleteOnlyError',
            $registry->content
        );
        $this->assertStringNotContainsString(
            'ListPetsOutput',
            $schemas->content
        );
    }

    public function testSelectedPaginationMetadataGeneratesPaginator(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/trimmed-client-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\PetStore',
            outputDir: '/tmp/out',
            organization: 'flat',
            operationSet: ['ListPets']
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );
        $client = $this->findFile($files, 'PetStoreClient.php');
        $this->assertInstanceOf(GeneratedFile::class, $client);
        $this->assertNotContains('Unit.php', $fileNames);

        $this->assertStringContainsString(
            'public function listPetsPaginated(',
            $client->content
        );
        $this->assertStringNotContainsString(
            'public function waitUntilPetExists(',
            $client->content
        );
    }

    public function testTrimmedRegenerationRemovesExcludedGeneratedFiles(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/trimmed-client-model.json'
        );
        $outputDirectory = \sys_get_temp_dir()
            . '/smithy-php-trimmed-'
            . \uniqid();

        try {
            $fullSettings = new CodegenSettings(
                namespace: 'Smithy\\PetStore',
                outputDir: $outputDirectory,
                organization: 'flat'
            );
            (new CodeGenerator($fullSettings, $model))->generateAndWrite();

            $this->assertFileExists(
                $outputDirectory . '/ListPetsOperation.php'
            );
            $this->assertFileExists(
                $outputDirectory . '/DeleteOnlyErrorException.php'
            );

            $trimmedSettings = new CodegenSettings(
                namespace: 'Smithy\\PetStore',
                outputDir: $outputDirectory,
                organization: 'flat',
                operationSet: ['GetPet']
            );
            (new CodeGenerator($trimmedSettings, $model))
                ->generateAndWrite();

            $this->assertFileExists(
                $outputDirectory . '/GetPetOperation.php'
            );
            $this->assertFileDoesNotExist(
                $outputDirectory . '/ListPetsOperation.php'
            );
            $this->assertFileDoesNotExist(
                $outputDirectory . '/DeleteOnlyErrorException.php'
            );
        } finally {
            $this->removeDir($outputDirectory);
        }
    }

    public function testTrimmedWriteDoesNotRenderExcludedOperations(): void
    {
        $fixture = __DIR__ . '/../fixtures/trimmed-client-model.json';
        $model = SmithyModel::fromFile($fixture);
        $outputDirectory = \sys_get_temp_dir()
            . '/smithy-php-trimmed-'
            . \uniqid();

        try {
            $fullSettings = new CodegenSettings(
                namespace: 'Smithy\\PetStore',
                outputDir: $outputDirectory,
                organization: 'flat'
            );
            (new CodeGenerator($fullSettings, $model))->generateAndWrite();

            $modelData = \json_decode(
                (string) \file_get_contents($fixture),
                true,
                flags: JSON_THROW_ON_ERROR
            );
            $modelData['shapes']['smithy.example#ListPets']['traits']
                ['smithy.waiters#waitable'] = [
                    'invalid-name' => []
                ];
            $trimmedModel = SmithyModel::fromJson(
                \json_encode($modelData, JSON_THROW_ON_ERROR)
            );
            $trimmedSettings = new CodegenSettings(
                namespace: 'Smithy\\PetStore',
                outputDir: $outputDirectory,
                organization: 'flat',
                operationSet: ['GetPet']
            );

            (new CodeGenerator($trimmedSettings, $trimmedModel))
                ->generateAndWrite();

            $this->assertFileExists(
                $outputDirectory . '/GetPetOperation.php'
            );
            $this->assertFileDoesNotExist(
                $outputDirectory . '/ListPetsOperation.php'
            );
        } finally {
            $this->removeDir($outputDirectory);
        }
    }

    public function testTrimmedErrorFreeClientGeneratesServiceException(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#ExampleService' => [
                    'type' => 'service',
                    'version' => '2026-10-14',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#GetThingInput'],
                    'output' => ['target' => 'smithy.example#GetThingOutput']
                ],
                'smithy.example#GetThingInput' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.example#GetThingOutput' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            serviceExceptionClass: 'Smithy\\Example\\ExampleException',
            operationSet: ['GetThing']
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $fileNames = \array_map(
            static fn(GeneratedFile $file): string => \basename($file->path),
            $files
        );

        $this->assertContains('ExampleException.php', $fileNames);
        $exception = $this->findFile($files, 'ExampleException.php');
        $this->assertInstanceOf(GeneratedFile::class, $exception);
        $this->assertStringContainsString(
            'class ExampleException extends ApiException',
            $exception->content
        );
    }

    public function testOperationSelectionOrderDoesNotAffectOutput(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/trimmed-client-model.json'
        );
        $first = (new CodeGenerator(
            new CodegenSettings(
                namespace: 'Smithy\\PetStore',
                outputDir: '/tmp/first',
                organization: 'flat',
                operationSet: ['ListPets', 'GetPet']
            ),
            $model
        ))->generate();
        $second = (new CodeGenerator(
            new CodegenSettings(
                namespace: 'Smithy\\PetStore',
                outputDir: '/tmp/second',
                organization: 'flat',
                operationSet: ['GetPet', 'ListPets']
            ),
            $model
        ))->generate();

        $this->assertSame(
            $this->contentsByFileName($first),
            $this->contentsByFileName($second)
        );
    }

    public function testOmittedOperationOutputUsesTheRuntimeUnit(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $contents = $this->contentsByFileName($files);

        $this->assertArrayNotHasKey('Unit.php', $contents);
        $this->assertStringContainsString(
            'use ' . Unit::class . ';',
            $contents['UpdateSettingsOperation.php']
        );
        $this->assertStringContainsString(
            'use ' . Unit::class . ';',
            $contents['ExampleClient.php']
        );
        $this->assertStringContainsString(
            'use ' . Unit::class . ';',
            $contents['ExampleClientInterface.php']
        );
    }

    /**
     * @param 'flat'|'categorized' $organization
     */
    #[DataProvider('organizations')]
    public function testModelShapeNamedUnitKeepsItsNameNextToTheUnitType(
        string $organization
    ): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Service' => [
                    'type' => 'service',
                    'version' => '2026-12-10',
                    'operations' => [
                        ['target' => 'smithy.example#PutAlarm']
                    ]
                ],
                'smithy.example#PutAlarm' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#PutAlarmInput'],
                    'output' => ['target' => 'smithy.api#Unit']
                ],
                'smithy.example#PutAlarmInput' => [
                    'type' => 'structure',
                    'members' => [
                        'Unit' => ['target' => 'smithy.example#Unit']
                    ]
                ],
                'smithy.example#Unit' => [
                    'type' => 'enum',
                    'members' => [
                        'SECONDS' => [
                            'target' => 'smithy.api#Unit',
                            'traits' => [
                                'smithy.api#enumValue' => 'SECONDS'
                            ]
                        ]
                    ]
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: $organization
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $contents = $this->contentsByFileName($files);

        $this->assertStringContainsString(
            'final class Unit implements EnumInterface',
            $contents['Unit.php']
        );
        $this->assertStringContainsString(
            'Unit|string|null $unit = null',
            $contents['PutAlarmInput.php']
        );
        $this->assertStringContainsString(
            'use ' . Unit::class . ';',
            $contents['PutAlarmOperation.php']
        );
        $this->assertStringContainsString(
            'public const OUTPUT_CLASS = Unit::class;',
            $contents['PutAlarmOperation.php']
        );
        foreach ($contents as $content) {
            $this->assertStringNotContainsString(
                "id: 'smithy.api#Unit'",
                $content
            );
            $this->assertValidPhp($content);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function organizations(): array
    {
        return [
            'flat' => ['flat'],
            'categorized' => ['categorized']
        ];
    }

    public function testClientAliasesUnitNextToAnInputNamedUnit(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Service' => [
                    'type' => 'service',
                    'version' => '2026-12-10',
                    'operations' => [
                        ['target' => 'smithy.example#Ping'],
                        ['target' => 'smithy.example#PutUnit']
                    ]
                ],
                'smithy.example#Ping' => ['type' => 'operation'],
                'smithy.example#PutUnit' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#Unit'],
                    'output' => ['target' => 'smithy.example#Unit']
                ],
                'smithy.example#Unit' => [
                    'type' => 'structure',
                    'members' => [
                        'name' => ['target' => 'smithy.api#String']
                    ]
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $files = (new CodeGenerator($settings, $model))->generate();
        $contents = $this->contentsByFileName($files);

        // Ping comes first, so the runtime class keeps the short name and
        // the model class gets the alias.
        $this->assertArrayHasKey('Unit.php', $contents);
        foreach (['ExampleClient.php', 'ExampleClientInterface.php'] as $name) {
            $this->assertStringContainsString(
                'use ' . Unit::class . ';',
                $contents[$name]
            );
            $this->assertStringContainsString(
                'use Smithy\\Example\\Shape\\Unit as UnitShape;',
                $contents[$name]
            );
            $this->assertStringContainsString(
                'public function ping(?Unit $input = null',
                $contents[$name]
            );
            $this->assertStringContainsString(
                'public function putUnit(?UnitShape $input = null',
                $contents[$name]
            );
        }
        foreach ($contents as $content) {
            $this->assertValidPhp($content);
        }
    }

    public function testRejectsModelsWithMultipleServices(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#FirstService' => [
                    'type' => 'service',
                    'version' => '2026-08-25',
                    'operations' => []
                ],
                'smithy.example#SecondService' => [
                    'type' => 'service',
                    'version' => '2026-08-25',
                    'operations' => []
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $generator = new CodeGenerator($this->settings, $model);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Code generation requires at most one service shape'
        );

        $generator->generate();
    }

    public function testRejectsServiceExceptionNameCollision(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Service' => [
                    'type' => 'service',
                    'version' => '2026-10-28',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'errors' => [
                        ['target' => 'smithy.example#example']
                    ]
                ],
                'smithy.example#example' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'client']
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $generator = new CodeGenerator($this->settings, $model);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'configure serviceExceptionClass with a unique name'
        );

        $generator->generate();
    }

    public function testGeneratesAnErrorBesideAShapeWithItsSuffixedName(): void
    {
        // The two not-found errors of the CloudWatch model. With the
        // suffix on both, the two shapes had the class name
        // `ResourceNotFoundException`, and generation stopped at the
        // schema accessor check.
        $ns = 'com.amazonaws.cloudwatch#';
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                $ns . 'GraniteServiceVersion20100801' => [
                    'type' => 'service',
                    'version' => '2010-08-01',
                    'operations' => [
                        ['target' => $ns . 'DeleteAlarms'],
                        ['target' => $ns . 'GetMetricStream']
                    ]
                ],
                $ns . 'DeleteAlarms' => [
                    'type' => 'operation',
                    'errors' => [['target' => $ns . 'ResourceNotFound']]
                ],
                $ns . 'GetMetricStream' => [
                    'type' => 'operation',
                    'errors' => [
                        ['target' => $ns . 'ResourceNotFoundException']
                    ]
                ],
                $ns . 'ResourceNotFound' => [
                    'type' => 'structure',
                    'members' => [
                        'message' => ['target' => $ns . 'ErrorMessage']
                    ],
                    'traits' => [
                        'aws.protocols#awsQueryError' => [
                            'code' => 'ResourceNotFound',
                            'httpResponseCode' => 404
                        ],
                        'smithy.api#error' => 'client',
                        'smithy.api#httpError' => 404
                    ]
                ],
                $ns . 'ResourceNotFoundException' => [
                    'type' => 'structure',
                    'members' => [
                        'ResourceType' => ['target' => $ns . 'ResourceType'],
                        'ResourceId' => ['target' => $ns . 'ResourceId'],
                        'Message' => ['target' => $ns . 'FaultDescription']
                    ],
                    'traits' => [
                        'aws.protocols#awsQueryError' => [
                            'code' => 'ResourceNotFoundException',
                            'httpResponseCode' => 404
                        ],
                        'smithy.api#error' => 'client',
                        'smithy.api#httpError' => 404
                    ]
                ],
                $ns . 'ErrorMessage' => ['type' => 'string'],
                $ns . 'ResourceType' => ['type' => 'string'],
                $ns . 'ResourceId' => ['type' => 'string'],
                $ns . 'FaultDescription' => ['type' => 'string']
            ]
        ], JSON_THROW_ON_ERROR));

        $files = $this->contentsByFileName(
            (new CodeGenerator($this->settings, $model))->generate()
        );

        $this->assertArrayHasKey('ResourceNotFound.php', $files);
        $this->assertArrayHasKey('ResourceNotFoundException.php', $files);
        $this->assertStringContainsString(
            'final class ResourceNotFound extends ',
            $files['ResourceNotFound.php']
        );
        $this->assertStringContainsString(
            'final class ResourceNotFoundException extends ',
            $files['ResourceNotFoundException.php']
        );
        $this->assertStringContainsString(
            'public static Schema $ResourceNotFound;',
            $files['Schemas.php']
        );
        $this->assertStringContainsString(
            'public static Schema $ResourceNotFoundException;',
            $files['Schemas.php']
        );
        foreach ($files as $source) {
            $this->assertValidPhp($source);
        }
    }

    public function testOperationResolvesAnErrorThatKeepsItsName(): void
    {
        // The error code `ResourceNotFound` of the CloudWatch model names
        // the error that keeps its own name, and the other error code names
        // the error with the suffix.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "com.amazonaws.cloudwatch#GraniteServiceVersion20100801": {
            "type": "service",
            "version": "2010-08-01",
            "operations": [
                {"target": "com.amazonaws.cloudwatch#DeleteAlarms"},
                {"target": "com.amazonaws.cloudwatch#GetMetricStream"}
            ]
        },
        "com.amazonaws.cloudwatch#DeleteAlarms": {
            "type": "operation",
            "errors": [{"target": "com.amazonaws.cloudwatch#ResourceNotFound"}]
        },
        "com.amazonaws.cloudwatch#GetMetricStream": {
            "type": "operation",
            "errors": [
                {"target": "com.amazonaws.cloudwatch#ResourceNotFoundException"}
            ]
        },
        "com.amazonaws.cloudwatch#ResourceNotFound": {
            "type": "structure",
            "members": {"message": {"target": "smithy.api#String"}},
            "traits": {"smithy.api#error": "client"}
        },
        "com.amazonaws.cloudwatch#ResourceNotFoundException": {
            "type": "structure",
            "members": {"Message": {"target": "smithy.api#String"}},
            "traits": {"smithy.api#error": "client"}
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\ErrorLookup' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-error-lookup-' . $suffix;
        $files = $this->generateCategorized($model, $namespace, $outputDir);
        $delete = $this->findFile($files, 'DeleteAlarmsOperation.php');
        self::assertInstanceOf(GeneratedFile::class, $delete);
        $this->assertStringContainsString(
            "use {$namespace}\\Exception\\ResourceNotFound;\n",
            $delete->content
        );
        $this->assertStringContainsString(
            "'ResourceNotFound' => ResourceNotFound::schema(),",
            $delete->content
        );

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $errorClass = $namespace . '\\Exception\\ResourceNotFound';
            $otherClass = $namespace . '\\Exception\\ResourceNotFoundException';
            $deleteClass = $namespace . '\\Operation\\DeleteAlarmsOperation';
            $getClass = $namespace . '\\Operation\\GetMetricStreamOperation';
            self::assertTrue(\class_exists($errorClass));
            self::assertTrue(\class_exists($otherClass));

            $operation = $deleteClass::instance();
            $schema = $operation->resolveErrorSchema('ResourceNotFound');
            self::assertSame($errorClass::schema(), $schema);
            self::assertSame(
                'com.amazonaws.cloudwatch#ResourceNotFound',
                $schema?->id
            );
            self::assertSame(
                'com.amazonaws.cloudwatch#ResourceNotFound',
                $deleteClass::ERRORS['ResourceNotFound']
            );
            self::assertNull(
                $operation->resolveErrorSchema('ResourceNotFoundException')
            );
            self::assertSame(
                $otherClass::schema(),
                $getClass::instance()->resolveErrorSchema(
                    'ResourceNotFoundException'
                )
            );
            // The class of the error code is the error class.
            self::assertTrue(\is_a(
                $errorClass,
                \Smithy\Core\Exception\ApiException::class,
                true
            ));
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testErrorThatKeepsItsNameKeepsInheritedNamesClear(): void
    {
        // The error `Busy` keeps its name beside the structure
        // `BusyException`, and its member `RetryAfter` has the name of a
        // property of the parent exception class.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Service": {
            "type": "service",
            "version": "2026-12-12",
            "operations": [{"target": "example#GetThing"}]
        },
        "example#GetThing": {
            "type": "operation",
            "output": {"target": "example#BusyException"},
            "errors": [{"target": "example#Busy"}]
        },
        "example#BusyException": {
            "type": "structure",
            "members": {"Detail": {"target": "smithy.api#String"}}
        },
        "example#Busy": {
            "type": "structure",
            "traits": {"smithy.api#error": "server"},
            "members": {
                "RetryAfter": {"target": "smithy.api#Timestamp"},
                "Detail": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\KeptName' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-kept-name-' . $suffix;
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat',
            generateClient: false,
            generateClientConfig: false
        );
        $files = (new CodeGenerator($settings, $model))->generate();
        $errorFile = $this->findFile($files, 'Busy.php');
        self::assertInstanceOf(GeneratedFile::class, $errorFile);
        $this->assertStringContainsString(
            'final class Busy extends ',
            $errorFile->content
        );
        $this->assertStringContainsString(
            'private readonly ?float $modeledRetryAfter;',
            $errorFile->content
        );
        $this->assertInstanceOf(GeneratedFile::class, $this->findFile($files, 'BusyException.php'));

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $errorClass = $namespace . '\\Busy';
            $error = new $errorClass(
                retryAfter: 1796083200.0,
                detail: 'more'
            );

            self::assertInstanceOf(
                \Smithy\Core\Exception\ApiException::class,
                $error
            );
            self::assertInstanceOf(
                \Smithy\Core\Serde\SerializableStructInterface::class,
                $error
            );
            // The inherited property keeps the runtime state, and the
            // schema member reads the modeled value.
            self::assertNull($error->getRetryAfter());
            $member = $errorClass::schema()->getMember('RetryAfter');
            self::assertNotNull($member);
            self::assertSame(1796083200.0, $error->getMemberValue($member));
            self::assertSame('more', \get_object_vars($error)['detail']);
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testErrorNameCountsOnlyTheShapesOfTheClient(): void
    {
        // Only a shape that the client generates takes the suffixed name.
        // `ItemMissingException` is outside the trimmed closure, and
        // `GoneException` is outside each closure. There the error gets
        // the suffix. The full client generates `ItemMissingException`,
        // so there the error `ItemMissing` keeps its own name.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Service": {
            "type": "service",
            "version": "2026-12-12",
            "operations": [
                {"target": "example#GetThing"},
                {"target": "example#PutThing"}
            ]
        },
        "example#GetThing": {
            "type": "operation",
            "errors": [
                {"target": "example#ItemMissing"},
                {"target": "example#Gone"}
            ]
        },
        "example#PutThing": {
            "type": "operation",
            "input": {"target": "example#ItemMissingException"}
        },
        "example#ItemMissingException": {
            "type": "structure",
            "members": {"Name": {"target": "smithy.api#String"}}
        },
        "example#GoneException": {
            "type": "structure",
            "members": {"Name": {"target": "smithy.api#String"}}
        },
        "example#ItemMissing": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"}
        },
        "example#Gone": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"}
        }
    }
}
JSON);
        foreach ([['GetThing'], null] as $operationSet) {
            $label = $operationSet === null ? 'full' : 'trimmed';
            $settings = new CodegenSettings(
                namespace: 'Aws\\Example',
                outputDir: \sys_get_temp_dir() . '/smithy-closure-unused',
                organization: 'flat',
                generateClient: false,
                generateClientConfig: false,
                operationSet: $operationSet
            );
            $files = $this->contentsByFileName(
                (new CodeGenerator($settings, $model))->generate()
            );

            $errorNames = $operationSet === null
                ? ['ItemMissing', 'GoneException']
                : ['ItemMissingException', 'GoneException'];
            foreach ($errorNames as $name) {
                $this->assertArrayHasKey("{$name}.php", $files, $label);
                $this->assertStringContainsString(
                    "final class {$name} extends ",
                    $files["{$name}.php"],
                    $label
                );
            }
            $this->assertArrayNotHasKey('Gone.php', $files, $label);
            $this->assertSame(
                $operationSet === null,
                isset($files['ItemMissing.php']),
                $label
            );
            if ($operationSet === null) {
                $this->assertStringContainsString(
                    'final class ItemMissingException',
                    $files['ItemMissingException.php'],
                    $label
                );
            }
            foreach ($files as $source) {
                $this->assertValidPhp($source);
            }
        }
    }

    public function testGeneratesConfiguredServiceExceptionWithoutService(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Failure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"}
        },
        "smithy.example#GetThing": {
            "type": "operation",
            "errors": [{"target": "smithy.example#Failure"}]
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            serviceExceptionClass: 'Smithy\\Example\\CustomException'
        );
        $files = (new CodeGenerator($settings, $model))->generate();
        $error = $this->findFile($files, 'FailureException.php');
        $operation = $this->findFile($files, 'GetThingOperation.php');

        $this->assertInstanceOf(
            GeneratedFile::class,
            $this->findFile($files, 'CustomException.php')
        );
        $this->assertInstanceOf(GeneratedFile::class, $error);
        $this->assertInstanceOf(GeneratedFile::class, $operation);
        $this->assertStringContainsString(
            'extends CustomException',
            $error->content
        );
        $this->assertStringContainsString(
            'return CustomException::class;',
            $operation->content
        );
    }

    public function testAliasesServiceExceptionThatCollidesWithImport(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#ExampleService": {
            "type": "service",
            "version": "2026-10-28",
            "operations": [{"target": "smithy.example#GetThing"}]
        },
        "smithy.example#GetThing": {
            "type": "operation",
            "errors": [{"target": "smithy.example#Failure"}]
        },
        "smithy.example#Failure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"}
        }
    }
}
JSON);
        $namespace = 'Smithy\\Tests\\Generated\\ExceptionCollision'
            . \bin2hex(\random_bytes(4));
        $outputDir = \sys_get_temp_dir()
            . '/smithy-service-exception-collision-'
            . \bin2hex(\random_bytes(4));
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat',
            serviceExceptionClass: 'Schema'
        );
        $files = (new CodeGenerator($settings, $model))->generate();
        $error = $this->findFile($files, 'FailureException.php');
        $serviceException = $this->findFile($files, 'Schema.php');

        $this->assertNotNull($error);
        $this->assertNotNull($serviceException);
        $this->assertStringContainsString(
            "use {$namespace}\\Schema as ServiceException;",
            $error->content
        );
        $this->assertStringContainsString(
            'extends ServiceException',
            $error->content
        );

        try {
            $serviceException->writeToDisk($outputDir);
            $error->writeToDisk($outputDir);
            require $serviceException->path;
            require $error->path;

            $errorClass = $namespace . '\\FailureException';
            $serviceExceptionClass = $namespace . '\\Schema';
            $this->assertTrue(\class_exists($serviceExceptionClass));
            $this->assertInstanceOf(
                $serviceExceptionClass,
                new $errorClass()
            );
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testAwsMetadataDoesNotCollideWithGeneratedErrorMembers(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Service": {
            "type": "service",
            "version": "2026-11-12",
            "operations": [{"target": "example#GetThing"}]
        },
        "example#GetThing": {
            "type": "operation",
            "errors": [{"target": "example#Failure"}]
        },
        "example#Failure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "RequestId": {"target": "smithy.api#String"},
                "AwsErrorCode": {"target": "smithy.api#String"},
                "HttpStatusCode": {"target": "smithy.api#Integer"}
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\AwsMetadata' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-aws-metadata-' . $suffix;
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat',
            serviceExceptionClass: 'MetadataServiceException',
            baseServiceException: AwsProtocolException::class,
            generateClient: false,
            generateClientConfig: false
        );
        $files = (new CodeGenerator($settings, $model))->generate();

        try {
            foreach ([
                'Schemas.php',
                'MetadataServiceException.php',
                'FailureException.php'
            ] as $name) {
                $file = $this->findFile($files, $name);
                self::assertInstanceOf(GeneratedFile::class, $file);
                $file->writeToDisk($outputDir);
                require $file->path;
            }
            $errorClass = $namespace . '\\FailureException';
            $this->assertTrue(\class_exists($errorClass));
            $operation = $this->createStub(OperationInterface::class);
            $operation->method('getServiceExceptionClass')
                ->willReturn($namespace . '\\MetadataServiceException');
            $operation->method('resolveErrorSchema')
                ->willReturn($errorClass::schema());
            $deserializer = new RestXmlErrorDeserializer(new XmlCodec());
            $error = $deserializer->deserialize(
                $operation,
                new Response(400, [], <<<'XML'
<ErrorResponse>
    <Error>
        <Code>Failure</Code>
        <RequestId>modeled-request-id</RequestId>
        <AwsErrorCode>modeled-code</AwsErrorCode>
        <HttpStatusCode>123</HttpStatusCode>
    </Error>
</ErrorResponse>
XML)
            );

            self::assertInstanceOf($errorClass, $error);
            $fields = \get_object_vars($error);
            self::assertSame('modeled-request-id', $fields['requestId']);
            self::assertSame('modeled-code', $fields['awsErrorCode']);
            self::assertSame(123, $fields['httpStatusCode']);
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testRuntimeRetryStateDoesNotCollideWithGeneratedErrorMembers(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Service": {
            "type": "service",
            "version": "2026-11-12",
            "operations": [{"target": "example#UpdateThing"}]
        },
        "example#UpdateThing": {
            "type": "operation",
            "errors": [{"target": "example#Conflict"}]
        },
        "example#Conflict": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "RetryAfter": {"target": "smithy.api#Timestamp"},
                "Fault": {"target": "smithy.api#String"},
                "ThrottleOverride": {"target": "smithy.api#Boolean"},
                "RetrySafetyOverride": {"target": "smithy.api#String"},
                "Detail": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\RetryState' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-retry-state-' . $suffix;
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat',
            serviceExceptionClass: 'RetryServiceException',
            baseServiceException: AwsProtocolException::class,
            generateClient: false,
            generateClientConfig: false
        );
        $files = (new CodeGenerator($settings, $model))->generate();
        $errorFile = $this->findFile($files, 'ConflictException.php');
        self::assertNotNull($errorFile);
        foreach ([
            'RetryAfter',
            'Fault',
            'ThrottleOverride',
            'RetrySafetyOverride'
        ] as $name) {
            self::assertStringContainsString(
                ' $modeled' . $name . ';',
                $errorFile->content
            );
        }
        self::assertDoesNotMatchRegularExpression(
            '/readonly \S+ \$(retryAfter|fault|throttleOverride'
            . '|retrySafetyOverride) /',
            $errorFile->content
        );

        try {
            foreach ([
                'Schemas.php',
                'RetryServiceException.php',
                'ConflictException.php'
            ] as $name) {
                $file = $this->findFile($files, $name);
                self::assertInstanceOf(GeneratedFile::class, $file);
                $file->writeToDisk($outputDir);
                require $file->path;
            }
            $errorClass = $namespace . '\\ConflictException';
            self::assertTrue(\class_exists($errorClass));
            $operation = $this->createStub(OperationInterface::class);
            $operation->method('getServiceExceptionClass')
                ->willReturn($namespace . '\\RetryServiceException');
            $operation->method('resolveErrorSchema')
                ->willReturn($errorClass::schema());
            $deserializer = new RestXmlErrorDeserializer(new XmlCodec());
            $error = $deserializer->deserialize(
                $operation,
                new Response(409, ['x-amz-retry-after' => '1500'], <<<'XML'
<ErrorResponse>
    <Error>
        <Code>Conflict</Code>
        <RetryAfter>1796083200</RetryAfter>
        <Fault>modeled-fault</Fault>
        <ThrottleOverride>true</ThrottleOverride>
        <RetrySafetyOverride>modeled-safety</RetrySafetyOverride>
        <Detail>more</Detail>
    </Error>
</ErrorResponse>
XML)
            );

            self::assertInstanceOf($errorClass, $error);
            self::assertInstanceOf(AwsProtocolException::class, $error);
            self::assertInstanceOf(
                \Smithy\Core\Serde\SerializableStructInterface::class,
                $error
            );
            // The runtime keeps its own retry state.
            self::assertSame(1.5, $error->getRetryAfter());
            self::assertSame(
                \Smithy\Core\Exception\ErrorFault::Client,
                $error->fault
            );
            self::assertFalse($error->isThrottle());
            // Each modeled member keeps its value.
            $modeled = [];
            foreach ([
                'RetryAfter',
                'Fault',
                'ThrottleOverride',
                'RetrySafetyOverride'
            ] as $name) {
                $member = $error->getSchema()->getMember($name);
                self::assertNotNull($member);
                $modeled[$name] = $error->getMemberValue($member);
            }
            self::assertSame(
                [
                    'RetryAfter' => 1796083200.0,
                    'Fault' => 'modeled-fault',
                    'ThrottleOverride' => true,
                    'RetrySafetyOverride' => 'modeled-safety'
                ],
                $modeled
            );
            self::assertSame('more', \get_object_vars($error)['detail']);
        } finally {
            $this->removeDir($outputDir);
        }
    }

    public function testIntegrationBaseExceptionPropertyNamesGetPrivateStorage(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Service": {
            "type": "service",
            "version": "2026-11-12",
            "operations": [{"target": "example#GetThing"}]
        },
        "example#GetThing": {
            "type": "operation",
            "errors": [{"target": "example#Failure"}]
        },
        "example#Failure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "RequestId": {"target": "smithy.api#String"},
                "Detail": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\IntegrationBase' . $suffix;
        $outputDir = \sys_get_temp_dir()
            . '/smithy-integration-base-'
            . $suffix;
        $parentClass = $namespace . '\\Parent\\TracedException';
        $parent = null;
        // The consumer sets the parent class in an integration, as the SDK
        // does. The settings given to the generator have no parent class.
        $integration = new class extends AbstractCodegenIntegration {
            public string $parent = '';

            public function customizeSettings(
                CodegenSettings $settings,
                SmithyModel $model
            ): CodegenSettings
            {
                return $settings->copyWith([
                    'baseServiceException' => $this->parent
                ]);
            }
        };
        $integration->parent = $parentClass;
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat',
            serviceExceptionClass: 'TracedServiceException',
            generateClient: false,
            generateClientConfig: false
        );

        try {
            // The generator loads the parent class through the autoloader.
            $parent = new AutoloadedParentException(
                $parentClass,
                $outputDir . '/Parent/TracedException.php',
                '    public ?string $requestId = null;'
            );
            self::assertFalse(\class_exists($parentClass, false));
            $files = (new CodeGenerator($settings, $model, [$integration]))
                ->generate();
            $errorFile = $this->findFile($files, 'FailureException.php');
            self::assertNotNull($errorFile);
            self::assertStringContainsString(
                'private readonly ?string $modeledRequestId;',
                $errorFile->content
            );
            self::assertDoesNotMatchRegularExpression(
                '/readonly \S+ \$requestId /',
                $errorFile->content
            );

            foreach ([
                'Schemas.php',
                'TracedServiceException.php',
                'FailureException.php'
            ] as $name) {
                $file = $this->findFile($files, $name);
                self::assertInstanceOf(GeneratedFile::class, $file);
                $file->writeToDisk($outputDir);
                require $file->path;
            }
            $errorClass = $namespace . '\\FailureException';
            $error = new $errorClass(
                requestId: 'modeled request',
                detail: 'more'
            );

            $serviceClass = $namespace . '\\TracedServiceException';
            self::assertTrue(\class_exists($parentClass));
            self::assertTrue(\class_exists($serviceClass));
            self::assertInstanceOf($parentClass, $error);
            self::assertInstanceOf($serviceClass, $error);
        } finally {
            $parent?->remove();
            $this->removeDir($outputDir);
        }
    }

    public function testInheritedNameErrorMemberDocumentsItsStorage(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Service": {
            "type": "service",
            "version": "2026-12-11",
            "operations": [{"target": "example#UpdateThing"}]
        },
        "example#UpdateThing": {
            "type": "operation",
            "errors": [{"target": "example#Conflict"}]
        },
        "example#Conflict": {
            "type": "structure",
            "traits": {
                "smithy.api#error": "client",
                "smithy.api#documentation": "The thing changed."
            },
            "members": {
                "Message": {"target": "smithy.api#String"},
                "RetryAfter": {"target": "smithy.api#Timestamp"},
                "Fault": {"target": "example#FaultSide"},
                "Code": {"target": "example#ErrorCode"},
                "Detail": {"target": "smithy.api#String"}
            }
        },
        "example#ErrorCode": {
            "type": "enum",
            "members": {
                "BUSY": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "Busy"}
                }
            }
        },
        "example#FaultSide": {
            "type": "enum",
            "members": {
                "LOCAL": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "local"}
                },
                "REMOTE": {
                    "target": "smithy.api#Unit",
                    "traits": {"smithy.api#enumValue": "remote"}
                }
            }
        }
    }
}
JSON);
        $suffix = \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\StorageDocs' . $suffix;
        $outputDir = \sys_get_temp_dir() . '/smithy-storage-docs-' . $suffix;
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat',
            serviceExceptionClass: 'DocsServiceException',
            generateClient: false,
            generateClientConfig: false
        );
        $files = (new CodeGenerator($settings, $model))->generate();
        $errorFile = $this->findFile($files, 'ConflictException.php');
        self::assertNotNull($errorFile);
        $content = $errorFile->content;

        // The class docblock keeps the documentation and then names each
        // inherited property that user code can read, with the call that
        // reads the modeled value. `Message` is a property of \Exception
        // that user code cannot read, so it gets no note.
        $pattern = '/^\/\*\*\n((?: \*.*\n)+) \*\/\nfinal class '
            . 'ConflictException /m';
        if (\preg_match($pattern, $content, $match) !== 1) {
            self::fail('The error class has no class docblock.');
        }
        $paragraphs = [''];
        foreach (\explode("\n", \rtrim($match[1])) as $line) {
            if ($line === ' *') {
                $paragraphs[] = '';
            } else {
                $last = \array_key_last($paragraphs);
                $paragraphs[$last] = \ltrim(
                    $paragraphs[$last] . ' ' . \substr($line, 3)
                );
            }
        }
        $calls = [];
        $expected = ['The thing changed.'];
        foreach (['RetryAfter', 'Fault'] as $member) {
            $calls[$member] = "\$error->getMemberValue(\$error::schema()"
                . "->getMember('{$member}'))";
            $expected[] = "The modeled member `{$member}` is not the property"
                . ' `$' . \lcfirst($member) . '`: the parent exception class'
                . ' owns that property. Read the modeled value with `'
                . $calls[$member] . '`.';
        }
        self::assertSame($expected, $paragraphs);
        // The storage properties get no docblock. The storage of an enum
        // member is private when the parent class adds its name. An enum
        // member whose name is a protected property of \Exception keeps
        // public storage.
        self::assertStringContainsString(
            "    private static Schema \$SCHEMA_DETAIL;\n\n"
            . "    private readonly ?string \$modeledMessage;\n"
            . "    private readonly ?float \$modeledRetryAfter;\n"
            . "    private readonly ?FaultSide \$modeledFault;\n"
            . "    public readonly ?ErrorCode \$modeledCode;\n\n",
            $content
        );

        try {
            $this->loadGeneratedClasses($files, $outputDir);
            $errorClass = $namespace . '\\ConflictException';
            $enumClass = $namespace . '\\FaultSide';
            $error = new $errorClass(
                message: 'modeled message',
                retryAfter: 1796083200.0,
                fault: 'remote',
                code: 'Busy',
                detail: 'more'
            );

            // The inherited properties keep the runtime state.
            self::assertInstanceOf(
                \Smithy\Core\Exception\ApiException::class,
                $error
            );
            self::assertNull($error->getRetryAfter());
            self::assertSame(
                \Smithy\Core\Exception\ErrorFault::Client,
                $error->fault
            );
            // The documented call reads the modeled value.
            $read = static fn(object $error, string $call): mixed =>
                eval("return {$call};");
            self::assertSame(
                1796083200.0,
                $read($error, $calls['RetryAfter'])
            );
            self::assertSame(
                $enumClass::fromValue('remote'),
                $read($error, $calls['Fault'])
            );
            self::assertTrue(
                (new \ReflectionProperty($error, 'modeledFault'))->isPrivate()
            );
            self::assertSame('more', \get_object_vars($error)['detail']);
            $codeClass = $namespace . '\\ErrorCode';
            self::assertSame(
                $codeClass::fromValue('Busy'),
                \get_object_vars($error)['modeledCode']
            );
            // The generated class serializes the private enum storage.
            self::assertInstanceOf(
                \Smithy\Core\Serde\SerializableStructInterface::class,
                $error
            );
            $array = \Smithy\Core\Shape\Utils\ArrayShapeSerializer::toArray(
                $error
            );
            self::assertSame('remote', $array['Fault']);
            self::assertSame('Busy', $array['Code']);
        } finally {
            $this->removeDir($outputDir);
        }
    }

    /**
     * @param \Smithy\Codegen\Generator\GeneratedFile[] $files
     */
    private function findFile(array $files, string $name): ?GeneratedFile
    {

        foreach ($files as $file) {
            if (basename($file->path) === $name) {
                return $file;
            }
        }
        return null;
    }

    /**
     * Generate shape and operation classes in the categorized organization.
     *
     * @return GeneratedFile[]
     */
    private function generateCategorized(
        SmithyModel $model,
        string $namespace,
        string $outputDir
    ): array
    {
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'categorized',
            generateClient: false,
            generateClientConfig: false
        );

        return (new CodeGenerator($settings, $model))->generate();
    }

    /**
     * Check each generated file, write it to disk, and load each class.
     *
     * A file that fails here would end the PHP process when it loads. In a
     * file with the alias `SmithySchema`, the name `Schema` is a model class,
     * so no schema type, schema trait key or schema constructor may use it.
     *
     * @param GeneratedFile[] $files
     */
    private function loadGeneratedClasses(array $files, string $outputDir): void
    {
        $paths = [];
        foreach ($files as $file) {
            $this->assertValidPhp($file->content);
            if (\str_contains($file->content, ' as SmithySchema;')) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\): \??Schema$|\(Schema \$member|static \??Schema \$'
                        . '|new Schema\(|\bSchema::T_|list<Schema>/m',
                    $file->content
                );
            }
            $file->writeToDisk($outputDir);
            \preg_match('/^namespace ([^;]+);$/m', $file->content, $match);
            $class = ($match[1] ?? '') . '\\' . \basename($file->path, '.php');
            $paths[$class] = $file->path;
        }
        $loader = static function (string $class) use ($paths): void {
            if (isset($paths[$class])) {
                require_once $paths[$class];
            }
        };
        \spl_autoload_register($loader);
        try {
            foreach ($paths as $path) {
                require_once $path;
            }
        } finally {
            \spl_autoload_unregister($loader);
        }
    }

    private function assertValidPhp(string $source): void
    {
        $process = \proc_open(
            [PHP_BINARY, '-l'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w']
            ],
            $pipes
        );
        $this->assertIsResource($process);

        \fwrite($pipes[0], $source);
        \fclose($pipes[0]);
        $stdout = \stream_get_contents($pipes[1]);
        $stderr = \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        $this->assertSame(
            0,
            \proc_close($process),
            $stdout . $stderr
        );
    }

    /**
     * @param GeneratedFile[] $files
     *
     * @return array<string, string>
     */
    private function contentsByFileName(array $files): array
    {
        $contents = [];
        foreach ($files as $file) {
            $contents[\basename($file->path)] = $file->content;
        }
        \ksort($contents, SORT_STRING);

        return $contents;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $dir,
                \RecursiveDirectoryIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }
        rmdir($dir);
    }
}
