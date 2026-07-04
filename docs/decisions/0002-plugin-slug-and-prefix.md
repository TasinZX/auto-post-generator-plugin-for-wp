# 0002. Plugin slug, namespace, and prefix

- Status: Accepted
- Date: 2026-07-01

## Context

The spec's `ptaipp_` / `PTAIPP\` prefix is explicitly illustrative: "pick a
final unique prefix that matches the chosen plugin slug and apply it
consistently." The prefix is baked into table names, hooks, options, constants,
capabilities, and the text domain, so it must be chosen once, up front.

## Decision

Adopt a single set of identifiers, derived from the product/working directory
name "cerneo":

| Concern | Value |
|---|---|
| Plugin slug / text domain | `cerneo-ai-publisher` |
| Main file | `cerneo-ai-publisher.php` |
| PHP namespace root | `Cerneo\` (PSR-4, `src/`) |
| Table base prefix | `cerneo_` (e.g. `wp_cerneo_jobs`) |
| Option / hook / transient prefix | `cerneo_` |
| Constant prefix | `CERNEO_` |
| Capability prefix | `cerneo_` |
| Post-meta prefix | `_cerneo_` |

## Consequences

- All globals are namespaced under a short, distinctive token, satisfying the
  WordPress uniqueness requirement (§10) and the PHPCS `PrefixAllGlobals` rule.
- Renaming later would be a breaking migration, so this is fixed for v1.x.
- The API-key override constant is `CERNEO_OPENAI_API_KEY` (§26).
