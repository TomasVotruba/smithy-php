<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen\Generator;

use PHPUnit\Framework\TestCase;
use Smithy\Codegen\CodegenSettings;
use Smithy\Codegen\Generator\GeneratedFile;
use Smithy\Codegen\Generator\SchemasGenerator;
use Smithy\Codegen\Generator\StructureGenerator;
use Smithy\Codegen\Generator\UnionGenerator;
use Smithy\Codegen\Model\SmithyModel;
use Smithy\Codegen\PhpSymbolProvider;
use Smithy\Codegen\PriorCodegenEvaluator;
use Smithy\Core\Retry\RetrySafety;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Shape\BigInteger;
use Smithy\Core\Shape\Document\AbstractDocument;
use Smithy\Core\Shape\Document\MapDocument;
use Smithy\Core\Shape\SensitiveStringableTrait;
use Smithy\Tests\Codegen\Fixtures\AutoloadedParentException;

final class StructureGeneratorTest extends TestCase
{
    /** @var list<GeneratedFile> */
    private array $generatedFiles = [];

    private ?string $generatedDir = null;

    protected function tearDown(): void
    {
        foreach ($this->generatedFiles as $file) {
            @\unlink($file->path);
        }
        if ($this->generatedDir !== null) {
            @\rmdir($this->generatedDir);
        }
        $this->generatedFiles = [];
        $this->generatedDir = null;
    }
    public function testGeneratesFinalClassImplementingSerializableStructInterface(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#Address');

        $this->assertSame(
            '/tmp/out' . DIRECTORY_SEPARATOR . 'Address.php',
            $file->path
        );
        // Class declaration + interface.
        $this->assertStringContainsString(
            'final class Address implements SerializableStructInterface',
            $file->content
        );
        // Shape traits pulled in by the generator.
        $this->assertStringContainsString(
            'use FromMembersTrait;',
            $file->content
        );
        // SHAPE_ID constant.
        $this->assertStringContainsString(
            "public const SHAPE_ID = 'smithy.example#Address';",
            $file->content
        );
    }

    public function testGeneratesPublicReadonlyPaginationMembers(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__
                . '/../../Client/Pagination/fixtures/pagination-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.pagination#ListStringsInput'
        );

