# Benchmarks

This directory contains repeatable performance benchmarks for smithy-php.
The suites measure request serialization and response deserialization for
RPC v2 CBOR, RPC v2 JSON, AWS JSON 1.0, AWS JSON 1.1, AWS Query, EC2 Query,
REST JSON, and REST XML, plus RPC v2 CBOR generated-client pipeline execution
without network I/O. Serde cases use the shared Smithy Java
workload and result schema.

## Requirements

- PHP 8.2 or later
- Composer dependencies installed with `composer install`
- GNU Make for the convenience targets below

The serde suite uses one slim model per protocol under `serde/model/`
(`rpcv2-cbor.json`, `rpcv2-json.json`, `aws-json-1-0.json`,
`aws-json-1-1.json`, `aws-query.json`, `ec2-query.json`, `rest-json.json`,
and `rest-xml.json`). Each model carries the operations that smithy-java's
serde benchmarks run for that protocol, with the same case names, parameters,
and payloads. Generated PHP is written under `build/benchmarks/` and is not
committed.

| Protocol | Operations |
| --- | --- |
| RPC v2 CBOR | `WideTypes`, DynamoDB `PutItem` and `GetItem` |
| AWS JSON 1.0 | `WideTypes`, DynamoDB `PutItem` and `GetItem`, `Healthcheck` |
| AWS Query | `WideTypes`, CloudWatch `PutMetricData` and `GetMetricData` |
| REST JSON, REST XML | `WideTypes`, S3 `PutObject`, `GetObject` and `CopyObject` |

smithy-java defines no benchmark cases for RPC v2 JSON, AWS JSON 1.1, or EC2
Query. The RPC v2 JSON model mirrors the RPC v2 CBOR case list and parameters,
with protocol-specific JSON response bodies, and the AWS JSON 1.1 model
mirrors AWS JSON 1.0. EC2 Query has no map support, so its model contains only
the `WideTypes` cases with the map members removed. The AWS protocol models
carry the expected method, path, query, headers, and body for each request.
The JSON protocols encode arbitrary-precision response numbers as strings, as
the RPC v2 JSON fixtures do. The `awsQuery_GetMetricDataResponse_OutOfOrder`
fixture lists its expected `Values` and `Timestamps` in the order the response
body encodes them, which differs from the smithy-java `params`.

## Usage

Generate the static benchmark shapes:

```shell
make benchmark-generate
```

Run all benchmarks:

```shell
make benchmark
```

Run only the serde benchmark:

```shell
make benchmark-serde
```

Run only one protocol:

```shell
php benchmarks/serde/run.php --protocol=rpcv2-cbor
php benchmarks/serde/run.php --protocol=rpcv2-json
php benchmarks/serde/run.php --protocol=aws-json-1-0
php benchmarks/serde/run.php --protocol=aws-json-1-1
php benchmarks/serde/run.php --protocol=aws-query
php benchmarks/serde/run.php --protocol=ec2-query
php benchmarks/serde/run.php --protocol=rest-json
php benchmarks/serde/run.php --protocol=rest-xml
```

Run only the generated-client pipeline benchmark:

```shell
make benchmark-client
```

Run the benchmark and replace the current results section in this file:

```shell
make benchmark-update-results
```

Remove generated benchmark files and raw results:

```shell
make benchmark-clean
```

The Make targets enable CLI OPcache and the tracing JIT with a 128 MiB
buffer. Override `BENCHMARK_PHP` to use different runtime flags.

The scripts can also be invoked directly on systems without Make:

```shell
php benchmarks/serde/generate.php
php -d opcache.enable_cli=1 -d opcache.jit=tracing \
    -d opcache.jit_buffer_size=128M benchmarks/serde/run.php
php -d opcache.enable_cli=1 -d opcache.jit=tracing \
    -d opcache.jit_buffer_size=128M benchmarks/client/run.php
php benchmarks/serde/generate.php --clean
```

Use either runner's `--help` option for filtering and iteration controls.
Raw result files are written to `build/benchmarks/results/`. Set
`SMITHY_BENCHMARK_INSTANCE` to record a stable machine or instance label.

## Methodology

- Inputs, operation metadata, protocol objects, and response fixtures are
  prepared before timing.
- Client pipeline cases invoke a generated client with a reusable in-memory
  HTTP response. They include endpoint resolution, anonymous auth selection,
  serialization, deserialization, transport dispatch, and optional interceptor
  dispatch, but do not include signing, retries, socket I/O, or TLS.
- The `bare` client case disables all plugins and measures the
  interceptor-free pipeline. The `builtin` case keeps the built-in plugins
  a default client installs. The `interceptor` case enables only the
  pass-through benchmark interceptor.
- Runtime code generation is not enabled.
- Each case receives a smoke validation before measurement. Serialization
  checks request metadata and decodes the emitted payload back into the input
  shape. AWS protocol serialization checks the method, path, query, headers,
  and body against the fixture instead, because HTTP bindings move members out
  of the body. Deserialization checks the output type and compares values when the
  fixture supplies expected parameters. These checks do not replace the
  protocol conformance suite.
- Warmup calls execute before samples are collected.
- Latencies are recorded in nanoseconds, and throughput is normalized using
  process CPU time when `getrusage()` is available.
- Raw serde results use the shared `metadata` and `serde_benchmarks` schema
  used by smithy-java. PHP, OPcache, JIT, OS, processor, revision, and runner
  settings are captured with each run.
- Results are descriptive only; the suite does not enforce performance
  thresholds in CI.

## Current results

<!-- benchmark-results:start -->
### Serde

Recorded: 2026-12-21T15:35:36+00:00

