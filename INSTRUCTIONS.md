# zenX Abandoned Cart — Instructions

## Where

Admin > **Customers > zenX Abandoned Cart**.

## Set it up (in this order)

1. **Settings** — sequence delays (first reminder, second/third intervals,
   maximum reminders), ignore carts older than, maximum per run, daily
   send time + timezone, sender name/email/reply-to, store address.
2. **Coupon (optional)** — off by default. To use one, create the coupon
   first in Gift Certificates/Coupons, then enter its exact code here,
   choose which reminder it starts in, and edit the coupon text.
3. **Templates** — subject and body for reminders 1–3. Placeholders:
   `{first_name}` `{last_name}` `{store_name}` `{items}` `{cart_url}`
   `{coupon_code}` `{coupon_text}` `{store_address}` `{unsubscribe_url}`.
   Save settings.
4. **Test email** — send reminder 1/2/3 to yourself and check it.
5. **Dry run** — shows exactly who would be emailed right now, their items,
   and a preview. Nobody is emailed in a dry run.
6. **Approve & enable** — tick the approval box and enable. Automatic
   reminders then send once a day at/after the send time via the hourly
   cron. Watch the first real run in Send history.

## Safety rules built in

- Nothing sends until enabled **and** approved for the exact current
  settings **and** the store's global `SEND_EMAILS` is true.
- Changing any sending setting turns automatic sending off until a new
  dry run is approved.
- Guests/POS guest, invalid emails, opt-outs, and customers who ordered
  since leaving the cart are skipped. Guest carts are not covered.
- Every email has a signed unsubscribe link; STOP replies can be added
  under Opt-outs.
- **Pause automatic sending** stops the sequence without losing approval.

## Install / upgrade / uninstall / purge

See `README.md` in this package for install (Plugin Manager), the hourly
cron line, upgrade, uninstall, purge SQL, and external services (none).


## Send-history auto-delete

Settings include **Auto-delete send history older than (days)**, default 14; set 0 to turn it off. Cleanup runs when the admin page loads and on the hourly cron, deletes only send-history/email-log rows older than that many days (never customer carts, reminder tracking, or opt-outs), and records the last cleanup time and deleted count in settings.

## Compatibility and changelog

- **v1.0.2 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.3 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
