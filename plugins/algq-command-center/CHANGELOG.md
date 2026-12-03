# Changelog

## 1.3.0

- Adds the protected executive transaction shortcodes and reference panels.
- Preserves existing Funding Track and administration screens.

## Unreleased

- Added an ARE-branded Funding Track panel to the Admin Command Center dashboard.
- Added requested, committed, funded, funding-gap, commitment-coverage, and funded-coverage views.
- Added capital-source and funding-record counts plus recent funding activity.
- Funding data is consumed through a read-only integration filter so Funding Tracker remains authoritative for capital records.
- Added a clear empty state when live Funding Tracker data is unavailable.

## 1.2.0 — 2026-08-08

- Added granular Command Center capabilities for view, manage, export, audit, and system commands.
- Added `[algq_admin_dashboard]` compatibility alias.
- Added `[algq_command_center_health]` shortcode.
- Expanded executive KPIs across acquisition, underwriting, offers, contracts, closings, buyers, funding, documents, signatures, and automation.
- Expanded health checks to WordPress, PHP, database, scheduled processing, REST, mail, storage, protected foundation plugins, Marketplace, Digital Store, and WooCommerce Bridge.
- Added safe administrator commands for health refresh, metrics refresh, page reconciliation, capability reconciliation, and Command Center cache clearing.
- Added audit-provider bridge without creating a competing authoritative audit log.
- Hardened CSV export against spreadsheet formula injection.
- Added print/PDF-ready executive reporting.
- Reworked generated routes to `/command-center/`, `/plugin-command-center/`, `/plugin-command-center-start/`, and `/plugin-command-center-docs/`.
- Ensured generated WPBakery content closes with `[/vc_column_text]`.
- Preserved existing page content by creating pages only when missing.
- Updated responsive blue/gold/teal Command Center interface.

## 1.1.0

- Added normalized platform health checks.
- Added secured CSV and print-ready reporting.
- Expanded KPI collection and extension filters.
- Raised baseline to WordPress 6.8 and PHP 8.2.

## 1.0.0

- Initial Command Center release.
