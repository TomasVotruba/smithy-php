<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Fuzz\Harness;

use PHPUnit\Framework\TestCase;
use Smithy\Core\Shape\Document\{
    ListDocument,
    MapDocument,
    StringDocument
};
use Smithy\Fuzz\Harness\OutputNormalizer;
use Smithy\Http\Message\StringRequestStream;

/**
 * Cover reduction of deserialized values to plain arrays and scalars.
 */
final class OutputNormalizerTest extends TestCase
{
    public function testReducesStreamsToStrings(): void
    {
        self::assertSame(
            'abc',
            OutputNormalizer::normalize(new StringRequestStream('abc'))
        );
    }

    public function testReducesDateTimesToEpochSeconds(): void
    {
        $whole = new \DateTimeImmutable('@100');
        $fraction = new \DateTimeImmutable('@100.5');

        self::assertSame(100, OutputNormalizer::normalize($whole));
        self::assertSame(100.5, OutputNormalizer::normalize($fraction));
    }

    public function testNamesNonFiniteFloats(): void
    {
        self::assertSame('NaN', OutputNormalizer::normalize(NAN));
        self::assertSame('Infinity', OutputNormalizer::normalize(INF));
        self::assertSame('-Infinity', OutputNormalizer::normalize(-INF));
        self::assertSame(1.5, OutputNormalizer::normalize(1.5));
    }

    public function testUnwrapsDocumentsRecursively(): void
    {
        $document = new MapDocument([
            'list' => new ListDocument([new StringDocument('a'), null]),
        ]);

        self::assertSame(
            ['list' => ['a', null]],
            OutputNormalizer::normalize($document)
        );
    }

    public function testNormalizesNestedArrays(): void
    {
        self::assertSame(
            ['a' => ['NaN']],
            OutputNormalizer::normalize(['a' => [NAN]])
        );
    }
}
