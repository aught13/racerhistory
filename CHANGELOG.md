# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres (at the moment) to semantic versioning *starting with pre-release identifiers*.

## [Unreleased]

### Added

- Basketball Stats reports now include scope-aware titles and Team columns, plus Totals, Per Game, and availability-filtered Advanced views for season, career, and game stats. The selected view is reflected in the URL for shareable filtered reports.
- Public basketball advanced-stat views include an in-page glossary popover with metric definitions and formulas.
- Public sport/team scope URLs use globally unique base team names; numeric team IDs remain supported for existing links.
- Basketball box-score previews support automatic source-team matching with a manual override, and require an applied mapping before saving when teams cannot be matched.

### Changed

- Completed-game social previews now include both team scores; games without both scores show the matchup and date instead.
- Stats report tabs use consistent theme-aware colors and active/focus states in light and dark modes.
- SearchBuilder controls now render on Stats and Games tables, and URL filters restore correctly.

## [4.1.3] - 2026-11-15

### Added

- Basketball basic and advanced box-score views for games and seasons, per-game season stats, and advanced career metrics.
- Statistical-leader highlights in player box scores and game team comparisons, including Four Factors.
- Scheduled games without results remain viewable with expanded series history and navigation back to the season.

### Changed

- Basketball game, season, and career stat tables hide unavailable rows, columns, and tabs; box-score tabs have improved dark-mode styling.
- Homepage featured articles use hero crops when available, and blog lead stories display photo credits.
- Local E2E workflows clear CakePHP's model cache after tests.

### Fixed

- Corrected basketball advanced-stat calculations, including AST% and Points Produced.
- Pinned homepage articles without a hero image now remain visible.

## [4.1.2] - 2026-11-14

### Added

- A dedicated Admin Advertising area for managing provider settings and campaigns across the site's existing ad placements.
- Site-wide sponsor campaigns and content sponsorship targeted by sport, team, or both. When both filters are selected, both must match; targeting follows game, season, stats, and related blog content.
- Public person pages now separate published biography posts from other person-tagged stories.

### Changed

- Moved advertising provider settings and placement configuration out of Site Options into dedicated advertising tables; the migration preserves existing provider settings and ads.
- Standardized team and opponent display names across game, season, roster, statistics, and admin views; opponent abbreviations now support up to 30 characters.
- Refined navigation styling and accessibility.

### Fixed

- Tag-creation failures now display the server response and keep the modal open.
- Improved frontend controller cleanup and popup-form event handling across Turbo navigation.

### Removed

- Removed the standalone `persons.bio` field and editor; person biographies are managed as tagged blog posts.

### Documentation

- Documented the reusable popup form's `admin:popup-option-added` bubbling event and configurable success events.

## [4.1.1] - 2026-10-18

### Added

- URL-backed public sport and team browsing, defaulting to all sports and teams. The selected scope filters Seasons, Games, and People and is preserved across public navigation; a team selection implies its sport.
- A profile-local `show_all_history=1` override for People pages and explicit supported-sport selection for Stats.
- Normalized role grants for all sports, selected sports, or selected teams, with per-list Admin filters and server-side enforcement across team-owned records.
- Previous and next game navigation in the admin game view.
- Sorting and search controls for basketball player game logs.
- **NCAA LiveStats basketball box-score importer** for admins, supporting legacy and modern HTML, official PDFs, pasted text, and partial CSV imports. It can import player rows, final and period team totals, scoring breakdowns, attendance, period scores, and officials; play-by-play and shot-chart data are excluded.
- **Optional import controls** let admins select individual player rows and stat fields, with a period-wide checkbox for team and opponent totals that preserves individual selections.
- **Starter (`GS`) data in game imports** for player rows, including opponent player rows.

### Changed

- Season-page ad placements now show the news slot before the game log when a preview or recap is available, and place the below-content slot between the game log and season statistics.
- Season hero images display the full source image without a fixed-height crop.
- Basketball game and season `MIN` columns now use `DECIMAL(6,2)` storage for minute values.
- Admin Teams, Team Seasons, and Games lists support sport/team filters; filters do not replace role-based authorization.
- Team Season Admin stats visibility now follows the registered stats capability while retaining only the existing Basketball stats module.
- Deployment permission checks include the PDF extraction directories. CI installs GD and fails the E2E setup if the CakePHP server does not become ready.
- Expanded basketball importer regression coverage across modern and historical HTML, overtime, partial CSV imports, and game-result fields.

