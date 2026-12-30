<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Core\Shape\Document;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\ShapeType;
use Smithy\Core\Shape\Document\BlobDocument;
use Smithy\Core\Shape\Document\IncompatibleDocumentTypeException;

#[CoversClass(BlobDocument::class)]
final class BlobDocumentTest extends TestCase
{
    public function testTypeIsBlob(): void
    {
        $this->assertSame(ShapeType::Blob, (new BlobDocument(''))->type());
    }

    public function testAsBlobReturnsStoredBytes(): void
    {
        $this->assertSame(
            "\x00\x01\x02",
            (new BlobDocument("\x00\x01\x02"))->asBlob()
        );
    }

    public function testAsStringThrows(): void
    {
        // Blob and string are distinct data-model types even though both are
        // PHP strings.
        $this->expectException(IncompatibleDocumentTypeException::class);
        (new BlobDocument("\x00"))->asString();
    }

    public function testSerializeDispatchesToSerializeBlob(): void
    {
        $schema = new Schema(id: 'com.example#Payload', type: ShapeType::Blob);
        $serializer = $this->createMock(ShapeSerializerInterface::class);
        $serializer->expects($this->once())
            ->method('serializeBlob')
            ->with($schema, "\x00\x01", 0);

        (new BlobDocument("\x00\x01", $schema))->serialize($serializer, 0);
    }

    public function testSerializeWithoutSchemaFallsBackToPreludeSchema(): void
    {
        $captured = null;
        $serializer = $this->createMock(ShapeSerializerInterface::class);
        $serializer->expects($this->once())
            ->method('serializeBlob')
            ->with(
                $this->callback(function (Schema $s) use (&$captured): bool {
                    $captured = $s;

                    $this->assertSame('smithy.api#Blob', $s->id);

                    return true;
                }),
                "\x00",
                0
            );

        (new BlobDocument("\x00"))->serialize($serializer, 0);
        $this->assertInstanceOf(Schema::class, $captured);
        $this->assertSame(ShapeType::Blob->value, $captured->type);
    }

    public function testAsBlobReadsAHeldSeekableStreamFromTheStart(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(true);
        $stream->expects($this->once())->method('rewind');
        $stream->method('getContents')->willReturn('abc');

        $this->assertSame('abc', (new BlobDocument($stream))->asBlob());
    }

    public function testAsBlobReadsAHeldNonSeekableStreamWithoutRewinding(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->expects($this->never())->method('rewind');
        $stream->method('getContents')->willReturn('abc');

        $this->assertSame('abc', (new BlobDocument($stream))->asBlob());
    }

    public function testAsBlobRejectsAPartlyReadNonSeekableStream(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('tell')->willReturn(2);
        $stream->expects($this->never())->method('getContents');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('already partly read');
        (new BlobDocument($stream))->asBlob();
    }

    public function testAsBlobReadsANonSeekableStreamAtPositionZeroInFull(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('tell')->willReturn(0);
        $stream->method('getContents')->willReturn('abc');

        $this->assertSame('abc', (new BlobDocument($stream))->asBlob());
    }

    public function testAsBlobReadsANonSeekableStreamWhoseTellThrows(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('tell')->willThrowException(new \RuntimeException('no position'));
        $stream->method('getContents')->willReturn('abc');

        $this->assertSame('abc', (new BlobDocument($stream))->asBlob());
    }

    public function testAsStreamReturnsTheHeldStreamUnread(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects($this->never())->method('getContents');
        $stream->expects($this->never())->method('read');

        $this->assertSame($stream, (new BlobDocument($stream))->asStream());
    }

    public function testAsStreamThrowsForStringBytes(): void
    {
        $this->expectException(IncompatibleDocumentTypeException::class);
        (new BlobDocument('abc'))->asStream();
    }

    public function testSerializePassesAHeldStreamToSerializeBlob(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $serializer = $this->createMock(ShapeSerializerInterface::class);
        $serializer->expects($this->once())
            ->method('serializeBlob')
            ->with($this->anything(), $this->identicalTo($stream), 3);

        (new BlobDocument($stream))->serialize($serializer, 3);
    }
}
