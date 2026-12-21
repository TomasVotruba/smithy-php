<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codec\Cbor\Utils;

/**
 * Model a generated string enum with a fromValue() factory.
 */
enum CborColorEnumFixture: string
{
    case Red = 'red';

    /**
     * Return the case for a wire value.
     */
    public static function fromValue(string $value): self
    {
        return self::from($value);
    }
}
