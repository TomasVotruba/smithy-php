<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Dynamic\Utils;

use Smithy\Core\Endpoint\Endpoint;
use Smithy\Core\Transport\{
    MessageExchangeInterface,
    TransportRequestInterface,
    TransportResponseInterface
};
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\OperationInterface;
use Smithy\Protocol\ClientProtocolInterface;
use Smithy\Protocol\RpcV2\RpcV2CborClientProtocol;
use Smithy\Tests\Client\Protocol\Utils\ProtocolServiceFixture;

final readonly class IdentifiedProtocolFixture implements ClientProtocolInterface
{
    public function __construct(
        private string $id,
        private ClientProtocolInterface $delegate =
            new RpcV2CborClientProtocol(new ProtocolServiceFixture([]))
    ) {}

    public function getId(): string
    {
        return $this->id;
    }

    public function getMessageExchange(): MessageExchangeInterface
    {
        return $this->delegate->getMessageExchange();
    }

    public function serializeRequest(
        OperationInterface $operation,
        SerializableStructInterface $input
    ): TransportRequestInterface
    {
        return $this->delegate->serializeRequest(
            $operation,
            $input
        );
    }

    public function setServiceEndpoint(
        TransportRequestInterface $request,
        Endpoint $endpoint
    ): TransportRequestInterface
    {
        return $this->delegate->setServiceEndpoint($request, $endpoint);
    }

    public function deserializeResponse(
        OperationInterface $operation,
        TransportResponseInterface $response
    ): SerializableStructInterface
    {
        return $this->delegate->deserializeResponse(
            $operation,
            $response
        );
    }
}