- Revision: `c561de4`
- PHP: `8.5.14 (cli)`
- OS: `Linux 6.18.65-135.196.amzn2023.aarch64 aarch64`
- Instance: `AWS c8g.4xlarge (Graviton4)`
- OPcache: `enabled`
- JIT: `enabled`
- JIT setting: `tracing`
- JIT buffer: `128M`

| Direction | Case | n | Mean | p50 | p90 | p95 | p99 | Std dev | Ops/CPU s |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| serialize | `rpcv2Cbor_WideTypesRequest_S` | 5,000 | 13.322 µs | 13.258 µs | 13.425 µs | 13.474 µs | 13.625 µs | 3.077 µs | 74,395 |
| serialize | `rpcv2Cbor_WideTypesRequest_M` | 5,000 | 23.162 µs | 23.153 µs | 23.363 µs | 23.427 µs | 23.603 µs | 609 ns | 43,027 |
| serialize | `rpcv2Cbor_WideTypesRequest_L` | 5,000 | 43.986 µs | 44.019 µs | 44.672 µs | 44.781 µs | 47.963 µs | 976 ns | 22,692 |
| serialize | `rpcv2Cbor_PutItemRequest_Baseline` | 5,000 | 3.358 µs | 3.345 µs | 3.433 µs | 3.458 µs | 3.516 µs | 389 ns | 291,138 |
| serialize | `rpcv2Cbor_PutItemRequest_ShallowMap_S` | 5,000 | 6.170 µs | 6.157 µs | 6.283 µs | 6.319 µs | 6.380 µs | 263 ns | 160,082 |
| serialize | `rpcv2Cbor_PutItemRequest_ShallowMap_M` | 5,000 | 23.635 µs | 23.600 µs | 23.879 µs | 23.968 µs | 24.270 µs | 510 ns | 42,174 |
| serialize | `rpcv2Cbor_PutItemRequest_ShallowMap_L` | 5,000 | 67.035 µs | 66.948 µs | 67.507 µs | 67.710 µs | 71.125 µs | 834 ns | 14,901 |
| serialize | `rpcv2Cbor_PutItemRequest_Nested_M` | 5,000 | 6.556 µs | 6.536 µs | 6.681 µs | 6.724 µs | 6.810 µs | 536 ns | 149,943 |
| serialize | `rpcv2Cbor_PutItemRequest_Nested_L` | 5,000 | 20.415 µs | 20.388 µs | 20.691 µs | 20.774 µs | 20.996 µs | 465 ns | 48,799 |
| serialize | `rpcv2Cbor_PutItemRequest_MixedItem_S` | 5,000 | 8.621 µs | 8.605 µs | 8.759 µs | 8.801 µs | 8.904 µs | 410 ns | 114,980 |
| serialize | `rpcv2Cbor_PutItemRequest_MixedItem_M` | 5,000 | 26.708 µs | 26.668 µs | 26.981 µs | 27.079 µs | 27.481 µs | 503 ns | 37,335 |
| serialize | `rpcv2Cbor_PutItemRequest_MixedItem_L` | 5,000 | 74.895 µs | 74.798 µs | 75.382 µs | 75.622 µs | 78.801 µs | 903 ns | 13,338 |
| serialize | `rpcv2Cbor_PutItemRequest_BinaryData_S` | 5,000 | 3.898 µs | 3.888 µs | 3.982 µs | 4.010 µs | 4.066 µs | 404 ns | 251,636 |
| serialize | `rpcv2Cbor_PutItemRequest_BinaryData_M` | 5,000 | 8.313 µs | 8.294 µs | 8.449 µs | 8.492 µs | 8.592 µs | 421 ns | 119,192 |
| serialize | `rpcv2Cbor_PutItemRequest_BinaryData_L` | 5,000 | 22.927 µs | 23.039 µs | 23.289 µs | 23.363 µs | 23.606 µs | 642 ns | 43,470 |
| deserialize | `rpcv2Cbor_WideTypesResponse_S` | 5,000 | 12.772 µs | 12.642 µs | 12.833 µs | 12.896 µs | 13.326 µs | 2.042 µs | 77,816 |
| deserialize | `rpcv2Cbor_WideTypesResponse_M` | 5,000 | 21.451 µs | 21.409 µs | 21.651 µs | 21.730 µs | 21.970 µs | 513 ns | 46,448 |
| deserialize | `rpcv2Cbor_WideTypesResponse_L` | 5,000 | 39.927 µs | 39.851 µs | 40.212 µs | 40.336 µs | 44.110 µs | 716 ns | 24,997 |
| deserialize | `rpcv2Cbor_GetItemOutput_Baseline` | 5,000 | 1.618 µs | 1.592 µs | 1.662 µs | 1.683 µs | 1.731 µs | 724 ns | 590,179 |
| deserialize | `rpcv2Cbor_GetItemOutput_S` | 5,000 | 5.251 µs | 5.236 µs | 5.367 µs | 5.404 µs | 5.492 µs | 385 ns | 187,730 |
| deserialize | `rpcv2Cbor_GetItemOutput_M` | 5,000 | 16.973 µs | 16.943 µs | 17.171 µs | 17.242 µs | 17.411 µs | 452 ns | 58,652 |
| deserialize | `rpcv2Cbor_GetItemOutput_L` | 5,000 | 111.337 µs | 111.162 µs | 111.845 µs | 112.198 µs | 116.383 µs | 1.247 µs | 8,975 |
| deserialize | `rpcv2Cbor_GetItemOutputBinary_S` | 5,000 | 5.668 µs | 5.654 µs | 5.786 µs | 5.825 µs | 5.907 µs | 296 ns | 174,113 |
| deserialize | `rpcv2Cbor_GetItemOutputBinary_M` | 5,000 | 17.867 µs | 17.837 µs | 18.074 µs | 18.137 µs | 18.338 µs | 441 ns | 55,733 |
| deserialize | `rpcv2Cbor_GetItemOutputBinary_L` | 5,000 | 115.373 µs | 115.200 µs | 115.897 µs | 116.304 µs | 120.401 µs | 1.123 µs | 8,662 |
| deserialize | `rpcv2Cbor_GetItemOutput_OutOfOrder` | 5,000 | 19.512 µs | 19.474 µs | 19.724 µs | 19.808 µs | 20.042 µs | 536 ns | 51,051 |
| serialize | `rpcv2Json_WideTypesRequest_S` | 5,000 | 9.854 µs | 9.760 µs | 9.938 µs | 9.999 µs | 10.223 µs | 1.448 µs | 100,701 |
| serialize | `rpcv2Json_WideTypesRequest_M` | 5,000 | 15.784 µs | 15.751 µs | 15.969 µs | 16.037 µs | 16.241 µs | 474 ns | 63,048 |
| serialize | `rpcv2Json_WideTypesRequest_L` | 5,000 | 28.794 µs | 28.736 µs | 29.042 µs | 29.154 µs | 32.698 µs | 703 ns | 34,637 |
| serialize | `rpcv2Json_PutItemRequest_Baseline` | 5,000 | 3.735 µs | 3.708 µs | 3.819 µs | 3.854 µs | 3.939 µs | 663 ns | 262,398 |
| serialize | `rpcv2Json_PutItemRequest_ShallowMap_S` | 5,000 | 8.367 µs | 8.351 µs | 8.488 µs | 8.532 µs | 8.605 µs | 315 ns | 118,436 |
| serialize | `rpcv2Json_PutItemRequest_ShallowMap_M` | 5,000 | 39.626 µs | 39.549 µs | 39.842 µs | 39.943 µs | 43.823 µs | 713 ns | 25,187 |
| serialize | `rpcv2Json_PutItemRequest_ShallowMap_L` | 5,000 | 115.691 µs | 115.488 µs | 115.999 µs | 116.458 µs | 120.613 µs | 1.094 µs | 8,638 |
| serialize | `rpcv2Json_PutItemRequest_Nested_M` | 5,000 | 8.464 µs | 8.445 µs | 8.593 µs | 8.639 µs | 8.737 µs | 363 ns | 117,088 |
| serialize | `rpcv2Json_PutItemRequest_Nested_L` | 5,000 | 28.511 µs | 28.461 µs | 28.720 µs | 28.799 µs | 29.260 µs | 542 ns | 34,979 |
| serialize | `rpcv2Json_PutItemRequest_MixedItem_S` | 5,000 | 10.501 µs | 10.480 µs | 10.634 µs | 10.682 µs | 10.804 µs | 356 ns | 94,545 |
| serialize | `rpcv2Json_PutItemRequest_MixedItem_M` | 5,000 | 38.118 µs | 38.041 µs | 38.313 µs | 38.408 µs | 42.332 µs | 709 ns | 26,183 |
| serialize | `rpcv2Json_PutItemRequest_MixedItem_L` | 5,000 | 107.286 µs | 107.088 µs | 107.853 µs | 108.301 µs | 112.368 µs | 1.061 µs | 9,314 |
| serialize | `rpcv2Json_PutItemRequest_BinaryData_S` | 5,000 | 4.548 µs | 4.535 µs | 4.647 µs | 4.678 µs | 4.739 µs | 367 ns | 216,254 |
| serialize | `rpcv2Json_PutItemRequest_BinaryData_M` | 5,000 | 16.979 µs | 16.981 µs | 17.342 µs | 17.395 µs | 17.528 µs | 551 ns | 58,631 |
| serialize | `rpcv2Json_PutItemRequest_BinaryData_L` | 5,000 | 81.782 µs | 81.636 µs | 82.836 µs | 83.103 µs | 86.577 µs | 1.147 µs | 12,216 |
| deserialize | `rpcv2Json_WideTypesResponse_S` | 5,000 | 13.110 µs | 13.049 µs | 13.241 µs | 13.298 µs | 13.512 µs | 981 ns | 75,836 |
| deserialize | `rpcv2Json_WideTypesResponse_M` | 5,000 | 22.097 µs | 22.056 µs | 22.292 µs | 22.364 µs | 22.584 µs | 585 ns | 45,105 |
| deserialize | `rpcv2Json_WideTypesResponse_L` | 5,000 | 41.511 µs | 41.436 µs | 41.776 µs | 41.890 µs | 45.733 µs | 656 ns | 24,045 |
| deserialize | `rpcv2Json_GetItemOutput_Baseline` | 5,000 | 1.578 µs | 1.554 µs | 1.622 µs | 1.644 µs | 1.689 µs | 727 ns | 604,595 |
| deserialize | `rpcv2Json_GetItemOutput_S` | 5,000 | 7.011 µs | 6.992 µs | 7.135 µs | 7.174 µs | 7.260 µs | 464 ns | 141,084 |
| deserialize | `rpcv2Json_GetItemOutput_M` | 5,000 | 23.306 µs | 23.263 µs | 23.515 µs | 23.583 µs | 23.849 µs | 510 ns | 42,765 |
| deserialize | `rpcv2Json_GetItemOutput_L` | 5,000 | 149.954 µs | 149.737 µs | 150.575 µs | 152.954 µs | 155.222 µs | 1.202 µs | 6,664 |
| deserialize | `rpcv2Json_GetItemOutputBinary_S` | 5,000 | 7.685 µs | 7.671 µs | 7.823 µs | 7.866 µs | 7.951 µs | 295 ns | 128,819 |
| deserialize | `rpcv2Json_GetItemOutputBinary_M` | 5,000 | 25.984 µs | 25.935 µs | 26.199 µs | 26.282 µs | 26.603 µs | 536 ns | 38,371 |
| deserialize | `rpcv2Json_GetItemOutputBinary_L` | 5,000 | 173.755 µs | 173.494 µs | 174.403 µs | 177.249 µs | 179.167 µs | 1.316 µs | 5,752 |
| deserialize | `rpcv2Json_GetItemOutput_OutOfOrder` | 5,000 | 24.991 µs | 24.939 µs | 25.199 µs | 25.276 µs | 25.575 µs | 612 ns | 39,892 |
| serialize | `awsJson10_WideTypesRequest_S` | 5,000 | 12.680 µs | 12.612 µs | 12.797 µs | 12.865 µs | 13.060 µs | 1.139 µs | 78,394 |
| serialize | `awsJson10_WideTypesRequest_M` | 5,000 | 21.117 µs | 21.078 µs | 21.326 µs | 21.403 µs | 21.709 µs | 501 ns | 47,183 |
| serialize | `awsJson10_WideTypesRequest_L` | 5,000 | 39.474 µs | 39.400 µs | 39.779 µs | 39.902 µs | 43.582 µs | 707 ns | 25,284 |
| serialize | `awsJson10_GetItemInput_Baseline` | 5,000 | 3.609 µs | 3.580 µs | 3.690 µs | 3.724 µs | 3.791 µs | 784 ns | 271,356 |
| serialize | `awsJson10_PutItemRequest_Baseline` | 5,000 | 3.604 µs | 3.576 µs | 3.680 µs | 3.714 µs | 3.787 µs | 725 ns | 271,710 |
| serialize | `awsJson10_PutItemRequest_ShallowMap_S` | 5,000 | 8.205 µs | 8.185 µs | 8.320 µs | 8.364 µs | 8.454 µs | 345 ns | 120,761 |
| serialize | `awsJson10_PutItemRequest_ShallowMap_M` | 5,000 | 39.212 µs | 39.143 µs | 39.458 µs | 39.555 µs | 43.160 µs | 611 ns | 25,452 |
| serialize | `awsJson10_PutItemRequest_ShallowMap_L` | 5,000 | 115.631 µs | 115.455 µs | 116.003 µs | 116.502 µs | 120.413 µs | 1.018 µs | 8,642 |
| serialize | `awsJson10_PutItemRequest_Nested_M` | 5,000 | 8.239 µs | 8.223 µs | 8.366 µs | 8.409 µs | 8.494 µs | 306 ns | 120,256 |
| serialize | `awsJson10_PutItemRequest_Nested_L` | 5,000 | 28.265 µs | 28.198 µs | 28.472 µs | 28.555 µs | 29.799 µs | 839 ns | 35,285 |
| serialize | `awsJson10_PutItemRequest_MixedItem_S` | 5,000 | 10.327 µs | 10.302 µs | 10.467 µs | 10.511 µs | 10.623 µs | 451 ns | 96,130 |
| serialize | `awsJson10_PutItemRequest_MixedItem_M` | 5,000 | 37.807 µs | 37.737 µs | 38.023 µs | 38.123 µs | 41.838 µs | 610 ns | 26,396 |
| serialize | `awsJson10_PutItemRequest_MixedItem_L` | 5,000 | 107.336 µs | 107.162 µs | 107.854 µs | 108.230 µs | 112.521 µs | 1.078 µs | 9,310 |
| serialize | `awsJson10_PutItemRequest_BinaryData_S` | 5,000 | 4.441 µs | 4.431 µs | 4.542 µs | 4.574 µs | 4.646 µs | 295 ns | 221,386 |
| serialize | `awsJson10_PutItemRequest_BinaryData_M` | 5,000 | 16.852 µs | 16.863 µs | 17.258 µs | 17.321 µs | 17.453 µs | 515 ns | 59,071 |
| serialize | `awsJson10_PutItemRequest_BinaryData_L` | 5,000 | 80.595 µs | 80.469 µs | 81.034 µs | 81.190 µs | 85.274 µs | 918 ns | 12,396 |
| serialize | `awsJson10_HealthcheckRequest_Example` | 5,000 | 2.353 µs | 2.337 µs | 2.417 µs | 2.445 µs | 2.495 µs | 550 ns | 411,658 |
| deserialize | `awsJson10_WideTypesResponse_S` | 5,000 | 12.731 µs | 12.688 µs | 12.865 µs | 12.924 µs | 13.077 µs | 1.123 µs | 78,079 |
| deserialize | `awsJson10_WideTypesResponse_M` | 5,000 | 21.720 µs | 21.680 µs | 21.914 µs | 21.986 µs | 22.166 µs | 476 ns | 45,878 |
| deserialize | `awsJson10_WideTypesResponse_L` | 5,000 | 41.460 µs | 41.389 µs | 41.721 µs | 41.849 µs | 45.537 µs | 698 ns | 24,075 |
| deserialize | `awsJson10_GetItemOutput_Baseline` | 5,000 | 1.254 µs | 1.245 µs | 1.304 µs | 1.321 µs | 1.362 µs | 355 ns | 751,315 |
| deserialize | `awsJson10_GetItemOutput_S` | 5,000 | 6.734 µs | 6.723 µs | 6.866 µs | 6.905 µs | 6.999 µs | 250 ns | 146,821 |
| deserialize | `awsJson10_GetItemOutput_M` | 5,000 | 23.390 µs | 23.341 µs | 23.595 µs | 23.670 µs | 24.001 µs | 628 ns | 42,610 |
| deserialize | `awsJson10_GetItemOutput_L` | 5,000 | 156.245 µs | 156.015 µs | 156.986 µs | 159.415 µs | 161.543 µs | 1.267 µs | 6,396 |
| deserialize | `awsJson10_GetItemOutputBinary_S` | 5,000 | 7.411 µs | 7.397 µs | 7.539 µs | 7.584 µs | 7.673 µs | 280 ns | 133,554 |
| deserialize | `awsJson10_GetItemOutputBinary_M` | 5,000 | 26.155 µs | 26.110 µs | 26.368 µs | 26.449 µs | 26.734 µs | 525 ns | 38,122 |
| deserialize | `awsJson10_GetItemOutputBinary_L` | 5,000 | 179.661 µs | 179.410 µs | 180.387 µs | 182.959 µs | 185.002 µs | 1.328 µs | 5,563 |
| deserialize | `awsJson10_GetItemOutput_OutOfOrder` | 5,000 | 25.158 µs | 25.106 µs | 25.360 µs | 25.453 µs | 25.939 µs | 616 ns | 39,630 |
| deserialize | `awsJson10_HealthcheckResponse_Example` | 5,000 | 1.229 µs | 1.218 µs | 1.274 µs | 1.291 µs | 1.326 µs | 473 ns | 765,111 |
| serialize | `awsJson11_WideTypesRequest_S` | 5,000 | 12.678 µs | 12.627 µs | 12.808 µs | 12.868 µs | 13.075 µs | 940 ns | 78,408 |
| serialize | `awsJson11_WideTypesRequest_M` | 5,000 | 21.151 µs | 21.111 µs | 21.364 µs | 21.449 µs | 21.760 µs | 558 ns | 47,114 |
| serialize | `awsJson11_WideTypesRequest_L` | 5,000 | 39.606 µs | 39.526 µs | 39.891 µs | 40.004 µs | 43.800 µs | 731 ns | 25,200 |
| serialize | `awsJson11_GetItemInput_Baseline` | 5,000 | 3.598 µs | 3.570 µs | 3.681 µs | 3.710 µs | 3.795 µs | 768 ns | 272,153 |
| serialize | `awsJson11_PutItemRequest_Baseline` | 5,000 | 3.630 µs | 3.605 µs | 3.714 µs | 3.748 µs | 3.821 µs | 674 ns | 269,833 |
| serialize | `awsJson11_PutItemRequest_ShallowMap_S` | 5,000 | 8.200 µs | 8.185 µs | 8.319 µs | 8.361 µs | 8.455 µs | 302 ns | 120,825 |
| serialize | `awsJson11_PutItemRequest_ShallowMap_M` | 5,000 | 38.929 µs | 38.869 µs | 39.165 µs | 39.284 µs | 42.780 µs | 585 ns | 25,637 |
| serialize | `awsJson11_PutItemRequest_ShallowMap_L` | 5,000 | 114.533 µs | 114.388 µs | 115.102 µs | 115.540 µs | 119.228 µs | 995 ns | 8,725 |
| serialize | `awsJson11_PutItemRequest_Nested_M` | 5,000 | 8.270 µs | 8.250 µs | 8.390 µs | 8.431 µs | 8.513 µs | 402 ns | 119,818 |
| serialize | `awsJson11_PutItemRequest_Nested_L` | 5,000 | 28.108 µs | 28.056 µs | 28.313 µs | 28.401 µs | 28.852 µs | 569 ns | 35,481 |
| serialize | `awsJson11_PutItemRequest_MixedItem_S` | 5,000 | 10.380 µs | 10.360 µs | 10.515 µs | 10.561 µs | 10.681 µs | 359 ns | 95,639 |
| serialize | `awsJson11_PutItemRequest_MixedItem_M` | 5,000 | 37.794 µs | 37.728 µs | 38.013 µs | 38.114 µs | 41.657 µs | 587 ns | 26,405 |
| serialize | `awsJson11_PutItemRequest_MixedItem_L` | 5,000 | 107.553 µs | 107.359 µs | 108.194 µs | 108.661 µs | 112.552 µs | 1.158 µs | 9,291 |
| serialize | `awsJson11_PutItemRequest_BinaryData_S` | 5,000 | 4.463 µs | 4.450 µs | 4.566 µs | 4.600 µs | 4.677 µs | 326 ns | 220,284 |
| serialize | `awsJson11_PutItemRequest_BinaryData_M` | 5,000 | 16.801 µs | 16.818 µs | 17.211 µs | 17.276 µs | 17.425 µs | 510 ns | 59,250 |
| serialize | `awsJson11_PutItemRequest_BinaryData_L` | 5,000 | 80.778 µs | 80.673 µs | 81.195 µs | 81.324 µs | 85.245 µs | 902 ns | 12,367 |
| serialize | `awsJson11_HealthcheckRequest_Example` | 5,000 | 2.333 µs | 2.325 µs | 2.409 µs | 2.433 µs | 2.486 µs | 219 ns | 415,041 |
| deserialize | `awsJson11_WideTypesResponse_S` | 5,000 | 12.727 µs | 12.691 µs | 12.869 µs | 12.924 µs | 13.069 µs | 636 ns | 78,094 |
| deserialize | `awsJson11_WideTypesResponse_M` | 5,000 | 21.776 µs | 21.733 µs | 21.962 µs | 22.029 µs | 22.306 µs | 561 ns | 45,765 |
| deserialize | `awsJson11_WideTypesResponse_L` | 5,000 | 41.439 µs | 41.362 µs | 41.685 µs | 41.797 µs | 45.681 µs | 675 ns | 24,087 |
| deserialize | `awsJson11_GetItemOutput_Baseline` | 5,000 | 1.253 µs | 1.239 µs | 1.302 µs | 1.318 µs | 1.354 µs | 501 ns | 752,332 |
| deserialize | `awsJson11_GetItemOutput_S` | 5,000 | 6.761 µs | 6.743 µs | 6.883 µs | 6.923 µs | 7.016 µs | 417 ns | 146,233 |
| deserialize | `awsJson11_GetItemOutput_M` | 5,000 | 23.511 µs | 23.472 µs | 23.732 µs | 23.821 µs | 24.118 µs | 479 ns | 42,392 |
| deserialize | `awsJson11_GetItemOutput_L` | 5,000 | 157.277 µs | 157.051 µs | 157.984 µs | 160.347 µs | 162.566 µs | 1.280 µs | 6,354 |
| deserialize | `awsJson11_GetItemOutputBinary_S` | 5,000 | 7.446 µs | 7.430 µs | 7.576 µs | 7.618 µs | 7.732 µs | 283 ns | 132,933 |
| deserialize | `awsJson11_GetItemOutputBinary_M` | 5,000 | 26.201 µs | 26.155 µs | 26.425 µs | 26.508 µs | 26.778 µs | 512 ns | 38,054 |
| deserialize | `awsJson11_GetItemOutputBinary_L` | 5,000 | 180.541 µs | 180.284 µs | 181.297 µs | 184.083 µs | 185.956 µs | 1.357 µs | 5,536 |
| deserialize | `awsJson11_GetItemOutput_OutOfOrder` | 5,000 | 25.253 µs | 25.207 µs | 25.465 µs | 25.548 µs | 25.836 µs | 567 ns | 39,479 |
| deserialize | `awsJson11_HealthcheckResponse_Example` | 5,000 | 1.225 µs | 1.212 µs | 1.271 µs | 1.287 µs | 1.326 µs | 472 ns | 768,758 |
| serialize | `awsQuery_WideTypesRequest_S` | 5,000 | 10.093 µs | 10.017 µs | 10.201 µs | 10.266 µs | 10.488 µs | 1.194 µs | 98,321 |
| serialize | `awsQuery_WideTypesRequest_M` | 5,000 | 16.910 µs | 16.877 µs | 17.093 µs | 17.166 µs | 17.312 µs | 445 ns | 58,866 |
| serialize | `awsQuery_WideTypesRequest_L` | 5,000 | 31.754 µs | 31.695 µs | 31.994 µs | 32.092 µs | 35.391 µs | 684 ns | 31,418 |
| serialize | `awsQuery_GetMetricDataRequest_S` | 5,000 | 11.662 µs | 11.608 µs | 11.784 µs | 11.844 µs | 11.993 µs | 1.031 µs | 85,186 |
| serialize | `awsQuery_GetMetricDataRequest_M` | 5,000 | 46.511 µs | 46.434 µs | 46.833 µs | 46.960 µs | 50.675 µs | 706 ns | 21,464 |
| serialize | `awsQuery_GetMetricDataRequest_L` | 5,000 | 82.036 µs | 81.900 µs | 82.472 µs | 82.728 µs | 86.708 µs | 1.093 µs | 12,178 |
| serialize | `awsQuery_PutMetricDataRequest_Baseline` | 5,000 | 2.032 µs | 2.012 µs | 2.082 µs | 2.104 µs | 2.147 µs | 657 ns | 474,338 |
| serialize | `awsQuery_PutMetricDataRequest_S` | 5,000 | 6.363 µs | 6.338 µs | 6.475 µs | 6.514 µs | 6.614 µs | 571 ns | 155,308 |
| serialize | `awsQuery_PutMetricDataRequest_M` | 5,000 | 38.452 µs | 38.386 µs | 38.748 µs | 38.863 µs | 42.618 µs | 692 ns | 25,955 |
| serialize | `awsQuery_PutMetricDataRequest_L` | 5,000 | 284.406 µs | 284.026 µs | 286.444 µs | 288.568 µs | 290.629 µs | 1.826 µs | 3,515 |
| deserialize | `awsQuery_WideTypesResponse_S` | 5,000 | 26.361 µs | 26.260 µs | 26.539 µs | 26.700 µs | 30.259 µs | 1.119 µs | 37,824 |
| deserialize | `awsQuery_WideTypesResponse_M` | 5,000 | 44.780 µs | 44.660 µs | 45.111 µs | 45.316 µs | 49.316 µs | 825 ns | 22,293 |
| deserialize | `awsQuery_WideTypesResponse_L` | 5,000 | 84.915 µs | 84.745 µs | 85.423 µs | 85.745 µs | 90.370 µs | 1.148 µs | 11,765 |
| deserialize | `awsQuery_GetMetricDataResponse_S` | 5,000 | 23.216 µs | 23.147 µs | 23.443 µs | 23.576 µs | 24.048 µs | 689 ns | 42,931 |
| deserialize | `awsQuery_GetMetricDataResponse_M` | 5,000 | 71.878 µs | 71.731 µs | 72.250 µs | 72.477 µs | 76.836 µs | 1.025 µs | 13,898 |
| deserialize | `awsQuery_GetMetricDataResponse_L` | 5,000 | 719.447 µs | 718.839 µs | 724.347 µs | 725.939 µs | 731.368 µs | 3.602 µs | 1,390 |
| deserialize | `awsQuery_GetMetricDataResponse_OutOfOrder` | 5,000 | 79.907 µs | 79.754 µs | 80.359 µs | 80.632 µs | 84.924 µs | 1.006 µs | 12,502 |
| serialize | `ec2Query_WideTypesRequest_S` | 5,000 | 8.892 µs | 8.833 µs | 9.040 µs | 9.119 µs | 9.299 µs | 980 ns | 111,498 |
| serialize | `ec2Query_WideTypesRequest_M` | 5,000 | 14.597 µs | 14.567 µs | 14.768 µs | 14.833 µs | 14.968 µs | 415 ns | 68,150 |
| serialize | `ec2Query_WideTypesRequest_L` | 5,000 | 27.496 µs | 27.449 µs | 27.718 µs | 27.808 µs | 28.249 µs | 554 ns | 36,267 |
| deserialize | `ec2Query_WideTypesResponse_S` | 5,000 | 22.680 µs | 22.599 µs | 22.885 µs | 23.039 µs | 23.767 µs | 862 ns | 43,943 |
| deserialize | `ec2Query_WideTypesResponse_M` | 5,000 | 37.044 µs | 36.949 µs | 37.288 µs | 37.475 µs | 41.319 µs | 715 ns | 26,939 |
| deserialize | `ec2Query_WideTypesResponse_L` | 5,000 | 69.870 µs | 69.730 µs | 70.245 µs | 70.507 µs | 75.171 µs | 957 ns | 14,296 |
| serialize | `restJson_WideTypesRequest_S` | 5,000 | 14.704 µs | 14.610 µs | 14.826 µs | 14.917 µs | 15.338 µs | 1.293 µs | 67,649 |
| serialize | `restJson_WideTypesRequest_M` | 5,000 | 24.642 µs | 24.595 µs | 24.871 µs | 24.961 µs | 25.391 µs | 530 ns | 40,454 |
| serialize | `restJson_WideTypesRequest_L` | 5,000 | 46.220 µs | 46.136 µs | 46.544 µs | 46.684 µs | 50.574 µs | 794 ns | 21,599 |
| serialize | `restJson_CopyObjectRequest_Baseline` | 5,000 | 3.092 µs | 3.077 µs | 3.160 µs | 3.185 µs | 3.243 µs | 539 ns | 315,597 |
| serialize | `restJson_CopyObjectRequest_M` | 5,000 | 13.823 µs | 13.797 µs | 14.002 µs | 14.054 µs | 14.186 µs | 472 ns | 71,956 |
| serialize | `restJson_PutObject_S` | 5,000 | 3.534 µs | 3.527 µs | 3.623 µs | 3.650 µs | 3.704 µs | 176 ns | 276,947 |
| serialize | `restJson_PutObject_M` | 5,000 | 3.554 µs | 3.546 µs | 3.648 µs | 3.680 µs | 3.733 µs | 214 ns | 275,452 |
| serialize | `restJson_PutObject_L` | 5,000 | 3.540 µs | 3.532 µs | 3.628 µs | 3.659 µs | 3.716 µs | 209 ns | 276,396 |
| deserialize | `restJson_WideTypesResponse_S` | 5,000 | 13.560 µs | 13.520 µs | 13.702 µs | 13.761 µs | 13.913 µs | 796 ns | 73,332 |
| deserialize | `restJson_WideTypesResponse_M` | 5,000 | 23.121 µs | 23.078 µs | 23.317 µs | 23.389 µs | 23.667 µs | 514 ns | 43,108 |
| deserialize | `restJson_WideTypesResponse_L` | 5,000 | 43.891 µs | 43.812 µs | 44.157 µs | 44.286 µs | 47.861 µs | 730 ns | 22,745 |
| deserialize | `restJson_CopyObjectOutput_Baseline` | 5,000 | 2.074 µs | 2.066 µs | 2.137 µs | 2.161 µs | 2.203 µs | 244 ns | 464,987 |
| deserialize | `restJson_CopyObjectOutput_M` | 5,000 | 5.381 µs | 5.370 µs | 5.491 µs | 5.525 µs | 5.602 µs | 242 ns | 183,258 |
| deserialize | `restJson_CopyObjectOutput_OutOfOrder` | 5,000 | 7.231 µs | 7.219 µs | 7.354 µs | 7.390 µs | 7.490 µs | 237 ns | 136,848 |
| deserialize | `restJson_GetObject_S` | 5,000 | 3.209 µs | 3.199 µs | 3.282 µs | 3.309 µs | 3.363 µs | 279 ns | 304,340 |
| deserialize | `restJson_GetObject_M` | 5,000 | 3.218 µs | 3.211 µs | 3.297 µs | 3.323 µs | 3.377 µs | 155 ns | 303,545 |
| deserialize | `restJson_GetObject_L` | 5,000 | 3.231 µs | 3.221 µs | 3.308 µs | 3.333 µs | 3.386 µs | 186 ns | 302,389 |
| serialize | `restXml_WideTypesRequest_S` | 5,000 | 22.742 µs | 22.661 µs | 22.899 µs | 22.979 µs | 23.747 µs | 1.180 µs | 43,824 |
| serialize | `restXml_WideTypesRequest_M` | 5,000 | 39.269 µs | 39.184 µs | 39.496 µs | 39.602 µs | 43.413 µs | 752 ns | 25,416 |
| serialize | `restXml_WideTypesRequest_L` | 5,000 | 75.422 µs | 75.284 µs | 75.733 µs | 75.900 µs | 80.399 µs | 938 ns | 13,245 |
| serialize | `restXml_CopyObjectRequest_Baseline` | 5,000 | 3.105 µs | 3.093 µs | 3.180 µs | 3.206 µs | 3.259 µs | 309 ns | 314,386 |
| serialize | `restXml_CopyObjectRequest_M` | 5,000 | 13.762 µs | 13.738 µs | 13.927 µs | 13.987 µs | 14.145 µs | 386 ns | 72,264 |
| serialize | `restXml_PutObject_S` | 5,000 | 3.538 µs | 3.532 µs | 3.630 µs | 3.657 µs | 3.716 µs | 155 ns | 276,625 |
| serialize | `restXml_PutObject_M` | 5,000 | 3.537 µs | 3.530 µs | 3.629 µs | 3.659 µs | 3.710 µs | 191 ns | 276,717 |
| serialize | `restXml_PutObject_L` | 5,000 | 3.528 µs | 3.520 µs | 3.615 µs | 3.642 µs | 3.706 µs | 189 ns | 277,469 |
| deserialize | `restXml_WideTypesResponse_S` | 5,000 | 26.913 µs | 26.842 µs | 27.118 µs | 27.239 µs | 28.893 µs | 601 ns | 37,050 |
| deserialize | `restXml_WideTypesResponse_M` | 5,000 | 46.097 µs | 45.987 µs | 46.360 µs | 46.535 µs | 50.535 µs | 903 ns | 21,657 |
| deserialize | `restXml_WideTypesResponse_L` | 5,000 | 87.263 µs | 87.105 µs | 87.671 µs | 87.984 µs | 92.422 µs | 1.078 µs | 11,449 |
| deserialize | `restXml_CopyObjectOutput_Baseline` | 5,000 | 1.447 µs | 1.440 µs | 1.499 µs | 1.518 µs | 1.552 µs | 195 ns | 656,599 |
| deserialize | `restXml_CopyObjectOutput_M` | 5,000 | 10.962 µs | 10.941 µs | 11.088 µs | 11.138 µs | 11.303 µs | 312 ns | 90,593 |
| deserialize | `restXml_CopyObjectOutput_OutOfOrder` | 5,000 | 14.579 µs | 14.542 µs | 14.730 µs | 14.807 µs | 15.090 µs | 422 ns | 68,236 |
| deserialize | `restXml_GetObject_S` | 5,000 | 3.236 µs | 3.226 µs | 3.314 µs | 3.341 µs | 3.402 µs | 253 ns | 301,841 |
| deserialize | `restXml_GetObject_M` | 5,000 | 3.244 µs | 3.236 µs | 3.325 µs | 3.352 µs | 3.401 µs | 170 ns | 301,132 |
| deserialize | `restXml_GetObject_L` | 5,000 | 3.242 µs | 3.235 µs | 3.324 µs | 3.352 µs | 3.401 µs | 156 ns | 301,350 |
<!-- benchmark-results:end -->

