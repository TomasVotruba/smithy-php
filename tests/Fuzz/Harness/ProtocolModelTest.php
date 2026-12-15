<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Fuzz\Harness;

use PHPUnit\Framework\TestCase;
use Smithy\Fuzz\Harness\ProtocolModel;

/**
 * Cover response shape selection from a conformance model.
 */
final class ProtocolModelTest extends TestCase
{
    public function testListsSortedShapeIdsWithoutUnit(): void
    {
        $ids = ProtocolModel::named('rest-json')->shapeIds();

        self::assertNotSame([], $ids);
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids);
        self::assertNotContains('smithy.api#Unit', $ids);
    }

    public function testSelectorWrapsAroundTheShapeList(): void
    {
        $model = ProtocolModel::named('rest-json');
        $count = count($model->shapeIds());

        self::assertSame(
            $model->schema(3)->id,
            $model->schema(3 + $count)->id
        );
    }

    public function testSeedsStartWithTheSelectorOfTheirShape(): void
    {
        $model = ProtocolModel::named('rpcv2-cbor');
        $seeds = iterator_to_array($model->seeds());

        self::assertNotSame([], $seeds);
        foreach ($seeds as $seed) {
            self::assertGreaterThan(1, strlen($seed));
            self::assertLessThan(count($model->shapeIds()), ord($seed[0]));
        }
    }

    public function testCborSeedsAreDecodedFromBase64(): void
    {
        $seeds = iterator_to_array(
            ProtocolModel::named('rpcv2-cbor')->seeds()
        );

        // CBOR maps start with a major type 5 byte, 0xA0-0xBF.
        $maps = array_filter(
            $seeds,
            static fn(string $seed): bool =>
                (ord($seed[1]) & 0xE0) === 0xA0
        );
        self::assertNotSame([], $maps);
    }
}