### Fixed

- Large box-score preview saves no longer lose CakePHP FormProtection fields when PHP truncates multipart requests; the webroot config raises both `max_input_vars` and `max_multipart_body_parts` for supported PHP SAPIs.
- Modern Sidearm detail tables keep styled game totals separate from period values, so an aggregate rebound total is not presented as a quarter stat. Missing source period values remain blank.
- Role data-scope migration now matches the unsigned team key and can recover from partial migration runs while preserving legacy role access.
- Modern overtime periods now map to the game's configured overtime fields; cumulative detail totals are not mistaken for overtime stats, and missing period defensive rebounds are derived from total minus offensive rebounds.
- Season statistics and player game-log DataTables now initialize after their dependencies load, including on direct navigation and Turbo frame loads.
- Image storage now rejects paths blocked by files and reports failures when missing image variants cannot be restored.

### Removed

- **Unauthenticated `/api/v1` JSON API** routes and controllers. Former API endpoints, including the health check, now return 404.

## [4.0.0] - 2026-08-30

This is the official V4 release of RacerHistory, representing the fourth generation of the site: V1 was the original procedural implementation, V2 was the OOP rewrite, V3 was the FuelPHP application, and V4 is the current CakePHP 5 platform.

### Added

- **Official V4 release architecture**: finalized the CakePHP 5 application as the production platform for racerhistory.com.
- **Modular frontend runtime**: route-based module system, Vite-managed asset loading, Turbo/Stimulus startup, lazy-loaded controllers, and runtime initialization patterns replacing the previous monolithic JS approach.
- **Ad management and layout tooling**: Google Ads lifecycle handling, responsive ad slot behavior, publisher configuration via `SiteOptions`, and cleanup of legacy script/markup duplication.
- **Social media metadata handling**: social image metadata, share-friendly previews, and JSON-normalized social links across user management and page rendering.
- **Blog content enhancements**: content service for rendering article images with credits, tag filtering, and improved frontend layout components.
- **Client-side validation and security improvements**: file-size validation for uploads, tighter CSRF handling, and improved deployment checks for production readiness.
- **Expanded test coverage and diagnostics**: broader PHPUnit/Jest coverage, CI-safe E2E behavior, and targeted checks for admin, RBAC, and service lifecycle regressions.

### Changed

- **RBAC and admin hardening**: centralized request-level authorization, identity-scoped delete/bulk enforcement, improved UI gating, and more explicit admin access patterns. See [docs/RBAC_HARDENING.md](docs/RBAC_HARDENING.md).
- **Site options and configuration modernization**: admin sports configuration moved to `SiteOptions`, with canonical `sport_key` handling and runtime compatibility protections for legacy data.
- **Public and admin UI refresh**: AdminLTE 4 shell, sidebar behavior improvements, neutral sports terminology, mobile overlay handling, and more reliable navigation flows.
- **DataTables and Vite migration**: public DataTables runtime moved fully to npm-managed dependencies, with SearchBuilder compatibility, layout fixes, and deterministic dependency ordering.
- **Deployment and asset audits**: manifest validation, deployment checks for Vite outputs, stricter production readiness audits, and cleanup of obsolete frontend paths.
- **Release documentation refresh**: README and changelog updated for the official V4 launch and the production architecture baseline.

### Fixed

- **Admin auth and redirect regressions**: resolved redirect flow issues, delete-route guards, and navigation regressions in the admin area.
- **Ad lifecycle and script issues**: fixed duplicate script handling, size-observer behavior, responsive slot layout, and legacy markup cleanup.
- **Service worker and PWA reliability**: hardened registration timing and fallback behavior across browser startup conditions, with CI-safe test handling.
- **Frontend and test stability**: corrected DataTables date semantics, column width issues, dashboard layout assertions, and a range of Playwright/Jest regressions.
- **Data integrity and user management**: normalized social links to valid JSON, preserved validation context during user save failures, and improved backup handling for settings changes.
- **Page rendering and performance issues**: improved image fallback handling, blog rendering, and layout consistency across public pages.

### Security

