# Changelog

All notable changes to `a2zwebltd/laravel-affiliate` will be documented in this file.

## [1.5.0] - 2026-12-20

### Added
- **Link click tracking.** Every GET visit through `?aff=CODE` for a pending or approved partner adds one click to a new `affiliate_clicks` table (one row per partner, day and landing page). Crawlers and link-preview fetchers are skipped; refreshes count again. Toggle with `affiliate.track_clicks` (env `AFFILIATE_TRACK_CLICKS`, default `true`). A failed write is reported and never breaks the page.
- Partner dashboard shows "Link clicks in the last 30 days" under the referrals card. `PartnerStatistics::for()` returns a new `link_clicks_30_days` key (stats cache key bumped to `v3`).
- Nova: the partner resource shows "Link clicks (30 days)", an "Applied" column on the index and a "Link clicks" list (new read-only `AffiliateClick` resource, registered by `NovaIntegration::resources()`, hidden from navigation).
- Nova: new `Application` filter on partners, **on "Applied" by default**. Partner rows are created when a user first sees their link, so most pending rows never applied; the list now opens on real applications. Clear the filter or pick "Not applied (link only)" to see the rest.

### Upgrade notes
- Run `php artisan migrate` (new `affiliate_clicks` table).
- New `__()` string in `partials/state-approved` (`Link clicks in the last 30 days: :count`); add it to your JSON translations. Re-sync a published `state-approved` override.

## [1.4.1] - 2026-11-10

### Changed
- **Partner dashboard explains a blocked payout request.** Instead of "You already have an open payout request." the card now names the request that blocks a new one, with its amount and date. An approved but unpaid request reads "Your payout is on its way" (with the payout destination) and the KPI badge shows "PAYOUT IN PROGRESS". A pending request says it is awaiting review and how to cancel it. The Payouts table shows readable, translatable status labels ("Awaiting review", "Approved, payment on its way", "Paid", ...) instead of the raw status.
- `PartnerStatistics::for()` returns a new `open_payout_request` key (`id`, `status`, `net_amount_cents`, `requested_at`, `decided_at`, or `null`).

### Upgrade notes
- New `__()` strings in `partials/state-approved`; add them to your JSON translations. Re-sync a published `state-approved` override.

## [1.4.0] - 2026-11-05

### Fixed
- **Commissions on refunded revenue.** A refund issued after a month was closed was never reflected: re-running `close-month` skipped a referral whose revenue had dropped to 0, and requested/paid rows were never revisited. `affiliate:close-month` now reconciles the previous `affiliate.refund_reconciliation_months` (default 3, env `AFFILIATE_REFUND_RECONCILIATION_MONTHS`, 0 disables): still-closed commissions are recalculated (down to 0), and requested/paid commissions get an automatic `subtraction` adjustment for the refunded part, dated in the closing month so it nets off the next payout. Re-runs never claw back twice.
- Boost skill: the sample Stripe resolver read `Invoice.amount_refunded`, which doesn't exist, so refunds were never deducted. It now expands the charge and uses `charge.amount_refunded` / `post_payment_credit_notes_amount`.

### Upgrade notes
- Make sure your `RevenueResolver::revenueForUserInMonth()` returns revenue net of refunds and isn't cached forever for past months.
- Automatic adjustments have `admin_user_id` = 0 and a reason starting with `Automatic refund reconciliation`.

## [1.3.0] - 2026-09-23

### Fixed
- `vendor:publish --tag=affiliate-views` now publishes `resources/views/blade` to `resources/views/vendor/affiliate` and `resources/views/livewire` to `resources/views/vendor/affiliate-livewire`, the directories Laravel reads overrides from. Previously it copied into `vendor/affiliate/{blade,livewire}`, so published overrides were silently ignored. Move any files from those old folders.
- The default `affiliate.partner_statement_view` (`affiliate::partner-statement`) now ships with the package, so the partner statement page works without a host view. An empty configured value falls back to it.
- Statements can no longer be issued in the name of the placeholder "Acme Ltd." entity. The `affiliate_statements.issuing_entity` defaults are now `null`. Generating, issuing or completing a payout throws `IssuingEntityNotConfigured` and logs an error while `code` or `legal_name` is empty, or while any field still holds a pre-1.3.0 placeholder, which also covers a previously published config file. Payout completion checks before marking the request paid.
- README: the resolver example now uses the real `RevenueResolver` methods, attribution is documented as automatic (global middleware plus `Registered` listener, no `affiliate.capture` alias), and the referral threshold counts all referrals.

