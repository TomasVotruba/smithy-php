<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Dynamic\Utils;

use Psr\Http\Message\StreamInterface;

/**
 * An in-memory stream that counts how often it has been read.
 */
final class ReadCountingStreamFixture implements StreamInterface, \Stringable
{
    public int $readCalls = 0;

    private int $offset = 0;

    public function __construct(
        private readonly string $content,
        private readonly bool $seekable = true
    ) {}

    public function __toString(): string
    {
        ++$this->readCalls;
        $this->offset = \strlen($this->content);

        return $this->content;
    }

    public function close(): void {}

    public function detach(): mixed
    {
        return null;
    }

    public function getSize(): ?int
    {
        return $this->seekable ? \strlen($this->content) : null;
    }

    public function tell(): int
    {
        return $this->offset;
    }

    public function eof(): bool
    {
        return $this->offset >= \strlen($this->content);
    }

    public function isSeekable(): bool
    {
        return $this->seekable;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        if (!$this->seekable) {
            throw new \RuntimeException('Stream is not seekable.');
        }
        $this->offset = $offset;
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new \RuntimeException('Stream is read-only.');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        ++$this->readCalls;
        $bytes = \substr($this->content, $this->offset, $length);
        $this->offset += \strlen($bytes);

        return $bytes;
    }

    public function getContents(): string
    {
        ++$this->readCalls;
        $bytes = \substr($this->content, $this->offset);
        $this->offset = \strlen($this->content);

        return $bytes;
    }

    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }
}