- **Hardened admin authorization**: user and identity-scoped enforcement for privileged actions and bulk operations.
- **Improved validation**: safer upload handling, stricter request checks, and better protection against partial config resets.
- **Production hardening**: debug leakage prevention, stricter configuration checks, and safer deployment validation.

### Removed

- Legacy image-page JavaScript compatibility globals (`window.resetCrop`, `window.setRotation`, `window.setAspectRatio`, `window.resetAll`).
- Legacy `webroot/js/hotwire/application.js` fallback runtime entry from deployment-critical paths.
- Obsolete JavaScript coverage/debug tests that targeted removed runtime paths.

## [0.2.0-beta] - 2026-03-14

First beta release — application is feature-complete for initial production deployment.

### Added - Basketball Stats Integration

- **Season Totals Update Option**: "Update Season Totals" checkbox on Basketball Game Box final stats form (period Z) enabling direct aggregation of game box totals into season team &amp; opponent totals.
- **Service Layer Introduction**: New `BasketballStatsService` centralizes loading of basketball game statistics (team box, opponent box, periods, player stats, opponent player stats, team unattributed stats) for `GamesController::view()`.
- **Dedicated Controller**: New `Admin\StatBasketGameBoxController` handling game box (final) and per-period basketball stats management, reducing responsibilities in `Admin\GamesController`.

### Changed - Architecture & Separation of Concerns

- `Admin\GamesController` refactored to a minimal, sport-aware orchestrator: now only verifies basketball stats existence and delegates data assembly to the service layer.
- Basketball game stats UI controls reorganized into a single, clearer action group; opponent labels clarified; button routes updated to use the new controller.
- Improved maintainability by isolating season totals update logic inside `StatBasketGameBoxController::updateSeasonTotals()` with explicit handling for edits.

### Fixed - Basketball Stats

- Corrected opponent season totals persistence: replaced invalid lookup on non-existent `opponent_id` with proper `team_season_id` usage.
- Ensured hidden `game_id` propagation in player stat forms to fix prior save failures.
- Resolved PHPStan and PHPCS issues introduced during refactor.

### Added - Frontend & Hotwire

- Hotwire Turbo 8.x integration for SPA-like navigation without full page reloads.
- Hotwire Stimulus 3.x for progressive enhancement.
- ES module loaders for page-specific JavaScript initialization (DataTables, charts, search).
- All page loads initialize on both `DOMContentLoaded` and `turbo:load` events.
- Extracted shared admin JavaScript into `webroot/js/admin.js` and `webroot/js/admin.mjs`.

### Added - Image Pipeline

- Public image storage: `webroot/img/storage/{YYYY}/{MM}/UUID.ext` with JSON responses including `url` and `direct_url`.
- Image upload endpoints, `ImageProcessor` and variant generation (thumb/medium/WebP).
- Admin image browse/select UI with tagging and crop support.
- Reusable `element/image_with_fallback.php` for robust image rendering.

### Added - Blog Engine

- Public blog routes (`/blog`, `/blog/{slug}`) with published-only listing.
- Admin blog editor (`/admin/blog-posts`) with draft/publish workflow.
- TinyMCE integration with inline image uploads.
- Blog tagging reusing the same tag infrastructure as images.

### Added - Game Management System

- Smart sport-aware dynamic forms with AJAX loading of period/official fields.
- Business rule validation (season date ranges, future game restrictions, cumulative scoring).
- Multi-sport support: Basketball (halves/quarters), Football, Baseball.
- EAV attribute system for sport-specific game data (period scores, officials, attendance).

### Added - Basketball Season Statistics

- Complete CRUD for basketball team season statistics (player, team, opponent).
- Three new controllers: `StatBasketSeasonPersonController`, `StatBasketSeasonTeamController`, `StatBasketSeasonOpponentController`.
- Dynamic column filtering in stats display (hides columns with no data).
- jQuery DataTable integration with sorting, searching, and responsive design.

### Added - Basketball Game Statistics

- Complete CRUD for per-game box scores (player, opponent, team stats).
- Three new controllers: `StatBasketGamePersonController`, `StatBasketGameOpponentController`, `StatBasketGameTeamController`.
- Proper entity associations with team roster linkage.

### Added - Admin Management

