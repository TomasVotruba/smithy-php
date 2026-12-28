<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen\Generator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Client\AbstractClient;
use Smithy\Client\ClientConfig;
use Smithy\Client\ClientInterface;
use Smithy\Client\Pagination\ItemPaginator;
use Smithy\Client\Pagination\Paginator;
use Smithy\Client\Plugin\PluginCollection;
use Smithy\Client\Waiter\Matcher;
use Smithy\Codegen\CodegenSettings;
use Smithy\Codegen\Generator\ClientGenerator;
use Smithy\Codegen\Model\SmithyModel;
use Smithy\Codegen\PhpSymbolProvider;
use Smithy\Codegen\ServiceProjection;
use Smithy\Tests\Codegen\Fixtures\DescribedClient;
use Smithy\Tests\Codegen\Fixtures\DescribedClientInterface;

final class ClientGeneratorTest extends TestCase
{
    public function testGeneratesClientClassForKnownServiceShape(): void
    {
        // The generator applies a service-name simplification:
        // `DefaultsService`
        // -> `Example` (drops the `Service` suffix, historical simplification),
        // and emits `<ShortName>Client`.
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#DefaultsService',
            $this->projection($model)
        );

        $this->assertStringStartsWith(
            "<?php\n\n"
            . "/*\n"
            . " * Copyright Amazon.com, Inc. or its affiliates."
            . " All Rights Reserved.\n"
            . " * SPDX-License-Identifier: Apache-2.0\n"
            . " */\n\n"
            . "declare(strict_types=1);",
            $file->content
        );
        // Class extends AbstractClient and its name ends in `Client`.
        $this->assertStringContainsString(
            'extends AbstractClient',
            $file->content
        );
        $this->assertMatchesRegularExpression(
            '/final class \w+Client extends AbstractClient '
                . 'implements \w+ClientInterface/',
            $file->content
        );
        $this->assertStringEndsWith('Client.php', $file->path);
        // Sits directly under the configured namespace with flat organization.
        $this->assertStringContainsString(
            'namespace Smithy\\Example;',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . ClientConfig::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            "public function __construct(\n"
                . "        ClientConfig \$config,\n"
                . "        PluginCollection \$plugins = new "
                . "PluginCollection()\n"
                . '    )',
            $file->content
        );
        $this->assertStringContainsString(
            'public function updateSettings(',
            $file->content
        );
        $this->assertStringContainsString(
            '): Unit',
            $file->content
        );
    }

    public function testGeneratesClientInterfaceForKnownServiceShape(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generateInterface(
            'smithy.example#DefaultsService',
            $this->projection($model)
        );

        $this->assertStringEndsWith(
            'ExampleClientInterface.php',
            $file->path
        );
        $this->assertStringContainsString(
            'use ' . ClientInterface::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'interface ExampleClientInterface extends ClientInterface',
            $file->content
        );
        $this->assertStringContainsString(
            'public function updateSettings(',
            $file->content
        );
        $this->assertStringContainsString('): Unit;', $file->content);
        $this->assertStringNotContainsString(
            'public function __construct(',
            $file->content
        );
        $this->assertStringNotContainsString(
            'executeOperation(',
            $file->content
        );
    }

    public function testClientInterfaceIncludesConvenienceMethods(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/trimmed-client-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\PetStore',
            outputDir: '/tmp/out',
            organization: 'flat',
            clientBaseInterface: DescribedClientInterface::class
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generateInterface(
            'smithy.example#PetStore',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use ' . DescribedClientInterface::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'interface PetStoreClientInterface '
                . 'extends DescribedClientInterface',
            $file->content
        );
        $this->assertStringContainsString(
            'public function listPetsPaginated(',
            $file->content
        );
        $this->assertStringContainsString(
            'public function waitUntilPetExists(',
            $file->content
        );
        $this->assertStringContainsString(
            '): ItemPaginator;',
            $file->content
        );
        $this->assertStringContainsString(
            '): WaiterResult;',
            $file->content
        );
    }

    public function testPaginatorBindsOperationOutputClass(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/trimmed-client-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\PetStore',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#PetStore',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            "ListPetsOperation::instance(),\n"
                . "            \$input ?? new ListPetsInput(),\n"
                . "            ListPetsOutput::class\n"
                . '        );',
            $file->content
        );
    }

    public function testItemPaginatorIsReturnedOnlyWithItemsAndPageSize(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../Client/Pagination/fixtures/pagination-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Pagination',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );
        $projection = $this->projection($model);

        $client = $generator->generate(
            'smithy.pagination#Pagination',
            $projection
        )->content;
        $interface = $generator->generateInterface(
            'smithy.pagination#Pagination',
            $projection
        )->content;

        foreach ([$client, $interface] as $content) {
            $this->assertStringContainsString(
                'use ' . ItemPaginator::class . ';',
                $content
            );
            $this->assertStringContainsString(
                'use ' . Paginator::class . ';',
                $content
            );
            $this->assertStringContainsString(
                '@return ItemPaginator<ListMapsOutput>',
                $content
            );
            $this->assertStringContainsString(
                '@return ItemPaginator<ListStringsOutput>',
                $content
            );
            $this->assertStringContainsString(
                '@return Paginator<ListWithoutPageSizeOutput>',
                $content
            );
            $this->assertMatchesRegularExpression(
                '/function listMapsPaginated\([^)]*\): ItemPaginator/',
                $content
            );
            $this->assertMatchesRegularExpression(
                '/function listWithoutPageSizePaginated\([^)]*\): Paginator/',
                $content
            );
        }
        $this->assertStringContainsString(
            '$this->createItemPaginator(',
            $client
        );
        $this->assertStringContainsString('$this->createPaginator(', $client);
    }

    public function testImportsAbstractClientBaseClass(): void
    {
        // The generated client is a thin subclass of Smithy's AbstractClient.
        // the base class holds the pipeline, retry loop, endpoint resolver,
        // etc.
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#DefaultsService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use ' . AbstractClient::class . ';',
            $file->content
        );
    }

    public function testGenerateRaisesForUnknownServiceShapeId(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $this->expectException(\InvalidArgumentException::class);

        $generator->generate(
            'smithy.example#Nonexistent',
            $this->projection($model)
        );
    }

    public function testGenerateRaisesForNonServiceShape(): void
    {
        // Point at a structure shape - the generator must reject.
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $this->expectException(\InvalidArgumentException::class);

        $generator->generate(
            'smithy.example#Settings',
            $this->projection($model)
        );
    }

    public function testUsesConfiguredBaseClassAndServiceMetadata(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#ExampleService' => [
                    'type' => 'service',
                    'version' => '2026-08-25',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#GetThingInput'],
                    'output' => [
                        'target' => 'smithy.example#GetThingOutput'
                    ],
                    'traits' => [
                        'vendor.example#plugin' => []
                    ]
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
            clientBaseClass: DescribedClient::class,
            clientConfigClass: 'Vendor\\Runtime\\VendorClientConfig'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#ExampleService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use ' . DescribedClient::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'use Vendor\\Runtime\\VendorClientConfig;',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            "public function __construct(\n"
                . "        VendorClientConfig \$config,\n"
                . "        PluginCollection \$plugins = new "
                . "PluginCollection()\n"
                . '    )',
            $file->content
        );
        $this->assertStringNotContainsString(
            'ExampleClientConfig $config',
            $file->content
        );
        $this->assertStringContainsString(
            'PluginCollection $plugins = new PluginCollection()',
            $file->content
        );
        $this->assertStringContainsString(
            "parent::__construct(\n"
                . "            \$config->withService("
                . "ExampleService::instance()),\n"
                . "            \$plugins\n"
                . '        );',
            $file->content
        );
        $this->assertStringNotContainsString(
            'VendorPlugin',
            $file->content
        );
    }

    public function testAliasesConstructorTypesToAvoidImportCollisions(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#ExampleService' => [
                    'type' => 'service',
                    'version' => '2026-10-05',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#ClientConfig'],
                    'output' => [
                        'target' => 'smithy.example#PluginCollection'
                    ],
                    'traits' => [
                        'vendor.example#plugin' => []
                    ]
                ],
                'smithy.example#ClientConfig' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.example#PluginCollection' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $defaultSettings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $defaultFile = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $defaultSettings),
            $defaultSettings
        ))->generate(
            'smithy.example#ExampleService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use Smithy\\Example\\Input\\ClientConfig;',
            $defaultFile->content
        );
        $this->assertStringContainsString(
            'use Smithy\\Example\\Output\\PluginCollection;',
            $defaultFile->content
        );
        $this->assertStringContainsString(
            'use ' . ClientConfig::class . ' as ConfiguredClientConfig;',
            $defaultFile->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ' as '
                . 'RuntimePluginCollection;',
            $defaultFile->content
        );
        $this->assertStringContainsString(
            'ConfiguredClientConfig $config,',
            $defaultFile->content
        );
        $this->assertStringContainsString(
            'RuntimePluginCollection $plugins',
            $defaultFile->content
        );

        $pluginCollectionSettings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            clientConfigClass: 'Vendor\\PluginCollection'
        );
        $pluginCollectionFile = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $pluginCollectionSettings),
            $pluginCollectionSettings
        ))->generate(
            'smithy.example#ExampleService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use Vendor\\PluginCollection as ConfiguredClientConfig;',
            $pluginCollectionFile->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ' as '
                . 'RuntimePluginCollection;',
            $pluginCollectionFile->content
        );
        $this->assertStringContainsString(
            'ConfiguredClientConfig $config,',
            $pluginCollectionFile->content
        );
        $this->assertStringContainsString(
            'RuntimePluginCollection $plugins',
            $pluginCollectionFile->content
        );

        $flatSettings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $flatFile = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $flatSettings),
            $flatSettings
        ))->generate(
            'smithy.example#ExampleService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use ' . ClientConfig::class . ' as ConfiguredClientConfig;',
            $flatFile->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ' as '
                . 'RuntimePluginCollection;',
            $flatFile->content
        );
        $this->assertStringContainsString(
            'function getThing(?ClientConfig $input',
            $flatFile->content
        );
        $this->assertStringContainsString(
            '): PluginCollection',
            $flatFile->content
        );
        $this->assertStringContainsString(
            'ConfiguredClientConfig $config,',
            $flatFile->content
        );
        $this->assertStringContainsString(
            'RuntimePluginCollection $plugins',
            $flatFile->content
        );
    }

    public function testPreservesSameNamespaceConfiguredType(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Vendor',
            outputDir: '/tmp/out',
            organization: 'flat',
            clientConfigClass: 'Vendor\\PluginCollection'
        );

        $file = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate(
            'smithy.example#DefaultsService',
            $this->projection($model)
        );

        $this->assertStringNotContainsString(
            'use Vendor\\PluginCollection;',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ' as '
                . 'RuntimePluginCollection;',
            $file->content
        );
        $this->assertStringContainsString(
            'PluginCollection $config,',
            $file->content
        );
        $this->assertStringContainsString(
            'RuntimePluginCollection $plugins',
            $file->content
        );
    }

    public function testAliasesServiceMetadataOnInputCollision(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Example' => [
                    'type' => 'service',
                    'version' => '2026-10-14',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#ExampleService'],
                    'output' => [
                        'target' => 'smithy.example#ExampleServiceMetadata'
                    ]
                ],
                'smithy.example#ExampleService' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.example#ExampleServiceMetadata' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $file = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate(
            'smithy.example#Example',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'use Smithy\\Example\\Input\\ExampleService;',
            $file->content
        );
        $this->assertStringContainsString(
            'use Smithy\\Example\\ExampleService '
                . 'as ExampleServiceMetadata2;',
            $file->content
        );
        $this->assertStringContainsString(
            '$config->withService(ExampleServiceMetadata2::instance())',
            $file->content
        );
    }

    public function testInputIsOptionalWhenNoMemberIsRequired(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Example' => [
                    'type' => 'service',
                    'version' => '2026-11-24',
                    'operations' => [
                        ['target' => 'smithy.example#ListThings'],
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#ListThings' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#ListThingsInput']
                ],
                'smithy.example#ListThingsInput' => [
                    'type' => 'structure',
                    'members' => [
                        'prefix' => ['target' => 'smithy.api#String']
                    ],
                    'traits' => ['smithy.api#input' => (object) []]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#GetThingInput']
                ],
                'smithy.example#GetThingInput' => [
                    'type' => 'structure',
                    'members' => [
                        'id' => [
                            'target' => 'smithy.api#String',
                            'traits' => ['smithy.api#required' => (object) []]
                        ]
                    ],
                    'traits' => ['smithy.api#input' => (object) []]
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $file = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate(
            'smithy.example#Example',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            '?ListThingsInput $input = null,',
            $file->content
        );
        $this->assertStringContainsString(
            '$input ?? new ListThingsInput(),',
            $file->content
        );
        $this->assertStringContainsString(
            'GetThingInput $input,',
            $file->content
        );
        $this->assertStringNotContainsString(
            '?GetThingInput $input',
            $file->content
        );
    }

    public function testDelegatesModeledBehaviorToRuntimePlugins(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#ExampleService' => [
                    'type' => 'service',
                    'version' => '2026-09-04',
                    'operations' => [
                        ['target' => 'smithy.example#PutThing']
                    ]
                ],
                'smithy.example#PutThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#PutThingInput'],
                    'output' => [
                        'target' => 'smithy.example#PutThingOutput'
                    ],
                    'traits' => [
                        'smithy.api#requestCompression' => [
                            'encodings' => ['gzip']
                        ],
                        'smithy.api#httpChecksumRequired' => []
                    ]
                ],
                'smithy.example#PutThingInput' => [
                    'type' => 'structure',
                    'members' => []
                ],
                'smithy.example#PutThingOutput' => [
                    'type' => 'structure',
                    'members' => []
                ]
            ]
        ], JSON_THROW_ON_ERROR));
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#ExampleService',
            $this->projection($model)
        );
        $this->assertStringNotContainsString(
            'RequestCompressionPlugin',
            $file->content
        );
        $this->assertStringNotContainsString(
            'HttpChecksumPlugin',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . ClientConfig::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'ClientConfig $config,',
            $file->content
        );
        $this->assertStringContainsString(
            'PluginCollection $plugins = new PluginCollection()',
            $file->content
        );
        $this->assertStringNotContainsString(
            'ExampleClientConfig $config',
            $file->content
        );
        $this->assertStringContainsString(
            '$config->withService(ExampleService::instance())',
            $file->content
        );
    }

    public function testCustomBaseWithoutPluginsUsesConfiguredConstructor(): void
    {
        $model = SmithyModel::fromFile(
            __DIR__ . '/../../fixtures/defaults-model.json'
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            organization: 'flat',
            clientBaseClass: DescribedClient::class,
            clientConfigClass: 'Vendor\\Runtime\\VendorClientConfig'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#DefaultsService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'final class ExampleClient extends DescribedClient',
            $file->content
        );
        $this->assertStringContainsString(
            'use Vendor\\Runtime\\VendorClientConfig;',
            $file->content
        );
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ';',
            $file->content
        );
        $this->assertStringContainsString(
            'VendorClientConfig $config,',
            $file->content
        );
        $this->assertStringContainsString(
            'PluginCollection $plugins = new PluginCollection()',
            $file->content
        );
        $this->assertStringContainsString(
            '$config->withService(ExampleService::instance())',
            $file->content
        );
    }

    public function testUsesConfiguredWaiterResourceInitialisms(): void
    {
        $model = SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#ExampleService' => [
                    'type' => 'service',
                    'version' => '2026-08-25',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing']
                    ]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'input' => ['target' => 'smithy.example#GetThingInput'],
                    'output' => [
                        'target' => 'smithy.example#GetThingOutput'
                    ],
                    'traits' => [
                        'smithy.waiters#waitable' => [
                            'APIReady' => [
                                'acceptors' => [
                                    [
                                        'state' => 'success',
                                        'matcher' => ['success' => true]
                                    ]
                                ]
                            ]
                        ]
                    ]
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
            waiterResourceInitialisms: ['api' => 'API']
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $file = $generator->generate(
            'smithy.example#ExampleService',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            'reports the API as ready.',
            $file->content
        );
        $this->assertStringContainsString(
            "GetThingOperation::instance(),\n"
                . "            'APIReady',\n"
                . '            $config',
            $file->content
        );
        $this->assertStringNotContainsString(
            'new Acceptor(',
            $file->content
        );
        $this->assertStringNotContainsString(
            'use ' . Matcher::class . ';',
            $file->content
        );
    }

    public function testOperationMethodsStayClearOfInheritedClientMethods(): void
    {
        $model = $this->operationsModel([
            'ExecuteOperation',
            'CreateWaiter',
            'CreateWaiterOperation',
            'GetThing'
        ]);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $client = $generator->generate(
            'smithy.example#Example',
            $this->projection($model)
        )->content;
        $interface = $generator->generateInterface(
            'smithy.example#Example',
            $this->projection($model)
        )->content;

        foreach ([$client, $interface] as $content) {
            $this->assertStringContainsString(
                'public function executeOperationOperation(',
                $content
            );
            $this->assertStringContainsString(
                'public function createWaiterOperationOperation(',
                $content
            );
            $this->assertStringContainsString(
                'public function createWaiterOperation(',
                $content
            );
            $this->assertStringContainsString(
                'public function getThing(',
                $content
            );
            $this->assertStringNotContainsString(
                'public function executeOperation(',
                $content
            );
            $this->assertStringNotContainsString(
                'public function createWaiter(',
                $content
            );
        }

        // Each method still calls the operation class of its own shape.
        $this->assertMatchesRegularExpression(
            '/public function executeOperationOperation\([^{]+'
                . '\{[^}]*ExecuteOperationOperation::instance\(\)/',
            $client
        );
        $this->assertMatchesRegularExpression(
            '/public function createWaiterOperationOperation\([^{]+'
                . '\{[^}]*CreateWaiterOperation::instance\(\)/',
            $client
        );
        $this->assertMatchesRegularExpression(
            '/public function createWaiterOperation\([^{]+'
                . '\{[^}]*CreateWaiterOperationOperation::instance\(\)/',
            $client
        );
    }

    public function testOperationMethodsStayClearOfConfiguredBaseMethods(): void
    {
        $model = $this->operationsModel(['DescribeRuntime', 'HiddenHelper']);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            clientBaseClass: DescribedClient::class,
            clientConfigClass: ClientConfig::class
        );

        $client = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate(
            'smithy.example#Example',
            $this->projection($model)
        )->content;

        $this->assertStringContainsString(
            'public function describeRuntimeOperation(',
            $client
        );
        $this->assertStringNotContainsString(
            'public function describeRuntime(',
            $client
        );
        // A private method of the base class is not inherited.
        $this->assertStringContainsString(
            'public function hiddenHelper(',
            $client
        );

        // The name is free when the base class has no such method.
        $default = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );
        $defaultClient = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $default),
            $default
        ))->generate(
            'smithy.example#Example',
            $this->projection($model)
        )->content;

        $this->assertStringContainsString(
            'public function describeRuntime(',
            $defaultClient
        );
    }

    public function testOperationMethodNamesIgnoreCaseAndKeepRuntimeNames(): void
    {
        $model = $this->operationsModel([
            'GetConfig',
            'EXECUTEOperation',
            'DescribeEndpoint'
        ]);
        $generate = function (CodegenSettings $settings) use ($model): string {
            return (new ClientGenerator(
                $model,
                new PhpSymbolProvider($model, $settings),
                $settings
            ))->generate(
                'smithy.example#Example',
                $this->projection($model)
            )->content;
        };

        // The names of the default base class count.
        $default = $generate(new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        ));
        $this->assertStringContainsString(
            'public function getConfigOperation(',
            $default
        );

        $client = $generate(new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            clientBaseInterface: '\\' . DescribedClientInterface::class
        ));
        // PHP method names ignore case.
        $this->assertStringContainsString(
            'public function eXECUTEOperationOperation(',
            $client
        );
        // A method of the configured base interface counts.
        $this->assertStringContainsString(
            'public function describeEndpointOperation(',
            $client
        );
    }

    public function testOperationMethodsIgnoreMethodsOutsideTheConfiguredTypes(): void
    {
        $model = $this->operationsModel(['CreateWaiter']);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            clientBaseClass: \stdClass::class,
            clientConfigClass: ClientConfig::class
        );

        $client = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generate(
            'smithy.example#Example',
            $this->projection($model)
        )->content;

        // createWaiter() is a method of AbstractClient, and this base
        // class does not extend it.
        $this->assertStringContainsString(
            'public function createWaiter(',
            $client
        );
    }

    public function testGenerateRaisesForMissingBaseClass(): void
    {
        $model = $this->operationsModel(['GetThing']);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            clientBaseClass: 'Vendor\\Runtime\\VendorClient',
            clientConfigClass: 'Vendor\\Runtime\\VendorClientConfig'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'clientBaseClass does not exist: Vendor\\Runtime\\VendorClient'
        );

        $generator->generate(
            'smithy.example#Example',
            $this->projection($model)
        );
    }

    public function testGenerateInterfaceRaisesForMissingBaseInterface(): void
    {
        $model = $this->operationsModel(['GetThing']);
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out',
            clientBaseInterface: 'Vendor\\Runtime\\VendorClientInterface'
        );
        $generator = new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'clientBaseInterface does not exist: '
                . 'Vendor\\Runtime\\VendorClientInterface'
        );

        $generator->generateInterface(
            'smithy.example#Example',
            $this->projection($model)
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function clientSurfaceProvider(): iterable
    {
        yield 'client class' => ['generate'];
        yield 'client interface' => ['generateInterface'];
    }

    #[DataProvider('clientSurfaceProvider')]
    public function testOperationDocBlocksDeclareModeledErrors(
        string $method
    ): void
    {
        $model = $this->errorsModel();
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $file = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->$method(
            'smithy.example#Example',
            $this->projection($model)
        );

        // Operation errors keep model order, then service errors follow,
        // then the service base exception. Duplicates appear once.
        $this->assertStringContainsString(
            "     * @throws NotFoundException\n"
                . "     * @throws ConflictException\n"
                . "     * @throws ThrottledException\n"
                . "     * @throws ExampleException\n"
                . "     */\n"
                . '    public function getThing(',
            $file->content
        );
        // An operation without modeled errors declares the base only.
        $this->assertStringContainsString(
            "     * @throws ThrottledException\n"
                . "     * @throws ExampleException\n"
                . "     */\n"
                . '    public function listThings(',
            $file->content
        );
        $this->assertSame(
            1,
            \substr_count($file->content, '@throws NotFoundException')
        );
        $this->assertStringContainsString(
            'use Smithy\\Example\\Exception\\NotFoundException;',
            $file->content
        );
        $this->assertStringContainsString(
            'use Smithy\\Example\\Exception\\ExampleException;',
            $file->content
        );
    }

    public function testThrowsTagsFollowOperationDocumentation(): void
    {
        $model = $this->errorsModel(
            ['smithy.api#documentation' => 'Fetch a thing.']
        );
        $settings = new CodegenSettings(
            namespace: 'Smithy\\Example',
            outputDir: '/tmp/out'
        );

        $file = (new ClientGenerator(
            $model,
            new PhpSymbolProvider($model, $settings),
            $settings
        ))->generateInterface(
            'smithy.example#Example',
            $this->projection($model)
        );

        $this->assertStringContainsString(
            "     * Fetch a thing.\n"
                . "     *\n"
                . "     * @throws NotFoundException\n",
            $file->content
        );
    }

    /**
     * @param array<string, mixed> $getThingTraits
     */
    private function errorsModel(array $getThingTraits = []): SmithyModel
    {
        $error = static fn(): array => [
            'type' => 'structure',
            'members' => [
                'message' => ['target' => 'smithy.api#String']
            ],
            'traits' => ['smithy.api#error' => 'client']
        ];

        return SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => [
                'smithy.example#Example' => [
                    'type' => 'service',
                    'version' => '2026-12-22',
                    'operations' => [
                        ['target' => 'smithy.example#GetThing'],
                        ['target' => 'smithy.example#ListThings']
                    ],
                    'errors' => [['target' => 'smithy.example#Throttled']]
                ],
                'smithy.example#GetThing' => [
                    'type' => 'operation',
                    'errors' => [
                        ['target' => 'smithy.example#NotFound'],
                        ['target' => 'smithy.example#Conflict'],
                        ['target' => 'smithy.example#NotFound'],
                        ['target' => 'smithy.example#Throttled']
                    ],
                    'traits' => $getThingTraits ?: (object) []
                ],
                'smithy.example#ListThings' => ['type' => 'operation'],
                'smithy.example#NotFound' => $error(),
                'smithy.example#Conflict' => $error(),
                'smithy.example#Throttled' => $error()
            ]
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Build a service with one operation per name, each with no input and
     * no output.
     *
     * @param list<string> $operationNames
     */
    private function operationsModel(array $operationNames): SmithyModel
    {
        $shapes = [
            'smithy.example#Example' => [
                'type' => 'service',
                'version' => '2026-11-30',
                'operations' => \array_map(
                    static fn(string $name): array => [
                        'target' => 'smithy.example#' . $name
                    ],
                    $operationNames
                )
            ]
        ];
        foreach ($operationNames as $name) {
            $shapes['smithy.example#' . $name] = ['type' => 'operation'];
        }

        return SmithyModel::fromJson(\json_encode([
            'smithy' => '2.0',
            'shapes' => $shapes
        ], JSON_THROW_ON_ERROR));
    }

    private function projection(SmithyModel $model): ServiceProjection
    {
        return ServiceProjection::fromModel($model, null);
    }
}
