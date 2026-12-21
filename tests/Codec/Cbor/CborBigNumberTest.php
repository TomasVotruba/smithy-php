<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codec\Cbor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Codec\Cbor\CborBigNumber;
use Smithy\Tests\Codec\Cbor\Utils\HexFixture;

/**
 * Cover CBOR bignum conversion.
 */
final class CborBigNumberTest extends TestCase
{
    #[DataProvider('unsignedBytesProvider')]
    public function testConvertsUnsignedBytes(
        string $bytes,
        string $expected
    ): void
    {
        self::assertSame(
            $expected,
            CborBigNumber::fromUnsignedBytes($bytes)
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsignedBytesProvider(): iterable
    {
        yield 'empty' => ['', '0'];
        yield 'zero' => ["\x00", '0'];
        yield 'one' => ["\x01", '1'];
        yield 'two bytes' => ["\x01\x00", '256'];
        yield 'uint32 maximum' => [
            HexFixture::decode('ffffffff'),
            '4294967295'
        ];
        yield 'int64 maximum' => [
            HexFixture::decode('7fffffffffffffff'),
            '9223372036854775807'
        ];
        yield 'int64 maximum plus one' => [
            HexFixture::decode('8000000000000000'),
            '9223372036854775808'
        ];
        yield 'seven bytes' => [
            HexFixture::decode('01020304050607'),
            '283686952306183'
        ];
        yield 'uint64 maximum' => [
            HexFixture::decode('ffffffffffffffff'),
            '18446744073709551615'
        ];
        yield 'uint64 maximum plus one' => [
            HexFixture::decode('010000000000000000'),
            '18446744073709551616'
        ];
        yield 'nine bytes' => [
            HexFixture::decode('06b14e9f812f366c35'),
            '123456789012345678901'
        ];
        yield 'nine bytes with a leading zero' => [
            HexFixture::decode('000000000000000001'),
            '1'
        ];
        yield 'twelve bytes maximum' => [
            HexFixture::decode('ffffffffffffffffffffffff'),
            '79228162514264337593543950335'
        ];
        yield 'uint128 maximum' => [
            HexFixture::decode('ffffffffffffffffffffffffffffffff'),
            '340282366920938463463374607431768211455'
        ];
        yield 'leading zeroes' => [
            HexFixture::decode('0000ffffffff'),
            '4294967295'
        ];
    }

    public function testConvertsMaximumDefaultPayloadLength(): void
    {
        $value = CborBigNumber::fromUnsignedBytes(
            \str_repeat("\xFF", CborBigNumber::DEFAULT_MAX_BYTES)
        );

        self::assertMatchesRegularExpression('/^\d{2467}$/', $value);
    }

    public function testRejectsOversizedPayload(): void
    {
        $this->expectException(\LengthException::class);
        $this->expectExceptionMessage(
            'CBOR bignum payload exceeds 1024 bytes.'
        );

        CborBigNumber::fromUnsignedBytes(
            \str_repeat("\xFF", CborBigNumber::DEFAULT_MAX_BYTES + 1)
        );
    }

    #[DataProvider('incrementProvider')]
    public function testIncrementsDecimalString(
        string $value,
        string $expected
    ): void
    {
        self::assertSame($expected, CborBigNumber::increment($value));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incrementProvider(): iterable
    {
        yield 'empty' => ['', '1'];
        yield 'zero' => ['0', '1'];
        yield 'without carry' => ['123', '124'];
        yield 'with carry' => ['199', '200'];
        yield 'all nines' => ['999', '1000'];
    }

    public function testDecrementsDecimalString(): void
    {
        self::assertSame('199', CborBigNumber::decrement('200'));
        self::assertSame('0', CborBigNumber::decrement('1'));
    }

    #[DataProvider('zeroProvider')]
    public function testDecrementRejectsZero(string $digits): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CborBigNumber::decrement($digits);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function zeroProvider(): iterable
    {
        yield 'zero' => ['0'];
        yield 'zeros' => ['00'];
    }

    public function testConvertsDecimalStringToUnsignedBytes(): void
    {
        self::assertSame("\x00", CborBigNumber::toUnsignedBytes('0'));
        self::assertSame(
            HexFixture::decode('ffffffffffffffff'),
            CborBigNumber::toUnsignedBytes('18446744073709551615')
        );
    }

    #[DataProvider('subtractSmallProvider')]
    public function testSubtractsSmallIntegerFromSignedDecimalString(
        string $value,
        int $delta,
        string $expected
    ): void
    {
        self::assertSame(
            $expected,
            CborBigNumber::subtractSmall($value, $delta)
        );
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function subtractSmallProvider(): iterable
    {
        yield 'zero delta' => ['12', 0, '12'];
        yield 'zero value' => ['0', 3, '-3'];
        yield 'positive result' => ['100', 1, '99'];
        yield 'equal' => ['3', 3, '0'];
        yield 'crosses zero' => ['2', 5, '-3'];
        yield 'negative value' => ['-9', 2, '-11'];
    }

    public function testSubtractSmallRejectsNegativeDelta(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CborBigNumber::subtractSmall('5', -3);
    }
}
