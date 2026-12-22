<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Dynamic\Utils;

use Smithy\Core\Endpoint\Endpoint;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\{
    OperationInterface,
    ServiceInterface
};
use Smithy\Core\Transport\{
    MessageExchangeInterface,
    TransportRequestInterface,
    TransportResponseInterface
};
use Smithy\Protocol\ClientProtocolInterface;
use Smithy\Protocol\RpcV2\RpcV2CborClientProtocol;

/**
 * Protocol with a custom ID that serializes like RPC v2 CBOR.
 */
final readonly class CustomServiceProtocolFixture implements ClientProtocolInterface
{
    public const ID = 'example.protocols#custom';

    private ClientProtocolInterface $delegate;

    public function __construct(public ServiceInterface $service)
    {
        $this->delegate = new RpcV2CborClientProtocol($service);
    }

    public function getId(): string
    {
        return self::ID;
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
        return $this->delegate->serializeRequest($operation, $input);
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
        return $this->delegate->deserializeResponse($operation, $response);
    }
}
