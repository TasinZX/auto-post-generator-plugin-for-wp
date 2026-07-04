# 0001. Record architecture decisions

- Status: Accepted
- Date: 2026-07-01

## Context

The implementation spec (§39, §43) requires every non-obvious decision to be
recorded as a short ADR so the reasoning survives beyond the person who made it,
and so future contributors do not "optimise away" a deliberate constraint.

## Decision

Use lightweight Markdown ADRs in `docs/decisions/`, numbered sequentially, one
decision per file, immutable once accepted. A decision is reversed by writing a
new ADR that supersedes the old one, not by editing history.

## Consequences

- Decisions are discoverable and reviewable alongside the code.
- The index in `README.md` lists the current set and their status.
- Trivial or self-evident choices are not recorded — only ones that a reasonable
  engineer might otherwise undo.
