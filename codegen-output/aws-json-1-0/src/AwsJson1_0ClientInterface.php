<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\ProtocolTests\AwsJson1_0;

use Smithy\Client\ClientInterface;
use Smithy\Client\RequestOverrideConfig;
use Smithy\Core\Unit;
use Smithy\ProtocolTests\AwsJson1_0\Exception\AwsJson1_0Exception;
use Smithy\ProtocolTests\AwsJson1_0\Exception\ComplexErrorException;
use Smithy\ProtocolTests\AwsJson1_0\Exception\FooErrorException;
use Smithy\ProtocolTests\AwsJson1_0\Exception\InvalidGreetingException;
use Smithy\ProtocolTests\AwsJson1_0\Input\ContentTypeParametersInput;
use Smithy\ProtocolTests\AwsJson1_0\Input\EmptyInputAndEmptyOutputInput;
use Smithy\ProtocolTests\AwsJson1_0\Input\EndpointWithHostLabelOperationInput;
use Smithy\ProtocolTests\AwsJson1_0\Input\GreetingWithErrorsInput;
use Smithy\ProtocolTests\AwsJson1_0\Input\JsonUnionsInput;
use Smithy\ProtocolTests\AwsJson1_0\Input\PutWithContentEncodingInput;
use Smithy\ProtocolTests\AwsJson1_0\Input\SimpleScalarPropertiesInput;
use Smithy\ProtocolTests\AwsJson1_0\Output\ContentTypeParametersOutput;
use Smithy\ProtocolTests\AwsJson1_0\Output\EmptyInputAndEmptyOutputOutput;
use Smithy\ProtocolTests\AwsJson1_0\Output\GreetingWithErrorsOutput;
use Smithy\ProtocolTests\AwsJson1_0\Output\JsonUnionsOutput;
use Smithy\ProtocolTests\AwsJson1_0\Output\NoInputAndOutputOutput;
use Smithy\ProtocolTests\AwsJson1_0\Output\SimpleScalarPropertiesOutput;

/**
 * Public contract for the AwsJson1_0 service client.
 */
interface AwsJson1_0ClientInterface extends ClientInterface
{
    /**
     * The example tests how servers must support requests containing a `Content-Type` header with parameters.
     *
     * @throws AwsJson1_0Exception
     */
    public function contentTypeParameters(
        ?ContentTypeParametersInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): ContentTypeParametersOutput;

    /**
     * The example tests how requests and responses are serialized when there's no request or response payload because the
     * operation has an empty input and empty output structure that reuses the same shape. While this should be rare, code
     * generators must support this.
     *
     * @throws AwsJson1_0Exception
     */
    public function emptyInputAndEmptyOutput(
        ?EmptyInputAndEmptyOutputInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): EmptyInputAndEmptyOutputOutput;

    /**
     * @throws AwsJson1_0Exception
     */
    public function endpointOperation(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * @throws AwsJson1_0Exception
     */
    public function endpointWithHostLabelOperation(
        EndpointWithHostLabelOperationInput $input,
        ?RequestOverrideConfig $overrides = null
    ): Unit;

    /**
     * This operation has three possible return values: 1. A successful response in the form of GreetingWithErrorsOutput 2.
     * An InvalidGreeting error. 3. A ComplexError error. Implementations must be able to successfully take a response and
     * properly deserialize successful and error responses.
     *
     * @throws ComplexErrorException
     * @throws FooErrorException
     * @throws InvalidGreetingException
     * @throws AwsJson1_0Exception
     */
    public function greetingWithErrors(
        ?GreetingWithErrorsInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): GreetingWithErrorsOutput;

    /**
     * @throws AwsJson1_0Exception
     */
    public function hostWithPathOperation(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * This operation uses unions for inputs and outputs.
     *
     * @throws AwsJson1_0Exception
     */
    public function jsonUnions(
        ?JsonUnionsInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): JsonUnionsOutput;

    /**
     * The example tests how requests and responses are serialized when there's no request or response payload because the
     * operation has no input or output. While this should be rare, code generators must support this.
     *
     * @throws AwsJson1_0Exception
     */
    public function noInputAndNoOutput(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * The example tests how requests and responses are serialized when there's no request or response payload because the
     * operation has no input and the output is empty. While this should be rare, code generators must support this.
     *
     * @throws AwsJson1_0Exception
     */
    public function noInputAndOutput(
        ?Unit $input = null,
        ?RequestOverrideConfig $overrides = null
    ): NoInputAndOutputOutput;

    /**
     * @throws AwsJson1_0Exception
     */
    public function putWithContentEncoding(
        ?PutWithContentEncodingInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): Unit;

    /**
     * @throws AwsJson1_0Exception
     */
    public function queryIncompatibleOperation(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * @throws AwsJson1_0Exception
     */
    public function simpleScalarProperties(
        ?SimpleScalarPropertiesInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): SimpleScalarPropertiesOutput;
}
