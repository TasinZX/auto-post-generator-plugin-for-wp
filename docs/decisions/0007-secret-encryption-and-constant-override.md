# 0007. Encrypted secrets with a wp-config override

- Status: Accepted
- Date: 2026-07-01

## Context

The provider API key is a sensitive secret. It must never reach the browser,
logs, or exports, and production operators should be able to keep it out of the
database entirely (§25, §26, NFR-PRIV-01).

## Decision

Store the key encrypted at rest with AES-256-GCM (authenticated encryption). The
key material is derived from the site's WordPress salts, or from a dedicated
`CERNEO_ENCRYPTION_KEY` constant. When `CERNEO_OPENAI_API_KEY` is defined in
`wp-config.php`, it takes precedence and the database field is disabled. The
plaintext is decrypted only in memory at call time; the UI shows only the last
four characters. Logs are redacted for anything key-shaped.

## Consequences

- A leaked database row does not leak a usable key without the site salts.
- GCM authentication means a tampered ciphertext fails closed rather than
  returning garbage.
- Rotating salts invalidates stored ciphertext by design; the operator re-enters
  the key. This trade-off is accepted for the security benefit.
