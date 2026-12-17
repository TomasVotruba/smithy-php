<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Client\Endpoint\Bytecode\Bytecode;
use Smithy\Client\Endpoint\Bytecode\Evaluator;
use Smithy\Client\Endpoint\Bytecode\Opcodes;
use Smithy\Client\Endpoint\Bytecode\RulesEvaluationException;
use Smithy\Client\Endpoint\Bytecode\StdFunctions;
use Smithy\Tests\Fuzz\Harness\Target;

require __DIR__ . '/../../../vendor/autoload.php';

// Endpoint bytecode comes from the code generator, so the evaluator does not
// bounds-check its operand stack. This target therefore builds well-formed
// programs: each input byte pair picks an instruction, and operand and stack
// depth are kept in range. The programs mix every value type the standard
// instructions accept. The evaluator must return an endpoint or throw
// RulesEvaluationException, and must not raise a PHP error.
//
// Input: region selector, fips selector, condition type, then the program
// bytes. Condition programs start at offset 0; the result program is
// appended after them.
$constants = [
    'https://example.test',
    'us-east-1',
    '',
    'a.b.c',
    0,
    1,
    -1,
    true,
    false,
    null,
    ['k' => 'v', 'list' => ['x', 'y']],
    'k',
    'list',
    "caf\u{e9}",
    'https://[::1]:8443/path/',
];
$stringConstants = [0, 1, 2, 3, 11, 12, 13, 14];
$registers = [
    [
        'name' => 'Region',
        'builtIn' => null,
        'default' => 'us-east-1',
        'required' => false,
        'type' => 'string',
    ],
    [
        'name' => 'UseFips',
        'builtIn' => null,
        'default' => false,
        'required' => false,
        'type' => 'boolean',
    ],
    [
        'name' => 'Bucket',
        'builtIn' => null,
        'default' => null,
        'required' => false,
        'type' => 'string',
    ],
];

/**
 * @param list<int> $stringConstants
 *
 * @return list<int>
 */