- Sports management: add/edit/delete/bulk with configurable sport settings.
- Teams management: add/edit/delete/bulk with sport associations and gender classification.
- Seasons & Team Seasons management: rich text preview/recap with TinyMCE, image upload.
- Team Season Rosters management: add/edit/delete/bulk with inline DataTable and person search.
- Games management: add/edit/delete/bulk with sport-aware period/official tracking.
- Dynamic person AJAX search and inline person creation modal.
- Admin user management: approve/edit users, roles, first/last name support.

### Added - Production Tooling

- `bin/deploy.sh` production deployment script with auditing, migrations, and security checks.
- `bin/fix-permissions.sh` for file ownership and permission management.
- Jest + jsdom test suite (789 tests across 110 suites) with 91% statement coverage.
- PHPUnit test suite expanded to 983 tests / 2799 assertions.
- CI workflow: GitHub Actions for multi-PHP matrix, coverage upload to Codecov, static analysis.

### Changed - Code Quality

- Removed `console.log()` from production JavaScript; converted to `console.debug()`.
- Removed stale debug artifacts (`debug_service.php`, `psalm.xml`, `tests/manual_sport_test.php`).
- Updated `.gitignore` to exclude development-only status files.
- Cleaned stale TODO comments from templates.
- All quality gates passing: PHPStan (0 errors), PHPCS (clean), ESLint (clean), Prettier (clean).

### Security

- CSRF and FormProtection enabled globally.
- Authorization policies for request-level and entity-level checks.
- CDN integrity verification for external resources.
- Debug mode controlled via environment variable (defaults to false for production).

## [0.1.9-alpha] - 2025-12-30

### Added

- **Blog engine**: public blog routes (`/blog`, `/blog/{slug}`) with published-only listing.
- **Admin blog editor**: `/admin/blog-posts` add/edit/delete with draft/publish workflow.
- **Blog tagging + hero images**: posts support tags and `hero_image_id` integrated with the image selector/uploader.

### Changed

- **Image variants**: application config defines thumb/medium plus WebP variants (see `Application::bootstrap()`).
- **Documentation refresh**: README and supporting docs updated to reflect current app modules and architecture.

## [0.1.6-alpha] - 2025-11-08

### Added

- **Basketball Season Statistics System**: Complete CRUD management for basketball team season statistics
  - Player season statistics with team roster linkage (GP/GS/MIN and 18 stat fields: FGM, FGA, 3PM, 3PA, FTM, FTA, ORB, DRB, RB, AST, STL, BS, TRN, PF, TF, PTS)
  - Team season totals for unattributed plays (19 stat fields without GS)
  - Opponent season totals (19 stat fields without GS)
  - Three new controllers: `StatBasketSeasonPersonController`, `StatBasketSeasonTeamController`, `StatBasketSeasonOpponentController`
  - Four new admin templates (add/edit for player stats, edit for team/opponent stats)
  - Integration into TeamSeasons view template with conditional display for basketball (sport_id = 1)
  - Dynamic column filtering in stats display (hides columns with no data)
  - jQuery DataTable with sorting, searching, and responsive design
  - Proper entity associations: belongsTo TeamSeasonRosters (for players), belongsTo TeamSeasons (for team/opponent)

### Testing

- **19 New Unit Tests** for basketball season statistics controllers (343 total tests, 988 assertions)
  - StatBasketSeasonPersonControllerTest: 8 tests covering add GET/POST, edit GET/POST, delete, validation
  - StatBasketSeasonTeamControllerTest: 7 tests for edit GET/POST (create/update), delete
  - StatBasketSeasonOpponentControllerTest: 7 tests for edit GET/POST (create/update), delete
  - Three new test fixtures with realistic season totals data
  - Updated tests/schema.sql with three new stat tables

### Fixed

- Fixed association naming in Table models (TeamSeason → TeamSeasons for consistent naming)
  - StatBasketSeasonPersonTable: corrected belongsTo association to TeamSeasonRosters
  - StatBasketSeasonTeamTable: corrected belongsTo association to TeamSeasons
  - StatBasketSeasonOpponentTable: corrected belongsTo association to TeamSeasons
- Added comprehensive PHPDoc to all three season stat entities
- Added validation rules and buildRules to all three Table models
- Fixed controller type assertions and null-safe property access patterns
- All PHPStan errors resolved (0 errors)
- All PHPCS errors auto-fixed (13 violations in basketball_season_stats element)

