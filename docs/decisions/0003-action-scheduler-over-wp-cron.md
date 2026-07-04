# 0003. Action Scheduler over WP-Cron

- Status: Accepted
- Date: 2026-07-01

## Context

The original brief named "WP Cron + Background Processing." WP-Cron only fires on
site traffic, has no durable retry/ordering semantics, and is unreliable for
long, ordered, resumable, paid work (§6.1, §22).

## Decision

Use **Action Scheduler** (bundled as a Composer dependency, or reuse a copy
already loaded by WooCommerce) as the background queue. WP-Cron is not relied on
for time-critical publishing.

## Consequences

- Durable queue with retries, an admin UI, and execution from a real system cron.
- Installation docs must cover `DISABLE_WP_CRON` + server cron (§21).
- The bundled library must be loaded without double-registering when WooCommerce
  is present.
- Wired in Phase 1; Phase 0 only records the decision and the dependency.
