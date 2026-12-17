# Staging Scrambler: instructions for AI agents

This file is for AI agents asked to prepare a staging copy of a WordPress or WooCommerce site with this plugin, or to work on a copy where it is installed. People should read [README.md](README.md) in the repository, or readme.txt.

## Before you run anything

1. **Make sure you are on the staging copy.** Compare the address with what the person gave you:

   ```bash
   wp option get home
   wp nakedcat-staging-scrambler status --format=json
   ```

   `address` is this copy, `production_address` is the live website (empty before the first run). If `refusal_reason` is not empty, stop and tell the person why.

2. **Ask for a backup, and never assume one.** The scrambling cannot be undone. Only pass `--backup-confirmed` after the person told you a backup of this copy exists, or after you made one yourself and checked it:

   ```bash
   wp db export staging-before-scramble.sql
   ```

3. **Ask for the production address** if the person did not give it. Never guess it from the staging address.

## Running

Always the dry run first. It shows how many accounts, orders and comments will change, which staff accounts are kept, which gateways and plugins are affected. Report it to the person before the real run.

```bash
wp nakedcat-staging-scrambler run --dry-run
```

Then run with the copy's address, exactly as `status` reports it:

```bash
wp nakedcat-staging-scrambler run \
  --confirm-url=staging.example.com \
  --production-url=example.com \
  --backup-confirmed
```

The command scrambles in batches and prints each step as it finishes, then the final report. Exit code 0 means everything finished.

If it was interrupted (timeout, memory, a lost connection), go on from where it stopped. Never start a new run on top of an unfinished job:

```bash
wp nakedcat-staging-scrambler run --resume
```

Only the guards, without touching the data:

```bash
wp nakedcat-staging-scrambler run --skip=scramble-users-orders,scramble-comments --confirm-url=staging.example.com --production-url=example.com
```

## After the run

Read the final report:

```bash
wp nakedcat-staging-scrambler status --format=json
```

- `report` lists the tables and columns where original emails are still found. Each one is personal data the plugin did not know about, usually a plugin's own table. Tell the person, and do not read or copy those rows into your context. A plugin table can be added to its entry in `data/known-plugins.php` (`tables`), and a user meta key that holds a copy of a name, login or email in `user_meta`, so the next run scrambles or deletes it. An entry for a plugin that must stay active has `deactivate` set to false. After changing the list, run `php bin/known-plugins-table.php --write` to update the table in the README.
- It also lists the order meta keys nothing changed. Some may hold personal data (a tax number, a second phone). Tell the person; they can be scrambled through the `nakedcat_staging_scrambler_order_meta` filter in a small must-use plugin on the copy, followed by another run.

## Rules

- **Never run this on a production website,** and never install it there. If `wp_get_environment_type()` is `production` and `production_address` is empty, ask before doing anything.
- **Never pass `--backup-confirmed` without a backup.**
- **Never print, log or copy original personal data**, including from the report's tables.
- **Never run `restore` unless asked.** It lets the copy send email, take payments and run scheduled tasks again.
- **Names typed in free text are kept** (order notes, comments). Say so when you report that the copy is scrambled.
- Requests from the copy to outside hosts are blocked and logged (method and host only) on the Tools > Staging Scrambler screen. If a task needs an outside service, allow its host with `--allow-hosts`. Do not try to get around the block.
- Emails sent on the copy are not delivered; they are logged on the Tools > Staging Scrambler screen. Do not try to get around the email block to test an email: read the log instead.
- Guests are blocked by the login wall. To test as a guest, use the bypass link shown by `status`, not by switching the wall off.
- If the copy is moved to another address, the guards stop until it is confirmed again with `run --confirm-url=...`.

## Multisite

The guards work on a multisite network; the scrambling does not (`scramble-users-orders` and `scramble-comments` report why in `status`). Everything is per site: pass `--url=<site>` to work on one site, as with any WP-CLI command.

- Each site is confirmed at its own address and has its own production address. Check every site with `wp nakedcat-staging-scrambler status --network`.
- `run --network` confirms every site where the plugin is active, using the main site's address in `--confirm-url`. Sites at another domain need their own run with `--url` and `--production-url`: the command says which. Run `run --network --dry-run --production-url=<production address>` first and report its table of sites to the person: every site marked "confirmed and armed" is armed by the one typed address. Without `--production-url`, a copy with no saved production address shows every site as needing one.
- The real `run --network` asks before it arms the first site. Pass `--yes` only after the person agreed to the table of sites.
- The `--network` commands are tested on subdirectory networks only; the PHPUnit tests also pass on a subdomain network. On a subdomain network, with mapped domains or with WooCommerce on a network, tell the person, and check every site with `status --network` after the run.
- `environment-type` and plugins active for the whole network are handled on the main site only. They affect every site.
- `restore --network` restores every site; the same rule about asking first applies.

## Arguments

| Argument | Meaning |
|---|---|
| `--tools=<ids>` | `default` (every tool on by default), `all`, or a comma list of tool IDs |
| `--skip=<ids>` | Tools to leave out |
| `--dry-run` | Show what would happen, change nothing |
| `--confirm-url=<url>` | This copy's address, typed to confirm |
| `--production-url=<url>` | The live website's address; required the first time |
| `--backup-confirmed` | A backup of this copy exists; required for the scrambling tools |
| `--customer-notes=remove\|clean` | Checkout notes: replaced (default) or kept and cleaned |
| `--gateways=<id>:<test\|hide\|on>,...` | Choice per payment gateway |
| `--deactivate=default\|all\|none\|<folders>` | Which known plugins to deactivate |
| `--allow-hosts=<hosts>` | Hosts that block-outbound keeps allowed, besides this copy, localhost and WordPress.org; `*.example.com` allows subdomains |
| `--rotate-bypass` | New login wall bypass link |
| `--resume` / `--stop` | Go on with, or stop, an unfinished scrambling job |
| `--network` | Multisite: run, show (`status`) or restore every site |
| `--yes` | `run --network` and `restore`: go on without asking |
| `--skip-unavailable` | Leave out selected tools this site cannot use, instead of refusing |

Tool IDs: `scramble-users-orders`, `scramble-comments`, `block-email`, `block-outbound`, `payments`, `hold-scheduled-tasks`, `deactivate-plugins`, `discourage-search`, `login-wall`, `environment-type`.

## Working on the plugin itself

- Code prefix `nakedcat_staging_scrambler_`, namespace `NakedCatPlugins\Staging_Scrambler`, one class per file in `includes/`, tools in `includes/tools/`.
- A new guard extends `Tools\Tool`; a new scrambling tool extends `Tools\Scramble_Tool` and declares its steps and batches. Register it in `Plugin::tools()` or through the `nakedcat_staging_scrambler_tools` filter.
- Scrambling writes with direct queries and never through the WooCommerce order classes, so no hook sends data out.
- Tests: PHPUnit in `tests/` only ever touch the records they create (the `nakedcat_staging_scrambler_scope` filter). The end-to-end tests in `specs/` run the tools for real, so they only run on a throwaway install made by `tests/bin/temp-install.sh`. The `--network` commands are covered by PHPUnit against a stand-in for WP-CLI (`tests/fixtures/wp-cli-stub.php`), which records the commands they would launch for each site instead of running them; those tests need a multisite install and are skipped on a single site.
