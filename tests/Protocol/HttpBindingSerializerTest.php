<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Protocol;

use PHPUnit\Framework\Attributes\{CoversClass, DataProvider};
use PHPUnit\Framework\TestCase;
use Smithy\Core\Serde\{Schema, TimestampFormat};
use Smithy\Core\Shape\ShapeType;
use Smithy\Codec\Json\JsonCodec;
use Smithy\Codec\Json\JsonCodecSettings;
use Smithy\Codec\Xml\XmlCodec;
use Smithy\Http\Message\StringRequestStream;
use Smithy\Protocol\{
    HttpBindingSerializer,
    HttpPathLabelPolicy,
    HttpStructBindingExtensionProvider,
    ProtocolSettings
};
use Smithy\Tests\Protocol\Utils\HttpBindingFixtureSchemas;
use Smithy\Tests\Protocol\Utils\HttpBindingInputShapeFixture;
use Smithy\Tests\Protocol\Utils\HttpBindingPayloadShapeFixture;

#[CoversClass(HttpBindingSerializer::class)]
#[CoversClass(HttpPathLabelPolicy::class)]
#[CoversClass(ProtocolSettings::class)]
final class HttpBindingSerializerTest extends TestCase
{
    public function testSerializesMembersIntoHttpBindingLocations(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[0], 'plain text', 0);
        $serializer->serializeBoolean($members[1], true, 1);
        $serializer->serializeString($members[2], 'a value', 2);
        $serializer->serializeMap($members[3], ['Trace' => 'abc'], 3);
        $serializer->serializeMap(
            $members[4],
            ['mode' => 'ignored', 'extra key' => 'a&b'],
            4
        );
        $serializer->serializeString($members[5], 'body text', 5);

