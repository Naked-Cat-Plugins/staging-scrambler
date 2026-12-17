=== Staging Scrambler ===
Contributors: nakedcatplugins, webdados
Tags: staging, privacy, gdpr, anonymize, woocommerce
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Makes a staging copy safe to work on, by people or AI assistants: fake customer data, no emails or real payments.

== Description ==

A staging copy of a shop holds the same customers, orders and settings as the live website. Anyone working on it, a developer, an agency or an AI tool, sees real personal data, and the copy can still email customers, charge cards, sync orders to outside services and get indexed by search engines.

Install Staging Scrambler **on the staging copy only** and run it before anyone works on it, especially before you let an AI assistant read the database or the admin. The assistant then sees obviously fake customers instead of real people.

= Scramble personal data =

* Customer accounts and WooCommerce orders get fake names, emails, phone numbers, companies and street addresses. City, state, postcode and country are kept, because they drive shipping and tax.
* The same person gets the same fake values everywhere, so an account, its orders, their notes and its reviews keep matching.
* Fake values are visibly fake, so nobody mistakes them for a real person: names become “First-3F9A Last-7B2E” and streets “Street-5E0B 142”.
* Fake emails end in “@example.invalid”, a domain that can never receive mail.
* Order notes keep their text, with the order’s own name, email, phone and address replaced, plus any email, international phone number and IBAN.
* Comments and reviews keep their text, with the author’s name, email, IP address and website replaced.
* Every customer password is replaced, and sessions and saved payment methods are deleted.
* Staff accounts (anyone who can edit posts or manage WooCommerce) and their orders are never touched.
* Works with both WooCommerce order storages (HPOS and posts).
* Known plugins’ own tables, such as MailPoet’s subscribers, are scrambled too.

After the scrambling, every table of the site, plugin tables included, is searched for any original email that survived, and the report says where.

= Stop the copy from reaching the outside world =

* Email is blocked and logged.
* HTTP requests to hosts outside an allowlist are blocked and logged with their method and host. The copy’s own address, localhost and WordPress.org stay allowed, and you can add more hosts.
* Online payment gateways are put in test mode or hidden; bank transfer, cheque and cash on delivery stay available. WooCommerce Subscriptions renewals and webhooks are stopped.
* Scheduled tasks are held, except WordPress maintenance.
* Plugins that reach outside services (newsletters, invoicing, marketplaces, shipping) are deactivated.
* Search engines are asked not to index the copy.
* Visitors who are not logged in get a maintenance page; a secret link lets testers browse as guests.
* `WP_ENVIRONMENT_TYPE` is set to “staging” in wp-config.php, for this copy’s folder only.

These guards only act at the address where the copy was confirmed. If the database is used at another address, they switch themselves off and ask again.

= Safe by design =

* The production website’s address is asked for on the first run. If the database is later used there (copied back by mistake, for example), the tools refuse to run.
* The scrambling cannot be undone, so it needs a dry run first, the copy’s address typed to confirm, and a confirmed backup.
* Everything else is undone with Restore.

= WP-CLI =

`wp nakedcat-staging-scrambler run | status | restore | known-plugins`. Run `wp help nakedcat-staging-scrambler run` for every argument.

= Limits =

Names of other people typed in free text (order notes, comments) cannot be detected and are kept. Other plugins that keep personal data in their own tables are not scrambled: the final report shows where.

== Frequently Asked Questions ==

= Can I install it on the production website? =

No. Install it on the staging copy only. If the copy’s database is later used at the production address, the tools refuse to run there, but the plugin has no reason to be on a live website.

= Can the scrambling be undone? =

No. Make a backup of the copy before running it. The other tools are undone with Restore.

= Does it work on multisite? =

The guards do, the scrambling does not. Each site is confirmed at its own address and has its own production address and guards. Environment type and plugins active for the whole network are handled from the main site. With WP-CLI, `--network` runs, shows or restores every site at once, lists the sites it confirms and asks before it runs. Give the dry run `--production-url` too when the main site has no production address yet. The `--network` commands are tested on subdirectory networks, and the automated tests also pass on a subdomain network. Mapped domains and WooCommerce on a network are not tested yet.

= Are staff accounts scrambled? =

No. Accounts that can edit posts or manage WooCommerce are kept, with their orders and comments, and the dry run lists them.

== Changelog ==

= 0.3 - 2026-12-17 =
* [TWEAK] The Portuguese (Portugal) translation now includes the multisite network and outside request texts, and uses the same wording as the rest of the plugin
* [DEV] Tested up to WordPress 7.2-RC3-65782 and WooCommerce 11.4.0-beta.1

= 0.2 - 2026-12-17 =
* [NEW] Block outside requests: the copy sends no HTTP request to a host outside an allowlist (its own address, localhost and WordPress.org, plus hosts added in the options, with `--allow-hosts` or with a filter), and logs the last 100 blocked requests with their method and host
* [NEW] Deactivate known plugins now covers the Gravity Forms Webhooks, Zapier, Mailchimp and Google Analytics add-ons, which send form entries to outside services
* [NEW] Scrambling also removes the customer search index that Shop as Customer Pro keeps in each account (name, login and email), so those details are no longer left behind in the copy
* [NEW] Portuguese (Portugal) translation, in both the pre-1990 and the 1990 Orthographic Agreement spelling
* [NEW] The guards work on multisite networks, per site, with `--network` in WP-CLI to run, show or restore every site at once. `run --network` lists the sites it arms and asks before the first one. Scrambling stays unavailable on networks
* [DEV] The known plugins list can name user meta keys to delete (`user_meta`) and plugins that stay active (`deactivate` set to false), and the README table of known plugins is built from it with `bin/known-plugins-table.php`
* [DEV] Tests for the `--network` commands, run against a stand-in for WP-CLI, covering the plan, the question before arming, each site's own run and restore
* [DEV] Tested up to WordPress 7.2-RC3-65782 and WooCommerce 11.4.0-beta.1

= 0.1 - 2026-12-08 =
* [NEW] Scramble customer accounts, orders, order notes, comments and reviews with fake names, emails, phone numbers and addresses that stay the same for the same person everywhere, keeping staff accounts and their orders untouched
* [NEW] Stop a staging copy from reaching the outside world: email blocked and logged, payment gateways in test mode or hidden, scheduled tasks held, known plugins deactivated, search engines discouraged, and a login wall for visitors with a bypass link for testers
* [NEW] Run from Tools > Staging Scrambler or with WP-CLI, with a dry run, a final report of any customer email still found in the database, and Restore for everything that can be undone
* [DEV] Tested up to WordPress 7.2-RC3-65782 and WooCommerce 11.4.0-beta.1
