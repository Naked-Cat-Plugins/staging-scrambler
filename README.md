# Staging Scrambler

Makes a staging copy of a WordPress or WooCommerce site safe to work on. Run it before anyone works on the copy, especially before you let an AI assistant in: customers' personal data is replaced with values that are obviously fake, and the copy can no longer email customers, take real payments or send data to other services.

Install it **on the staging copy only**, never on the production website: download `nakedcat-staging-scrambler.zip` from the [latest release](https://github.com/Naked-Cat-Plugins/staging-scrambler/releases/latest) and upload it in **Plugins > Add New > Upload Plugin**.

## What it does

One **Run** with a list of tools. Each tool is a checkbox in **Tools > Staging Scrambler** and a value of `--tools` in WP-CLI, with the same ID.

| Tool | ID | Undo | On by default |
|---|---|---|---|
| Scramble users and orders | `scramble-users-orders` | No | Yes |
| Scramble comments and reviews | `scramble-comments` | No | Yes |
| Block email | `block-email` | Restore | Yes |
| Block outside requests | `block-outbound` | Restore | Yes |
| Payment gateways in test mode or hidden | `payments` | Restore | Yes |
| Hold scheduled tasks | `hold-scheduled-tasks` | Restore | Yes |
| Deactivate known plugins | `deactivate-plugins` | Restore | Yes |
| Discourage search engines | `discourage-search` | Restore | Yes |
| Login wall for visitors | `login-wall` | Restore | Yes |
| Set `WP_ENVIRONMENT_TYPE` to staging | `environment-type` | Restore | Yes |

### Scramble users and orders

Every customer account and order gets fake values for first and last name, company, street address lines, email and phone. **City, state, postcode and country are kept**, because they drive shipping and tax.

- **Consistent:** the same original value always gets the same fake value within a run (an HMAC with a key made for the run and deleted at the end). An account, its orders, their notes and its reviews keep matching.
- **Visibly fake:** nobody can mistake a scrambled value for a real person's data. Names become `First-3F9A Last-7B2E` (or `Name-C41D` when the name comes in one field), street lines `Street-5E0B 142` and `Apt-12`, companies `Company 3F9A1C`.
- **Fake emails** look like `u-1a2b3c4d5e6f@example.invalid`. The `.invalid` domain can never receive mail.
- **Phone numbers** keep their length, punctuation and country prefix.
- **Accounts:** login, nicename, display name, nickname, website and biography are replaced. Every customer gets the same unusable password, so nobody can log in to the copy with a real password. Login sessions and saved payment methods are deleted.
- **Orders,** in both storages (posts and HPOS, including the addresses table and the address search index): IP address and browser are removed. The note the customer wrote at checkout is replaced with `[customer note removed]` (or kept and cleaned, see below).
- **Order notes** keep their text. The exact values of that order (name, email, phone, address) are replaced with the same fake values the order got, then any email, international phone number and IBAN.
- **Also:** the WooCommerce customer lookup table, download permissions, the IP addresses in the download log, WooCommerce sessions, and the recipients in this plugin's own log of blocked emails.
- **Known plugins' own tables,** such as MailPoet's subscribers, get the same fake values as the accounts, whether the plugin is active or not. The user meta keys where a known plugin keeps a copy of a name, login or email, such as the customer search index of Shop as Customer Pro, are deleted. Both are listed with the plugin in [`data/known-plugins.php`](data/known-plugins.php), and in [Known plugins](#known-plugins) below.
- **Staff is never touched:** anyone with `edit_posts` or `manage_woocommerce`, plus their orders and comments. There is no option to include them. The dry run lists who is kept.

Everything is written with direct database queries, never through the WooCommerce order classes, so no hook fires that would send a scrambled order to an outside service.

### Scramble comments and reviews

Author name, email, IP address, browser and website. The text is kept. A comment left by a customer account gets the same fake name as the account. Order notes, pingbacks and system comments are left alone.

### The guards

These act while the plugin is active, **only at the address and folder where the copy was confirmed**. If the database is later used at another address (pushed back to production, for example), they switch themselves off and the screen asks for confirmation again. They override settings when they are read and never save them, so Restore has very little to undo.

- **Block email:** `wp_mail()` sends nothing and the last 100 messages are logged on the screen. Plugins that replace `wp_mail()` are named there. Plugins that send through their own service are handled by Deactivate known plugins.
- **Block outside requests:** WordPress sends no HTTP request to a host outside the allowlist, and the last 100 blocked requests are logged on the screen with their time, method and host. The path, query string, headers and body are never stored. Always allowed: this copy's own hosts (`home_url()` and `site_url()`), `localhost`, `127.0.0.1`, `::1`, and `wordpress.org`, `w.org` and their subdomains, which WordPress calls for updates and translations. Add more with the **Extra allowed hosts** field, `--allow-hosts=api.example.com,*.example.org`, or the `nakedcat_staging_scrambler_allowed_hosts` filter. A leading `*.` allows subdomains, not the host itself. Only requests made through the WordPress HTTP API are covered.
- **Payments:** each active online gateway is put in **test mode** (only gateways listed in `data/known-gateways.php`), **hidden** (the default for any other gateway) or **left on**. Bank transfer, cheque and cash on delivery are not touched. WooCommerce Subscriptions runs in staging mode, so no renewal charges a real card, and WooCommerce webhooks are not delivered.
- **Hold scheduled tasks:** WP-Cron and Action Scheduler run only WordPress maintenance tasks and this plugin's own batches. Everything else stays queued; nothing is deleted.
- **Deactivate known plugins:** newsletters, marketing, invoicing, shipping and sync plugins that would act on real customers or services. The list lives in [`data/known-plugins.php`](data/known-plugins.php); only the ones active on the copy are shown.
- **Discourage search engines:** the copy reads as not public, sends `noindex`, and its robots.txt disallows everything.
- **Login wall:** visitors who are not logged in get a 503 page with `noindex`. Login, cron, REST, admin-ajax and payment callbacks (`?wc-api=`) are let through. A secret bypass link sets a cookie so a tester can browse as a guest, for example to test guest checkout. Page caches are purged when the wall goes up or down.
- **Environment type:** adds `WP_ENVIRONMENT_TYPE` `staging` to `wp-config.php`, wrapped in a check on the copy's own folder, so a `wp-config.php` copied to production does nothing. If the file cannot be written, the screen shows the lines to add by hand.

Requests from the copy to the production website are blocked as well, so webhooks or API calls cannot reach it.

## Safety

- **The production address** is asked for on the first run. If this database is later used at that address (copied back to production by mistake, for example), the tools refuse to run there and the guards stay off.
- **The tools that cannot be undone** need, every time: a dry run of the same tools in the last day, the copy's address typed to confirm, and a confirmed backup.
- An explicit `WP_ENVIRONMENT_TYPE` of `production` always refuses.
- No address is stored in plain text, except the production address for display.

## Using it

### wp-admin

**Tools > Staging Scrambler**: choose the tools and their options, enter the production address, click **Dry run**, then type the copy's address, confirm the backup and click **Run**. The scrambling runs in the background through Action Scheduler, in batches, with retries; the page shows the progress and reloads itself until it is done. A job stopped by an error can be resumed from where it stopped.

**Restore** switches every guard off, activates the plugins that were deactivated and removes the `wp-config.php` lines.

### WP-CLI

```bash
# See what a run would do, and who is kept.
wp nakedcat-staging-scrambler run --dry-run

# Run the default tools.
wp nakedcat-staging-scrambler run --confirm-url=staging.example.com --production-url=example.com --backup-confirmed

# Only the guards, leaving the data as it is.
wp nakedcat-staging-scrambler run --skip=scramble-users-orders,scramble-comments --confirm-url=staging.example.com

# Choices per gateway and per plugin.
wp nakedcat-staging-scrambler run --tools=payments --gateways=stripe:test,my_gateway:hide --confirm-url=staging.example.com
wp nakedcat-staging-scrambler run --tools=deactivate-plugins --deactivate=mailpoet,facebook-for-woocommerce --confirm-url=staging.example.com

# Go on with a job that was interrupted, or stop it.
wp nakedcat-staging-scrambler run --resume
wp nakedcat-staging-scrambler run --stop

# What is on, the job's progress and the last report.
wp nakedcat-staging-scrambler status
wp nakedcat-staging-scrambler status --format=json

# Undo the guards.
wp nakedcat-staging-scrambler restore

# Which known plugins are active here.
wp nakedcat-staging-scrambler known-plugins
```

`wp help nakedcat-staging-scrambler run` documents every argument.

## Multisite

On a multisite network, the guards work and the scrambling does not: the two scrambling tools show why on the screen and are left out of the default tools.

- **Each site on its own.** Settings, the confirmed address, the production address and the guards are kept in each site's own options. A site's guards act only after that site was confirmed at its own address, whether the plugin is network activated or activated on that site. A new site, or a site moved to another address, has no guards until it is confirmed.
- **The production address** is set per site. If one site's database is used at its production address, that site refuses and its guards stay off.
- **The screen** is Tools > Staging Scrambler on each site, for super admins only. The Network Admin plugins list links to the main site's screen.
- **Environment type** runs on the main site only, because `wp-config.php` is shared by the network. Its lines make every site of the network `staging`.
- **Deactivate known plugins** deactivates each site's own plugins. Plugins active for the whole network are deactivated, and restored, for the whole network from the main site only.
- **Hold scheduled tasks, block email, payments, discourage search and the login wall** act on each site's own tasks, log, gateways and visitors. Each site has its own bypass link and cookie.

With WP-CLI, `--url` picks one site. `--network` runs `run` or `restore` on every site where the plugin is active, each in its own process as with `--url`, and `status --network` shows one line per site:

```bash
# What the run would do on every site.
wp nakedcat-staging-scrambler run --network --dry-run --production-url=example.com
# Every site, confirmed with the main site's address.
wp nakedcat-staging-scrambler run --network --confirm-url=staging.example.com --production-url=example.com
wp nakedcat-staging-scrambler status --network
wp nakedcat-staging-scrambler restore --network
```

Before any site runs, `run --network` prints a table of every site: its address, the production address it gets, and whether it is confirmed and armed or left out. The dry run prints the same table, so check it there first. Give the dry run `--production-url` too when the main site has no production address yet: without it, every site without a saved production address shows "no production address yet". After the table, the run asks before it arms the first site; `--yes` arms them without asking. With `--network`, each site is confirmed at its own address. A site without a saved production address gets one from the main site's: `staging.example.com/shop` becomes `example.com/shop`, and `shop.staging.example.com` becomes `shop.example.com`. A site at another domain needs its own run with `--url` and `--production-url`. Tools a site cannot use are left out there, with a note.

**The `--network` commands are tested on subdirectory and subdomain networks.** `run`, `status` and `restore` were run on a subdomain network with two sites, and the automated tests pass there too. Sites at mapped domains and WooCommerce on a network are not tested yet. On those, check every site with `status --network` after the run, and do not rely on the guards before you have checked them.

## The final report

After the scrambling, every table of the site, plugin tables included, is searched for original emails that survived. The emails are compared by their hashes, so no email is ever printed. The report lists how many were found in each table and column, and the order meta keys nothing changed, so you can decide what else to scramble (see `nakedcat_staging_scrambler_order_meta` below).

## Limits

- **Names of other people typed in free text** (order notes, comments) cannot be detected and are kept.
- **Plugins that keep personal data in their own tables** are only scrambled when their tables are on the known plugins list. The final report shows where original emails are still found.
- **Country-specific identifiers** (tax numbers, national phone formats) are not replaced in notes unless you add a pattern for them.

## Filters

| Filter | What it changes |
|---|---|
| `nakedcat_staging_scrambler_staff_capabilities` | Capabilities that make an account staff (default `edit_posts`, `manage_woocommerce`) |
| `nakedcat_staging_scrambler_is_staff` | Whether one user is staff |
| `nakedcat_staging_scrambler_order_meta` | Extra order meta to scramble: `meta_key => kind` (`email`, `first_name`, `last_name`, `full_name`, `company`, `street`, `address_2`, `phone`, `text`, `remove`) |
| `nakedcat_staging_scrambler_note_patterns` | Patterns replaced in order notes, e.g. a tax number format |
| `nakedcat_staging_scrambler_skipped_comment_types` | Comment types never scrambled |
| `nakedcat_staging_scrambler_batch_size` | Rows per batch (default 100) |
| `nakedcat_staging_scrambler_report_tables` | Tables the final report searches |
| `nakedcat_staging_scrambler_known_plugins` | The known plugins list |
| `nakedcat_staging_scrambler_known_gateways` | Gateways with a test mode, and how to switch it on |
| `nakedcat_staging_scrambler_offline_gateways` | Gateways never touched (default `bacs`, `cheque`, `cod`) |
| `nakedcat_staging_scrambler_allowed_cron_hooks` | WP-Cron hooks that keep running |
| `nakedcat_staging_scrambler_login_wall_passes` | Whether a request passes the login wall |
| `nakedcat_staging_scrambler_allow_production_request` | Whether a request to the production website is allowed |
| `nakedcat_staging_scrambler_allowed_hosts` | Hosts that outside requests may reach (array; a leading `*.` matches subdomains) |
| `nakedcat_staging_scrambler_allow_outbound_request` | Whether one outside request is allowed: `$allowed`, `$url`, `$args` |
| `nakedcat_staging_scrambler_config_file` | The `wp-config.php` the environment type is written to |
| `nakedcat_staging_scrambler_fingerprint_path` | The folder that identifies the copy |
| `nakedcat_staging_scrambler_armed` | Whether the guards act |
| `nakedcat_staging_scrambler_scope` | Limits the scrambling to given records (used by the tests) |
| `nakedcat_staging_scrambler_tools` | The tools; another plugin can add its own |

Action `nakedcat_staging_scrambler_purge_page_caches` fires when the login wall goes up or down, for page caches the plugin does not know.

## Known plugins

Everything the plugin does to a third-party plugin is declared in [`data/known-plugins.php`](data/known-plugins.php), and this table is built from it. A plugin is deactivated, so it cannot act on real customers or services, and the personal data it keeps in its own tables or in user meta is scrambled or deleted, whether the plugin is active or not.

<!-- known-plugins:start -->
| Plugin | Folder | Why | What is done |
|---|---|---|---|
| MailPoet | `mailpoet` | Sends newsletters and automatic emails through its own sending service, not wp_mail(). | Deactivated by default. Scrambles its tables: `mailpoet_subscribers` |
| MailPoet Premium | `mailpoet-premium` | Add-on of MailPoet, which sends through its own sending service. | Deactivated by default |
| Mailchimp for WooCommerce | `mailchimp-for-woocommerce` | Syncs customers, orders and carts to the real Mailchimp audience, which can trigger real campaigns. | Deactivated by default |
| MC4WP: Mailchimp for WordPress | `mailchimp-for-wp` | Test sign-ups are added to the real Mailchimp list. | Deactivated by default |
| Newsletter | `newsletter` | Sends queued newsletters from the copy. | Deactivated by default |
| Mailster | `mailster` | Sends queued campaigns from the copy, possibly through its own delivery service. | Deactivated by default |
| FluentCRM | `fluent-crm` | Runs automations and sends campaigns from the copy. | Deactivated by default |
| Klaviyo | `klaviyo` | Sends events (started checkout, placed order) to the real Klaviyo account, which can trigger flows to real customers. | Deactivated by default |
| Omnisend | `omnisend-connect` | Syncs contacts and orders to the real Omnisend account, which can trigger automations. | Deactivated by default |
| Brevo | `mailin` | Syncs contacts to the real Brevo account and can send email and SMS through it. | Deactivated by default |
| ActiveCampaign for WooCommerce | `activecampaign-for-woocommerce` | Syncs customers and abandoned carts to the real ActiveCampaign account. | Deactivated by default |
| HubSpot | `leadin` | Sends form submissions and contacts to the real HubSpot account. | Deactivated by default |
| WP Fusion Lite | `wp-fusion-lite` | Syncs users and tags to the real CRM. | Deactivated by default |
| WP Fusion | `wp-fusion` | Syncs users, orders and tags to the real CRM. | Deactivated by default |
| AutomateWoo | `automatewoo` | Runs workflows that can send SMS and call webhooks or other services, not only email. | Deactivated by default |
| Gravity Forms Webhooks Add-On | `gravityformswebhooks` | Sends each form entry to the webhook URLs set in its feeds, such as Zapier or a CRM. | Deactivated by default |
| Gravity Forms Zapier Add-On | `gravityformszapier` | Sends each form entry to the real Zapier hooks set in its feeds. | Deactivated by default |
| Gravity Forms Mailchimp Add-On | `gravityformsmailchimp` | Subscribes the people who send a form to the real Mailchimp audience. | Deactivated by default |
| Gravity Forms Google Analytics Add-On | `gravityformsgoogleanalytics` | Sends form conversion events to the real Google Analytics property with the Measurement Protocol. | Deactivated by default |
| Meta for WooCommerce | `facebook-for-woocommerce` | Syncs the product catalog and sends conversion events to the real Meta account. | Deactivated by default |
| Google for WooCommerce | `google-listings-and-ads` | Syncs products to the real Google Merchant Center account. | Deactivated by default |
| Pinterest for WooCommerce | `pinterest-for-woocommerce` | Syncs the product catalog to the real Pinterest account. | Deactivated by default |
| TikTok | `tiktok-for-business` | Syncs the product catalog and sends events to the real TikTok account. | Deactivated by default |
| WooCommerce Square | `woocommerce-square` | Syncs products and stock with the real Square account, in both directions. | Deactivated by default |
| ShipStation for WooCommerce | `woocommerce-shipstation-integration` | Exposes test orders to the real ShipStation account, where they can be shipped. | Deactivated by default |
| Jetpack | `jetpack` | Syncs content to WordPress.com and can share posts to social networks. It detects copies by itself, so it is not selected by default. | Deactivated when selected |
| Invoicing with InvoiceXpress for WooCommerce | `woo-billing-with-invoicexpress` | Issues real invoices in the InvoiceXpress account for test orders. | Deactivated by default |
| Invoicing with InvoiceXpress for WooCommerce PRO | `woo-billing-with-invoicexpress-pro` | Issues real invoices in the InvoiceXpress account for test orders. | Deactivated by default |
| Moloni | `moloni` | Issues real documents in the Moloni account and can sync products and stock. | Deactivated by default |
| Vendus | `VendusWoocommerce` | Issues real invoices in the Vendus account for test orders. | Deactivated by default |
| KeyInvoice | `keyinvoice` | Issues real invoices in the KeyInvoice account for test orders. | Deactivated by default |
| Shop as Customer Pro | `shop-as-client-pro` | Keeps a search index of each customer's name, login and email in user meta. The index is deleted, and the plugin builds it again from the scrambled values with wp shop-as-client-pro rebuild-users-index. | Left active. Deletes the user meta `shop_as_client_index`, `shop_as_client_index_last_update` |
| DPD Portugal for WooCommerce | `woo-dpd-portugal` | Creates real shipments and labels in the DPD account for test orders. | Deactivated by default |
| UpdraftPlus | `updraftplus` | Scheduled backups of the copy are sent to the same remote storage as production, where they can replace real backups. | Deactivated by default |
<!-- known-plugins:end -->

## Contributing

The known plugins and known gateways lists are meant to grow. To add one, open a pull request with an entry in [`data/known-plugins.php`](data/known-plugins.php) or [`data/known-gateways.php`](data/known-gateways.php): the plugin folder, its name, a category, why it should be deactivated on a staging copy, and whether it is selected by default. If the plugin keeps personal data in its own tables, add them too, with the columns to scramble, and the user meta keys that hold a copy of a name, login or email: the file's header explains the format. Then run `php bin/known-plugins-table.php --write` to update the table above: a test fails when it is out of date.

## Requirements

WordPress 6.9 or newer, PHP 7.4 or newer, and WooCommerce 8.2 or newer when WooCommerce is active. On multisite networks, only the guards work.

## License

GPLv3 or later. Bundles [Action Scheduler](https://actionscheduler.org/) (GPLv3).
