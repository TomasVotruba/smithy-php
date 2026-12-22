# Changelog

## 0.1.0-RC.12 - 2026-12-22

### Breaking changes

- **client, codegen**: withMaxItems() moves from Paginator to the new ItemPaginator, which generated clients return for operations that model both items and a page size. Paginator is now extensible.

### Features

- **codegen**: Declare modeled errors and the service exception with @throws on generated operation methods.
- **client, codegen**: Add ItemPaginator and AbstractClient::createItemPaginator() so withMaxItems() is available only where the operation supports it.

### Enhancements

- **codegen**: Generated code no longer carries docblock tags that only repeat the native type, e.g. `@return void`.

### Bug fixes

- **auth**: Sort SigV4 canonical and signed header names by bytes so header order no longer changes the signature for numeric-looking names such as .1 and .10.

### Miscellaneous

- **codegen, http**: Add native return and param types to closures and arrow functions.

## 0.1.0-RC.11 - 2026-12-21

### Enhancements

- **codec**: Speed up CBOR deserialization with literal-int type dispatch, in-place reads for common value heads, faster bignum, float and decimal conversion, and fast paths for unions, lists and maps.

### Bug fixes

- **codegen**: Keep an error's own class name when the name with the Exception suffix is taken.
- **protocol, protocol-aws**: Send no body for an unset restXml structure payload.
- **codegen**: Build list and map variants in union create(). Alias the Schemas and SensitiveStringableTrait imports of a generated union file as ServiceSchemas and SmithySensitiveStringableTrait when a class in the file has that name.
- **client**: Match waiter acceptors before the deadline check.
- **auth, client, codec, core**: Add continuous fuzz testing with php-fuzzer. Fuzzing found and fixed leaked InvalidArgumentException from timestamp parsing in the CBOR, JSON and XML deserializers, array and object values for text members in the JSON deserializer, non-scalar map keys in CBOR documents, short date-time values in TimestampFormat, query string handling in SignatureV4, trailing newlines in isValidHostLabel, and bare IPv6 hosts in parseURL.

## 0.1.0-RC.10 - 2026-12-18

### Breaking changes

- **core**: `BlobDocument::$bytes` is now typed `string|StreamInterface`.
- **auth**: `IdentityResolverInterface` adds `isInvalidationSupported()`. `ChainIdentityProviderInterface::setup()` takes the identity type as its first argument. `IdentityChain` takes the identity type as its first constructor argument, runs its resolvers on every call, and has no `identityMatcher` argument. `IdentityChainInterface` adds `identityType()` and `isInvalidationSupported()`. `ChainIdentityProviderInterface` and `ChainSetup` take no identity template type, so one provider can serve several identity types; `IdentityChain` raises `UnexpectedValueException` when a resolver returns another identity type.

### Features

- **client, core**: The dynamic client supports `@streaming` blob members for input and output. `AbstractDocument::asStream()` returns the stream held by a `BlobDocument`.
- **auth**: Add `SourceIdentityProviderInterface` and `ChainSetup::sourceResolver()` so a chain provider can use another provider as a named credential source. `ChainSetup::getenv()` reads an environment lookup injected through `IdentityChain`. `IdentityChain` compares provider names case-insensitively, passes invalidation only for its identity type, and reports `getLastProvidersTried()` and `getAssembledProviders()`.

### Enhancements

- **http**: Operations with a streaming output member stream their responses with a 16 KiB cURL receive buffer set before the transfer starts, and `HttpRequestOptions::$responseBufferSize` defaults to 256 KiB.

### Bug fixes

- **auth**: Mask the secret key and session token of AWS credentials in var_dump, print_r and serialize output.
- **client**: Keep a no-auth operation unsigned under endpoint auth.

## 0.1.0-RC.9 - 2026-12-12

### Breaking changes

- **core, codegen**: Generated clients use the shared Smithy\Core\Unit class for smithy.api#Unit. The generator no longer emits a Unit shape class, and ServiceProjection::$usesUnit is removed.
- **codegen**: Modeled error members whose PHP names match a non-private property of the parent exception are stored as modeled<Name> and read through getMemberValue().

### Features

- **client**: Add a typed RequestOverrideConfig constructor and HttpRequestOverride for per-call HTTP overrides, including clearProxy.
- **client, codegen**: Prepend the @endpoint trait host prefix to the request host before signing. Set the DisableHostPrefixInjection client context value to turn it off.

### Bug fixes

- **core**: Loaded schemas keep the same traits as generated schemas.
- **codegen**: Alias the Schema import when a model class is named Schema.
- **core**: Loaded structure members are ordered like generated schemas.
- **http**: Turn off CURLOPT_PIPEWAIT for the automatic HTTP version policy, so concurrent requests no longer wait on one connection.

### Miscellaneous

- **codegen**: Add tests that generated and runtime endpoint bytecode resolve identically.