### Generated client pipeline

`bare` disables all plugins. `builtin` keeps the built-in plugins a default
client installs. `interceptor` installs only a pass-through plugin and
interceptor to measure dispatch.

<!-- client-benchmark-results:start -->
Recorded: 2026-12-21T15:35:39+00:00

- Revision: `c561de4`
- PHP: `8.5.14 (cli)`
- OS: `Linux 6.18.65-135.196.amzn2023.aarch64 aarch64`
- Instance: `AWS c8g.4xlarge (Graviton4)`
- OPcache: `enabled`
- JIT: `enabled`
- JIT setting: `tracing`
- JIT buffer: `128M`

| Case | n | Mean | p50 | p90 | p95 | p99 | Std dev | Ops/CPU s |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `rpcv2Cbor_ClientPipeline_bare_S` | 5,000 | 29.920 µs | 29.743 µs | 29.990 µs | 30.062 µs | 33.627 µs | 6.872 µs | 33,274 |
| `rpcv2Cbor_ClientPipeline_bare_M` | 5,000 | 48.741 µs | 48.744 µs | 49.112 µs | 49.218 µs | 53.309 µs | 845 ns | 20,483 |
| `rpcv2Cbor_ClientPipeline_bare_L` | 5,000 | 90.669 µs | 90.511 µs | 91.293 µs | 91.854 µs | 98.848 µs | 1.800 µs | 11,019 |
| `rpcv2Cbor_ClientPipeline_builtin_S` | 5,000 | 32.955 µs | 32.833 µs | 33.100 µs | 33.202 µs | 37.637 µs | 2.423 µs | 30,271 |
| `rpcv2Cbor_ClientPipeline_builtin_M` | 5,000 | 52.128 µs | 52.062 µs | 52.467 µs | 52.616 µs | 57.868 µs | 1.033 µs | 19,154 |
| `rpcv2Cbor_ClientPipeline_builtin_L` | 5,000 | 94.804 µs | 94.551 µs | 95.507 µs | 96.546 µs | 103.958 µs | 1.873 µs | 10,539 |
| `rpcv2Cbor_ClientPipeline_interceptor_S` | 5,000 | 33.789 µs | 33.661 µs | 33.949 µs | 34.079 µs | 39.018 µs | 1.392 µs | 29,525 |
| `rpcv2Cbor_ClientPipeline_interceptor_M` | 5,000 | 53.037 µs | 52.955 µs | 53.342 µs | 53.505 µs | 59.238 µs | 1.225 µs | 18,810 |
| `rpcv2Cbor_ClientPipeline_interceptor_L` | 5,000 | 95.747 µs | 95.498 µs | 96.414 µs | 97.373 µs | 105.113 µs | 1.877 µs | 10,435 |
<!-- client-benchmark-results:end -->
