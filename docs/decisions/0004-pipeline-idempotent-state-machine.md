# 0004. Pipeline as an idempotent, checkpointed state machine

- Status: Accepted
- Date: 2026-07-01

## Context

Generation is long and expensive. A single monolithic API call cannot be resumed
after a partial failure without either losing work or paying twice (§6.2, §15,
§24). Content jobs must survive timeouts, rate limits, and crashes.

## Decision

Model the pipeline as an ordered, persisted state machine. Each stage reads the
job's checkpoint, does its work, writes a new checkpoint (`job_steps` +
`job_payloads`), and emits cost/log records. On resume, completed stages are
skipped. Each enqueue carries an idempotency key so re-enqueue is a no-op and a
re-run never duplicates a post or a charge.

## Consequences

- Stage boundaries are the unit of retry and the unit of cost accounting.
- The `jobs`, `job_steps`, and `job_payloads` tables exist to hold this state
  (created by the Phase 0 migrator; driven in Phase 1).
- Every stage must be written to be safe to run more than once.
