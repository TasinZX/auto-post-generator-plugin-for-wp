# 0005. Provider abstraction with OpenAI as the first adapter

- Status: Accepted
- Date: 2026-07-01

## Context

The original brief was OpenAI-only. A thin interface costs little now, future-
proofs the product, and — critically — makes the AI layer mockable so tests
never hit a real API (§6.3, §14, §37).

## Decision

Define a `ProviderClient` interface (`list_models`, `complete`, `complete_json`,
`generate_image`) returning a typed `Result`. OpenAI is the first and only
required adapter for Phase 1. A `FakeProviderClient` implements the same
interface for tests.

## Consequences

- No provider-specific types leak past the interface; DTOs are provider-agnostic.
- Adding a provider is a new adapter, not a change to the pipeline.
- The rule "no test ever calls a real API" is enforced structurally by injecting
  the fake in tests.
- Model IDs and prices are never hardcoded — models are discovered at runtime and
  prices live in an editable table (see ADR-0006 tables; registry lands Phase 1).
