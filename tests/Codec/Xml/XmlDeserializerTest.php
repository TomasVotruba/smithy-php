<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codec\Xml;

use PHPUnit\Framework\TestCase;
use Smithy\Codec\Exception\DeserializationException;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Shape\{
    BigDecimal,
    BigInteger,
    ShapeType
};
use Smithy\Core\Shape\Document\{
    StructDocument,
    UnionDocument
};
use Smithy\Tests\Codec\Xml\Utils\{
    XmlIntEnumFixture,
    XmlNestedStructFixture,
    XmlSampleStructFixture,
    XmlSampleUnionFixture,
    XmlStringEnumFixture
};
use Smithy\Tests\Core\Serde\Utils\SchemaMemberFixture;
use Smithy\Codec\Xml\XmlDeserializer;

final class XmlDeserializerTest extends TestCase
{
    public function testDeserializesScalarMembersAndEnums(): void
    {
        $deserializer = $this->createDeserializer(
            '<SampleStruct xmlns="urn:test" id="abc"><name>alpha</name>'
            . '<notes xmlns:n="urn:notes">memo</notes><count>3</count>'
            . '<active>true</active><ratio>Infinity</ratio><data>AQI='
            . '</data><created>100</created><status>open</status><code>'
            . '7</code></SampleStruct>'
        );
        $members = \array_fill(
            0,
            XmlSampleStructFixture::schema()->getMemberCount(),
            null
        );

        $deserializer->deserialize(XmlSampleStructFixture::schema(), $members);
        $output = XmlSampleStructFixture::fromMembers($members);

        self::assertSame('abc', $output->id);
        self::assertSame('alpha', $output->name);
        self::assertSame('memo', $output->notes);
        self::assertSame(3, $output->count);
        self::assertTrue($output->active);
        self::assertNotNull($output->ratio);
        self::assertTrue(\is_infinite($output->ratio));
        self::assertSame("\x01\x02", $output->data);
        self::assertSame(100.0, $output->created);
        self::assertInstanceOf(XmlStringEnumFixture::class, $output->status);
        self::assertSame('open', $output->status->getValue());
        self::assertInstanceOf(XmlIntEnumFixture::class, $output->code);
        self::assertSame(7, $output->code->getValue());
    }

    public function testDeserializesCollectionsNestedStructsAndUnion(): void
    {
        $deserializer = $this->createDeserializer(
            '<SampleStruct xmlns="urn:test"><tags><member>one</member>'
            . '<member>two</member></tags><tag>flat-one</tag><tag>'
            . 'flat-two</tag><scores><entry><key>a</key><value>1</value>'
            . '</entry><entry><key>b</key><value>2</value></entry>'
            . '</scores><scoreEntry><key>x</key><value>ex</value>'
            . '</scoreEntry><scoreEntry><key>y</key><value>why</value>'
            . '</scoreEntry><child><value>kid</value></child><choice>'
            . '<count>2</count></choice><statusHistory><member>open</member>'
            . '<member>closed</member></statusHistory><milestones><entry>'
            . '<key>start</key><value>100</value></entry><entry><key>end'
            . '</key><value>200</value></entry></milestones><codeHistory>'
            . '<member>7</member><member>9</member></codeHistory>'
            . '<checkpoints><member>100</member><member>200</member>'
            . '</checkpoints></SampleStruct>'
        );
        $members = \array_fill(
            0,
            XmlSampleStructFixture::schema()->getMemberCount(),
            null
        );

        $deserializer->deserialize(XmlSampleStructFixture::schema(), $members);
        $output = XmlSampleStructFixture::fromMembers($members);

        self::assertSame(['one', 'two'], $output->tags);
        self::assertSame(['flat-one', 'flat-two'], $output->flatTags);
        self::assertSame(['a' => 1, 'b' => 2], $output->scores);
        self::assertSame(['x' => 'ex', 'y' => 'why'], $output->flatScores);
        self::assertInstanceOf(XmlNestedStructFixture::class, $output->child);
        self::assertSame('kid', $output->child->value);
        self::assertInstanceOf(XmlSampleUnionFixture::class, $output->choice);
        self::assertSame('count', $output->choice->tag());
        self::assertSame(2, $output->choice->value());
        self::assertNotNull($output->statusHistory);
        self::assertInstanceOf(
            XmlStringEnumFixture::class,
            $output->statusHistory[0]
        );
        self::assertSame('open', $output->statusHistory[0]->getValue());
        self::assertSame('closed', $output->statusHistory[1]->getValue());
        self::assertSame(
            ['start' => 100.0, 'end' => 200.0],
            $output->milestones
        );
        self::assertNotNull($output->codeHistory);
        self::assertInstanceOf(
            XmlIntEnumFixture::class,
            $output->codeHistory[0]
        );
        self::assertSame(7, $output->codeHistory[0]->getValue());
        self::assertSame(9, $output->codeHistory[1]->getValue());
        self::assertSame([100.0, 200.0], $output->checkpoints);
    }