        $this->assertStringContainsString(
            'withPaginationToken(string|array|null $token): self',
            $file->content
        );
        $this->assertStringContainsString(
            '@param string|array<array-key, mixed>|null $token Token of type '
                . '`string|null`.',
            $file->content
        );
        $this->assertStringContainsString(
            'public readonly ?string $nextToken = null,',
            $file->content
        );
        $this->assertStringContainsString(
            'public readonly ?int $pageSize = null',
            $file->content
        );
        $this->assertStringNotContainsString(
            'private ?string $nextToken;',
            $file->content
        );
        $this->assertStringContainsString(
            'return $this->withMemberValue(self::$SCHEMA_NEXT_TOKEN, $token);',
            $file->content
        );
        $this->assertStringContainsString(
            'return $this->withMemberValue(self::$SCHEMA_PAGE_SIZE, $pageSize);',
            $file->content
        );
    }

    public function testSerializesDefaultedMembersWithoutIssetGuard(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/effective-defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#EffectiveDefaults');

        $this->assertStringContainsString(
            'public readonly string $defaultString;',
            $file->content
        );
        $this->assertStringNotContainsString(
            'isset($this->defaultString)',
            $file->content
        );
        $this->assertStringContainsString(
            'isset($this->requiredString)',
            $file->content
        );
    }

    public function testConstructorArgsRenderMembersAsNullableWithDefaults(): void
    {
        // Address has a single optional string member `city`.
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#Address');

        $this->assertStringContainsString(
            'public readonly ?string $city = null',
            $file->content
        );
    }

    public function testEffectiveDefaultsUseNullableConstructorSentinels(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/effective-defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#EffectiveDefaults'
        )->content;

        $this->assertStringContainsString(
            'public readonly string $defaultString;',
            $content
        );
        $this->assertStringContainsString(
            '?string $defaultString = null,',
            $content
        );
        $this->assertStringContainsString(
            "\$this->defaultString = \$defaultString ?? 'hi';",
            $content
        );
        $this->assertStringContainsString(
            '$this->defaultFloat = $defaultFloat ?? 1.0;',
            $content
        );
        $this->assertStringContainsString(
            '$this->defaultTimestamp = $defaultTimestamp ?? 0.0;',
            $content
        );
        $this->assertStringContainsString(
            '$this->defaultBlob = $defaultBlob ?? "\\x61\\x62\\x63";',
            $content
        );
        $this->assertStringContainsString(
            "\$this->defaultBigInteger = \$defaultBigInteger "
                . "?? new BigInteger('123');",
            $content
        );
        $this->assertStringContainsString(
            "\$this->defaultBigDecimal = \$defaultBigDecimal "
                . "?? new BigDecimal('1.25');",
            $content
        );
        $this->assertStringContainsString(
            'Status|string|null $defaultEnum = null,',
            $content
        );
        $this->assertStringContainsString(
            'Status::fromValue($defaultEnum ?? \'ACTIVE\');',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?int $clientOptional = null',
            $content
        );
    }

    public function testDocumentDefaultsRenderNonNullableDocuments(): void
    {
        $defaults = [
            'emptyDefault' => [],
            'stringDefault' => 'on',
            'intDefault' => 3,
            'floatDefault' => 1.5,
            'boolDefault' => true,
        ];
        $members = [];
        foreach ($defaults as $name => $value) {
            $members[$name] = [
                'target' => 'smithy.api#Document',
                'traits' => ['smithy.api#default' => $value]
            ];
        }
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Settings' => [
                    'type' => 'structure',
                    'members' => $members
                ]
            ]
        ]);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate('smithy.example#Settings')->content;

        $this->assertStringNotContainsString(
            'AbstractDocument::fromValue(',
            $content
        );
        $expected = [
            'emptyDefault' => 'new ListDocument([])',
            'stringDefault' => "new StringDocument('on')",
            'intDefault' => 'new IntegerDocument(3)',
            'floatDefault' => 'new DoubleDocument(1.5)',
            'boolDefault' => 'new BooleanDocument(true)',
        ];
        foreach ($expected as $name => $expression) {
            $this->assertStringContainsString(
                "public readonly DocumentInterface \${$name};",
                $content
            );
            $this->assertStringContainsString(
                "\$this->{$name} = \${$name} ?? {$expression};",
                $content
            );
            $class = \substr($expression, 4, (int) \strpos($expression, '(') - 4);
            $this->assertStringContainsString(
                "use Smithy\\Core\\Shape\\Document\\{$class};",
                $content
            );
            // The rendered class is the one the runtime picks for the value.
            $this->assertSame(
                'Smithy\\Core\\Shape\\Document\\' . $class,
                \get_debug_type(AbstractDocument::fromValue($defaults[$name]))
            );
        }
    }

    public function testEmptyObjectDocumentDefaultRendersMapDocument(): void
    {
        // Only JSON text keeps `{}` apart from `[]`.
        $model = SmithyModel::fromJson(
            '{"smithy": "2.0", "shapes": {"smithy.example#Settings": {'
            . '"type": "structure", "members": {'
            . '"emptyObject": {"target": "smithy.api#Document",'
            . ' "traits": {"smithy.api#default": {}}},'
            . '"emptyList": {"target": "smithy.api#Document",'
            . ' "traits": {"smithy.api#default": []}}'
            . '}}}}'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate('smithy.example#Settings')->content;

        $this->assertStringContainsString(
            '$this->emptyObject = $emptyObject ?? new MapDocument([]);',
            $content
        );
        $this->assertStringContainsString(
            '$this->emptyList = $emptyList ?? new ListDocument([]);',
            $content
        );
        $this->assertStringContainsString(
            'use ' . MapDocument::class . ';',
            $content
        );
    }

    public function testRequiredEnumMemberKeepsNullInput(): void
    {
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Status' => [
                    'type' => 'enum',
                    'members' => [
                        'ACTIVE' => [
                            'target' => 'smithy.api#Unit',
                            'traits' => ['smithy.api#enumValue' => 'active']
                        ]
                    ]
                ],
                'smithy.example#Job' => [
                    'type' => 'structure',
                    'members' => [
                        'status' => [
                            'target' => 'smithy.example#Status',
                            'traits' => ['smithy.api#required' => []]
                        ]
                    ]
                ]
            ]
        ]);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate('smithy.example#Job')->content;

        // An omitted required member is stored as null, like other members.
        $this->assertStringContainsString(
            '$this->status = $status === null || $status instanceof Status'
                . ' ? $status : Status::fromValue($status);',
            $content
        );
    }

    public function testRequiredMembersRenderAsReadonlyPropertiesInOrder(): void
    {
        // Human has three @required members (name, age, address) plus two
        // optional
        // (children, parents). All render as nullable readonly with `= null`.
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#Human');

        $this->assertStringContainsString(
            'public readonly ?string $name = null,',
            $file->content
        );
        $this->assertStringContainsString(
            'public readonly ?int $age = null,',
            $file->content
        );
        $this->assertStringContainsString(
            'public readonly ?Address $address = null,',
            $file->content
        );
    }

    public function testConstructorUsesPreservedSchemaMemberOrder(): void
    {
        $outputDir = \sys_get_temp_dir()
            . \DIRECTORY_SEPARATOR
            . 'smithy-php-structure-order-'
            . \bin2hex(\random_bytes(4));
        \mkdir($outputDir, 0755, true);
        $schemasPath = $outputDir . \DIRECTORY_SEPARATOR . 'Schemas.php';
        \file_put_contents($schemasPath, <<<'PHP'
<?php

final class Schemas
{
    public static function settings(): mixed
    {
        return new Schema(
            id: 'smithy.example#Settings',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.api#String',
                    type: ShapeType::String_,
                    memberName: 'description',
                    memberIndex: 0
                ),
                new Schema(
                    id: 'smithy.api#Integer',
                    type: ShapeType::Integer,
                    memberName: 'count',
                    memberIndex: 1
                ),
                new Schema(
                    id: 'smithy.api#String',
                    type: ShapeType::String_,
                    memberName: 'name',
                    memberIndex: 2
                )
            ]
        );
    }
}
PHP);

        try {
            $model = SmithyModel::fromFile(
                __DIR__ . '/../../fixtures/defaults-model.json'
            );
            $settings = new CodegenSettings(
                namespace: 'Smithy\\Example',
                outputDir: $outputDir,
                organization: 'flat'
            );
            $priorCodegen = PriorCodegenEvaluator::inspect($outputDir);
            $this->assertNotNull($priorCodegen);
            $generator = new StructureGenerator(
                $model,
                new PhpSymbolProvider($model, $settings),
                $settings,
                $priorCodegen
            );

            $content = $generator->generate(
                'smithy.example#Settings'
            )->content;
            $description = \strpos(
                $content,
                'public readonly ?string $description = null,'
            );
            $count = \strpos(
                $content,
                'public readonly ?int $count = null,'
            );
            $name = \strpos(
                $content,
                'public readonly ?string $name = null,'
            );

            $this->assertIsInt($description);
            $this->assertIsInt($count);
            $this->assertIsInt($name);
            $this->assertLessThan($count, $description);
            $this->assertLessThan($name, $count);
        } finally {
            @\unlink($schemasPath);
            @\rmdir($outputDir);
        }
    }

    public function testStructureUsesCategorySubNamespace(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#Address');

        $this->assertStringContainsString(
            'namespace Smithy\\Example\\Shape;',
            $file->content
        );
        $this->assertSame(
            '/tmp/out'
                . DIRECTORY_SEPARATOR
                . 'Shape'
                . DIRECTORY_SEPARATOR
                . 'Address.php',
            $file->path
        );
    }

    public function testFullyQualifiesClassesInCollectionPhpDoc(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#ValidationException": {
            "type": "structure",
            "members": {
                "fieldList": {
                    "target": "smithy.example#ValidationExceptionFieldList"
                }
            },
            "traits": {"smithy.api#error": "client"}
        },
        "smithy.example#ValidationExceptionFieldList": {
            "type": "list",
            "member": {
                "target": "smithy.example#ValidationExceptionField"
            }
        },
        "smithy.example#ValidationExceptionField": {
            "type": "structure"
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#ValidationException'
        )->content;

        $this->assertStringNotContainsString(
            'use Smithy\\Example\\Shape\\ValidationExceptionField;',
            $content
        );
        $this->assertStringContainsString(
            '@param list<\\Smithy\\Example\\Shape\\'
                . 'ValidationExceptionField>|null $fieldList',
            $content
        );
    }

    public function testKeepsLongParamTypeAndNameOnOneLine(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#DescribeAssociationsResult": {
            "type": "structure",
            "members": {
                "transitGatewayMulticastDomainAssociations": {
                    "target": "smithy.example#TransitGatewayMulticastDomainAssociationList",
                    "traits": {
                        "smithy.api#documentation": "Information about the multicast domain associations."
                    }
                }
            }
        },
        "smithy.example#TransitGatewayMulticastDomainAssociationList": {
            "type": "list",
            "member": {
                "target": "smithy.example#TransitGatewayMulticastDomainAssociation"
            }
        },
        "smithy.example#TransitGatewayMulticastDomainAssociation": {
            "type": "structure"
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example\\LongServiceNamespace',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#DescribeAssociationsResult'
        )->content;

        $this->assertStringContainsString(
            '     * @param list<\\Smithy\\Example\\LongServiceNamespace\\Shape\\'
                . 'TransitGatewayMulticastDomainAssociation>|null '
                . "\$transitGatewayMulticastDomainAssociations\n",
            $content
        );
    }

    public function testWrapsDocumentationAfterLongParamName(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#DescribeAssociationsResult": {
            "type": "structure",
            "members": {
                "transitGatewayMulticastDomainAssociationDescription": {
                    "target": "smithy.example#TransitGatewayMulticastDomainAssociationDescriptionWithOptions",
                    "traits": {
                        "smithy.api#documentation": "Information about the multicast domain association."
                    }
                }
            }
        },
        "smithy.example#TransitGatewayMulticastDomainAssociationDescriptionWithOptions": {
            "type": "structure"
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#DescribeAssociationsResult'
        )->content;

        $this->assertStringContainsString(
            '     * @param ?TransitGatewayMulticastDomainAssociationDescriptionWithOptions '
                . "\$transitGatewayMulticastDomainAssociationDescription\n"
                . "     *        Information about the multicast domain association.\n",
            $content
        );
    }

    public function testKeepsParamTagsAfterAnUnclosedQuoteInMemberDocumentation(): void
    {
        // Shortened member documentation of the RDS shape
        // CreateDBInstanceMessage.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#CreateDBInstanceMessage": {
            "type": "structure",
            "members": {
                "MasterUserPassword": {
                    "target": "smithy.api#String",
                    "traits": {
                        "smithy.api#documentation": "<p>The password for the master user.</p> <p>Constraints:</p> <ul> <li> <p>Can include any printable ASCII character except \"/\", \"\"\", or \"@\". For RDS for Oracle, can't include the \"&amp;\" (ampersand) or the \"'\" (single quotes) character.</p> </li> </ul>"
                    }
                },
                "DBSecurityGroups": {
                    "target": "smithy.example#DBSecurityGroupNameList",
                    "traits": {
                        "smithy.api#documentation": "<p>A list of DB security groups.</p>"
                    }
                },
                "DBSystemId": {
                    "target": "smithy.api#String",
                    "traits": {
                        "smithy.api#documentation": "<p>The Oracle system identifier (SID). In this context, the term \"Oracle database instance\" refers exclusively to the system global area (SGA).</p>"
                    }
                }
            }
        },
        "smithy.example#DBSecurityGroupNameList": {
            "type": "list",
            "member": {
                "target": "smithy.api#String"
            }
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#CreateDBInstanceMessage'
        )->content;

        $end = \strpos(
            $content,
            "     */\n    public function __construct("
        );
        $this->assertIsInt($end);
        $start = \strrpos(\substr($content, 0, $end), "    /**\n");
        $this->assertIsInt($start);
        $docBlock = \substr($content, $start, $end - $start);

        $this->assertStringNotContainsString('"', $docBlock);
        $this->assertSame(13, \substr_count($docBlock, '&quot;'));
        $this->assertStringContainsString(
            "     * @param list<string>|null \$dBSecurityGroups\n",
            $docBlock
        );
        $this->assertStringContainsString(
            '     * @param ?string $dBSystemId ',
            $docBlock
        );
    }

    public function testPhpDocTypeDoesNotCollideWithGeneratedClass(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#BigInteger": {
            "type": "structure",
            "members": {
                "values": {"target": "smithy.example#BigIntegerList"}
            }
        },
        "smithy.example#BigIntegerList": {
            "type": "list",
            "member": {"target": "smithy.api#BigInteger"}
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#BigInteger'
        )->content;

        $this->assertStringNotContainsString(
            'use ' . BigInteger::class . ';',
            $content
        );
        $this->assertStringContainsString(
            '@param list<\\' . BigInteger::class . '>|null $values',
            $content
        );
    }

    public function testPhpDocTypeDoesNotCollideWithRuntimeImport(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#GetNumbers": {
            "type": "operation",
            "input": {"target": "smithy.example#GetNumbersInput"}
        },
        "smithy.example#GetNumbersInput": {
            "type": "structure",
            "members": {
                "number": {"target": "smithy.api#BigInteger"},
                "modeled": {"target": "smithy.example#ModeledNumbers"}
            }
        },
        "smithy.example#ModeledNumbers": {
            "type": "list",
            "member": {"target": "smithy.example#BigInteger"}
        },
        "smithy.example#BigInteger": {"type": "structure"}
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#GetNumbersInput'
        )->content;

        $this->assertSame(
            1,
            \substr_count(
                $content,
                'use ' . BigInteger::class . ';'
            )
        );
        $this->assertStringNotContainsString(
            'use Smithy\\Example\\Shape\\BigInteger;',
            $content
        );
        $this->assertStringContainsString(
            '@param list<\\Smithy\\Example\\Shape\\BigInteger>|null '
                . '$modeled',
            $content
        );
    }

    public function testMixinConsumingShapeResolvesMixinMembers(): void
    {
        // QueryEvent applies the Event mixin, which contributes itemId +
        // timestamp.
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#QueryEvent');

        // Both mixin-provided members surface as constructor properties.
        $this->assertStringContainsString(
            'public readonly ?string $itemId = null,',
            $file->content
        );
        $this->assertStringContainsString('$timestamp = null', $file->content);
    }

    public function testGeneratedStructureExposesSchemaAndSerializeMethods(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#Address');

        $this->assertStringContainsString(
            'public static function schema(): Schema',
            $file->content
        );
        $this->assertStringContainsString(
            'public function serialize(ShapeSerializerInterface $serializer, int $idx): void',
            $file->content
        );
    }

    public function testEmitsConfiguredShapeConstants(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/person-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            shapeConstants: [
                'smithy.example#Address' => [
                    'WIRE_NAME' => 'address'
                ]
            ]
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate('smithy.example#Address');

        $this->assertStringContainsString(
            "public const WIRE_NAME = 'address';",
            $file->content
        );
    }

    public function testEmitsSensitiveTraitForTransitiveCollection(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#Secret": {
            "type": "string",
            "traits": {"smithy.api#sensitive": {}}
        },
        "smithy.example#Secrets": {
            "type": "list",
            "member": {"target": "smithy.example#Secret"}
        },
        "smithy.example#JsonSerializable": {
            "type": "structure",
            "members": {
                "secrets": {"target": "smithy.example#Secrets"}
            }
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $content = $generator->generate(
            'smithy.example#JsonSerializable'
        )->content;

        $this->assertStringContainsString(
            'use JsonSerializable as PhpJsonSerializable;',
            $content
        );
        $this->assertStringContainsString(
            'use ' . SensitiveStringableTrait::class . ';',
            $content
        );
        $this->assertStringContainsString(
            'use SensitiveStringableTrait;',
            $content
        );
        $this->assertStringContainsString(
            'PhpJsonSerializable',
            $content
        );
    }

    public function testGeneratedSensitiveStructureRedactsSerialization(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#SensitiveContainer": {
            "type": "structure",
            "traits": {"smithy.api#sensitive": {}},
            "members": {
                "value": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-sensitive-structure-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SensitiveStructure'
            . \bin2hex(\random_bytes(4));
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            organization: 'flat'
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $schemaFile = (new SchemasGenerator(
            $model,
            $symbols,
            $settings
        ))->generate(['example#SensitiveContainer' => true]);
        $structureFile = (new StructureGenerator(
            $model,
            $symbols,
            $settings
        ))->generate('example#SensitiveContainer');
        $files = [$schemaFile, $structureFile];

        try {
            foreach ($files as $file) {
                $file->writeToDisk();
            }
            require $schemaFile->path;
            require $structureFile->path;

            $class = $namespace . '\\SensitiveContainer';
            $value = new $class('structure-secret');

            $schema = self::invoke($value, 'getSchema');
            $this->assertInstanceOf(Schema::class, $schema);
            $this->assertTrue($schema->hasTrait(Schema::T_SENSITIVE));
            $this->assertInstanceOf(\JsonSerializable::class, $value);

            $output = \print_r($value, true)
                . $this->dumpValue($value)
                . self::stringify($value)
                . \json_encode($value, JSON_THROW_ON_ERROR)
                . \serialize($value);
            $this->assertStringContainsString('***REDACTED***', $output);
            $this->assertStringNotContainsString(
                'structure-secret',
                $output
            );
        } finally {
            foreach ($files as $file) {
                @\unlink($file->path);
            }
            @\rmdir($outputDir);
        }
    }

    public function testSensitiveStructureReservesModeledJsonSerializableType(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Operation": {
            "type": "operation",
            "input": {"target": "example#SensitiveContainer"}
        },
        "example#SensitiveContainer": {
            "type": "structure",
            "traits": {"smithy.api#sensitive": {}},
            "members": {
                "value": {"target": "example#JsonSerializable"}
            }
        },
        "example#JsonSerializable": {
            "type": "structure",
            "members": {}
        }
    }
}
JSON);

        foreach (['flat', 'categorized'] as $organization) {
            $outputDir = \sys_get_temp_dir()
                . '/smithy-sensitive-structure-import-'
                . \bin2hex(\random_bytes(4));
            $namespace = 'Smithy\\Tests\\Generated\\SensitiveStructureImport'
                . \bin2hex(\random_bytes(4));
            $settings = new CodegenSettings(
                namespace: $namespace,
                outputDir: $outputDir,
                organization: $organization
            );
            $symbols = new PhpSymbolProvider($model, $settings);
            $schemaFile = (new SchemasGenerator(
                $model,
                $symbols,
                $settings
            ))->generate([
                'example#SensitiveContainer' => true,
                'example#JsonSerializable' => true
            ]);
            $memberFile = (new StructureGenerator(
                $model,
                $symbols,
                $settings
            ))->generate('example#JsonSerializable');
            $containerFile = (new StructureGenerator(
                $model,
                $symbols,
                $settings
            ))->generate('example#SensitiveContainer');
            $files = [$schemaFile, $memberFile, $containerFile];

            try {
                foreach ($files as $file) {
                    $file->writeToDisk();
                }
                require $schemaFile->path;
                require $memberFile->path;
                require $containerFile->path;

                $memberClass = $symbols->toClassName(
                    'example#JsonSerializable'
                );
                $containerClass = $symbols->toClassName(
                    'example#SensitiveContainer'
                );
                $member = new $memberClass();
                $value = new $containerClass($member);

                $this->assertSame(
                    $member,
                    \get_object_vars($value)['value']
                );
                $this->assertInstanceOf(\JsonSerializable::class, $value);
            } finally {
                foreach ($files as $file) {
                    @\unlink($file->path);
                }
                $directories = \array_unique(\array_map(
                    static fn(GeneratedFile $file): string =>
                        \dirname($file->path),
                    $files
                ));
                \usort(
                    $directories,
                    static fn(string $left, string $right): int =>
                        \strlen($right) <=> \strlen($left)
                );
                foreach ($directories as $directory) {
                    @\rmdir($directory);
                }
                @\rmdir($outputDir);
            }
        }
    }

    public function testSensitiveErrorReservesCustomJsonSerializableParent(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#SensitiveFailure": {
            "type": "structure",
            "traits": {
                "smithy.api#error": "client",
                "smithy.api#sensitive": {}
            },
            "members": {
                "message": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-sensitive-error-parent-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\SensitiveError'
            . \bin2hex(\random_bytes(4));
        $parentNamespace = $namespace . '\\Parent';
        $parentClass = $parentNamespace . '\\JsonSerializable';
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            baseServiceException: $parentClass
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $parentFile = new GeneratedFile(
            path: $outputDir . '/JsonSerializable.php',
            content: \sprintf(<<<'PHP'
<?php

declare(strict_types=1);

namespace %s;

use Smithy\Core\Exception\ApiException;

class JsonSerializable extends ApiException {}
PHP, $parentNamespace)
        );
        $files = [$parentFile];

        try {
            // The generator reads the parent class, so it loads first.
            $parentFile->writeToDisk();
            require $parentFile->path;
            $errorFile = (new StructureGenerator(
                $model,
                $symbols,
                $settings
            ))->generate('example#SensitiveFailure');
            $files[] = $errorFile;
            $errorFile->writeToDisk();
            require $errorFile->path;

            $errorClass = $symbols->toClassName(
                'example#SensitiveFailure'
            );
            $error = new $errorClass('secret');

            $this->assertTrue(\class_exists($parentClass));
            $this->assertInstanceOf($parentClass, $error);
            $this->assertInstanceOf(\JsonSerializable::class, $error);
        } finally {
            foreach ($files as $file) {
                @\unlink($file->path);
            }
            @\rmdir(\dirname(\end($files)->path));
            @\rmdir($outputDir);
        }
    }

    public function testErrorMemberNamedRetryAfterGetsPrivateStorage(): void
    {
        // The ConflictException shape of the AWS Systems Manager Incident
        // Manager model. ApiException has a property named retryAfter too.
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "com.amazonaws.ssmincidents#ConflictException": {
            "type": "structure",
            "members": {
                "message": {
                    "target": "com.amazonaws.ssmincidents#ExceptionMessage",
                    "traits": {
                        "smithy.api#required": {}
                    }
                },
                "resourceIdentifier": {
                    "target": "smithy.api#String",
                    "traits": {
                        "smithy.api#documentation": "The identifier of the requested resource"
                    }
                },
                "resourceType": {
                    "target": "com.amazonaws.ssmincidents#ResourceType",
                    "traits": {
                        "smithy.api#documentation": "The resource type"
                    }
                },
                "retryAfter": {
                    "target": "smithy.api#Timestamp",
                    "traits": {
                        "smithy.api#documentation": "If present in the output, the operation can be retried after this time"
                    }
                }
            },
            "traits": {
                "smithy.api#documentation": "<p>Updating or deleting a resource causes an inconsistent state.</p>",
                "smithy.api#error": "client",
                "smithy.api#httpError": 409
            }
        },
        "com.amazonaws.ssmincidents#ExceptionMessage": {
            "type": "string"
        },
        "com.amazonaws.ssmincidents#ResourceType": {
            "type": "string",
            "traits": {
                "smithy.api#enum": [
                    {"value": "RESPONSE_PLAN", "name": "RESPONSE_PLAN"},
                    {"value": "INCIDENT_RECORD", "name": "INCIDENT_RECORD"},
                    {"value": "TIMELINE_EVENT", "name": "TIMELINE_EVENT"},
                    {"value": "REPLICATION_SET", "name": "REPLICATION_SET"},
                    {"value": "RESOURCE_POLICY", "name": "RESOURCE_POLICY"}
                ]
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-error-retry-after-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\ErrorRetryAfter'
            . \bin2hex(\random_bytes(4));
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $errorFile = (new StructureGenerator(
            $model,
            $symbols,
            $settings
        ))->generate('com.amazonaws.ssmincidents#ConflictException');
        $content = $errorFile->content;

        // The member keeps its constructor parameter and gets private
        // storage, as `message` does.
        $this->assertStringContainsString(
            "    private readonly ?string \$modeledMessage;\n"
            . "    private readonly ?float \$modeledRetryAfter;\n",
            $content
        );
        $this->assertStringContainsString(
            "        ?float \$retryAfter = null\n    ) {\n",
            $content
        );
        $this->assertStringContainsString(
            '$this->modeledRetryAfter = $retryAfter;',
            $content
        );
        $this->assertStringNotContainsString(
            'readonly ?float $retryAfter',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?string $resourceIdentifier = null,',
            $content
        );

        try {
            $errorFile->writeToDisk();
            require $errorFile->path;

            $errorClass = $symbols->toClassName(
                'com.amazonaws.ssmincidents#ConflictException'
            );
            $error = new $errorClass(
                message: 'conflict',
                resourceIdentifier: 'plan-1',
                retryAfter: 1765000000.0
            );

            $this->assertInstanceOf(
                \Smithy\Core\Exception\ApiException::class,
                $error
            );
            $this->assertSame('conflict', $error->getMessage());
            $this->assertSame(
                'plan-1',
                \get_object_vars($error)['resourceIdentifier']
            );
            // The inherited property is the retry hint of the runtime.
            // The modeled timestamp does not set it.
            $this->assertNull($error->getRetryAfter());
            $stored = new \ReflectionProperty(
                $error,
                'modeledRetryAfter'
            );
            $this->assertTrue($stored->isPrivate());
            $this->assertSame(1765000000.0, $stored->getValue($error));
        } finally {
            @\unlink($errorFile->path);
            @\rmdir(\dirname($errorFile->path));
            @\rmdir($outputDir);
        }
    }

    public function testEveryRuntimeExceptionPropertyNameGetsPrivateStorage(): void
    {
        // A property that ApiException gets later must not break an
        // error that has a member of the same name.
        $names = [];
        $runtime = new \ReflectionClass(
            \Smithy\Core\Exception\ApiException::class
        );
        foreach ($runtime->getProperties() as $property) {
            if (!$property->isPrivate()) {
                $names[] = $property->getName();
            }
        }
        foreach (['message', 'code', 'fault', 'retryAfter'] as $name) {
            $this->assertContains($name, $names);
        }

        $members = ['detail' => ['target' => 'smithy.api#String']];
        foreach ($names as $name) {
            $members[$name] = ['target' => 'smithy.api#String'];
        }
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'example#EveryNameFailure' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#error' => 'server'],
                    'members' => $members
                ]
            ]
        ]);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-error-every-name-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\ErrorEveryName'
            . \bin2hex(\random_bytes(4));
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $errorFile = (new StructureGenerator(
            $model,
            $symbols,
            $settings
        ))->generate('example#EveryNameFailure');
        $content = $errorFile->content;

        foreach ($names as $name) {
            $this->assertStringContainsString(
                'private readonly ?string $modeled' . \ucfirst($name) . ';',
                $content
            );
            $this->assertStringNotContainsString(
                'readonly ?string $' . $name . ' =',
                $content
            );
        }
        $this->assertStringContainsString(
            'public readonly ?string $detail = null',
            $content
        );

        try {
            $errorFile->writeToDisk();
            // PHP refuses the file here if a property is declared again.
            require $errorFile->path;

            $errorClass = $symbols->toClassName('example#EveryNameFailure');
            $values = ['detail' => 'more'];
            foreach ($names as $name) {
                $values[$name] = 'modeled ' . $name;
            }
            $error = new $errorClass(...$values);

            $this->assertInstanceOf(
                \Smithy\Core\Exception\ApiException::class,
                $error
            );
            $this->assertSame('modeled message', $error->getMessage());
            $this->assertSame(0, $error->getCode());
            $this->assertSame(
                \Smithy\Core\Exception\ErrorFault::Server,
                $error->fault
            );
            $this->assertNull($error->getRetryAfter());
            $this->assertSame('more', \get_object_vars($error)['detail']);
            foreach ($names as $name) {
                $stored = new \ReflectionProperty(
                    $error,
                    'modeled' . \ucfirst($name)
                );
                $this->assertTrue($stored->isPrivate());
                $this->assertSame(
                    'modeled ' . $name,
                    $stored->getValue($error)
                );
            }
        } finally {
            @\unlink($errorFile->path);
            @\rmdir(\dirname($errorFile->path));
            @\rmdir($outputDir);
        }
    }

    public function testOnlyErrorMembersWithTheExactNameGetPrivateStorage(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#RetryPlan": {
            "type": "structure",
            "members": {
                "retryAfter": {"target": "smithy.api#Timestamp"},
                "fault": {"target": "smithy.api#String"},
                "message": {"target": "smithy.api#String"}
            }
        },
        "example#NearNameFailure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "Retryafter": {"target": "smithy.api#Timestamp"},
                "retryAfterSeconds": {"target": "smithy.api#Integer"},
                "messageId": {"target": "smithy.api#String"},
                "profile": {"target": "smithy.api#String"},
                "deadline": {"target": "smithy.api#Timestamp"}
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-error-near-name-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\ErrorNearName'
            . \bin2hex(\random_bytes(4));
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $generator = new StructureGenerator($model, $symbols, $settings);

        // A structure with no error trait inherits no property.
        $plan = $generator->generate('example#RetryPlan')->content;
        $this->assertStringContainsString(
            'public readonly ?float $retryAfter = null,',
            $plan
        );
        $this->assertStringContainsString(
            'public readonly ?string $fault = null,',
            $plan
        );
        $this->assertStringContainsString(
            'public readonly ?string $message = null',
            $plan
        );
        $this->assertStringNotContainsString('$modeled', $plan);

        // PHP property names keep their case, and a name that starts or
        // ends with an inherited name is another name.
        $errorFile = $generator->generate('example#NearNameFailure');
        $content = $errorFile->content;
        $this->assertStringContainsString(
            'public readonly ?float $retryafter = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?int $retryAfterSeconds = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?string $messageId = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?string $profile = null,',
            $content
        );
        $this->assertStringContainsString(
            'public readonly ?float $deadline = null',
            $content
        );
        $this->assertStringNotContainsString('$modeled', $content);

        try {
            $errorFile->writeToDisk();
            require $errorFile->path;

            $errorClass = $symbols->toClassName('example#NearNameFailure');
            $error = new $errorClass(retryafter: 12.5, profile: 'main');

            $this->assertInstanceOf(
                \Smithy\Core\Exception\ApiException::class,
                $error
            );
            $fields = \get_object_vars($error);
            $this->assertSame(12.5, $fields['retryafter']);
            $this->assertSame('main', $fields['profile']);
            $this->assertNull($error->getRetryAfter());
        } finally {
            @\unlink($errorFile->path);
            @\rmdir(\dirname($errorFile->path));
            @\rmdir($outputDir);
        }
    }

    public function testConfiguredBaseExceptionPropertyNamesGetPrivateStorage(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#TracedFailure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "requestId": {"target": "smithy.api#String"},
                "attempts": {"target": "smithy.api#Integer"},
                "traceToken": {"target": "smithy.api#String"},
                "region": {"target": "smithy.api#String"},
                "retryAfter": {"target": "smithy.api#Timestamp"},
                "detail": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-error-configured-parent-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\ConfiguredParent'
            . \bin2hex(\random_bytes(4));
        $parentNamespace = $namespace . '\\Parent';
        $parentClass = $parentNamespace . '\\TracedException';
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            baseServiceException: $parentClass
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $parent = null;
        $files = [];

        try {
            // The generator loads the parent class through the autoloader.
            $parent = new AutoloadedParentException(
                $parentClass,
                $outputDir . '/TracedException.php',
                <<<'PHP'
    public ?string $requestId = null;
    protected int $attempts = 0;
    private string $traceToken = 'parent';
    public static ?string $region = null;
PHP
            );
            $this->assertFalse(\class_exists($parentClass, false));
            try {
                $errorFile = (new StructureGenerator(
                    $model,
                    $symbols,
                    $settings
                ))->generate('example#TracedFailure');
            } catch (\InvalidArgumentException $exception) {
                $this->fail(
                    'The generator did not load the parent class: '
                    . $exception->getMessage()
                );
            }
            $files[] = $errorFile;
            $content = $errorFile->content;

            foreach ([
                '?string $modeledRequestId;',
                '?int $modeledAttempts;',
                '?string $modeledRegion;',
                '?float $modeledRetryAfter;'
            ] as $storage) {
                $this->assertStringContainsString(
                    'private readonly ' . $storage,
                    $content
                );
            }
            $this->assertDoesNotMatchRegularExpression(
                '/readonly \S+ \$(requestId|attempts|region|retryAfter) /',
                $content
            );
            // A private property of the parent is not inherited.
            $this->assertStringContainsString(
                'public readonly ?string $traceToken = null,',
                $content
            );
            $this->assertStringContainsString(
                'public readonly ?string $detail = null',
                $content
            );
            $this->assertStringNotContainsString(
                '$modeledTraceToken',
                $content
            );

            $errorFile->writeToDisk();
            // PHP refuses the file here if a property is declared again.
            require $errorFile->path;

            $errorClass = $symbols->toClassName('example#TracedFailure');
            $error = new $errorClass(
                requestId: 'modeled request',
                attempts: 3,
                traceToken: 'modeled token',
                retryAfter: 1765000000.0,
                detail: 'more'
            );

            $this->assertTrue(\class_exists($parentClass));
            $this->assertInstanceOf($parentClass, $error);
            $this->assertInstanceOf(
                \Smithy\Core\Exception\ApiException::class,
                $error
            );
            $fields = \get_object_vars($error);
            $this->assertNull($fields['requestId']);
            $this->assertNull($error->getRetryAfter());
            foreach ([
                'modeledRequestId' => 'modeled request',
                'modeledAttempts' => 3,
                'modeledRetryAfter' => 1765000000.0
            ] as $property => $value) {
                $stored = new \ReflectionProperty($error, $property);
                $this->assertTrue($stored->isPrivate());
                $this->assertSame($value, $stored->getValue($error));
            }
            $this->assertSame('modeled token', $fields['traceToken']);
            $this->assertSame('more', $fields['detail']);
        } finally {
            $parent?->remove();
            foreach ($files as $file) {
                @\unlink($file->path);
                @\rmdir(\dirname($file->path));
            }
            @\rmdir($outputDir);
        }
    }

    public function testErrorMemberStorageSkipsInheritedAndMemberNames(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#ParentNameFailure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "requestId": {"target": "smithy.api#String"},
                "detail": {"target": "smithy.api#String"}
            }
        },
        "example#BothNamesFailure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "requestId": {"target": "smithy.api#String"},
                "_modeledRequestId": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-error-storage-name-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\StorageName'
            . \bin2hex(\random_bytes(4));
        $parentClass = $namespace . '\\Parent\\StoredException';
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            baseServiceException: $parentClass
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $parent = null;
        $files = [];

        try {
            // The parent has a property with the first storage name too.
            $parent = new AutoloadedParentException(
                $parentClass,
                $outputDir . '/StoredException.php',
                <<<'PHP'
    public ?string $requestId = null;
    protected ?string $modeledRequestId = null;
PHP
            );
            $generator = new StructureGenerator($model, $symbols, $settings);
            $files[] = $parentNameFile = $generator->generate(
                'example#ParentNameFailure'
            );
            $files[] = $bothFile = $generator->generate(
                'example#BothNamesFailure'
            );

            // Each place that reads the member uses the same storage name.
            $content = $parentNameFile->content;
            foreach ([
                'private readonly ?string $_modeledRequestId;',
                '$this->_modeledRequestId = $requestId;',
                '$this->_modeledRequestId, 0);',
                '0 => $this->_modeledRequestId,',
                'public readonly ?string $detail = null'
            ] as $line) {
                $this->assertStringContainsString($line, $content);
            }
            $this->assertStringNotContainsString(
                '$this->modeledRequestId',
                $content
            );
            $this->assertStringNotContainsString(
                ' $modeledRequestId;',
                $content
            );

            // The next name is a member, so the storage takes one more.
            $content = $bothFile->content;
            foreach ([
                'private readonly ?string $__modeledRequestId;',
                '$this->__modeledRequestId = $requestId;',
                '0 => $this->__modeledRequestId,',
                'public readonly ?string $_modeledRequestId = null',
                '1 => $this->_modeledRequestId,'
            ] as $line) {
                $this->assertStringContainsString($line, $content);
            }
            $this->assertStringNotContainsString(
                '$this->modeledRequestId',
                $content
            );

            foreach ($files as $file) {
                $file->writeToDisk();
                // PHP refuses the file here if a property is declared again.
                require $file->path;
            }

            $errorClass = $symbols->toClassName('example#ParentNameFailure');
            $error = new $errorClass(
                requestId: 'modeled request',
                detail: 'more'
            );
            $this->assertTrue(\class_exists($parentClass));
            $this->assertInstanceOf($parentClass, $error);
            $stored = new \ReflectionProperty($error, '_modeledRequestId');
            $this->assertTrue($stored->isPrivate());
            $this->assertSame('modeled request', $stored->getValue($error));
            $inherited = new \ReflectionProperty(
                $parentClass,
                'modeledRequestId'
            );
            $this->assertNull($inherited->getValue($error));
            $this->assertNull(\get_object_vars($error)['requestId']);

            $errorClass = $symbols->toClassName('example#BothNamesFailure');
            $error = new $errorClass(
                requestId: 'modeled request',
                _modeledRequestId: 'modeled member'
            );
            $stored = new \ReflectionProperty($error, '__modeledRequestId');
            $this->assertTrue($stored->isPrivate());
            $this->assertSame('modeled request', $stored->getValue($error));
            $this->assertSame(
                'modeled member',
                \get_object_vars($error)['_modeledRequestId']
            );
            $this->assertNull($inherited->getValue($error));
        } finally {
            $parent?->remove();
            foreach ($files as $file) {
                @\unlink($file->path);
                @\rmdir(\dirname($file->path));
            }
            @\rmdir($outputDir);
        }
    }

    public function testParentPropertyWithPrivateExceptionNameGetsANote(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#TraceFailure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "trace": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        $outputDir = \sys_get_temp_dir()
            . '/smithy-error-trace-note-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\TraceNote'
            . \bin2hex(\random_bytes(4));
        $parentClass = $namespace . '\\Parent\\TracedException';
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $outputDir,
            baseServiceException: $parentClass
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $parent = null;
        $files = [];

        try {
            // \Exception declares a private $trace; this parent declares a
            // public one, so user code reads $error->trace from the parent.
            $parent = new AutoloadedParentException(
                $parentClass,
                $outputDir . '/TracedException.php',
                '    public ?string $trace = null;'
            );
            $files[] = $errorFile = (new StructureGenerator(
                $model,
                $symbols,
                $settings
            ))->generate('example#TraceFailure');
            $content = $errorFile->content;

            $pattern = '/^\/\*\*\n((?: \* .*\n)+) \*\/\nfinal class '
                . 'TraceFailureException /m';
            if (\preg_match($pattern, $content, $match) !== 1) {
                $this->fail('The error class has no class docblock.');
            }
            $this->assertSame(
                'The modeled member `trace` is not the property `$trace`: the'
                . ' parent exception class owns that property. Read the'
                . ' modeled value with `$error->getMemberValue($error::schema()'
                . "->getMember('trace'))`.",
                \implode(' ', \array_map(
                    static fn(string $line): string => \substr($line, 3),
                    \explode("\n", \rtrim($match[1]))
                ))
            );
            $this->assertStringContainsString(
                "    private readonly ?string \$modeledTrace;\n",
                $content
            );

            $errorFile->writeToDisk();
            require $errorFile->path;
            $errorClass = $symbols->toClassName('example#TraceFailure');
            $error = new $errorClass(trace: 'modeled trace');
            $this->assertTrue(\class_exists($parentClass));
            $this->assertInstanceOf($parentClass, $error);
            $stored = new \ReflectionProperty($error, 'modeledTrace');
            $this->assertTrue($stored->isPrivate());
            $this->assertSame('modeled trace', $stored->getValue($error));
            $this->assertNull(\get_object_vars($error)['trace']);
        } finally {
            $parent?->remove();
            foreach ($files as $file) {
                @\unlink($file->path);
                @\rmdir(\dirname($file->path));
            }
            @\rmdir($outputDir);
        }
    }

    public function testUnknownBaseServiceExceptionStopsErrorGeneration(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "example#Plan": {
            "type": "structure",
            "members": {
                "detail": {"target": "smithy.api#String"}
            }
        },
        "example#MissingParentFailure": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"},
            "members": {
                "detail": {"target": "smithy.api#String"}
            }
        }
    }
}
JSON);
        foreach ([
            'Vendor\\Missing\\BaseException',
            '\\Vendor\\Missing\\BaseException'
        ] as $parentClass) {
            $settings = new CodegenSettings(
                namespace: 'Smithy\\Tests\\Generated\\MissingParent',
                outputDir: '/tmp/out',
                baseServiceException: $parentClass
            );
            $generator = new StructureGenerator(
                $model,
                new PhpSymbolProvider($model, $settings),
                $settings
            );

            // A structure with no error trait reads no parent class.
            $this->assertStringContainsString(
                'public readonly ?string $detail = null',
                $generator->generate('example#Plan')->content
            );
            try {
                $generator->generate('example#MissingParentFailure');
                $this->fail("The error generates with {$parentClass}.");
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame(
                    'baseServiceException does not exist: '
                        . 'Vendor\\Missing\\BaseException',
                    $exception->getMessage()
                );
            }
        }
    }

    public function testModeledRetryableErrorEmitsRetrySafetyOverride(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#ThrottlingError": {
            "type": "structure",
            "traits": {
                "smithy.api#error": "client",
                "smithy.api#retryable": {"throttling": true}
            }
        },
        "smithy.example#TransientError": {
            "type": "structure",
            "members": {
                "detail": {"target": "smithy.api#String"}
            },
            "traits": {
                "smithy.api#error": "client",
                "smithy.api#retryable": {}
            }
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $throttling = (new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate('smithy.example#ThrottlingError')->content;

        // A client-fault error marked retryable+throttling overrides the
        // fault-derived default (which would be RetrySafety::No).
        $this->assertStringContainsString(
            'use ' . RetrySafety::class . ';',
            $throttling
        );
        $this->assertStringContainsString(
            '$this->retrySafetyOverride = RetrySafety::Yes;',
            $throttling
        );
        $this->assertStringContainsString(
            '$this->throttleOverride = true;',
            $throttling
        );

        $transient = (new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate('smithy.example#TransientError')->content;

        // Retryable without throttling: retryable, not a throttle.
        $this->assertStringContainsString(
            '$this->retrySafetyOverride = RetrySafety::Yes;',
            $transient
        );
        $this->assertStringContainsString(
            '$this->throttleOverride = false;',
            $transient
        );
    }

    public function testModeledNonRetryableErrorEmitsNoOverride(): void
    {
        $model = SmithyModel::fromJson(<<<'JSON'
{
    "smithy": "2.0",
    "shapes": {
        "smithy.example#PlainError": {
            "type": "structure",
            "traits": {"smithy.api#error": "client"}
        }
    }
}
JSON);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $content = (new StructureGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate('smithy.example#PlainError')->content;

        $this->assertStringNotContainsString('retrySafetyOverride', $content);
        $this->assertStringNotContainsString('throttleOverride', $content);
        $this->assertStringNotContainsString(
            RetrySafety::class,
            $content
        );
    }

    public function testGeneratedStructureRedactsSensitiveMembers(): void
    {
        $namespace = $this->loadGeneratedShapes(
            [
                'example#Container' => [
                    'type' => 'structure',
                    'members' => [
                        'visible' => ['target' => 'smithy.api#String'],
                        'secret' => [
                            'target' => 'smithy.api#String',
                            'traits' => ['smithy.api#sensitive' => []]
                        ]
                    ]
                ]
            ],
            ['example#Container']
        );
        $class = $namespace . '\\Container';
        $value = new $class('public-value', 'member-secret');

        $this->assertSame(
            [
                'visible' => 'public-value',
                'secret' => '***REDACTED***'
            ],
            self::invoke($value, '__debugInfo')
        );
        foreach ([
            self::stringify($value),
            \print_r($value, true),
            $this->dumpValue($value),
            \json_encode($value, JSON_THROW_ON_ERROR),
            \serialize($value)
        ] as $output) {
            $this->assertStringContainsString('public-value', $output);
            $this->assertStringContainsString('***REDACTED***', $output);
            $this->assertStringNotContainsString('member-secret', $output);
        }
    }

    public function testGeneratedStructureRedactsNestedStructuresUnionsAndCollections(): void
    {
        $secret = ['target' => 'example#SecretString'];
        $namespace = $this->loadGeneratedShapes(
            [
                'example#SecretString' => [
                    'type' => 'string',
                    'traits' => ['smithy.api#sensitive' => []]
                ],
                'example#Nested' => [
                    'type' => 'structure',
                    'members' => ['secret' => $secret]
                ],
                'example#SecretList' => [
                    'type' => 'list',
                    'member' => $secret
                ],
                'example#SecretMap' => [
                    'type' => 'map',
                    'key' => ['target' => 'smithy.api#String'],
                    'value' => $secret
                ],
                'example#Choice' => [
                    'type' => 'union',
                    'members' => [
                        'visible' => ['target' => 'smithy.api#String'],
                        'secret' => $secret
                    ]
                ],
                'example#Container' => [
                    'type' => 'structure',
                    'members' => [
                        'nested' => ['target' => 'example#Nested'],
                        'secrets' => ['target' => 'example#SecretList'],
                        'secretMap' => ['target' => 'example#SecretMap'],
                        'choice' => ['target' => 'example#Choice']
                    ]
                ]
            ],
            ['example#Nested', 'example#Container'],
            ['example#Choice']
        );
        $nestedClass = $namespace . '\\Nested';
        $choiceClass = $namespace . '\\Choice';
        $class = $namespace . '\\Container';
        $value = new $class(
            new $nestedClass('nested-secret'),
            ['list-secret'],
            ['safe-key' => 'map-secret'],
            $choiceClass::secret('union-secret')
        );

        foreach ([
            \print_r($value, true),
            $this->dumpValue($value),
            \json_encode($value, JSON_THROW_ON_ERROR),
            \serialize($value)
        ] as $output) {
            $this->assertStringNotContainsString('nested-secret', $output);
            $this->assertStringNotContainsString('list-secret', $output);
            $this->assertStringNotContainsString('map-secret', $output);
            $this->assertStringNotContainsString('union-secret', $output);
            $this->assertStringContainsString('safe-key', $output);
        }
    }

    public function testGeneratedSensitiveShapeRedactsEveryMember(): void
    {
        $namespace = $this->loadGeneratedShapes(
            [
                'example#Container' => [
                    'type' => 'structure',
                    'traits' => ['smithy.api#sensitive' => []],
                    'members' => [
                        'first' => ['target' => 'smithy.api#String'],
                        'second' => ['target' => 'smithy.api#String']
                    ]
                ]
            ],
            ['example#Container']
        );
        $class = $namespace . '\\Container';
        $value = new $class('first-secret', 'second-secret');

        $this->assertSame(
            [
                'first' => '***REDACTED***',
                'second' => '***REDACTED***'
            ],
            self::invoke($value, '__debugInfo')
        );
        $this->assertStringNotContainsString(
            'first-secret',
            self::stringify($value)
        );
        $this->assertStringNotContainsString(
            'second-secret',
            self::stringify($value)
        );
    }

    public function testGeneratedStructureRedactsMapWithSensitiveKeys(): void
    {
        $namespace = $this->loadGeneratedShapes(
            [
                'example#SecretString' => [
                    'type' => 'string',
                    'traits' => ['smithy.api#sensitive' => []]
                ],
                'example#SecretKeyMap' => [
                    'type' => 'map',
                    'key' => ['target' => 'example#SecretString'],
                    'value' => ['target' => 'smithy.api#String']
                ],
                'example#Container' => [
                    'type' => 'structure',
                    'members' => [
                        'values' => ['target' => 'example#SecretKeyMap']
                    ]
                ]
            ],
            ['example#Container']
        );
        $class = $namespace . '\\Container';
        $value = new $class(['secret-key' => 'visible-value']);

        $output = \print_r($value, true);
        $this->assertStringContainsString('***REDACTED***', $output);
        $this->assertStringNotContainsString('secret-key', $output);
        $this->assertStringNotContainsString('visible-value', $output);
    }

    public function testGeneratedSensitiveStructureRejectsUnserialize(): void
    {
        $namespace = $this->loadGeneratedShapes(
            [
                'example#Container' => [
                    'type' => 'structure',
                    'members' => [
                        'secret' => [
                            'target' => 'smithy.api#String',
                            'traits' => ['smithy.api#sensitive' => []]
                        ]
                    ]
                ]
            ],
            ['example#Container']
        );
        $class = $namespace . '\\Container';
        $serialized = \serialize(new $class('member-secret'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot be restored');

        \unserialize($serialized);
    }

    public function testGeneratedStructureDebugRedactionHasADepthLimit(): void
    {
        $shapes = [
            'example#SecretString' => [
                'type' => 'string',
                'traits' => ['smithy.api#sensitive' => []]
            ],
            'example#List0' => [
                'type' => 'list',
                'member' => ['target' => 'smithy.api#String']
            ]
        ];
        for ($index = 1; $index < 65; $index++) {
            $shapes["example#List{$index}"] = [
                'type' => 'list',
                'member' => ['target' => 'example#List' . ($index - 1)]
            ];
        }
        $shapes['example#Container'] = [
            'type' => 'structure',
            'members' => [
                'deep' => ['target' => 'example#List64'],
                'secret' => ['target' => 'example#SecretString']
            ]
        ];
        $namespace = $this->loadGeneratedShapes(
            $shapes,
            ['example#Container']
        );
        $nestedValue = 'leaf';
        for ($index = 0; $index < 65; $index++) {
            $nestedValue = [$nestedValue];
        }
        $class = $namespace . '\\Container';
        $value = new $class($nestedValue, 'member-secret');

        $this->assertStringContainsString(
            '<maximum debug depth reached>',
            \print_r($value, true)
        );
    }

    /**
     * Generate, write and load the schemas, structures and unions of a
     * model, and return the generated namespace.
     *
     * @param array<string, array<string, mixed>> $shapes
     * @param list<string> $structures
     * @param list<string> $unions
     */
    private function loadGeneratedShapes(
        array $shapes,
        array $structures,
        array $unions = []
    ): string
    {
        $model = SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => $shapes
        ]);
        $this->generatedDir = \sys_get_temp_dir()
            . '/smithy-generated-structure-'
            . \bin2hex(\random_bytes(4));
        $namespace = 'Smithy\\Tests\\Generated\\Structure'
            . \bin2hex(\random_bytes(4));
        $settings = new CodegenSettings(
            namespace: $namespace,
            outputDir: $this->generatedDir,
            organization: 'flat'
        );
        $symbols = new PhpSymbolProvider($model, $settings);
        $this->generatedFiles = [
            (new SchemasGenerator($model, $symbols, $settings))->generate(
                \array_fill_keys([...$structures, ...$unions], true)
            )
        ];
        foreach ($structures as $shapeId) {
            $this->generatedFiles[] = (new StructureGenerator(
                $model,
                $symbols,
                $settings
            ))->generate($shapeId);
        }
        foreach ($unions as $shapeId) {
            \array_push(
                $this->generatedFiles,
                ...(new UnionGenerator($model, $symbols, $settings))
                    ->generate($shapeId)
            );
        }
        foreach ($this->generatedFiles as $file) {
            $file->writeToDisk();
        }
        foreach ($this->generatedFiles as $file) {
            require $file->path;
        }

        return $namespace;
    }

    /**
     * Call a method on an object whose class was generated at runtime.
     */
    private static function invoke(object $value, string $method): mixed
    {
        return $value->$method();
    }

    /**
     * Cast a runtime-generated object to string.
     */
    private static function stringify(object $value): string
    {
        self::assertInstanceOf(\Stringable::class, $value);

        return (string) $value;
    }

    private function dumpValue(mixed $value): string
    {
        \ob_start();
        \var_dump($value);

        return (string) \ob_get_clean();
    }
}
