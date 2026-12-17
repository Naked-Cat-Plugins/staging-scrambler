# Changelog

#### 0.3 - 2026-12-17
* [TWEAK] The Portuguese (Portugal) translation now includes the multisite network and outside request texts, and uses the same wording as the rest of the plugin
* [DEV] Tested up to WordPress 7.2-RC3-65782 and WooCommerce 11.4.0-beta.1

#### 0.2 - 2026-12-17
* [NEW] Block outside requests: the copy sends no HTTP request to a host outside an allowlist (its own address, localhost and WordPress.org, plus hosts added in the options, with `--allow-hosts` or with a filter), and logs the last 100 blocked requests with their method and host
* [NEW] Deactivate known plugins now covers the Gravity Forms Webhooks, Zapier, Mailchimp and Google Analytics add-ons, which send form entries to outside services
* [NEW] Scrambling also removes the customer search index that Shop as Customer Pro keeps in each account (name, login and email), so those details are no longer left behind in the copy
* [NEW] Portuguese (Portugal) translation, in both the pre-1990 and the 1990 Orthographic Agreement spelling
* [NEW] The guards work on multisite networks, per site, with `--network` in WP-CLI to run, show or restore every site at once. `run --network` lists the sites it arms and asks before the first one. Scrambling stays unavailable on networks
* [DEV] The known plugins list can name user meta keys to delete (`user_meta`) and plugins that stay active (`deactivate` set to false), and the README table of known plugins is built from it with `bin/known-plugins-table.php`
* [DEV] Tests for the `--network` commands, run against a stand-in for WP-CLI, covering the plan, the question before arming, each site's own run and restore
* [DEV] Tested up to WordPress 7.2-RC3-65782 and WooCommerce 11.4.0-beta.1

#### 0.1 - 2026-12-08
* [NEW] Scramble customer accounts, orders, order notes, comments and reviews with fake names, emails, phone numbers and addresses that stay the same for the same person everywhere, keeping staff accounts and their orders untouched
* [NEW] Stop a staging copy from reaching the outside world: email blocked and logged, payment gateways in test mode or hidden, scheduled tasks held, known plugins deactivated, search engines discouraged, and a login wall for visitors with a bypass link for testers
* [NEW] Run from Tools > Staging Scrambler or with WP-CLI, with a dry run, a final report of any customer email still found in the database, and Restore for everything that can be undone
* [DEV] Tested up to WordPress 7.2-RC3-65782 and WooCommerce 11.4.0-beta.1
