<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\ProtocolTests\RpcV2Cbor;

use Smithy\Client\ClientInterface;
use Smithy\Client\RequestOverrideConfig;
use Smithy\Core\Unit;
use Smithy\ProtocolTests\RpcV2Cbor\Exception\ComplexErrorException;
use Smithy\ProtocolTests\RpcV2Cbor\Exception\InvalidGreetingException;
use Smithy\ProtocolTests\RpcV2Cbor\Exception\RpcV2CborException;
use Smithy\ProtocolTests\RpcV2Cbor\Exception\ValidationException;
use Smithy\ProtocolTests\RpcV2Cbor\Input\OperationWithDefaultsInput;
use Smithy\ProtocolTests\RpcV2Cbor\Output\Float16Output;
use Smithy\ProtocolTests\RpcV2Cbor\Output\FractionalSecondsOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Output\GreetingWithErrorsOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Output\OperationWithDefaultsOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\EmptyStructure;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\RecursiveShapesInputOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\RpcV2CborDenseMapsInputOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\RpcV2CborListInputOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\RpcV2CborSparseMapsInputOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\RpcV2CborUnionInputOutput;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\SimpleScalarStructure;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\SimpleStructure;
use Smithy\ProtocolTests\RpcV2Cbor\Shape\SparseNullsOperationInputOutput;

/**
 * Public contract for the RpcV2Cbor service client.
 */
interface RpcV2CborClientInterface extends ClientInterface
{
    /**
     * @throws RpcV2CborException
     */
    public function emptyInputOutput(
        ?EmptyStructure $input = null,
        ?RequestOverrideConfig $overrides = null
    ): EmptyStructure;

    /**
     * @throws RpcV2CborException
     */
    public function float16(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Float16Output;

    /**
     * @throws RpcV2CborException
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
     * @throws InvalidGreetingException
     * @throws RpcV2CborException
     */
    public function greetingWithErrors(
        ?Unit $input = null,
        ?RequestOverrideConfig $overrides = null
    ): GreetingWithErrorsOutput;

    /**
     * @throws RpcV2CborException
     */
    public function noInputOutput(?Unit $input = null, ?RequestOverrideConfig $overrides = null): Unit;

    /**
     * @throws ValidationException
     * @throws RpcV2CborException
     */
    public function operationWithDefaults(
        ?OperationWithDefaultsInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): OperationWithDefaultsOutput;

    /**
     * @throws RpcV2CborException
     */
    public function optionalInputOutput(
        ?SimpleStructure $input = null,
        ?RequestOverrideConfig $overrides = null
    ): SimpleStructure;

    /**
     * @throws RpcV2CborException
     */
    public function recursiveShapes(
        ?RecursiveShapesInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): RecursiveShapesInputOutput;

    /**
     * The example tests basic map serialization.
     *
     * @throws ValidationException
     * @throws RpcV2CborException
     */
    public function rpcV2CborDenseMaps(
        ?RpcV2CborDenseMapsInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): RpcV2CborDenseMapsInputOutput;

    /**
     * This test case serializes JSON lists for the following cases for both input and output: 1. Normal lists. 2. Normal
     * sets. 3. Lists of lists. 4. Lists of structures.
     *
     * @throws ValidationException
     * @throws RpcV2CborException
     */
    public function rpcV2CborLists(
        ?RpcV2CborListInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): RpcV2CborListInputOutput;

    /**
     * @throws ValidationException
     * @throws RpcV2CborException
     */
    public function rpcV2CborSparseMaps(
        ?RpcV2CborSparseMapsInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): RpcV2CborSparseMapsInputOutput;

    /**
     * This operation uses unions for inputs and outputs.
     *
     * @throws RpcV2CborException
     */
    public function rpcV2CborUnions(
        ?RpcV2CborUnionInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): RpcV2CborUnionInputOutput;

    /**
     * @throws RpcV2CborException
     */
    public function simpleScalarProperties(
        ?SimpleScalarStructure $input = null,
        ?RequestOverrideConfig $overrides = null
    ): SimpleScalarStructure;

    /**
     * @throws RpcV2CborException
     */
    public function sparseNullsOperation(
        ?SparseNullsOperationInputOutput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): SparseNullsOperationInputOutput;
}