### Added
- `affiliate-views-blade` and `affiliate-views-livewire` publish tags.
- `A2ZWeb\Affiliate\Support\IssuingEntity` validator and `A2ZWeb\Affiliate\Exceptions\IssuingEntityNotConfigured`.
- Laravel Boost resources: the `resources/boost/guidelines/core.blade.php` guideline and the `affiliate-integration` skill.

### Upgrade notes
- Set `AFFILIATE_STATEMENTS_ENTITY_CODE` and `AFFILIATE_STATEMENTS_LEGAL_NAME` (plus address, country, company number and tax note as needed) before the next payout. If you published `config/affiliate_statements.php` from an older version, remove its Acme defaults or delete the file.
- Move published views from `resources/views/vendor/affiliate/blade/*` to `resources/views/vendor/affiliate/*`, and from `resources/views/vendor/affiliate/livewire/*` to `resources/views/vendor/affiliate-livewire/*`. They will then take effect, so delete any that are unmodified copies.

## [1.2.0] - 2026-09-01

### Added
- Nova `AffiliatePartner` resource now shows referral count and referred revenue (attributed spend from `source_amount_cents`, excluding reversed commissions) on index and detail, shows `Total Earned (cents)` on the index, and lists the partner's referrals via a `HasMany` panel.
- Nova `AffiliateReferral` resource shows per-referral attributed revenue.
- `nova.laravel.com` composer repository declared for the `laravel/nova` dev dependency.

## [1.0.0] - 2026-04-30

### Added
- Engine: `AffiliatePartner`, `AffiliateReferral`, `AffiliateCommission`, `AffiliateCommissionStatement`, `AffiliateCommissionStatementLine`, `AffiliateAdjustment`, `AffiliatePayoutRequest`, `AffiliateTermsAcceptance` models with 13 timestamped migrations.
- Opt-in partner workflow: application form, terms acceptance, eligibility check (`EligibilityChecker`), affiliate code generation (`AffiliateCodeGenerator`).
- Referral attribution via `CaptureAffiliateReferral` middleware and the `HasAffiliateProgram` model concern, with cookie-based attribution and pluggable resolvers.
- Pluggable contracts: `RevenueResolver` (your billing source of truth) and `ReferredUserInfoResolver` (display data for the partner dashboard), with null defaults shipped.
- Monthly commission closure (`CloseMonthCommand`, `MonthlyCloser`, `CommissionCalculator`) producing immutable statements that snapshot partner billing and rates at issue time.
- Commission statement generation (`CommissionStatementGenerator`, `CommissionStatementIssuer`, `CommissionStatementPaymentRecorder`, `StatementNumberGenerator`) with PDF export via `barryvdh/laravel-dompdf`.
- Admin adjustments via `AffiliateAdjustment`, including `commission_rate_bp` overrides per adjustment.
- Partner-initiated payout requests with admin completion workflow (`PayoutRequestService`, `PayoutCompletionWorkflow`).
- Events: `ApplicationSubmitted`, `ApplicationApproved`, `ApplicationRejected`, `MonthClosed`, `StatementIssued`, `StatementCancelled`, `StatementPaid`, `PayoutRequested`, `PayoutApproved`, `PayoutPaid` — with admin and partner notifications.
- Blade + Alpine partner dashboard (routes opt-in via config) and supporting views: partner detail, statements list, payout request flow, emails.
- Optional Nova 5 layer: resources, actions, admin menu — registered automatically when `laravel/nova` is installed.
- Optional Livewire layer (auto-registered only when `livewire/livewire` is installed): `PartnerDashboard`, `ApplicationForm`, `PayoutDetailsForm`, `PayoutRequestForm`.
- Artisan commands: `affiliate:close-month`, `affiliate:recalc-partner`, `affiliate:migrate-from-jijunair` (legacy migration helper).
- Auto-discovered service provider with publishable config, migrations, views, and translations.
- Two config files: `affiliate.php` (engine, attribution, routes, defaults) and `affiliate_statements.php` (issuing entity snapshot, PDF settings).
- Translation scaffolding under `resources/lang/`.
