# Security review — 18 December 2026

## Scope and assurance level

This is an internal source/configuration review and automated security check of the local Laravel 10 application. It is not an independent third-party penetration test, formal security certification, or production sign-off.

Verified runtime: Laravel 10.50.5, PHP 8.1.12, local XAMPP/MySQL.

## Findings and actions

### High — unsupported application/runtime baseline

The project remains on Laravel 10 and PHP 8.1 because the owner explicitly requested no version/runtime upgrade. Both are outside upstream security support. `composer audit --locked` currently reports 38 advisories affecting three installed packages: `laravel/framework`, `laravel/pint`, and `nesbot/carbon`. Do not expose this stack to the public internet or production filing data while these advisories remain unresolved. No dependency upgrade was performed.

### Medium — external status polling did not share the transmission safety switch

The status polling service previously checked test mode and credentials but did not enforce the configured test-transmission safety switch. This meant an existing test submission could potentially trigger an external status request while new test transmissions were disabled.

**Fixed:** the poller now refuses to send any request unless `CH_XML_TEST_SUBMISSION_ENABLED` is explicitly enabled. A regression test confirms that the default-disabled state sends no HTTP request. The local environment remains disabled.

### Medium — privileged roles were mass assignable on the User model

The User model included `is_admin` and `is_accountant` in its mass-assignment allow-list.

**Fixed:** role flags have been removed from `$fillable`. Privileged role changes remain explicit server-side operations. A regression test confirms mass assignment cannot grant either role.

### Medium — insecure default administrator seeder password

The administrator seeder contained a hard-coded weak password.

**Fixed:** creating a new administrator now requires `ADMIN_USER_PASSWORD` with at least 16 characters. Existing administrator passwords are not overwritten unless the variable is explicitly supplied. Role assignment uses `forceFill` inside the trusted seeder.

### Existing controls observed

- Web routes are authenticated and use Laravel's CSRF middleware.
- Session encryption and HttpOnly cookie settings are enabled in the local config.
- Security response headers are applied globally; authenticated responses use `Cache-Control: no-store, private`.
- Company authentication code and gateway API credentials use Laravel encrypted casts.
- Approved filing snapshots are guarded against update/delete.
- CSV import limits, formula-injection checks and financial balance checks have feature tests.
- Organization-isolation tests pass for accountant review and submission history.
- Public registration is disabled by default and has a regression test.

## Automated checks

- Targeted polling and role-hardening tests: 8 passed, 36 assertions.
- Full PHP 8.1 / Laravel 10 suite after the latest hardening changes: 96 passed, 405 assertions.
- Production npm dependency audit: 0 vulnerabilities.
- Composer audit: 38 advisories; audit command exits non-zero.
- PHP syntax check for backup script and PowerShell parser check: passed.
- Browser-based end-to-end checks: not run; the connected browser extension did not provide an originating browser context during this session.
- Independent third-party security review: not completed.

## Operational configuration

- Local `.env` remains `APP_ENV=local` with local debug enabled for development; it has not been switched to production settings.
- `.env.example` now defaults `APP_DEBUG=false`.
- Before any production deployment: set `APP_ENV=production`, `APP_DEBUG=false`, HTTPS-only URLs/cookies, trusted proxy allow-list, least-privilege DB account, private storage, secure mail transport, secret rotation and monitored backups.
- Companies House test and live transmissions remain disabled. No external submission or status poll was performed.

## Release decision

**Not production-ready.** The unsupported Laravel/PHP baseline and 38 Composer advisories are release blockers under the owner's current version constraint. Browser E2E and an independent third-party security assessment are also outstanding.
