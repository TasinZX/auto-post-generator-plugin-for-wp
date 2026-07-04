# 0006. Custom tables for operational data

- Status: Accepted
- Date: 2026-07-01

## Context

Jobs, logs, the cost ledger, the internal-link index, topics, and templates are
high-volume, high-churn rows. Storing them in `wp_options` (autoload bloat) or
`wp_postmeta` (meta-query cost) would degrade performance at 100k+ posts (§6.7,
§13, §28, NFR-SCALE-01).

## Decision

Use prefixed custom tables for all operational data, defined in one place
(`Data\Schema`) and created/upgraded by a versioned, idempotent `dbDelta`
migrator keyed on a `cerneo_schema_version` option. Post meta is used only for
per-post associations (the producing job id, QA score, SEO fields when native).

## Consequences

- Queries are indexed and paginated; dashboards read pre-aggregated rollups.
- Schema changes are forward-only and versioned; migrations run on update.
- `uninstall.php` can cleanly drop these tables, gated behind an explicit opt-in.
