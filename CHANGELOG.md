| Field | Value |
| --- | --- |
| Version | 2.1.0 |
| Last updated | 2026-12-03 |
| Owner | Magepow |

# Changelog

All notable changes to the Magepow Speed Optimizer module are documented in
this file.

## 2.1.0 - 2026-12-03

- Normalized the module against the Magento 2 extension standards.
- Refactored the response plugin to use constructor dependency injection and
  removed the direct `ObjectManager` usage and the block inheritance.
- Added the `magic:clean` CLI command with configurable table and directory
  lists.
- Added the `Cleanup` system configuration group, including the scheduled
  cleanup switch and the cron schedule option.
- Added a cron job that reuses the same cleanup service as the manual command.
  Scheduled cleanup is disabled by default and, when enabled, runs monthly on
  the first day at 3:00 AM unless another schedule is selected.
- Added typed configuration accessors in `Model/Config`.
- Fixed the lazy loading plugin reference error in the image fallback path.
- Replaced the unsupported Zend mobile user agent detection.
- Added `i18n/en_US.csv`, `LICENSE` and this changelog.
- Fixed the lazy loading script template to render through a CSP-safe view
  model.

## 2.0.0

- Initial public release.
