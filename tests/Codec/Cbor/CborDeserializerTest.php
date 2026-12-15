<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codec\Cbor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Codec\Cbor\{
    CborCodecSettings,
    CborDeserializer
};
use Smithy\Codec\Exception\DeserializationException;
use Smithy\Core\Serde\{
    Schema,
    TimestampFormat
};
use Smithy\Core\Shape\ShapeType;
use Smithy\Core\Shape\{
    BigDecimal,
    BigInteger
};
use Smithy\Core\Shape\Document\{
    StructDocument,
    UnionDocument
};
use Smithy\Http\Message\StringRequestStream;
use Smithy\Tests\Codec\Cbor\Utils\{
    CborDeserializerSampleStructFixture,
    CborColorEnumFixture,
    CborDeserializerSampleUnionFixture,
    CborDeserializerSparseStructFixture,
    CborRecursiveUnionFixture,
    HexFixture
};
use Smithy\Tests\Core\Serde\Utils\SchemaMemberFixture;

/**
 * Cover the CBOR deserializer.
 */
final class CborDeserializerTest extends TestCase
{
    private const NESTING = 64;

    public function testDeserializesDefiniteAndIndefiniteStructMembers(): void
    {
        $payloads = [
            'definite' =>
                'a5646e616d656361626365636f756e740166616374697665f5'
                . '647461677382617861796673636f726573a1616101',
            'indefinite' =>
                'bf646e616d656361626365636f756e740166616374697665f5'
                . '64746167739f61786179ff6673636f726573bf616101ffff'
        ];

        foreach ($payloads as $payload) {
            $members = [null, null, null, null, null];
            $deserializer = new CborDeserializer(
                new StringRequestStream(HexFixture::decode($payload))
            );
            $deserializer->deserialize(
                CborDeserializerSampleStructFixture::schema(),
                $members
            );

            self::assertSame('abc', $members[0]);
            self::assertSame(1, $members[1]);
            self::assertTrue($members[2]);
            self::assertSame(['x', 'y'], $members[3]);
            self::assertSame(['a' => 1], $members[4]);
        }
    }

    public function testDeserializesOutOfOrderLongMemberNames(): void
    {
        // scores, count, active: each misses the in-order hint.
        $payload = 'a36673636f726573a1616101'
            . '65636f756e7401'
            . '66616374697665f5';
        $members = [null, null, null, null, null];
        $deserializer = new CborDeserializer(
            new StringRequestStream(HexFixture::decode($payload))
        );
        $deserializer->deserialize(
            CborDeserializerSampleStructFixture::schema(),
            $members
        );

        self::assertSame([null, 1, true, null, ['a' => 1]], $members);
    }

    public function testSkipsOverlongUnknownMemberNameWithoutCopy(): void
    {
        $keyLength = 1 << 20;
        $payload = "\xa2\x7a" . \pack('N', $keyLength)
            . \str_repeat('k', $keyLength) . "\x01"
            . HexFixture::decode('65636f756e7402');
        $members = [null, null, null, null, null];
        $deserializer = new CborDeserializer(
            new StringRequestStream($payload)
        );

        \memory_reset_peak_usage();
        $baseline = \memory_get_usage();
        $deserializer->deserialize(
            CborDeserializerSampleStructFixture::schema(),
            $members
        );

        self::assertSame([null, 2, null, null, null], $members);
        self::assertLessThan(
            $keyLength,
            \memory_get_peak_usage() - $baseline
        );
    }

    public function testDeserializesStreamNotAtOffsetZero(): void
    {
        $stream = new StringRequestStream("XX\xa0");
        $stream->seek(2);
        $members = [null, null, null, null, null];

        (new CborDeserializer($stream))->deserialize(
            CborDeserializerSampleStructFixture::schema(),
            $members
        );

        self::assertSame([null, null, null, null, null], $members);
    }

    public function testDeserializesDefiniteAndIndefiniteSparseNulls(): void
    {
        $payloads = [
            'definite' =>
                'a26a7370617273654c697374826161f6'
                . '697370617273654d6170a16178f6',
            'indefinite' =>
                'bf6a7370617273654c6973749f6161f6ff'
                . '697370617273654d6170bf6178f6ffff'
        ];

        foreach ($payloads as $payload) {
            $members = [null, null];
            $deserializer = new CborDeserializer(
                new StringRequestStream(HexFixture::decode($payload))
            );
            $deserializer->deserialize(
                CborDeserializerSparseStructFixture::schema(),
                $members
            );

            self::assertSame(['a', null], $members[0]);
            self::assertSame(['x' => null], $members[1]);
        }
    }

