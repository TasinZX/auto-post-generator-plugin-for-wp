# Architecture Overview

Cerneo AI Publisher is a layered, dependency-injected WordPress plugin (§11).
Business logic lives in services; WordPress hook callbacks are thin and delegate.

## Layers

- **Bootstrap** (`src/Bootstrap`) — plugin header + constants (in the main file),
  `Requirements` gate, DI `Container`, `Plugin` orchestrator, `Activator` /
  `Deactivator`, `Migrator`, `Capabilities`.
- **Support** (`src/Support`) — cross-cutting primitives: `Result` /
  `ResultError` / `ErrorType` (typed error model), `Logger` / `LogWriter` /
  `Redactor` / `LogLevel`, `Encryptor`, `Cache`, `Sanitizer`.
- **Data** (`src/Data`) — `Schema` (custom-table definitions), `Repository`
  base, `DatabaseLogWriter`.
- **Settings** (`src/Settings`) — typed `Settings` registry and documented
  `Defaults`.
- **Provider** (`src/Provider`) — `ProviderClient` interface + DTOs. The seam
  that makes the AI layer mockable; OpenAI adapter lands in Phase 1.

Later phases add `Pipeline`, `Content`, `Seo`, `Linking`, `Images`,
`Publishing`, `Qa`, `Cost`, `Queue`, `Templates`, `Admin`, `Rest`, and `Cli`
(§12), each wiring into the container via the `cerneo_booted` action.

## Boot sequence

1. `plugins_loaded` (priority 5): construct `Requirements`. If unmet, register an
   admin notice and stop — the site stays stable.
2. If met, `Plugin::instance()->boot()` builds the container, registers core
   services, loads the text domain on `init`, and checks for pending schema
   migrations on `admin_init`.
3. `do_action( 'cerneo_booted', $container )` lets later phases attach providers.

## Key invariants (enforced from Phase 0)

- **Typed results, not exceptions**, for expected/recoverable failures (§24).
- **Secrets encrypted at rest**, never logged (redactor) or returned to the
  browser; `wp-config` constant override supported (§26).
- **Custom tables** for operational data via a versioned, idempotent migrator
  (§13).
- **No hardcoded model IDs or prices** — the provider interface discovers models
  at runtime; prices live in the `price_table` (§14).
- **The AI layer is fully mockable** via `ProviderClient` + `FakeProviderClient`;
  no test hits a real API (§37).

## Dependency injection

`Container` registers lazy factories. `singleton()` memoises, `factory()`
produces fresh instances, `instance()` stores a pre-built object. It detects
circular dependencies and throws on unknown ids. Nothing in the codebase `new`s a
service directly; everything resolves through the container, which keeps services
testable via injected interfaces.
