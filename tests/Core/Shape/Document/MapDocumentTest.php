<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Core\Shape\Document;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\ShapeType;
use Smithy\Core\Shape\Document\AbstractDocument;
use Smithy\Core\Shape\Document\IncompatibleDocumentTypeException;
use Smithy\Core\Shape\Document\MapDocument;

#[CoversClass(MapDocument::class)]
final class MapDocumentTest extends TestCase
{
    public function testTypeIsMap(): void
    {
        $this->assertSame(ShapeType::Map, (new MapDocument([]))->type());
    }

    public function testAsMapReturnsStoredEntries(): void
    {
        $entries = [
            'a' => AbstractDocument::fromString('x'),
            'missing' => null,
            'b' => AbstractDocument::fromInteger(1)
        ];
        $this->assertSame($entries, (new MapDocument($entries))->asMap());
    }

    public function testAsListThrows(): void
    {
        $this->expectException(IncompatibleDocumentTypeException::class);
        (new MapDocument([]))->asList();
    }

    public function testGetMemberReturnsMatchingEntry(): void
    {
        $entry = AbstractDocument::fromString('x');
        $doc = new MapDocument(['a' => $entry]);
        $this->assertSame($entry, $doc->getMember('a'));
    }

    public function testGetMemberReturnsNullForMissingKey(): void
    {
        $this->assertNull((new MapDocument([]))->getMember('missing'));
    }

    public function testGetMemberReturnsNullForExplicitNullValue(): void
    {
        $this->assertNull((new MapDocument(['a' => null]))->getMember('a'));
    }

    public function testSerializeDispatchesToSerializeMap(): void
    {
        $entries = ['a' => AbstractDocument::fromString('x')];
        $schema = new Schema(
            id: 'com.example#Attributes',
            type: ShapeType::Map
        );
        $serializer = $this->createMock(ShapeSerializerInterface::class);
        $serializer->expects($this->once())
            ->method('serializeMap')
            ->with($schema, $entries, 0);

        (new MapDocument($entries, $schema))->serialize($serializer, 0);
    }

    public function testSerializeWithoutSchemaFallsBackToPreludeSchema(): void
    {
        $captured = null;
        $serializer = $this->createMock(ShapeSerializerInterface::class);
        $serializer->expects($this->once())
            ->method('serializeMap')
            ->with(
                $this->callback(function (Schema $s) use (&$captured): bool {
                    $captured = $s;

                    $this->assertSame('smithy.api#Map', $s->id);

                    return true;
                }),
                [],
                0
            );

        (new MapDocument([]))->serialize($serializer, 0);
        $this->assertInstanceOf(Schema::class, $captured);
        $this->assertSame(ShapeType::Map->value, $captured->type);
    }

    public function testDiscriminatorComesFromConstructor(): void
    {
        $doc = new MapDocument([], null, 'smithy.test#Widget');

        $this->assertSame('smithy.test#Widget', $doc->discriminator());
    }

    public function testDiscriminatorFallsBackToSchemaId(): void
    {
        $doc = new MapDocument([], new Schema('smithy.test#M', ShapeType::Map));

        $this->assertSame('smithy.test#M', $doc->discriminator());
        $this->assertNull((new MapDocument([]))->discriminator());
    }
}
