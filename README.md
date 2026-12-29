# Trustpilot reviews for PrestaShop

Tecnoacquisti.com® maintains this independent adaptation of Trustpilot's PrestaShop module 2.50.880. Our version **2.50.881** keeps the technical name `trustpilot` so shops can upgrade an existing installation. This repository is independent of Trustpilot.

## Compatibility

- PrestaShop 8.x / 9.x
- Local source tests covered PrestaShop 8.2.8 with PHP 8.1.34 and PrestaShop 9.2.1 with PHP 8.5.12.
- The module requires PHP cURL, JSON support and access to Trustpilot services. Use a PHP version supported by your PrestaShop installation.

We tested installation, upgrade from 2.50.880, settings, order events and uninstallation in isolated shops. Invitation and historical order requests used simulated responses. Live account linking, hosted widgets, email delivery and installation from the ZIP remain unverified.

## Installation and upgrade

1. Back up the database and the existing module directory. Try the upgrade on a staging shop first.
2. Use the installable ZIP with a single top-level `trustpilot/` directory. Alternatively, place the contents of the tagged source tree in `modules/trustpilot/` and omit development files.
3. In Module Manager, install the module or run the upgrade for the existing installation. Avoid uninstalling before upgrading because uninstallation clears settings.
4. Clear PrestaShop and browser caches. Open **Modules > Trustpilot** with an employee account that has permission to edit the module.
5. Check the selected shop, connection, invitation triggers, product identifiers and TrustBox placements. Use test orders and controlled recipients before enabling invitations. Review the date range before starting a historical sync.

## What changed

The module no longer downloads or installs its own updates. Review future versions manually. Installing another package with the same technical name can overwrite this adaptation.

Order status handling uses the saved order history event. The module ignores repeat delivery of the same history entry within a request. Separate requests and distinct history records can still produce separate events. A Trustpilot response requesting product details can require a second API call.

## Data and support

The integration uses remotely hosted scripts, widgets and administration tools. Depending on configuration it sends customer names, email addresses, order references, status and product information to Trustpilot. Review your account settings and data flows before connecting a live shop.

Report issues with this adaptation at https://github.com/ArteInfoRM/trustpilot/issues. For private security reports see SECURITY.md.

## License

Licensed under the Open Software License version 3.0. See LICENSE.txt and THIRD-PARTY-NOTICES.md for attribution and modification details.
