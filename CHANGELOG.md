# Changelog

All notable changes to `nexusphp/mcp-server` are documented in this file. The package is a read-only mirror of
[NexusPHP/mcp](https://github.com/NexusPHP/mcp), tagged in lockstep with it, so a version with no entry here has no
change to this package. The changelog of the whole SDK is at
[CHANGELOG.md](https://github.com/NexusPHP/mcp/blob/1.x/CHANGELOG.md).

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
aims to follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased](https://github.com/NexusPHP/mcp/commits/1.x)

## [v1.5.2](https://github.com/NexusPHP/mcp/compare/v1.5.1...v1.5.2) - 2026-12-08

### Fixed

- A hex, octal or binary integer literal in a `@param` type, such as `0x1F` or `int<0, 0o17>`, reaches the input
  schema as its value. Previously, it could reach it as `0` or as a misread decimal. Requires
  `phpstan/phpdoc-parser` 2.4.2 or later.
- An empty `structuredContent` passes output validation whenever the `outputSchema` accepts an empty array, such as
  through a root `$ref`, and is sent as `{}` when only an empty object conforms. Previously, it was validated as an
  empty object unless the root declared `type: array`, and was sent as `[]` regardless.

## [v1.5.1](https://github.com/NexusPHP/mcp/compare/v1.5.0...v1.5.1) - 2026-11-16

No changes.

## [v1.5.0](https://github.com/NexusPHP/mcp/compare/v1.4.0...v1.5.0) - 2026-11-16

### Added

- `RequestStateSigner` takes a list of keys as a key ring, so its key rotates without failing a state in flight.
- Input schemas generated from a parameter type cover `true`, `false`, float literals, unions of constrained
  members such as `string|false` (as `anyOf`), `non-falsy-string`, `numeric-string`, quoted and integer shape
  keys, and optional tuple items.
- An enum inside a `@param` collection, shape or tuple type (`list<Suit>`, `array{suit: Suit}`) reaches the handler
  as its case. Previously, it arrived as the raw value.
- A constructor parameter typed as an instantiable class expands into a nested object in a tool's input schema.
  Previously, it threw at registration. A class that contains itself still throws.
- The `@var` of a promoted constructor property types the matching parameter of an expanded class, and a `@param`
  takes precedence. Previously, the property docblock was ignored.
- A `@param` union such as `list<Suit>|string` hydrates the enums of the member that matches the argument's kind.
  Previously, the argument arrived as raw values.
- `OperationScopes` holds the scopes of each tool, prompt and resource, and `OperationScopeMiddleware` takes it.
- `RegistrationValidatorInterface` lets a server extension check the tools, resources and templates registered on
  the builder when `build()` runs.
- Input schemas generated from a parameter type cover `positive-float`, `negative-float`, `non-negative-float`,
  `non-positive-float`, `finite-float` and float ranges such as `float<0, 1>`.
- The SSE keep-alive interval declares its float range for static analysis.

### Changed

- A `@param` docblock type naming an imported class (`list<Suit>` under a `use` import) is resolved through the
  file's `use` statements. Previously, the generated input schema fell back to the bare native type.
  `ext-tokenizer` is now required.
- `RequestStateSigner::deriveBinding()` binds the authenticated client as well as the subject, so a state minted
  for one client is refused for another. A state minted before the upgrade is refused once.
- `ToolStore` answers tool arguments that fail the `inputSchema`, or an `InvalidParamsException` thrown by the
  executor, with a `CallToolResult` whose `isError` is true. Previously, it answered `-32602` with
  `data.validation_errors`.
- `BearerAuthenticationMiddleware` answers `503` with `Retry-After` and no challenge when the validator throws the
  new `AccessTokenValidationUnavailableException`, as `JwksAccessTokenValidator` does when the JWKS cannot be
  fetched. Previously, such a token was refused with `401 invalid_token`.
- The contents wrapped around a string returned by a discovered resource handler carry the `mimeType` of its
  `#[AsResource]` or `#[AsResourceTemplate]`. Previously, they carried none.

### Deprecated

- The `$tools`, `$prompts` and `$resources` arguments of `OperationScopeMiddleware`. Pass an `OperationScopes` as
  `$operationScopes` instead.

### Fixed

- `JwksAccessTokenValidator` refuses a token naming a JWKS key whose type or curve `firebase/php-jwt` cannot read,
  such as `AKP` or `P-521`. Previously, the `TypeError` escaped the validator.
- An integral float beyond the `int` range, passed to an `int` parameter of a discovered handler, is reported as
  invalid arguments naming the parameter. Previously, it failed as a generic tool execution error.
- An integral float such as `1.0` passed to an int-backed enum parameter of a discovered tool resolves to its case.
  Previously, it was refused although the tool's input schema admitted it.
- A discovered handler may return its content blocks, prompt messages, resource contents or completion values under
  integer keys out of sequence, such as from `array_filter()`. Previously, only a list was accepted.
- The error for an unsupported tool return value names the arrays it accepts, a list of content blocks or a
  string-keyed array. Previously, a refused list read as "must return ... or an array, array given".
- A discovered resource handler returning a string that is not valid UTF-8 is answered as base64
  `BlobResourceContents`. Previously, the response could not be encoded and `resources/read` failed.
- Over stdio, a response that cannot be encoded as JSON, such as text that is not valid UTF-8, is answered with
  `-32603` and the transport stays open, as over HTTP. Previously, it closed the transport.
- A continuation state's default binding encodes the caller, method, target and arguments unambiguously.
  Previously, two callers whose identities joined to the same bytes could replay each other's state, and a
  state minted before the upgrade no longer verifies.
- The input schema for an unsealed shape (`array{a: int, ...<string, int>}`, `list{int, ...}`) allows the extra
  entries. Previously, it rejected them or ignored their type.
- `completion/complete` answers `-32602` for a ref naming no registered prompt, resource or template.
  Previously, it answered an empty list. A custom store opts in through the new `RegistrationLookupInterface`,
  which the built-in prompt, resource and template stores implement.
- A server answers a legacy `initialize` with a `-32601` that names the supported protocol versions, in the message
  and in `data.supported`. Previously, it sent the generic method-not-found error.
- A server answers `-32021` when an `InputRequiredResult` asks for an elicitation mode that the client did
  not declare, with an empty `elicitation` declaring form only. Previously, it sent the request anyway.
- A `prompts/get` missing an argument declared `required: true` is answered `-32602` before the renderer runs, for
  every prompt. Previously, only attribute-discovered prompts enforced it.

## [v1.4.0](https://github.com/NexusPHP/mcp/compare/v1.3.0...v1.4.0) - 2026-10-27

### Fixed

- `StdioServerTransport` on Windows answers each request while STDIN stays open, where it held every response until
  STDIN closed.

## [v1.3.0](https://github.com/NexusPHP/mcp/compare/v1.2.1...v1.3.0) - 2026-10-23

### Added

- `Server::run()` takes an optional `Cancellation`: when requested, it cancels every request in flight and closes
  the transport, where closing the transport alone waits for every handler to finish.

## [v1.2.1](https://github.com/NexusPHP/mcp/compare/v1.2.0...v1.2.1) - 2026-10-18

### Fixed

- `OpisSchemaValidator` parses each distinct schema once, where a long-running server used to grow by about
  6 MB per 1,000 validated tool calls.

### Changed

- `OpisSchemaValidator` builds its opis validator on the first validation, which halves a server's cold start.

## [v1.2.0](https://github.com/NexusPHP/mcp/compare/v1.1.0...v1.2.0) - 2026-10-13

### Added

- `ServerBuilder::setRequestStateSigner()`: the server verifies every echoed `requestState` before its handler
  runs, answering `-32602` for one it did not mint, and hands the handler the verified payload as
  `$context->requestStatePayload` and a bound signer as `$context->requestStateSigner`.
- `RequestStateSigner` binds a state to the authenticated subject, the method, its target and a digest of its
  arguments by default, and `bindBy()` replaces that policy.

### Fixed

- The HTTP endpoint checks the `Mcp-Param-*` headers of a tool whose only invalid `x-mcp-header` is a
  `number`-typed one, where it used to skip every header of that tool.

### Changed

- A `RequestStateSigner` state expires, after ten minutes by default (`ttlSeconds`). The wire format carries the
  expiry, so a state minted before this release no longer verifies.

## [v1.1.0](https://github.com/NexusPHP/mcp/compare/v1.0.0...v1.1.0) - 2026-10-05

### Added

- `OptionalClientDeclarationInterface`, for a server extension whose methods a client may call without
  declaring it.
- `OperationScopeMiddleware` and `SecuredHttpEndpoint`'s `operationScopes` argument: scopes a single tool,
  prompt, or resource needs, answered with the `403` `insufficient_scope` challenge a client steps up on.

### Fixed

- The server answers a `subscriptions/listen` that honours no notification type right after its
  acknowledgement, where it used to hold the stream open with nothing to deliver.

## [v1.0.0](https://github.com/NexusPHP/mcp/compare/v0.16.0...v1.0.0) - 2026-09-04

### Added

- The first tagged version of this package, a read-only subtree mirror of `NexusPHP/mcp` tagged in lockstep with
  `nexusphp/mcp`.
- Time is injectable via [`nexusphp/clock`](https://github.com/NexusPHP/clock), a new dependency:
  `BearerAuthenticationMiddleware` takes a `Clock`.

### Changed

- `BearerAuthenticationMiddleware`'s `clock` closure is now a `Nexus\Clock\Clock`. See
  [BREAKING_CHANGES.md](https://github.com/NexusPHP/mcp/blob/1.x/BREAKING_CHANGES.md).
- The `nexusphp/assert` floor is `^1.5`.
