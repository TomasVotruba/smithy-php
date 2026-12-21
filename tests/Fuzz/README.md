# Fuzz testing

Coverage-guided fuzz targets for smithy-php, run with
[nikic/php-fuzzer](https://github.com/nikic/PHP-Fuzzer), a development
dependency. The `tests/Fuzz/` directory is excluded from release archives
(`export-ignore`) and lives outside `src/`, so no split package contains it.

Each target feeds mutated bytes to one part of the runtime. An input fails when
the code throws an exception outside the target's documented list, raises a PHP
warning or notice, runs longer than five seconds, runs out of memory, or
breaks a check the target makes. Differential targets compare two code paths on
the same input.

## Run

```shell
composer fuzz                                   # every target, 60 seconds each
composer fuzz -- sigv4-signing                  # one target
composer fuzz -- cbor-deserializer --max-duration=10m
php tests/Fuzz/run.php --list                   # target names
```

`--max-duration` takes seconds or a number with an `s`, `m` or `h` suffix and
applies to each target. The runner copies the seeds from `tests/Fuzz/corpus/<target>`
into `build/fuzz/<target>/corpus`, which grows while the fuzzer runs. Crash
inputs are written to `build/fuzz/<target>/crashes`, and the exit status is 1
when any target crashed. Replay one input with:

```shell
vendor/bin/php-fuzzer run-single tests/Fuzz/targets/<target>.php <input-file>
```

## Layout

| Path | Content |
| --- | --- |
| `tests/Fuzz/targets/<target>.php` | One target file per target. |
| `tests/Fuzz/Harness/` | Shared classes, one per file, and their tests. `Target` registers a target, `ProtocolModel` selects response shapes from a conformance model, `ClientPair` compares a generated and a runtime-loaded client. |
| `tests/Fuzz/corpus/<target>/` | Committed seed inputs. |
| `tests/Fuzz/crashes/<target>/` | Inputs that once crashed a target. |
| `tests/Fuzz/dict/<target>.dict` | Dictionary of tokens for the fuzzer. |
| `tests/Fuzz/seed.php` | Rebuilds the seeds from the conformance models and the AWS signature version 4 test suite cases. |

`TargetTest` replays every committed seed and crash input through its target as
part of `composer test`.

## Targets

| Target | Checks |
| --- | --- |
| `cbor-deserializer` | CBOR bytes for a selected response shape throw only `CodecException`. |
| `json-deserializer` | The deserializer accepts a payload exactly when `json_decode` does. Bad input throws `CodecException`. |
| `xml-deserializer` | The codec accepts a document exactly when ext-dom parses it. Bad input throws `CodecException`. |
| `number-timestamp-codecs` | Epoch, date-time and http-date parsing agrees with `DateTimeImmutable` on canonical input. Big number constructors, CBOR bignum conversion against gmp, and timestamp format and parse round trips. |
| `dynamic-vs-generated-client` | A generated and a runtime-loaded restJson1 client reach the same output or error for the same response bytes. |
| `sigv4-signing` | Signing is deterministic, ignores header order, and produces a well-formed `Authorization` header. |
| `endpoint-bytecode` | Generated well-formed endpoint programs return an endpoint or throw `RulesEvaluationException`. |
| `endpoint-functions` | `substring`, `isValidHostLabel`, `parseURL`, `split` and `uriEncode` agree with reference checks. |
| `aws-chunked-stream` | The aws-chunked encoder agrees with an independent decoder, its `length()` and piecewise reads. |
| `http-response-headers` | Header lines fed to the response parser give lowercase names and valid header values. |

The endpoint bytecode comes from the code generator, so the evaluator does not
bounds-check its operand stack. The `endpoint-bytecode` target builds
well-formed programs for that reason. The `parseArn` endpoint function belongs
to the AWS endpoint library. Chunked response bodies are decoded by curl, so
they have no target here.

## CI

`.github/workflows/fuzz-testing.yml` runs every target nightly at 02:00 UTC and
on manual dispatch. One job per target restores and saves its corpus through
the Actions cache, runs for the time budget (20 minutes on the schedule, 30
minutes by default on dispatch), and uploads crash inputs when it fails.
