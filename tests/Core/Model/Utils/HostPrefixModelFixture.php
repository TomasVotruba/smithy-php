<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Core\Model\Utils;

/**
 * Build models whose operation carries `@endpoint` with a host prefix.
 *
 * The generated and the loaded schema tests share these models, so both
 * schema paths answer the same cases.
 */
final class HostPrefixModelFixture
{
    public const SERVICE_ID = 'example#Control';
    public const OPERATION_ID = 'example#GetThing';
    public const INPUT_ID = 'example#GetThingInput';

    private function __construct() {}

    /**
     * Models whose endpoint rules hold the context parameter of each label
     * in an endpoint URL. The operation still keeps `@endpoint`.
     *
     * @return array<string, array{array<string, mixed>, string}> Case name
     *     to the model and its host prefix.
     */
    public static function boundLabelCases(): array
    {
        $boundUrl = 'https://{AccountId}.control.example.com';

        return [
            'label in a rule set url' => [
                self::model('{AccountId}.', ['AccountId' => 'AccountId'], [
                    'https://control.example.com',
                    $boundUrl
                ]),
                '{AccountId}.'
            ],
            'label in a decision diagram url' => [
                self::model(
                    '{AccountId}.',
                    ['AccountId' => 'AccountId'],
                    [$boundUrl],
                    true
                ),
                '{AccountId}.'
            ],
            'label through a renamed parameter' => [
                self::model('{Account}.', ['Account' => 'AccountId'], [
                    $boundUrl
                ]),
                '{Account}.'
            ]
        ];
    }

    /**
     * Build a model with one service, one operation and its input.
     *
     * @param array<string, string|null> $members Input member name to the
     *     name of its `@contextParam`, or null for no context parameter.
     * @param list<string> $urls Endpoint URLs of the service rules.
     * @param bool $decisionDiagram True to model the rules as
     *     `@endpointBdd` instead of `@endpointRuleSet`.
     *
     * @return array<string, mixed>
     */
    public static function model(
        string $hostPrefix,
        array $members = [],
        array $urls = [],
        bool $decisionDiagram = false
    ): array
    {
        $inputMembers = [];
        foreach ($members as $name => $parameter) {
            $traits = ['smithy.api#hostLabel' => []];
            if ($parameter !== null) {
                $traits['smithy.rules#contextParam'] = ['name' => $parameter];
            }
            $inputMembers[$name] = [
                'target' => 'smithy.api#String',
                'traits' => $traits
            ];
        }

        $endpoints = [];
        foreach ($urls as $url) {
            $endpoints[] = [
                'type' => 'endpoint',
                'conditions' => [],
                'endpoint' => ['url' => $url]
            ];
        }
        $serviceTraits = $decisionDiagram
            ? [
                'smithy.rules#endpointBdd' => [
                    'version' => '1.1',
                    'parameters' => [],
                    'conditions' => [],
                    'results' => $endpoints
                ]
            ]
            : [
                'smithy.rules#endpointRuleSet' => [
                    'version' => '1.0',
                    'parameters' => [],
                    'rules' => [
                        [
                            'type' => 'tree',
                            'conditions' => [],
                            'rules' => $endpoints
                        ]
                    ]
                ]
            ];

        return [
            'smithy' => '2.0',
            'shapes' => [
                self::SERVICE_ID => [
                    'type' => 'service',
                    'version' => '2026-12-01',
                    'operations' => [
                        ['target' => self::OPERATION_ID]
                    ],
                    'traits' => $serviceTraits
                ],
                self::OPERATION_ID => [
                    'type' => 'operation',
                    'input' => ['target' => self::INPUT_ID],
                    'traits' => [
                        'smithy.api#endpoint' => [
                            'hostPrefix' => $hostPrefix
                        ]
                    ]
                ],
                self::INPUT_ID => [
                    'type' => 'structure',
                    'members' => $inputMembers,
                    'traits' => ['smithy.api#input' => []]
                ]
            ]
        ];
    }
}