        self::assertSame(
            '/things/a%20value',
            $serializer->serializePath(
                [['/things/', null, false], [null, 2, false]],
                '/things/{id}'
            )
        );
        self::assertSame(
            'mode=true&extra%20key=a%26b&fixed=yes%20value',
            $serializer->serializeQueryString('fixed=yes%20value')
        );
        self::assertSame(
            [
                'x-test' => ['x-test', ['cGxhaW4gdGV4dA==']],
                'x-meta-trace' => ['x-meta-Trace', ['abc']]
            ],
            $serializer->serializeHeaders()
        );
        self::assertSame('{"body":"body text"}', $serializer->serializeBody());
    }

    public function testFlushReturnsBodyAndResetsForReuse(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[0], 'plain text', 0);
        $serializer->serializeMap($members[4], ['mode' => 'on'], 4);
        $serializer->serializeString($members[5], 'first', 5);

        self::assertSame('{"body":"first"}', $serializer->flush());
        self::assertSame([], $serializer->serializeHeaders());
        self::assertSame('', $serializer->serializeQueryString());

        $serializer->serializeString($members[5], 'second', 5);

        self::assertSame('{"body":"second"}', $serializer->flush());
    }

    public function testFlushReturnsPayloadAndResetsForReuse(): void
    {
        $schema = HttpBindingFixtureSchemas::payloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString(
            $schema->getMembersByIndex()[0],
            'payload body',
            0
        );

        self::assertSame('payload body', $serializer->flush());
        self::assertSame('', $serializer->flush());
    }

    public function testFlushReadsStreamPayloadIntoString(): void
    {
        $schema = HttpBindingFixtureSchemas::payloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeBlob(
            $schema->getMembersByIndex()[0],
            new StringRequestStream('streamed body'),
            0
        );

        self::assertSame('streamed body', $serializer->flush());
    }

    public function testSerializesGeneratedInputShape(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);
        $input = new HttpBindingInputShapeFixture(
            header: 'plain text',
            mode: true,
            id: 'a value',
            metadata: ['Trace' => 'abc'],
            extra: ['mode' => 'ignored', 'extra key' => 'a&b'],
            body: 'body text'
        );

        $input->serializeMembers($serializer);

        self::assertSame(
            '/things/a%20value',
            $serializer->serializePath(
                [['/things/', null, false], [null, 2, false]],
                '/things/{id}'
            )
        );
        self::assertSame(
            'mode=true&extra%20key=a%26b',
            $serializer->serializeQueryString(null)
        );
        self::assertSame(
            [
                'x-test' => ['x-test', ['cGxhaW4gdGV4dA==']],
                'x-meta-trace' => ['x-meta-Trace', ['abc']]
            ],
            $serializer->serializeHeaders()
        );
        self::assertSame('{"body":"body text"}', $serializer->serializeBody());
    }

    public function testSerializesGreedyLabelByEncodingEachPathSegment(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[2], 'a/b c?d', 2);

        self::assertSame(
            '/things/a/b%20c%3Fd',
            $serializer->serializePath(
                [['/things/', null, false], [null, 2, true]],
                '/things/{path+}'
            )
        );
    }

    #[DataProvider('ambiguousNonGreedyLabelProvider')]
    public function testRejectsAmbiguousNonGreedyLabel(string $value): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[2], $value, 2);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'HTTP URI label for member index 2 contains an ambiguous path '
                . 'segment.'
        );

        $serializer->serializePath(
            [['/things/', null, false], [null, 2, false]],
            '/things/{id}'
        );
    }

    /** @return iterable<string, array{string}> */
    public static function ambiguousNonGreedyLabelProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'current directory' => ['.'];
        yield 'parent directory' => ['..'];
    }

    #[DataProvider('ambiguousGreedyLabelProvider')]
    public function testRejectsAmbiguousGreedyLabelByDefault(
        string $value
    ): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[2], $value, 2);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'HTTP URI label for member index 2 contains an ambiguous path '
                . 'segment.'
        );

        $serializer->serializePath(
            [['/things/', null, false], [null, 2, true]],
            '/things/{path+}'
        );
    }

    /** @return iterable<string, array{string}> */
    public static function ambiguousGreedyLabelProvider(): iterable
    {
        yield 'empty label' => [''];
        yield 'empty segment' => ['a//b'];
        yield 'current directory segment' => ['a/./b'];
        yield 'parent directory segment' => ['a/../b'];
        yield 'leading empty segment' => ['/a'];
        yield 'trailing empty segment' => ['a/'];
    }

    public function testPreservesAmbiguousGreedySegmentsWhenConfigured(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(
            new JsonCodec(),
            $bindingInfo,
            new ProtocolSettings(
                HttpPathLabelPolicy::PreserveGreedySegments
            )
        );

        $serializer->serializeString($members[2], 'a//./../b c', 2);

        self::assertSame(
            '/things/a//./../b%20c',
            $serializer->serializePath(
                [['/things/', null, false], [null, 2, true]],
                '/things/{path+}'
            )
        );
    }

    public function testPreservePolicyStillRejectsAmbiguousNonGreedyLabel(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(
            new JsonCodec(),
            $bindingInfo,
            new ProtocolSettings(
                HttpPathLabelPolicy::PreserveGreedySegments
            )
        );

        $serializer->serializeString($members[2], '..', 2);

        $this->expectException(\InvalidArgumentException::class);

        $serializer->serializePath(
            [['/things/', null, false], [null, 2, false]],
            '/things/{id}'
        );
    }

    public function testRejectsInvalidModeledHeaderValue(): void
    {
        $schema = new Schema(
            id: 'smithy.test#HeaderRequest',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#HeaderRequest$value',
                    type: ShapeType::String_,
                    memberName: 'value',
                    memberIndex: 0,
                    traits: [Schema::T_HTTP_HEADER => 'X-Test']
                ),
            ]
        );
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'HTTP header values contain invalid control bytes.'
        );

        $serializer->serializeString(
            $schema->getMembersByIndex()[0],
            "value\r\nX-Injected: yes",
            0
        );
    }

    public function testRejectsInvalidListHeaderValue(): void
    {
        $schema = HttpBindingFixtureSchemas::classlessEnumLists();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'HTTP header values contain invalid control bytes.'
        );

        $serializer->serializeList(
            $schema->getMembersByIndex()[0],
            ["open\r\nX-Injected: yes"],
            0
        );
    }

    public function testRejectsInvalidPrefixHeaderValue(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'HTTP header values contain invalid control bytes.'
        );

        $serializer->serializeMap(
            $schema->getMembersByIndex()[3],
            ['owner' => "value\r\nX-Injected: yes"],
            3
        );
    }

    public function testRejectsInvalidPrefixHeaderKey(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'HTTP header names must be valid tokens.'
        );

        $serializer->serializeMap(
            $schema->getMembersByIndex()[3],
            ["owner\r\nX-Injected" => 'yes'],
            3
        );
    }

    public function testSerializePathRejectsMissingLabelValue(): void
    {
        $schema = HttpBindingFixtureSchemas::request();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[2], 'present', 2);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Missing HTTP label value for member index 7.'
        );

        $serializer->serializePath(
            [['/things/', null, false], [null, 7, false]],
            '/things/{missing}'
        );
    }

    public function testSerializesStringPayloadWithContentType(): void
    {
        $schema = HttpBindingFixtureSchemas::payloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString(
            $schema->getMembersByIndex()[0],
            'payload body',
            0
        );

        self::assertSame('payload body', $serializer->serializeBody());
        self::assertSame('text/custom', $serializer->resolveContentType());
    }

    public function testSerializesStructurePayload(): void
    {
        $schema = HttpBindingFixtureSchemas::structurePayloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);
        $payload = new HttpBindingPayloadShapeFixture('nested');

        $serializer->serializeStruct(
            $schema->getMembersByIndex()[0],
            $payload,
            0
        );

        self::assertSame('{"value":"nested"}', $serializer->serializeBody());
        self::assertNull($serializer->resolveContentType());
    }

    public function testSerializesEmptyStructurePayload(): void
    {
        $schema = HttpBindingFixtureSchemas::structurePayloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        self::assertSame('{}', $serializer->serializeBody());
    }

    public function testOmitsUnsetStructurePayloadWhenConfigured(): void
    {
        $schema = HttpBindingFixtureSchemas::structurePayloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(
            new XmlCodec(),
            $bindingInfo,
            serializeUnsetStructurePayload: false
        );

        self::assertSame('', $serializer->serializeBody());
        self::assertNull($serializer->resolveContentType());
    }

    public function testSerializesSetEmptyStructurePayloadWhenUnsetIsOmitted(): void
    {
        $schema = HttpBindingFixtureSchemas::structurePayloadRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(
            new XmlCodec(),
            $bindingInfo,
            serializeUnsetStructurePayload: false
        );

        $serializer->serializeStruct(
            $schema->getMembersByIndex()[0],
            new HttpBindingPayloadShapeFixture(),
            0
        );

        self::assertSame('<PayloadShape/>', $serializer->serializeBody());
    }

    public function testOmitsUnsetUnionPayload(): void
    {
        $schema = new Schema(
            id: 'smithy.test#UnionPayloadRequest',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#UnionPayload',
                    type: ShapeType::Union,
                    memberName: 'payload',
                    memberIndex: 0,
                    traits: [Schema::T_HTTP_PAYLOAD => true]
                )
            ]
        );
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        self::assertSame('', $serializer->serializeBody());
    }

    public function testBodySerializationUsesConfiguredCodecSettings(): void
    {
        $schema = HttpBindingFixtureSchemas::timestampRequest();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(
            new JsonCodec(
                new JsonCodecSettings(
                    defaultTimestampFormat: TimestampFormat::DateTime
                )
            ),
            $bindingInfo
        );

        $serializer->serializeTimestamp(
            $schema->getMembersByIndex()[0],
            100.0,
            0
        );

        self::assertSame(
            '{"createdAt":"1970-01-01T00:01:40Z"}',
            $serializer->serializeBody()
        );
    }

    public function testSerializesClasslessEnumListsAsRawValues(): void
    {
        $schema = HttpBindingFixtureSchemas::classlessEnumLists();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeList($members[0], ['open', 'closed'], 0);
        $serializer->serializeList($members[1], [7, 9], 1);
        $serializer->serializeList($members[2], ['open', 'closed'], 2);
        $serializer->serializeList($members[3], [7, 9], 3);

        self::assertSame(
            [
                'x-enums' => ['x-enums', ['open, closed']],
                'x-int-enums' => ['x-int-enums', ['7, 9']]
            ],
            $serializer->serializeHeaders()
        );
        self::assertSame(
            'enum=open&enum=closed&intEnum=7&intEnum=9',
            $serializer->serializeQueryString(null)
        );
    }

    public function testTreatsResponseCodeAsRequestBodyMember(): void
    {
        $schema = HttpBindingFixtureSchemas::providerRequest();
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[5], 'body text', 5);
        $serializer->serializeInteger($members[6], 418, 6);

        self::assertSame(
            '{"body":"body text","status":418}',
            $serializer->serializeBody()
        );
    }

    public function testExplicitHeaderTakesPrecedenceOverPrefixHeader(): void
    {
        $schema = new Schema(
            id: 'smithy.test#PrefixHeaderRequest',
            type: ShapeType::Structure,
            members: [
                new Schema(
                    id: 'smithy.test#PrefixHeaderRequest$header',
                    type: ShapeType::String_,
                    memberName: 'header',
                    memberIndex: 0,
                    traits: [Schema::T_HTTP_HEADER => 'X-Test']
                ),
                new Schema(
                    id: 'smithy.test#PrefixHeaderRequest$headers',
                    type: ShapeType::Map,
                    memberName: 'headers',
                    memberIndex: 1,
                    mapKey: new Schema(
                        id: 'smithy.api#String',
                        type: ShapeType::String_
                    ),
                    mapValue: new Schema(
                        id: 'smithy.api#String',
                        type: ShapeType::String_
                    ),
                    traits: [Schema::T_HTTP_PREFIX_HEADERS => '']
                )
            ]
        );
        $members = $schema->getMembersByIndex();
        $bindingInfo = $schema->getExtension(
            HttpStructBindingExtensionProvider::key()
        );
        $serializer = new HttpBindingSerializer(new JsonCodec(), $bindingInfo);

        $serializer->serializeString($members[0], 'explicit', 0);
        $serializer->serializeMap(
            $members[1],
            ['X-Test' => 'prefix', 'X-Other' => 'other'],
            1
        );

        self::assertSame(
            [
                'x-test' => ['x-test', ['explicit']],
                'x-other' => ['X-Other', ['other']]
            ],
            $serializer->serializeHeaders()
        );
    }

}
