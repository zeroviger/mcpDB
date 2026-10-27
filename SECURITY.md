# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 2.x     | ✅        |
| < 2.0   | ❌        |

## Reporting a vulnerability

Please **do not** open a public issue for security problems.
Send a private report to **giuseppe@solla.it** (or use GitHub's
"Report a vulnerability" button under the *Security* tab) including:

- affected version
- a description of the issue and its impact
- steps or a minimal snippet to reproduce

You will receive an acknowledgement within a few days.

## Known design constraints

- Table and column names are **never** sanitized: never pass user input as
  identifiers.
- Only `insert()` and `update()` use native prepared statements; the other
  methods escape `?` values with `real_escape_string`.
- The default encryption key (`mcp64`) is a placeholder: always call
  `setEncryptKey()` with your own secret.
