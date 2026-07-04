# 0008. Review-by-default automation level

- Status: Accepted
- Date: 2026-07-01

## Context

The original brief treated "publish immediately" as a first-class default.
Different clients warrant different trust levels, and publishing unreviewed AI
content to a live client site risks brand and SEO damage (§6.5, §7.5c, §16).

## Decision

Automation level is a per-client Site Profile setting with three values —
**Manual**, **Review**, **Autonomous** — defaulting to **Review** (auto-draft,
human approves). Autonomous requires an explicit per-profile opt-in with a
plain-language warning. Safety rails (fact-safety scan, QA gates, budget caps +
circuit breaker, duplicate detection, FTC disclosure) run in every level and
cannot be disabled; a QA or fact-safety failure in Autonomous diverts the post to
review rather than publishing.

## Consequences

- The default settings ship `automation_level = review` and
  `publishing.default_status = draft`.
- Finalize (pipeline stage 10) branches on the profile's automation level.
- "Hands-off" is achievable (Autonomous) without removing the guardrails.
