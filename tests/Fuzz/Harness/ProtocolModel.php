<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Fuzz\Harness;

use Smithy\Core\Model\SmithyModel;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SchemaConverter;

/**
 * Selects response shapes from a protocol conformance model.
 *
 * Codec targets read a fuzz input as one selector byte followed by a payload.
 * The selector picks a shape; the payload is deserialized into it. Seeds come
 * from the response bodies in the model's conformance tests.
 */
final class ProtocolModel
{
    private const RESPONSE_TESTS = 'smithy.test#httpResponseTests';

    private readonly SchemaConverter $converter;

    /** @var list<string> Sorted shape IDs the selector byte chooses from. */
    private array $shapeIds = [];

    /** @var array<string, string> Shape ID to the shape that holds its tests. */
    private array $testHolders = [];

    public function __construct(private readonly SmithyModel $model)
    {
        $this->converter = new SchemaConverter($model);
        $ids = [];
        foreach ($model->getServiceIds() as $serviceId) {
            foreach ($model->getServiceOperationIds($serviceId) as $opId) {
                $output = $model->getOperationOutputId($opId);
                $ids[$output] = true;
                $this->testHolders[$output] ??= $opId;
                foreach ($model->getOperationErrorIds($opId) as $errorId) {
                    $ids[$errorId] = true;
                    $this->testHolders[$errorId] = $errorId;
                }
            }
        }
        unset($ids['smithy.api#Unit']);
        $this->shapeIds = array_keys($ids);
        sort($this->shapeIds);
    }

    /**
     * Load a model from `tools/codegen-output/models/<name>.json`.
     */
    public static function named(string $name): self
    {
        return new self(
            SmithyModel::fromFile(
                __DIR__ . "/../../../tools/codegen-output/models/{$name}.json"
            )
        );
    }

    /**
     * @return list<string> Shape IDs in selector order.
     */
    public function shapeIds(): array
    {
        return $this->shapeIds;
    }

    /**
     * Return the schema that a selector byte chooses.
     */
    public function schema(int $selector): Schema
    {
        $id = $this->shapeIds[$selector % count($this->shapeIds)];

        return $this->converter->getSchema($id);
    }

    /**
     * Build seed inputs from the model's response conformance tests.
     *
     * Each seed is the shape's selector byte followed by the decoded body.
     *
     * @return iterable<string, string> Test ID to seed input.
     */
    public function seeds(): iterable
    {
        foreach ($this->shapeIds as $index => $id) {
            $holder = $this->testHolders[$id];
            $tests = $this->model->getTraits($holder)[self::RESPONSE_TESTS]
                ?? [];
            if (!is_array($tests)) {
                continue;
            }

            foreach ($tests as $test) {
                if (!is_array($test)
                    || !isset($test['id'], $test['body'])
                    || !is_string($test['body'])
                    || $test['body'] === ''
                ) {
                    continue;
                }

                $body = $test['body'];
                if (($test['bodyMediaType'] ?? null) === 'application/cbor') {
                    $body = base64_decode($body, true);
                    if ($body === false) {
                        continue;
                    }
                }

                yield (string) $test['id'] => chr($index % 256) . $body;
            }
        }
    }
}
