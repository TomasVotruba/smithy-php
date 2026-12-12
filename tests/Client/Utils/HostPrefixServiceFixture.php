<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Utils;

use Smithy\Client\Dynamic\{
    DynamicOperation,
    DynamicService
};
use Smithy\Core\Model\SmithyModel;
use Smithy\Core\Serde\SchemaConverter;

/**
 * Load a service whose operations carry `@endpoint` host prefixes.
 *
 * `GetPrefix` has the prefix `foo.`, `GetLabel` has `foo.{label}.`,
 * `GetSlash` has `a/b.`, which is not valid host text, and `GetPlain`
 * has no `@endpoint`. Each operation takes and returns
 * `Thing`, whose `label` member is also serialized in the body. The
 * member is not required, so a test can leave it unset.
 */
final class HostPrefixServiceFixture
{
    private function __construct() {}

    /**
     * Return the service model.
     */
    public static function model(): SmithyModel
    {
        $operation = static fn(?string $hostPrefix): array => [
            'type' => 'operation',
            'input' => ['target' => 'example#Thing'],
            'output' => ['target' => 'example#Thing'],
            'traits' => $hostPrefix === null
                ? []
                : ['smithy.api#endpoint' => ['hostPrefix' => $hostPrefix]]
        ];

        return SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'example#Things' => [
                    'type' => 'service',
                    'version' => '2026-12-01',
                    'operations' => [
                        ['target' => 'example#GetPrefix'],
                        ['target' => 'example#GetLabel'],
                        ['target' => 'example#GetSlash'],
                        ['target' => 'example#GetPlain']
                    ],
                    'traits' => ['smithy.protocols#rpcv2Cbor' => []]
                ],
                'example#GetPrefix' => $operation('foo.'),
                'example#GetLabel' => $operation('foo.{label}.'),
                'example#GetSlash' => $operation('a/b.'),
                'example#GetPlain' => $operation(null),
                'example#Thing' => [
                    'type' => 'structure',
                    'members' => [
                        'label' => [
                            'target' => 'smithy.api#String',
                            'traits' => ['smithy.api#hostLabel' => []]
                        ]
                    ]
                ]
            ]
        ]);
    }

    /**
     * Return a service whose endpoint rules also hold the host label.
     *
     * `GetAccount` has the prefix `{AccountId}.`. Its `AccountId` member
     * binds the endpoint parameter `AccountId`, and the one endpoint URL of
     * the rules is `https://{AccountId}.control.example.com`.
     */
    public static function boundLabelModel(): SmithyModel
    {
        return SmithyModel::fromArray([
            'smithy' => '2.0',
            'shapes' => [
                'example#Control' => [
                    'type' => 'service',
                    'version' => '2026-12-01',
                    'operations' => [
                        ['target' => 'example#GetAccount']
                    ],
                    'traits' => [
                        'smithy.protocols#rpcv2Cbor' => [],
                        'smithy.rules#endpointBdd' => [
                            'version' => '1.1',
                            'parameters' => [
                                'AccountId' => [
                                    'type' => 'String',
                                    'required' => true
                                ]
                            ],
                            'conditions' => [],
                            'results' => [
                                [
                                    'type' => 'endpoint',
                                    'endpoint' => [
                                        'url' => 'https://{AccountId}.'
                                            . 'control.example.com'
                                    ]
                                ]
                            ],
                            'nodes' => '',
                            'nodeCount' => 0,
                            'root' => 100_000_001
                        ]
                    ]
                ],
                'example#GetAccount' => [
                    'type' => 'operation',
                    'input' => ['target' => 'example#Account'],
                    'output' => ['target' => 'example#Account'],
                    'traits' => [
                        'smithy.api#endpoint' => [
                            'hostPrefix' => '{AccountId}.'
                        ]
                    ]
                ],
                'example#Account' => [
                    'type' => 'structure',
                    'members' => [
                        'AccountId' => [
                            'target' => 'smithy.api#String',
                            'traits' => [
                                'smithy.api#hostLabel' => [],
                                'smithy.rules#contextParam' => [
                                    'name' => 'AccountId'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]);
    }

    /**
     * Return the loaded service.
     */
    public static function service(): DynamicService
    {
        $model = self::model();

        return new DynamicService($model, new SchemaConverter($model));
    }

    /**
     * Return a loaded operation by name.
     *
     * @throws \OutOfBoundsException If the service has no such operation.
     */
    public static function operation(
        string $name,
        ?DynamicService $service = null
    ): DynamicOperation
    {
        return ($service ?? self::service())->getOperation($name)
            ?? throw new \OutOfBoundsException("Missing operation {$name}.");
    }
}
