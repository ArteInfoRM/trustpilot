# Changelog

## [2.50.881] - 2026-12-29

Independent adaptation of Trustpilot 2.50.880 for PrestaShop 8.x / 9.x.

- Remove the built-in update command and downloader. Replace the old updater file with an inert guard during upgrades.
- Move settings and order synchronization to the employee-authenticated back office.
- Move the Trustpilot tab under Modules and migrate previous hook registrations while preserving settings.
- Process saved order status changes once per history entry within a request.
- Update PHP compatibility, refresh category widgets after listing changes and restrict product lookups.
- Remove the original marketplace identifier from the independently maintained build.
