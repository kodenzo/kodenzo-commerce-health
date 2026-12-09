# Kodenzo Commerce Health

A free WordPress plugin that checks a WooCommerce store's setup and explains what to fix.

[Download from WordPress.org](https://wordpress.org/plugins/kodenzo-commerce-health/) · [Product page](https://kodenzo.com/commerce-health/) · [Video walkthrough](https://www.youtube.com/watch?v=8C4xijPm3L4)

![Overview screen with health score and priority issues](https://ps.w.org/kodenzo-commerce-health/assets/screenshot-1.jpeg)

## What it does

- **36 read-only checks** across seven categories: checkout and cart pages, payment gateway setup, recent failed orders, shipping and tax, WP-Cron and Action Scheduler, database, performance, configuration, security and updates.
- **A 0 to 100 health score**, with a plain-language explanation and next step for each problem.
- **Reports** as CSV or PDF, plus results on the WordPress Site Health screen.
- **Store activity** for the last 7 days, a store health email, and a warning when a steady store stops getting orders.
- **Manual test order** to try the basic checkout.
- **WP-CLI** (`wp kodenzo-ch scan`), a REST API and developer hooks.

The checks change nothing on your site. No data is sent to Kodenzo or anyone else.

## Requirements

- WordPress 6.0 or later
- PHP 8.1 or later
- WooCommerce for the store checks (other checks run without it)

## Installation

The easiest way is from your WordPress dashboard: **Plugins → Add New**, search for "Kodenzo Commerce Health", then install and activate.

To install from this repository, download the code and place it in `wp-content/plugins/kodenzo-commerce-health/`, then activate it.

Open **Kodenzo Commerce Health** in the wp-admin menu and click **Scan store**.

## Limits

- Checks run when you start a scan, not continuously.
- No check or test order proves that your real payment methods will charge a customer. The test order uses a hidden test payment method and does not test shipping, tax or coupons.

## Developer hooks

| Hook | Use |
|---|---|
| `kodenzo_ch_register_diagnostics` | Add your own checks |
| `kodenzo_ch_issue_changed` | Runs when an issue is new, reopened or changes severity |
| `kodenzo_ch_alert_recipients` | Change who receives alert emails |

## Commerce Health PRO

[Commerce Health PRO](https://kodenzo.com/products/commerce-health/) is a separate, optional paid add-on for background monitoring of payments, checkout errors, plugin changes and checkout speed, with scheduled test orders and email alerts. It is not part of this repository.

## Help and bug reports

- Questions and bugs: [WordPress.org support forum](https://wordpress.org/support/plugin/kodenzo-commerce-health/) or this repository's Issues.
- Security problems: please email hello@kodenzo.com instead of opening a public issue.

Releases are published on WordPress.org; this repository follows them.

## License

GPL v2 or later. See [LICENSE](LICENSE).

Made by [KODENZO LLP](https://kodenzo.com/).