    public function testDeserializesFlattenedMembersOnPayloadMemberPath(): void
    {
        $deserializer = $this->createDeserializer(
            '<SampleStruct><name>alpha</name><tag>flat-one</tag><tag>'
            . 'flat-two</tag><scoreEntry><key>x</key><value>ex</value>'
            . '</scoreEntry></SampleStruct>'
        );
        $payload = new Schema(
            id: 'smithy.test#Output$sample',
            type: ShapeType::Structure,
            memberName: 'sample',
            memberIndex: 0,
            members: XmlSampleStructFixture::schema()->getMembers(),
            traits: [Schema::T_HTTP_PAYLOAD => true],
            targetClass: XmlSampleStructFixture::class
        );
        $members = \array_fill(0, $payload->getMemberCount(), null);

        $deserializer->deserialize($payload, $members);
        $output = XmlSampleStructFixture::fromMembers($members);

        self::assertSame('alpha', $output->name);
        self::assertSame(['flat-one', 'flat-two'], $output->flatTags);
        self::assertSame(['x' => 'ex'], $output->flatScores);
    }

    public function testDeserializesKnownRootUnionVariant(): void
    {
        XmlSampleUnionFixture::$indexedCreations = 0;
        $deserializer = $this->createDeserializer(
            '<SampleUnion><count>2</count></SampleUnion>'
        );
        $members = [null];

        $deserializer->deserialize(XmlSampleUnionFixture::schema(), $members);

        self::assertInstanceOf(XmlSampleUnionFixture::class, $members[0]);
        self::assertSame('count', $members[0]->tag());
        self::assertSame(2, $members[0]->value());
        self::assertSame(1, XmlSampleUnionFixture::$indexedCreations);
    }

    public function testDeserializesUnknownRootUnionVariant(): void
    {
        $deserializer = $this->createDeserializer(
            '<SampleUnion><mystery>zzz</mystery></SampleUnion>'
        );
        $members = [null];

        $deserializer->deserialize(XmlSampleUnionFixture::schema(), $members);

        self::assertInstanceOf(XmlSampleUnionFixture::class, $members[0]);
        self::assertSame('mystery', $members[0]->tag());
        self::assertSame('zzz', $members[0]->value());
    }

    public function testDeserializesArbitraryPrecisionMembers(): void
    {
        $schema = new Schema(
            id: 'smithy.test#Numbers',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#Numbers$big',
                    type: ShapeType::BigInteger,
                    memberName: 'big',
                    memberIndex: 0
                ),
                new Schema(
                    id: 'smithy.test#Numbers$precise',
                    type: ShapeType::BigDecimal,
                    memberName: 'precise',
                    memberIndex: 1
                )
            ]
        );
        $deserializer = $this->createDeserializer(
            '<Numbers><big>123456789012345678901</big>'
            . '<precise>1234567890.123456789</precise></Numbers>'
        );
        $members = [null, null];

        $deserializer->deserialize($schema, $members);

        self::assertEquals(
            new BigInteger('123456789012345678901'),
            $members[0]
        );
        self::assertEquals(
            new BigDecimal('1234567890.123456789'),
            $members[1]
        );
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
        $enumSchema = new Schema(
            id: 'smithy.test#Status',
            type: ShapeType::Enum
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
                ),
                new Schema(
                    id: $enumSchema->id,
                    type: ShapeType::Enum,
                    memberName: 'status',
                    memberIndex: 2,
                    target: $enumSchema
                )
            ]
        );
        $members = [null, null, null];

        $this->createDeserializer(
            '<Container><child><value>kid</value></child>'
            . '<choice><count>2</count></choice>'
            . '<status>open</status></Container>'
        )->deserialize($schema, $members);

        self::assertInstanceOf(StructDocument::class, $members[0]);
        self::assertSame('kid', $members[0]->getMemberValue(
            SchemaMemberFixture::get($childSchema, 'value')
        ));
        self::assertInstanceOf(UnionDocument::class, $members[1]);
        self::assertSame('count', $members[1]->tag());
        self::assertSame(2, $members[1]->value());
        self::assertSame('open', $members[2]);
    }

    public function testDeserializesClasslessEnumListsAsScalars(): void
    {
        $stringEnum = new Schema(
            id: 'smithy.test#Status',
            type: ShapeType::Enum
        );
        $intEnum = new Schema(
            id: 'smithy.test#Code',
            type: ShapeType::IntEnum
        );
        $schema = new Schema(
            id: 'smithy.test#Container',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#Statuses',
                    type: ShapeType::List_,
                    memberName: 'statuses',
                    memberIndex: 0,
                    listMember: $stringEnum
                ),
                new Schema(
                    id: 'smithy.test#Codes',
                    type: ShapeType::List_,
                    memberName: 'codes',
                    memberIndex: 1,
                    listMember: $intEnum
                )
            ]
        );
        $members = [null, null];

        $this->createDeserializer(
            '<Container><statuses><member>open</member><member>closed'
            . '</member></statuses><codes><member>7</member><member>9'
            . '</member></codes></Container>'
        )->deserialize($schema, $members);

        self::assertSame(['open', 'closed'], $members[0]);
        self::assertSame([7, 9], $members[1]);
    }

    private function createDeserializer(string $xml): XmlDeserializer
    {
        return new XmlDeserializer(new \SimpleXMLElement($xml));
    }

    public function testRejectsUnparsableTimestampText(): void
    {
        $schema = new Schema(
            id: 'smithy.test#Event',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#Event$createdAt',
                    type: ShapeType::Timestamp,
                    memberName: 'createdAt',
                    memberIndex: 0
                )
            ]
        );
        $members = [null];

        $this->expectException(DeserializationException::class);

        $this->createDeserializer(
            '<Event><createdAt>nonsense</createdAt></Event>'
        )->deserialize($schema, $members);
    }
}
