# zenX Abandoned Cart

Automatic abandoned-cart reminder emails for Zen Cart 2.0.0 through 2.2.3, with owner
approval before anything can send.

## What it does

- Finds registered customers with saved carts (`customers_basket`) and sends
  a reminder sequence: first delay, second/third intervals, maximum
  reminders (1–3), maximum cart age, maximum emails per run, daily send
  time and timezone.
- Editable subject/body templates per reminder with placeholders:
  `{first_name}` `{last_name}` `{store_name}` `{items}` `{cart_url}`
  `{coupon_code}` `{coupon_text}` `{store_address}` `{unsubscribe_url}`.
- Optional coupon: pick an existing active coupon code and which reminder
  it starts in. The plugin never creates or invents a discount.
- Sender name, sender email, reply-to, store address, test email.
- **Dry run first:** shows the exact recipient list, items, step, exclusion
  counts, and a preview of the first email. Nobody is emailed.
- **Approval gate:** automatic sending can only be enabled after a dry run
  with the current settings is reviewed and approved. Changing any sending
  setting turns automatic sending off until a new dry run is approved.
- Test send with a sample product and `[TEST]` subject.
- Opt-outs: signed one-click unsubscribe link in every email, plus manual
  add/remove in admin for STOP replies. Send history is recorded.
- Skips guests/POS guest, invalid emails, opt-outs, and anyone who ordered
  since the basket date. Guests are not covered (no saved email).
- CLI cron runner (`cron/zenx_abandoned_cart_cron.php`) with `--dry-run`
  default behavior, `--send`, and hourly `--auto` (once a day at/after the
  configured send time).
- If Recover Cart Sales' `scart` table exists, sends update it so that
  admin page stays in sync. Legacy `jns_abandoned_cart_reminders` tracking
  and opt-outs are imported idempotently.

Admin: **Customers > zenX Abandoned Cart**.

## Install

1. Copy `JnsAbandonedCart/v1.0.0/` into `zc_plugins/JnsAbandonedCart/v1.0.0/`
   on the store (encapsulated plugin; do not copy its trees into the webroot).
2. Admin > Modules > Plugin Manager > install **zenX Abandoned Cart**.
3. Customers > zenX Abandoned Cart: review sequence, templates, sender,
   and coupon settings. Automatic sending starts **off and unapproved**.
4. Send yourself a test email.
5. Click **Dry run**, review the recipient list, tick approval, and
   **Approve & enable**.
6. Schedule the hourly cron (adjust user, PHP path, store path, log path):

   ```cron
   5 * * * * www-data /usr/bin/php /path/to/store/zc_plugins/JnsAbandonedCart/v1.0.3/cron/zenx_abandoned_cart_cron.php --auto >> /path/to/private/abandoned-cart.log 2>&1
   ```

   The runner only sends when the plugin is enabled, automatic sending is
   enabled + approved for the exact current settings, and the store's
   global `SEND_EMAILS` is `true`.

## Upgrade

Replace `zc_plugins/JnsAbandonedCart/` with the new version folder, run the
Plugin Manager upgrade, and update the cron path if the version changed.
Settings, reminder tracking, opt-outs, and history are preserved. Review
settings and dry-run again before approving if anything changed.

## Uninstall

Plugin Manager > uninstall. This removes the admin menu entry and all
`ZENX_ABANDONED_CART_*` configuration keys. Remove the cron entry too.
Reminder tracking, opt-out, and history tables are **kept** so a reinstall
does not re-email people or lose opt-outs.

## Purge (delete all plugin data)

After uninstalling, run (adjust `DB_PREFIX` if your store uses one):

```sql
DROP TABLE IF EXISTS zenx_abandoned_cart_reminders;
DROP TABLE IF EXISTS zenx_abandoned_cart_optouts;
DROP TABLE IF EXISTS zenx_abandoned_cart_history;
```

## External services

None. Email is sent through the store server's PHP `mail()` with the
configured sender/reply-to. No data leaves the store except the reminder
emails themselves.

## License

GPL-2.0. See `LICENSE`.


## Send-history auto-delete

Settings include **Auto-delete send history older than (days)**, default 14; set 0 to turn it off. Cleanup runs when the admin page loads and on the hourly cron, deletes only send-history/email-log rows older than that many days (never customer carts, reminder tracking, or opt-outs), and records the last cleanup time and deleted count in settings.

## Compatibility and changelog

- **v1.0.2 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.3 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