    public function testDeserializesDefiniteAndIndefiniteUnionVariants(): void
    {
        $payloads = [
            ['a165636f756e7402', 'count', 2],
            ['bf65636f756e7402ff', 'count', 2],
            ['a167756e6b6e6f776e01', 'unknown', 1],
            ['bf67756e6b6e6f776e01ff', 'unknown', 1]
        ];

        foreach ($payloads as [$payload, $tag, $value]) {
            $members = [null];
            $deserializer = new CborDeserializer(
                new StringRequestStream(HexFixture::decode($payload))
            );
            $deserializer->deserialize(
                CborDeserializerSampleUnionFixture::schema(),
                $members
            );

            self::assertInstanceOf(
                CborDeserializerSampleUnionFixture::class,
                $members[0]
            );
            self::assertSame($tag, $members[0]->tag());
            self::assertSame($value, $members[0]->value());
        }
    }

    public function testDeserializesTimestampAndFloats(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(HexFixture::decode('bf6176c11864ff'))
        ))->deserialize(
            new Schema(
                id: 'smithy.test#TimestampWrap',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#TimestampWrap$v',
                        type: ShapeType::Timestamp,
                        memberName: 'v',
                        memberIndex: 0
                    )
                ]
            ),
            $members
        );
        self::assertSame(100.0, $members[0]);

        $members = [null, null];
        (new CborDeserializer(
            new StringRequestStream(
                HexFixture::decode('bf6166fa3fc00000616401ff')
            )
        ))->deserialize(
            new Schema(
                id: 'smithy.test#Nums',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#Nums$f',
                        type: ShapeType::Float_,
                        memberName: 'f',
                        memberIndex: 0
                    ),
                    new Schema(
                        id: 'smithy.test#Nums$d',
                        type: ShapeType::Double,
                        memberName: 'd',
                        memberIndex: 1
                    )
                ]
            ),
            $members
        );
        self::assertSame(1.5, $members[0]);
        self::assertSame(1, $members[1]);
    }

    #[DataProvider('scalarMemberProvider')]
    public function testDeserializesScalarMemberEncodings(
        ShapeType $type,
        string $valueHex,
        mixed $expected
    ): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                HexFixture::decode('bf6176' . $valueHex . 'ff')
            )
        ))->deserialize(
            new Schema(
                id: 'smithy.test#ScalarWrap',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#ScalarWrap$v',
                        type: $type,
                        memberName: 'v',
                        memberIndex: 0
                    )
                ]
            ),
            $members
        );

        $actual = $members[0];
        if ($actual instanceof BigInteger || $actual instanceof BigDecimal) {
            $actual = $actual->value;
        }
        self::assertSame($expected, $actual);
    }

    /**
     * @return iterable<string, array{ShapeType, string, mixed}>
     */
    public static function scalarMemberProvider(): iterable
    {
        yield 'one-byte integer' => [ShapeType::Integer, '1865', 101];
        yield 'two-byte short' => [ShapeType::Short, '1903e9', 1001];
        yield 'four-byte integer' => [ShapeType::Integer, '1a00010000', 65536];
        yield 'eight-byte long' => [
            ShapeType::Long,
            '1b00000002540be401',
            10000000001
        ];
        yield 'negative integer' => [ShapeType::Integer, '3863', -100];
        yield 'true' => [ShapeType::Boolean, 'f5', true];
        yield 'false' => [ShapeType::Boolean, 'f4', false];
        yield 'short string' => [ShapeType::String_, '63616263', 'abc'];
        yield 'one-byte length string' => [
            ShapeType::String_,
            '7818' . \str_repeat('61', 24),
            \str_repeat('a', 24)
        ];
        yield 'integer epoch seconds' => [
            ShapeType::Timestamp,
            'c11a00000064',
            100.0
        ];
        yield 'float epoch seconds' => [
            ShapeType::Timestamp,
            'c1fb4059000000000000',
            100.0
        ];
        yield 'float32' => [ShapeType::Float_, 'fa3fc00000', 1.5];
        yield 'float64' => [ShapeType::Double, 'fb3ff8000000000000', 1.5];
        yield 'nine-byte negative bignum' => [
            ShapeType::BigInteger,
            'c349010000000000000000',
            '-18446744073709551617'
        ];
        yield 'decimal fraction' => [
            ShapeType::BigDecimal,
            'c482201b00000002540be401',
            '10000000001e-1'
        ];
    }

    public function testRejectsLongAbovePhpIntMax(): void
    {
        $members = [null];
        $deserializer = new CborDeserializer(
            new StringRequestStream(
                HexFixture::decode('bf61761b8000000000000000ff')
            )
        );

        $this->expectException(DeserializationException::class);
        $deserializer->deserialize(
            new Schema(
                id: 'smithy.test#LongWrap',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#LongWrap$v',
                        type: ShapeType::Long,
                        memberName: 'v',
                        memberIndex: 0
                    )
                ]
            ),
            $members
        );
    }

    public function testDeserializesTimestampUsingCodecSettingsDefault(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                "\xA1\x61\x76\x74" . '1970-01-01T00:01:40Z'
            ),
            new CborCodecSettings(
                defaultTimestampFormat: TimestampFormat::DateTime
            )
        ))->deserialize(
            new Schema(
                id: 'smithy.test#TimestampWrap',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#TimestampWrap$v',
                        type: ShapeType::Timestamp,
                        memberName: 'v',
                        memberIndex: 0
                    )
                ]
            ),
            $members
        );

        self::assertSame(100.0, $members[0]);
    }

    public function testCanIgnoreTimestampFormatTrait(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream("\xA1\x61\x76\x63" . '100'),
            new CborCodecSettings(
                defaultTimestampFormat: TimestampFormat::EpochSeconds,
                honorTimestampFormatTrait: false
            )
        ))->deserialize(
            new Schema(
                id: 'smithy.test#TimestampWrap',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#TimestampWrap$v',
                        type: ShapeType::Timestamp,
                        memberName: 'v',
                        memberIndex: 0,
                        traits: [Schema::T_TIMESTAMP_FORMAT => 'date-time']
                    )
                ]
            ),
            $members
        );

        self::assertSame(100.0, $members[0]);
    }

    public function testDeserializerCreatesDocumentsForRuntimeShapes(): void
    {
        $childSchema = new Schema(
            id: 'smithy.test#Child',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.api#String',
                    type: ShapeType::String_,
                    memberName: 'value',
                    memberIndex: 0
                )
            ]
        );
        $unionSchema = new Schema(
            id: 'smithy.test#Choice',
            type: ShapeType::Union,
            members: [
                new Schema(
                    id: 'smithy.api#Integer',
                    type: ShapeType::Integer,
                    memberName: 'count',
                    memberIndex: 0
                )
            ]
        );
        $schema = new Schema(
            id: 'smithy.test#Container',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: $childSchema->id,
                    type: ShapeType::Structure,
                    memberName: 'child',
                    memberIndex: 0,
                    target: $childSchema
                ),
                new Schema(
                    id: $unionSchema->id,
                    type: ShapeType::Union,
                    memberName: 'choice',
                    memberIndex: 1,
                    target: $unionSchema
                )
            ]
        );
        $members = [null, null];

        (new CborDeserializer(
            new StringRequestStream(HexFixture::decode(
                'a2656368696c64a16576616c7565636b6964'
                . '6663686f696365a165636f756e7402'
            ))
        ))->deserialize($schema, $members);

        self::assertInstanceOf(StructDocument::class, $members[0]);
        self::assertSame('kid', $members[0]->getMemberValue(
            SchemaMemberFixture::get($childSchema, 'value')
        ));
        self::assertInstanceOf(UnionDocument::class, $members[1]);
        self::assertSame('count', $members[1]->tag());
        self::assertSame(2, $members[1]->value());
    }

    public function testDeserializesBigIntegerAndBigDecimal(): void
    {
        $members = [null, null];
        $de = new CborDeserializer(
            new StringRequestStream(HexFixture::decode(
                'bf626269c249010000000000000000626264c48221193039ff'
            ))
        );
        $de->deserialize(
            new Schema(
                id: 'smithy.test#Bigs',
                type: ShapeType::Structure,
                members: [
                    new Schema(
                        id: 'smithy.test#Bigs$bi',
                        type: ShapeType::BigInteger,
                        memberName: 'bi',
                        memberIndex: 0
                    ),
                    new Schema(
                        id: 'smithy.test#Bigs$bd',
                        type: ShapeType::BigDecimal,
                        memberName: 'bd',
                        memberIndex: 1
                    )
                ]
            ),
            $members
        );

        self::assertInstanceOf(BigInteger::class, $members[0]);
        self::assertSame('18446744073709551616', $members[0]->value);
        self::assertInstanceOf(BigDecimal::class, $members[1]);
        self::assertSame('12345e-2', $members[1]->value);
    }

    public function testHonorsConfiguredBigIntegerLimit(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                "\xA1\x62bi\xC2\x44\xFF\xFF\xFF\xFF"
            ),
            new CborCodecSettings(maxBigIntegerBytes: 4)
        ))->deserialize(self::bigIntegerSchema(), $members);

        self::assertInstanceOf(BigInteger::class, $members[0]);
        self::assertSame('4294967295', $members[0]->value);
    }

    public function testSkipsEmptyIndefiniteBigIntegerChunks(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                "\xA1\x62bi\xC2\x5F"
                    . \str_repeat("\x40", 4096)
                    . "\x41\x01"
                    . \str_repeat("\x40", 4096)
                    . "\xFF"
            ),
            new CborCodecSettings(maxBigIntegerBytes: 1)
        ))->deserialize(self::bigIntegerSchema(), $members);

        self::assertInstanceOf(BigInteger::class, $members[0]);
        self::assertSame('1', $members[0]->value);
    }

    public function testRejectsInvalidBigIntegerLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'maxBigIntegerBytes must be at least one.'
        );

        new CborCodecSettings(maxBigIntegerBytes: self::mixedValue(0));
    }

    #[DataProvider('oversizedBigIntegerProvider')]
    public function testRejectsOversizedBigInteger(string $payload): void
    {
        $members = [null];
        $deserializer = new CborDeserializer(
            new StringRequestStream($payload),
            new CborCodecSettings(maxBigIntegerBytes: 4)
        );

        $this->expectException(DeserializationException::class);
        $this->expectExceptionMessage('Malformed CBOR payload.');

        $deserializer->deserialize(self::bigIntegerSchema(), $members);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function oversizedBigIntegerProvider(): iterable
    {
        yield 'positive definite' => [
            "\xA1\x62bi\xC2\x45" . \str_repeat("\xFF", 5)
        ];
        yield 'negative definite' => [
            "\xA1\x62bi\xC3\x45" . \str_repeat("\xFF", 5)
        ];
        yield 'positive indefinite' => [
            "\xA1\x62bi\xC2\x5F\x43"
                . \str_repeat("\xFF", 3)
                . "\x42"
                . \str_repeat("\xFF", 2)
                . "\xFF"
        ];
    }

    private static function bigIntegerSchema(): Schema
    {
        return new Schema(
            id: 'smithy.test#BigIntegerContainer',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#BigIntegerContainer$bi',
                    type: ShapeType::BigInteger,
                    memberName: 'bi',
                    memberIndex: 0
                )
            ]
        );
    }

    #[DataProvider('listIntegerProvider')]
    public function testDeserializesListIntegerInlineBound(
        string $itemHex,
        int $expected
    ): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                HexFixture::decode('bf6176' . '82' . $itemHex . '01' . 'ff')
            )
        ))->deserialize(
            self::singleMemberSchema(
                new Schema(
                    id: 'smithy.test#IntList',
                    type: ShapeType::List_,
                    memberName: 'v',
                    memberIndex: 0,
                    listMember: new Schema(
                        id: 'smithy.api#Integer',
                        type: ShapeType::Integer
                    )
                )
            ),
            $members
        );

        self::assertSame([$expected, 1], $members[0]);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function listIntegerProvider(): iterable
    {
        yield 'inline 23' => ['17', 23];
        yield 'one-byte 24' => ['1818', 24];
        yield 'one-byte 100' => ['1864', 100];
    }

    #[DataProvider('mapStringLengthProvider')]
    public function testDeserializesMapStringLengthBound(
        string $headHex,
        int $length
    ): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                HexFixture::decode(
                    'bf6176' . 'a2' . '616b' . $headHex
                    . \str_repeat('61', $length) . '616a' . '6162' . 'ff'
                )
            )
        ))->deserialize(
            self::singleMemberSchema(
                new Schema(
                    id: 'smithy.test#StringMap',
                    type: ShapeType::Map,
                    memberName: 'v',
                    memberIndex: 0,
                    mapKey: new Schema(
                        id: 'smithy.api#String',
                        type: ShapeType::String_
                    ),
                    mapValue: new Schema(
                        id: 'smithy.api#String',
                        type: ShapeType::String_
                    )
                )
            ),
            $members
        );

        self::assertSame(
            ['k' => \str_repeat('a', $length), 'j' => 'b'],
            $members[0]
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function mapStringLengthProvider(): iterable
    {
        yield 'length 23' => ['77', 23];
        yield 'length 24' => ['7818', 24];
    }

    public function testDeserializesBlobUnionItemsInList(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(
                HexFixture::decode(
                    'a1614c82' . 'a16142' . '43616263' . 'a16142' . '43646566'
                )
            )
        ))->deserialize(CborRecursiveUnionFixture::schema(), $members);

        $union = $members[0];
        self::assertInstanceOf(CborRecursiveUnionFixture::class, $union);
        $items = $union->value();
        self::assertIsArray($items);
        self::assertCount(2, $items);
        self::assertSame('abc', $items[0]->value());
        self::assertSame('def', $items[1]->value());
    }

    public function testDeserializesEnumMemberThroughInlinePath(): void
    {
        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(HexFixture::decode('bf6176' . '63726564' . 'ff'))
        ))->deserialize(
            self::singleMemberSchema(
                new Schema(
                    id: 'smithy.test#Color',
                    type: ShapeType::Enum,
                    memberName: 'v',
                    memberIndex: 0,
                    targetClass: CborColorEnumFixture::class
                )
            ),
            $members
        );

        self::assertSame(CborColorEnumFixture::Red, $members[0]);
    }

    public function testRejectsBlobUnionItemAtMaxDepth(): void
    {
        $this->expectException(DeserializationException::class);
        $this->expectExceptionMessage('Malformed CBOR payload');

        $members = [null];
        (new CborDeserializer(
            new StringRequestStream(HexFixture::decode(self::nestedUnionHex(self::NESTING)))
        ))->deserialize(CborRecursiveUnionFixture::schema(), $members);
    }

    private static function nestedUnionHex(int $levels): string
    {
        return \str_repeat('a1614c81', $levels) . 'a16142' . '43616263';
    }

    private static function singleMemberSchema(Schema $member): Schema
    {
        return new Schema(
            id: 'smithy.test#Wrap',
            type: ShapeType::Structure,
            members: [$member]
        );
    }

    public function testTypeConstantsMatchShapeType(): void
    {
        $class = new \ReflectionClass(CborDeserializer::class);
        $checked = 0;
        foreach ($class->getConstants() as $name => $value) {
            if (!\str_starts_with($name, 'TYPE_')) {
                continue;
            }
            $case = \strtoupper(\str_replace('_', '', \substr($name, 5)));
            $matches = \array_filter(
                ShapeType::cases(),
                static fn(ShapeType $type): bool =>
                    \strtoupper(\str_replace('_', '', $type->name)) === $case
            );
            $this->assertCount(1, $matches, $name);
            foreach ($matches as $type) {
                $this->assertSame($type->value, $value, $name);
            }
            $checked++;
        }
        $this->assertSame(19, $checked);
    }

    private static function mixedValue(mixed $value): mixed
    {
        return $value;
    }

    public function testRejectsUnparsableTimestampText(): void
    {
        $schema = new Schema(
            id: 'smithy.test#TimestampWrap',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#TimestampWrap$v',
                    type: ShapeType::Timestamp,
                    memberName: 'v',
                    memberIndex: 0
                )
            ]
        );
        $members = [null];

        $this->expectException(DeserializationException::class);

        // {"v": "nonsense"}
        (new CborDeserializer(
            new StringRequestStream("\xBF\x61v\x68nonsense\xFF")
        ))->deserialize($schema, $members);
    }

    public function testRejectsNonScalarKeyInUnknownUnionValue(): void
    {
        $schema = new Schema(
            id: 'smithy.test#Choice',
            type: ShapeType::Union,
            members: [
                new Schema(
                    id: 'smithy.test#Choice$a',
                    type: ShapeType::String_,
                    memberName: 'a',
                    memberIndex: 0
                )
            ]
        );
        $members = [null];

        $this->expectException(DeserializationException::class);

        // {"zzz": {[1]: 1}}
        (new CborDeserializer(
            new StringRequestStream("\xA1\x63zzz\xA1\x81\x01\x01")
        ))->deserialize($schema, $members);
    }

    public function testRejectsBigIntegerKeyInUnknownUnionValue(): void
    {
        $schema = new Schema(
            id: 'smithy.test#Choice',
            type: ShapeType::Union,
            members: [
                new Schema(
                    id: 'smithy.test#Choice$a',
                    type: ShapeType::String_,
                    memberName: 'a',
                    memberIndex: 0
                )
            ]
        );
        $members = [null];

        $this->expectException(DeserializationException::class);

        // {"zzz": {2(h'01'): 1}}
        (new CborDeserializer(
            new StringRequestStream("\xA1\x63zzz\xA1\xC2\x41\x01\x01")
        ))->deserialize($schema, $members);
    }
}
