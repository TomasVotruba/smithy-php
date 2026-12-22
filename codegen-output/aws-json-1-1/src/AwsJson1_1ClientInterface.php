<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\ProtocolTests\AwsJson1_1;

use Smithy\Client\ClientInterface;
use Smithy\Client\RequestOverrideConfig;
use Smithy\Core\Unit;
use Smithy\ProtocolTests\AwsJson1_1\Exception\AwsJson1_1Exception;
use Smithy\ProtocolTests\AwsJson1_1\Exception\ComplexErrorException;
use Smithy\ProtocolTests\AwsJson1_1\Exception\ErrorWithMembersException;
use Smithy\ProtocolTests\AwsJson1_1\Exception\ErrorWithoutMembersException;
use Smithy\ProtocolTests\AwsJson1_1\Exception\FooErrorException;
use Smithy\ProtocolTests\AwsJson1_1\Exception\InvalidGreetingException;
use Smithy\ProtocolTests\AwsJson1_1\Input\ContentTypeParametersInput;
use Smithy\ProtocolTests\AwsJson1_1\Input\HostLabelInput;
use Smithy\ProtocolTests\AwsJson1_1\Input\OperationWithOptionalInputOutputInput;
use Smithy\ProtocolTests\AwsJson1_1\Input\PutWithContentEncodingInput;
use Smithy\ProtocolTests\AwsJson1_1\Output\ContentTypeParametersOutput;
use Smithy\ProtocolTests\AwsJson1_1\Output\DatetimeOffsetsOutput;
use Smithy\ProtocolTests\AwsJson1_1\Output\FractionalSecondsOutput;
use Smithy\ProtocolTests\AwsJson1_1\Output\GreetingWithErrorsOutput;
use Smithy\ProtocolTests\AwsJson1_1\Output\OperationWithOptionalInputOutputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\JsonEnumsInputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\JsonIntEnumsInputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\KitchenSink;
use Smithy\ProtocolTests\AwsJson1_1\Shape\NullOperationInputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\PutAndGetInlineDocumentsInputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\SimpleScalarPropertiesInputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\SparseNullsOperationInputOutput;
use Smithy\ProtocolTests\AwsJson1_1\Shape\UnionInputOutput;

/**
 * Public contract for the AwsJson1_1 service client.
 */
interface AwsJson1_1ClientInterface extends ClientInterface
{
    /**
     * The example tests how servers must support requests containing a `Content-Type` header with parameters.
     *
     * @throws AwsJson1_1Exception
     */
    public function contentTypeParameters(
        ?ContentTypeParametersInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): ContentTypeParametersOutput;

    /**
     * @throws AwsJson1_1Exception
     */
    public function datetimeOffsets(
        ?Unit $input = null,
        ?RequestOverrideConfig $overrides = null
    ): DatetimeOffsetsOutput;

    /**
     * @throws AwsJson1_1Exception
     */
    public function emptyOperation(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * @throws AwsJson1_1Exception
     */
    public function endpointOperation(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * @throws AwsJson1_1Exception
     */
    public function endpointWithHostLabelOperation(
        HostLabelInput $input,
        ?RequestOverrideConfig $overrides = null
    ): Unit;

    /**
     * @throws AwsJson1_1Exception
     */
    public function fractionalSeconds(
        ?Unit $input = null,
        ?RequestOverrideConfig $overrides = null
    ): FractionalSecondsOutput;

    /**
     * This operation has three possible return values: 1. A successful response in the form of GreetingWithErrorsOutput 2.
     * An InvalidGreeting error. 3. A ComplexError error. Implementations must be able to successfully take a response and
     * properly deserialize successful and error responses.
     *
     * @throws ComplexErrorException
     * @throws FooErrorException
     * @throws InvalidGreetingException
     * @throws AwsJson1_1Exception
     */
    public function greetingWithErrors(
        ?Unit $input = null,
        ?RequestOverrideConfig $overrides = null
    ): GreetingWithErrorsOutput;

    /**
     * @throws AwsJson1_1Exception
     */
    public function hostWithPathOperation(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * This example serializes enums as top level properties, in lists, sets, and maps.
     *
     * @throws AwsJson1_1Exception
     */
    public function jsonEnums(
        ?JsonEnumsInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): JsonEnumsInputOutput;

    /**
     * This example serializes intEnums as top level properties, in lists, sets, and maps.
     *
     * @throws AwsJson1_1Exception
     */
    public function jsonIntEnums(
        ?JsonIntEnumsInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): JsonIntEnumsInputOutput;

    /**
     * This operation uses unions for inputs and outputs.
     *
     * @throws AwsJson1_1Exception
     */
    public function jsonUnions(
        ?UnionInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): UnionInputOutput;

    /**
     * @throws ErrorWithMembersException
     * @throws ErrorWithoutMembersException
     * @throws AwsJson1_1Exception
     */
    public function kitchenSinkOperation(
        ?KitchenSink $input = null,
        ?RequestOverrideConfig $overrides = null
    ): KitchenSink;

    /**
     * @throws AwsJson1_1Exception
     */
    public function nullOperation(
        ?NullOperationInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): NullOperationInputOutput;

    /**
     * @throws AwsJson1_1Exception
     */
    public function operationWithOptionalInputOutput(
        ?OperationWithOptionalInputOutputInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): OperationWithOptionalInputOutputOutput;

    /**
     * This example serializes an inline document as part of the payload.
     *
     * @throws AwsJson1_1Exception
     */
    public function putAndGetInlineDocuments(
        ?PutAndGetInlineDocumentsInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): PutAndGetInlineDocumentsInputOutput;

    /**
     * @throws AwsJson1_1Exception
     */
    public function putWithContentEncoding(
        ?PutWithContentEncodingInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): Unit;

    /**
     * @throws AwsJson1_1Exception
     */
    public function simpleScalarProperties(
        ?SimpleScalarPropertiesInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): SimpleScalarPropertiesInputOutput;

    /**
     * @throws AwsJson1_1Exception
     */
    public function sparseNullsOperation(
        ?SparseNullsOperationInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): SparseNullsOperationInputOutput;
}