## [0.1.5-alpha] - 2025-11-06

### Added

- **Basketball Game Statistics System**: Complete CRUD management for basketball game statistics
  - Player statistics with team roster linkage (GP/GS tracking, 18 stat fields)
  - Opponent player statistics with name-based tracking (no roster requirement)
  - Team-level statistics for plays not attributed to individuals (ORB/DRB/RB/TRN/TF/PTS)
  - Three new controllers: `StatBasketGamePersonController`, `StatBasketGameOpponentController`, `StatBasketGameTeamController`
  - Nine new admin templates for add/edit/view operations
  - Integration into Games view template with proper display of all stat types
  - Comprehensive validation: PTS required for players/opponents, GP defaults to 1, all team stats optional
  - Proper entity associations: belongsTo Games, Players link to TeamSeasonRosters

### Testing

- **26 New Unit Tests** for basketball statistics controllers (324 total tests, 914 assertions)
  - StatBasketGamePersonControllerTest: 13 tests, 97% coverage
  - StatBasketGameOpponentControllerTest: 8 tests, 97% coverage
  - StatBasketGameTeamControllerTest: 5 tests, 86% coverage
  - Three new test fixtures with proper database structures
  - Updated tests/schema.sql with all three stat tables

### Fixed

- Fixed association naming issues (TeamSeasons vs TeamSeason)
- Fixed property access for belongsTo associations (team_season_rosters → team_season_roster)
- Fixed team stats display (removed non-existent 'period' column, shows correct 6 fields)
- Fixed sorting with COALESCE for NULL-safe ordering
- All PHPStan errors resolved (type assertions, PHPDoc properties, proper initialization)
- All PHPCS violations auto-fixed (FQN references, DateTime namespace)

## [0.1.0-alpha] - 2025-08-10

### Added

- Initial CakePHP 5.x application skeleton and project structure.
- Authentication (login, register, logout, password reset) with CakePHP Authentication plugin.
- Admin prefixed area with access control (role & status checks) and dashboard.
- User management (listing, bulk activate/delete, registration toggle via `SiteOptions`).
- CSRF & FormProtection middleware/components; secure flash messaging.
- Error pages (`error400`, `error500`) with accessible, environment-aware templates.
- Bootstrap 5.3.2 integration, Bootstrap Icons, jQuery utilities.
- Reworked test suite (84 tests) with integration and model fixtures; unified identity helper.
- Migrations for initial schema and site options (autoId compatibility logic in CI).
- CI workflow (GitHub Actions) for multi-PHP matrix, coverage upload to Codecov, static analysis.

### Changed

- Inlined Authentication identifier config under Form authenticator to remove deprecation warnings.
- Simplified test identity injection to legacy session approach for stability.

### Fixed

- Resolved 500 errors in admin tests triggered by premature identity attribute injection.
- Eliminated deprecated `loadIdentifier()` warning by refactoring `Application::getAuthenticationService()`.
- Improved error template handling and layout selection to prevent rendering issues.

### Security

- Ensured CSRF and FormProtection remain enabled for admin and user routes during test runs.

---

Links:

- [4.1.3]: https://github.com/aught13/racerhistory/compare/v4.1.2...v4.1.3
- [4.1.2]: https://github.com/aught13/racerhistory/compare/v4.1.1...v4.1.2
- [4.1.1]: https://github.com/aught13/racerhistory/compare/v4.1.0...v4.1.1
- [4.0.0]: https://github.com/aught13/racerhistory/compare/v0.2.0-beta...v4.0.0
- [0.2.0-beta]: https://github.com/aught13/racerhistory/compare/v0.1.9-alpha...v0.2.0-beta
- [0.1.9-alpha]: https://github.com/aught13/racerhistory/compare/v0.1.6-alpha...v0.1.9-alpha
- [0.1.6-alpha]: https://github.com/aught13/racerhistory/compare/v0.1.5-alpha...v0.1.6-alpha
- [0.1.5-alpha]: https://github.com/aught13/racerhistory/compare/v0.1.0-alpha...v0.1.5-alpha
- [0.1.0-alpha]: https://github.com/aught13/racerhistory/releases/tag/v0.1.0-alpha
