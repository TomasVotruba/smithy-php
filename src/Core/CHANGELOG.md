# Changelog

## 0.1.0-RC.11 - 2026-12-21

### Bug fixes

- Add continuous fuzz testing with php-fuzzer. Fuzzing found and fixed leaked InvalidArgumentException from timestamp parsing in the CBOR, JSON and XML deserializers, array and object values for text members in the JSON deserializer, non-scalar map keys in CBOR documents, short date-time values in TimestampFormat, query string handling in SignatureV4, trailing newlines in isValidHostLabel, and bare IPv6 hosts in parseURL.

## 0.1.0-RC.10 - 2026-12-18

### Breaking changes

- `BlobDocument::$bytes` is now typed `string|StreamInterface`.

### Features

- The dynamic client supports `@streaming` blob members for input and output. `AbstractDocument::asStream()` returns the stream held by a `BlobDocument`.

## 0.1.0-RC.9 - 2026-12-12

### Breaking changes

- Generated clients use the shared Smithy\Core\Unit class for smithy.api#Unit. The generator no longer emits a Unit shape class, and ServiceProjection::$usesUnit is removed.

### Bug fixes

- Loaded schemas keep the same traits as generated schemas.
- Loaded structure members are ordered like generated schemas.
