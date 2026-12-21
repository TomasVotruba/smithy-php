<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Protocol\Aws;

use Smithy\Codec\Xml\XmlCodec;
use Smithy\Codec\Xml\XmlCodecSettings;
use Smithy\Core\Serde\TimestampFormat;
use Smithy\Core\Shape\ServiceInterface;
use Smithy\Protocol\AbstractHttpBindingClientProtocol;
use Smithy\Protocol\ProtocolSettings;

/**
 * Implement the AWS Rest XML protocol.
 */
final class RestXmlClientProtocol extends AbstractHttpBindingClientProtocol
{
    public const ID = 'aws.protocols#restXml';

    protected static string $defaultContentType = 'application/xml';

    protected static bool $serializeUnsetStructurePayload = false;

    /**
     * Create a REST XML protocol for `$service`.
     *
     * The service `smithy.api#xmlNamespace` trait, when present, sets the
     * default XML namespace.
     */
    public function __construct(
        ServiceInterface $service,
        ProtocolSettings $settings = new ProtocolSettings()
    )
    {
        $namespace = $service->getSchema()
            ->getTraitById('smithy.api#xmlNamespace');
        $uri = \is_array($namespace) ? ($namespace['uri'] ?? null) : null;
        $codec = new XmlCodec(
            new XmlCodecSettings(
                defaultTimestampFormat: TimestampFormat::DateTime,
                defaultXmlNamespace: \is_string($uri) ? $uri : null
            )
        );

        parent::__construct(
            $codec,
            new RestXmlErrorDeserializer($codec),
            $settings
        );
    }

    public function getId(): string
    {
        return self::ID;
    }
}
