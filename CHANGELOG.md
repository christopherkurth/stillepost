# Changelog

All notable changes to StillePost are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [1.0.1] - 2026-12-18

### Changed
- **System page:** Moved longer description texts into accessible info tooltips (hover, keyboard focus or tap; `Escape` closes them) to keep the layout clean and scannable.
- **Documentation:** Updated README banners for light and dark mode with improved layout and badge alignment.

## [1.0.0] - 2026-12-17

First public release of StillePost, a self-hosted web app for sharing and receiving confidential text
and files. Everything is encrypted in the browser before it reaches the server.

### Sharing
- Share text and files up to 500 MB (configurable). Files are uploaded in chunks, so the upload limits
  of shared hosting do not get in the way.
- End-to-end encryption with AES-256-GCM via the Web Crypto API. The key is part of the link after `#`
  and is never sent to the server.
- Optional password as a second layer of protection (PBKDF2, 600,000 iterations).
- Expiry after 1 hour, 24 hours, 7 days or 30 days, plus optional burn after reading.

### Receiving
- One-time drop links let clients send you an encrypted text or a file up to 100 MB without an account.
- Optional decryption password per drop link. Without one, the private key is stored on the server, so
  anyone with access to the server data can read the submission.

### Dashboard and administration
- Shared dashboard for all users with active shares, open counts, received content, statistics and a
  14-day history.
- System page with PHP, storage, cron job and cryptography checks. Longer explanations sit in accessible
  info tooltips (hover, keyboard focus or tap; `Escape` closes them) instead of the page flow.
- One-click updates from GitHub Releases with an automatic backup and rollback.
- Multiple domains on one installation, each with its own design, title and tagline.
- Three designs (Scandinavian, Ember Studio and Classic), each in light and dark mode.
- Interface in German (informal and formal) and English.

### Security and privacy
- Argon2id password hashes, login throttling, rate limits per IP address and an optional 30-day
  "remember me".
- No third-party scripts, and pages load no external resources by default. Optional Matomo analytics use
  a cookieless tracking pixel on public pages only.

### Requirements
- PHP 8.2 or newer with `curl`, `zip`, `json` and `openssl`, Apache or LiteSpeed with `mod_rewrite`, and
  HTTPS. No database, Node.js or Composer needed.

