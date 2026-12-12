# Changelog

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
