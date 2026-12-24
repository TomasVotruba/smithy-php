<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Core\Shape;

/**
 * Read-only {@see \ArrayAccess} implementation for typed value objects.
 *
 * Resolves modeled wire names through the shape schema and its positional
 * member accessor. Preserves SDK v3's `$result['Credentials']` syntax while
 * allowing generated PHP property names to be customized.
 *
 * @implements \ArrayAccess<string, mixed>
 */
trait ReadonlyArrayAccessTrait
{
    /**
     * Report whether the named offset maps to a populated property.
     *
     * @param mixed $offset PascalCase wire member name.
     *
     * @return bool True when the property exists and is populated.
     */
    public function offsetExists(mixed $offset): bool
    {
        if (!\is_string($offset)) {
            return false;
        }

        $member = $this->getSchema()->getMember($offset);

        return $member !== null && $this->getMemberValue($member) !== null;
    }

    /**
     * Return the value mapped from the given offset.
     *
     * @param mixed $offset PascalCase wire member name.
     *
     * @return mixed Property value, or null when the offset is invalid or absent.
     */
    public function offsetGet(mixed $offset): mixed
    {
        if (!\is_string($offset)) {
            return null;
        }

        $member = $this->getSchema()->getMember($offset);

        return $member === null ? null : $this->getMemberValue($member);
    }

    /**
     * Reject writes through array syntax.
     *
     * @throws \BadMethodCallException Always. The trait blocks mutation.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \BadMethodCallException(
            static::class
                . ' is immutable. Cannot set offset "' . $offset . '".'
        );
    }

    /**
     * Reject unsets through array syntax.
     *
     * @throws \BadMethodCallException Always. The trait blocks mutation.
     */
    public function offsetUnset(mixed $offset): void
    {
        throw new \BadMethodCallException(
            static::class
                . ' is immutable. Cannot unset offset "' . $offset . '".'
        );
    }
}