function buildProgram(string $bytes, int $constantCount, array $stringConstants): array
{
    $code = [];
    $depth = 0;
    $length = strlen($bytes);
    for ($i = 0; $i + 1 < $length && count($code) < 200; $i += 2) {
        $choice = ord($bytes[$i]) % 21;
        $arg = ord($bytes[$i + 1]);
        switch ($choice) {
            case 0:
                array_push($code, Opcodes::LOAD_CONST, $arg % $constantCount);
                ++$depth;
                break;
            case 1:
                array_push(
                    $code,
                    Opcodes::LOAD_CONST,
                    $stringConstants[$arg % count($stringConstants)]
                );
                ++$depth;
                break;
            case 2:
                array_push($code, Opcodes::LOAD_REGISTER, $arg % 3);
                ++$depth;
                break;
            case 3:
                $tests = [
                    Opcodes::TEST_REGISTER_ISSET,
                    Opcodes::TEST_REGISTER_NOT_SET,
                    Opcodes::TEST_REGISTER_IS_TRUE,
                    Opcodes::TEST_REGISTER_IS_FALSE,
                ];
                array_push($code, $tests[$arg % 4], ($arg >> 2) % 3);
                ++$depth;
                break;
            case 4:
                if ($depth >= 1) {
                    $unary = [
                        Opcodes::NOT,
                        Opcodes::ISSET,
                        Opcodes::IS_TRUE,
                        Opcodes::PARSE_URL,
                        Opcodes::URI_ENCODE,
                        Opcodes::LIST1,
                    ];
                    $code[] = $unary[$arg % count($unary)];
                }

                break;
            case 5:
                if ($depth >= 2) {
                    $binary = [
                        Opcodes::EQUALS,
                        Opcodes::STRING_EQUALS,
                        Opcodes::BOOLEAN_EQUALS,
                        Opcodes::IS_VALID_HOST_LABEL,
                        Opcodes::LIST2,
                    ];
                    $code[] = $binary[$arg % count($binary)];
                    --$depth;
                }

                break;
            case 6:
                if ($depth >= 1) {
                    array_push(
                        $code,
                        Opcodes::SUBSTRING,
                        $arg % 8,
                        ($arg >> 3) % 16,
                        ($arg >> 6) & 3
                    );
                }

                break;
            case 7:
                if ($depth >= 3) {
                    $code[] = Opcodes::SPLIT;
                    $depth -= 2;
                }

                break;
            case 8:
                if ($depth >= 1) {
                    array_push($code, Opcodes::SET_REGISTER, $arg % 3);
                }

                break;
            case 9:
                $code[] = $arg % 2 === 0 ? Opcodes::LIST0 : Opcodes::MAP0;
                ++$depth;
                break;
            case 10:
                if ($depth >= 1) {
                    array_push(
                        $code,
                        Opcodes::GET_PROPERTY,
                        0,
                        $stringConstants[$arg % count($stringConstants)]
                    );
                }

                break;
            case 11:
                if ($depth >= 1) {
                    array_push($code, Opcodes::GET_INDEX, $arg % 4);
                }

                break;
            case 12:
                if ($depth >= 1) {
                    array_push($code, Opcodes::GET_NEGATIVE_INDEX, ($arg % 3) + 1);
                }

                break;
            case 13:
                array_push(
                    $code,
                    Opcodes::GET_PROPERTY_REG,
                    $arg % 3,
                    0,
                    $stringConstants[($arg >> 2) % count($stringConstants)]
                );
                ++$depth;
                break;
            case 14:
                array_push(
                    $code,
                    Opcodes::STRING_EQUALS_REG_CONST,
                    $arg % 3,
                    0,
                    $stringConstants[($arg >> 2) % count($stringConstants)]
                );
                ++$depth;
                break;
            default:
                array_push(
                    $code,
                    Opcodes::SUBSTRING_EQ,
                    $arg % 3,
                    $arg % 4,
                    ($arg >> 2) % 16,
                    ($arg >> 6) & 3,
                    0,
                    $stringConstants[($arg >> 1) % count($stringConstants)]
                );
                ++$depth;
        }
    }

    if ($depth === 0) {
        array_push($code, Opcodes::LOAD_CONST, 9);
    }

    return $code;
}

Target::register(
    get_defined_vars(),
    static function (string $input) use ($constants, $stringConstants, $registers): void {
        if (strlen($input) < 3) {
            return;
        }

        $body = buildProgram(
            substr($input, 3),
            count($constants),
            $stringConstants
        );
        $code = [...$body, Opcodes::RETURN_VALUE];
        $resultStart = count($code);
        array_push(
            $code,
            Opcodes::LOAD_CONST,
            0,
            Opcodes::RETURN_ENDPOINT,
            0
        );

        $conditionTypes = [
            Opcodes::COND_ISSET,
            Opcodes::COND_IS_TRUE,
            Opcodes::COND_IS_FALSE,
            Opcodes::COND_NOT_SET,
            0,
            0,
        ];
        $conditionType = $conditionTypes[ord($input[2]) % count($conditionTypes)];
        $bytecode = new Bytecode(
            code: $code,
            constants: $constants,
            functions: array_values(StdFunctions::all()),
            registers: $registers,
            inputRegisterMap: ['Region' => 0, 'UseFips' => 1, 'Bucket' => 2],
            // Slot 0 is the terminal placeholder; node 2 tests one condition.
            bddNodes: [0, 0, 0, 0, Bytecode::RESULT_OFFSET + 1, -1],
            bddRoot: 2,
            conditionOffsets: [0],
            resultOffsets: [0, $resultStart],
            conditionTypes: [$conditionType],
            conditionOperands: [ord($input[2]) % 3]
        );

        $regions = ['us-east-1', '', 'a.b', "x\0y", 5];
        $fips = [null, true, false, 'yes'];
        $params = [
            'Region' => $regions[ord($input[0]) % count($regions)],
            'UseFips' => $fips[ord($input[1]) % count($fips)],
        ];

        (new Evaluator($bytecode))->evaluate($params);
    },
    [RulesEvaluationException::class, InvalidArgumentException::class],
    maxLen: 128
);
