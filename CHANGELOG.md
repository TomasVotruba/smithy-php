# Changelog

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
