# Security

Security practices, controls, and operational guidance for nerdik. For how to report a vulnerability, see [SECURITY.md](../SECURITY.md) at the repository root.

## Reporting vulnerabilities

Do **not** open a public GitHub issue for security problems.

Use [GitHub private security advisories](https://docs.github.com/en/code-security/security-advisories/guidance-on-reporting-and-writing-information-about-vulnerabilities/privately-reporting-a-security-vulnerability) on this repository (**Security → Advisories → Report a vulnerability**), or follow the process in [SECURITY.md](../SECURITY.md).

## Supported versions

Security fixes are applied to the active `main` branch and released through normal deployment. Older commits and tags are not maintained unless explicitly stated in a release note.

| Version | Supported |
|---------|-----------|
| `main` (latest deploy) | Yes |
| Older SHAs / tags | No |

## Application controls

### Authentication and accounts

- Session-based web authentication with CSRF protection on state-changing requests.
- Password rules (non-testing): minimum 12 characters with mixed case, numbers, symbols, and [uncompromised](https://haveibeenpwned.com/Passwords) checking (`AppServiceProvider`).
- Optional OAuth via Google and Facebook (credentials in environment only).
- Optional Google reCAPTCHA v2 on registration and password reset when `RECAPTCHA_ENABLED=true` (recommended in production).
- Email verification and signed verification links with rate limiting.
- Joining an activity or waitlist requires a verified email (`verified` middleware on join routes; `EventActivitySignupService::assertCanSignup` for Livewire, invites, host approval, and lottery).
- Login and password-reset flows are rate limited per IP.

### Authorization

- Resource access is ownership-based (`created_by`) with admin override (`is_admin`).
- Filament admin panel requires an authenticated admin (`AuthenticateAdminPanel`); guests and non-admins get 404. Path is configurable via `FILAMENT_ADMIN_PATH` (use a non-obvious slug in staging/production).
- Laravel Pulse dashboard is gated to admins (`viewPulse` / `AuthorizePulseDashboard`); guests and non-admins get 404.
- Laravel Telescope is registered only in the `local` environment.
- Production errors go to Sentry when `SENTRY_LARAVEL_DSN` is set (`SENTRY_SEND_DEFAULT_PII=false` by default).

### HTTP and transport

- Security headers on web responses: `X-Frame-Options: SAMEORIGIN` and `Content-Security-Policy: frame-ancestors 'self'` ([`SecurityHeaders`](../app/Http/Middleware/SecurityHeaders.php)).
- HTTPS URL forcing in production when `APP_URL` uses `https://`.
- Trusted proxy configuration via `TRUSTED_PROXIES` when TLS terminates at Caddy or another reverse proxy.
- Rate limits on selected public endpoints (browse, geocoding, map tiles) and auth routes.

### Real-time (Reverb)

- Private user channel `App.Models.User.{id}`: only the matching authenticated user may subscribe.
- Activity channel `activity.{activityId}`: any **authenticated** user may subscribe when the activity exists. This is intentional so visitors see live capacity counters before joining. Broadcast payloads contain only the activity id; roster details load over HTTP/Livewire. See [`routes/channels.php`](../routes/channels.php) and [deployment.md](deployment.md#broadcast-channels).

### Data handling

- Passwords, CSRF tokens, and session payloads are excluded from exception flash data.
- Application logs redact sensitive fields before write ([`RedactsSensitiveData`](../app/Support/Logging/RedactsSensitiveData.php)).
- Soft deletes and audit columns (`created_by`, `updated_by`, etc.) on core entities.

## Production hardening

Follow [deployment.md](deployment.md) before exposing a server to the internet.

| Setting | Production expectation |
|---------|------------------------|
| `APP_DEBUG` | `false` |
| `APP_KEY` | Unique, secret, never committed |
| `TELESCOPE_ENABLED` | `false` |
| `PULSE_ENABLED` | `true` (admins only; guests/non-admins get 404) |
| `SENTRY_LARAVEL_DSN` | Set in production/staging; omit locally |
| `SENTRY_SEND_DEFAULT_PII` | `false` |
| `LOG_LEVEL` | `error` (or stricter) |
| Secrets (DB, Reverb, OAuth, mail) | Server `.env` or secret manager only |
| Sail-only tools | Do not expose Adminer, Mailpit, or Vite dev server in production |
| Staging Mailpit | UI at `STAGING_MAILPIT_DOMAIN` must use `MAILPIT_UI_AUTH`; never expose Mailpit without authentication |
| PHP runtime | **Prod ≥ 8.5.13** (`php:8.5.13-*-bookworm`). **Sail ≥ 8.5.12** (Ondřej PPA on Noble may lag Docker Hub). |

### PHP2Shell / core PHP RCE

Unauthenticated RCE in the PHP engine (before Laravel). Application code cannot mitigate it.

- Production base images: `php:8.5.13-cli-bookworm` / `php:8.5.13-fpm-bookworm` in [`docker/production/Dockerfile`](../docker/production/Dockerfile).
- Sail installs PHP from Ondřej’s PPA ([`docker/sail/Dockerfile`](../docker/sail/Dockerfile)); raise the Sail floor to 8.5.13 once Noble publishes it.
- Runtime flags in [`docker/production/conf.d/php2shell.ini`](../docker/production/conf.d/php2shell.ini) and Sail [`docker/sail/php.ini`](../docker/sail/php.ini): `session.upload_progress.enabled=0`, `fatal_error_backtraces=0`, `zend.exception_ignore_args=1` (defense in depth; do not skip the image pin).
- Do not enable nginx `fastcgi_keep_conn` (or Apache `enablereuse`) in front of PHP-FPM — that path was the highest-severity 2026-11-19 vector (CVE-2026-129289).
- After a PHP security release: bump the production pin, rebuild GHCR via CI, redeploy with `IMAGE_TAG=<sha>`, and locally run `make sail-rebuild-app` (PHP image only; leaves pgsql alone). Use `make sail-rebuild` only for a full stack rebuild. Confirm with `php -v` inside the app container.

Additional checklist:

- Copy [`.env.production.example`](../.env.production.example); never commit `.env` or `auth.json`.
- Run `php artisan optimize` and `php artisan filament:optimize` after deploy.
- Keep PostgreSQL and `storage/app` backed up.
- Use immutable image tags (`IMAGE_TAG=<git-sha>`) from CI; see [ci-cd.md](ci-cd.md).
- Change default seeded credentials on any publicly reachable staging instance.

## CI and dependency security

Continuous integration ([`.github/workflows/ci.yml`](../.github/workflows/ci.yml)) includes:

- **Gitleaks** — secret scanning on git history (`.gitleaks.toml`).
- **Composer audit** — known vulnerable PHP dependencies.
- Full test suite against PostgreSQL matching production FTS setup.
- **CodeQL** ([`.github/workflows/codeql.yml`](../.github/workflows/codeql.yml)) — static analysis on release tags (`v*`) and manual dispatch, not on every commit or PR.

Dependabot is configured for GitHub Actions updates ([`.github/dependabot.yml`](../.github/dependabot.yml)).

If **Code scanning → Default setup** is still enabled in GitHub repository settings, disable it after this workflow is on `main` so scans do not also run on each push and pull request.

Before making the repository public, run a manual secret scan on history and review internal planning folders; see [deployment-plan.md](deployment-plan.md#phase-5-public-repository).

## Scope for vulnerability reports

**In scope**

- Authentication, authorization, or session bypass.
- Cross-site scripting, CSRF, or injection in nerdik application code.
- Insecure direct object reference on events, activities, slots, or user data.
- Server misconfiguration documented in this repo that leads to exposure when following our deployment guides.
- Dependency issues reproducible in the application with a clear impact.

**Out of scope**

- Denial-of-service against public endpoints without a fixable application defect.
- Issues in third-party services (Google, Facebook, hosting provider) outside this codebase.
- Missing security headers or TLS settings on deployments that ignore [deployment.md](deployment.md).
- Vulnerabilities in outdated, unsupported commits with no path to upgrade on `main`.
- Social engineering or physical access attacks.

## Related documentation

- [deployment.md](deployment.md) — production checklist and post-deploy verification
- [ci-cd.md](ci-cd.md) — automated testing and image publishing
- [deployment-plan.md](deployment-plan.md) — roadmap including public-repo considerations
