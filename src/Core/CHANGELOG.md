# Changelog

## 0.1.0-RC.9 - 2026-12-12

### Breaking changes

- Generated clients use the shared Smithy\Core\Unit class for smithy.api#Unit. The generator no longer emits a Unit shape class, and ServiceProjection::$usesUnit is removed.

### Bug fixes

- Loaded schemas keep the same traits as generated schemas.
- Loaded structure members are ordered like generated schemas.
