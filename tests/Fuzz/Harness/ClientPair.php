<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Fuzz\Harness;

use Smithy\Auth\NoAuthScheme;
use Smithy\Client\Auth\StaticAuthSchemeResolver;
use Smithy\Client\ClientInterface;
use Smithy\Client\Dynamic\DynamicClient;
use Smithy\Client\Dynamic\DynamicOperation;
use Smithy\Client\Endpoint\StaticEndpointResolver;
use Smithy\Client\Retry\NoRetryStrategy;
use Smithy\Codec\Exception\CodecException;
use Smithy\Core\Endpoint\Endpoint;
use Smithy\Core\Exception\ApiException;
use Smithy\Core\Model\SmithyModel;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\Exception\InvalidShapeValueException;
use Smithy\Core\Shape\OperationInterface;
use Smithy\Core\Shape\Utils\ArrayShapeSerializer;
use Smithy\Http\Client\HttpClientTransport;
use Smithy\Http\Message\Response;
use Smithy\Protocol\Aws\AwsErrorInterface;
use Smithy\Protocol\Aws\RestJsonClientProtocol;
use Smithy\ProtocolTests\RestJson\{
    RestJsonClient,
    RestJsonClientConfig,
    RestJsonService
};
use Smithy\Tests\Utils\Http\MockHttpClient;

/**
 * Sends the same response bytes to a generated and a runtime-loaded client.
 *
 * Both clients target the restJson1 conformance service. An input is one
 * operation selector byte, one status selector byte, then the response body.
 */
final class ClientPair
{
    private const STATUSES = [200, 400, 404, 500];

    private readonly MockHttpClient $generatedHttp;

    private readonly MockHttpClient $dynamicHttp;

    private readonly RestJsonClient $generated;

    private readonly DynamicClient $dynamic;

    private readonly SmithyModel $model;

    /** @var list<string> Names of operations both clients can run. */
    private array $operations = [];

    public function __construct()
    {
        $this->model = SmithyModel::fromFile(
            __DIR__ . '/../../../tools/codegen-output/models/rest-json.json'
        );
        $this->generatedHttp = new MockHttpClient();
        $this->dynamicHttp = new MockHttpClient();
        $this->generated = new RestJsonClient(
            new RestJsonClientConfig(
                transport: new HttpClientTransport($this->generatedHttp),
                endpointResolver: new StaticEndpointResolver(
                    new Endpoint('https://example.com')
                ),
                protocol: RestJsonClientProtocol::class,
                supportedAuthSchemes: [NoAuthScheme::instance()],
                retryStrategy: NoRetryStrategy::instance(),
                authSchemeResolver: StaticAuthSchemeResolver::noAuth()
            )
        );
        $this->dynamic = DynamicClient::create(
            model: $this->model,
            protocols: [
                RestJsonClientProtocol::ID => RestJsonClientProtocol::class
            ],
            protocolPreference: [RestJsonClientProtocol::ID],
            httpClient: $this->dynamicHttp,
            endpoint: 'https://example.com',
            supportedAuthSchemes: [NoAuthScheme::instance()],
            retryStrategy: NoRetryStrategy::instance(),
            authSchemeResolver: StaticAuthSchemeResolver::noAuth()
        );

        $service = RestJsonService::instance();
        foreach ($service->getOperations() as $operation) {
            if ($operation->getInputStreamMember() === null
                && $operation->getOutputStreamMember() === null
            ) {
                $this->operations[] = $operation->getName();
            }
        }

        sort($this->operations);
    }

    /**
     * Return the operation names a selector byte chooses from.
     *
     * @return list<string>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    /**
     * Build seeds from the model's response conformance tests.
     *
     * @return iterable<string, string> Test ID to input.
     */
    public function seeds(): iterable
    {
        $operationIds = [];
        foreach ($this->model->getServiceIds() as $serviceId) {
            foreach ($this->model->getServiceOperationIds($serviceId) as $id) {
                $operationIds[SmithyModel::getShapeName($id)] = $id;
            }
        }

        foreach ($this->operations as $index => $name) {
            $tests = $this->model->getTraits($operationIds[$name])[
                'smithy.test#httpResponseTests'
            ] ?? [];
            foreach (is_array($tests) ? $tests : [] as $test) {
                if (!is_array($test)
                    || !is_string($test['body'] ?? null)
                    || !isset($test['id'])
                ) {
                    continue;
                }

                $status = array_search(
                    $test['code'] ?? 200,
                    self::STATUSES,
                    true
                );
                if ($status === false) {
                    continue;
                }

                yield (string) $test['id'] => chr($index % 256)
                    . chr($status)
                    . $test['body'];
            }
        }
    }

    /**
     * Run one input through both clients and compare the outcomes.
     *
     * @throws \AssertionError When the clients disagree.
     */
    public function compare(string $input): void
    {
        if (strlen($input) < 2 || $this->operations === []) {
            return;
        }

        $name = $this->operations[ord($input[0]) % count($this->operations)];
        $status = self::STATUSES[ord($input[1]) % count(self::STATUSES)];
        $body = substr($input, 2);

        $generatedOperation = RestJsonService::instance()
            ->getOperation($name);
        $dynamicOperation = $this->dynamic->getOperation($name);
        if ($generatedOperation === null
            || !$dynamicOperation instanceof DynamicOperation
        ) {
            throw new \LogicException("Operation {$name} is not available.");
        }

        try {
            $dynamicInput = $dynamicOperation->createInputFromValue([]);
        } catch (InvalidShapeValueException) {
            // The operation needs input members; an empty request is not
            // a valid starting point for this comparison.
            return;
        }

        $generated = $this->run(
            $this->generated,
            $this->generatedHttp,
            $generatedOperation->createInput([]),
            $generatedOperation,
            $status,
            $body
        );
        $dynamic = $this->run(
            $this->dynamic,
            $this->dynamicHttp,
            $dynamicInput,
            $dynamicOperation,
            $status,
            $body
        );

        if ($generated != $dynamic) {
            throw new \AssertionError(
                "{$name} ({$status}) differs: generated "
                    . json_encode($generated, JSON_PARTIAL_OUTPUT_ON_ERROR)
                    . ' dynamic '
                    . json_encode($dynamic, JSON_PARTIAL_OUTPUT_ON_ERROR)
            );
        }
    }

    /**
     * @return array<string, mixed> The reduced output, or an error summary.
     */
    private function run(
        ClientInterface $client,
        MockHttpClient $http,
        SerializableStructInterface $input,
        OperationInterface $operation,
        int $status,
        string $body
    ): array
    {
        $http->reset()->queueResponse(
            new Response(
                $status,
                [
                    'Content-Type' => 'application/json',
                    'Content-Length' => (string) strlen($body)
                ],
                $body
            )
        );

        try {
            $output = $client->executeOperation($operation, $input);
        } catch (CodecException $e) {
            return ['codec_error' => $e::class];
        } catch (ApiException $e) {
            return [
                'error' => $e instanceof AwsErrorInterface
                    ? $e->getAwsErrorCode()
                    : null,
                'status' => $status,
            ];
        }

        $normalized = OutputNormalizer::normalize(
            ArrayShapeSerializer::toArray($output)
        );

        return is_array($normalized) ? $normalized : ['value' => $normalized];
    }
}
