<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Customers > zenX Abandoned Cart: settings, dry run, approval, test, history. */
require 'includes/application_top.php';
global $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAbandonedCartManager.php';
$manager = new JnsAbandonedCartManager();
$manager->ensureSchema();
$cleanup = $manager->cleanupHistory();
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="' . $e($_SESSION['securityToken'] ?? '') . '">';
$dryResult = null;
$preview = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    }
    $action = (string)($_POST['ac_action'] ?? '');
    if ($action === 'settings') {
        $beforeHash = $manager->settingsHash();
        $ints = [
            'DELAY_DAYS' => [0, 60], 'INTERVAL2_DAYS' => [0, 60], 'INTERVAL3_DAYS' => [0, 60],
            'MAX_REMINDERS' => [1, 3], 'MAX_AGE_DAYS' => [1, 365], 'MAX_PER_RUN' => [1, 500],
            'COUPON_STEP' => [1, 3], 'HISTORY_RETENTION_DAYS' => [0, 3650],
        ];
        foreach ($ints as $key => [$min, $max]) {
            $manager->saveSetting($key, (string)max($min, min($max, (int)($_POST[$key] ?? $min))));
        }
        $sendTime = trim((string)($_POST['SEND_TIME'] ?? '10:30'));
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $sendTime)) $sendTime = '10:30';
        $manager->saveSetting('SEND_TIME', $sendTime);
        $tz = trim((string)($_POST['TIMEZONE'] ?? 'America/New_York'));
        if (!in_array($tz, timezone_identifiers_list(), true)) $tz = 'America/New_York';
        $manager->saveSetting('TIMEZONE', $tz);
        foreach (['SENDER_NAME','SENDER_EMAIL','REPLY_TO','STORE_ADDRESS','SUBJECT1','BODY1','SUBJECT2','BODY2',
                  'SUBJECT3','BODY3','COUPON_CODE','COUPON_TEXT','TEST_EMAIL'] as $key) {
            $manager->saveSetting($key, trim((string)($_POST[$key] ?? '')));
        }
        $manager->saveSetting('COUPON_ENABLED', ($_POST['COUPON_ENABLED'] ?? '') === '1' ? '1' : '0');
        if (!hash_equals($beforeHash, $manager->settingsHash())) {
            $manager->saveSetting('APPROVED', '0');
            $manager->saveSetting('APPROVED_HASH', '');
            $manager->saveSetting('ENABLED', '0');
            $messageStack->add_session('Settings saved. Because sending settings changed, automatic sending is OFF until you dry-run and approve again.', 'success');
        } else {
            $messageStack->add_session('Settings saved.', 'success');
        }
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    }
    if ($action === 'dry_run') {
        $dryResult = $manager->candidates();
        $manager->recordDryRun($dryResult);
        if (!empty($dryResult['eligible'])) {
            $preview = $manager->renderEmail($dryResult['eligible'][0]);
        }
        $messageStack->add('Dry run complete — nobody was emailed. Review the recipient list below, then approve if it looks right.', 'success');
    } elseif ($action === 'approve_enable') {
        $s = $manager->settings(true);
        $hash = $manager->settingsHash($s);
        if (($_POST['approve_confirm'] ?? '') !== '1') {
            $messageStack->add_session('Tick the approval box first — approval means you reviewed the dry-run recipient list.', 'error');
        } elseif ((string)$s['LAST_DRY_RUN_HASH'] === '' || !hash_equals((string)$s['LAST_DRY_RUN_HASH'], $hash)) {
            $messageStack->add_session('Run a dry run with the current settings first, review the recipients, then approve.', 'error');
        } elseif (!$manager->couponStatus()['ok']) {
            $messageStack->add_session($manager->couponStatus()['message'], 'error');
        } elseif (!filter_var($s['SENDER_EMAIL'], FILTER_VALIDATE_EMAIL)) {
            $messageStack->add_session('Sender email is not valid.', 'error');
        } else {
            $manager->saveSetting('APPROVED', '1');
            $manager->saveSetting('APPROVED_HASH', $hash);
            $manager->saveSetting('ENABLED', '1');
            $messageStack->add_session('Approved and enabled. Automatic reminders will send once a day at/after the send time (hourly cron).', 'success');
        }
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    } elseif ($action === 'disable') {
        $manager->saveSetting('ENABLED', '0');
        $messageStack->add_session('Automatic sending paused (OFF). Approval is kept; settings changes will require a new dry run + approval.', 'success');
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    } elseif ($action === 'test_send') {
        $s = $manager->settings(true);
        $to = trim((string)($_POST['test_to'] ?? $s['TEST_EMAIL']));
        $step = max(1, min(3, (int)($_POST['test_step'] ?? 1)));
        $sample = [
            'customers_id' => 0,
            'customers_firstname' => 'Test',
            'customers_lastname' => 'Customer',
            'customers_email_address' => $to,
            'basket_date' => date('Ymd'),
            'step' => $step,
            'items' => [['qty' => 1, 'name' => 'Sample Product', 'model' => 'TEST-1']],
        ];
        $mail = $manager->renderEmail($sample, $step);
        $res = $manager->sendMail($to, '[TEST] ' . $mail['subject'], $mail['body']);
        $manager->recordHistory($sample, $mail, $res['ok'] ? 'test' : 'failed', 'admin test: ' . $res['detail']);
        $messageStack->add_session($res['ok']
            ? 'Test reminder ' . $step . ' sent to ' . $to . '.'
            : 'Test send failed: ' . $res['detail'], $res['ok'] ? 'success' : 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    } elseif ($action === 'run_now') {
        if (($_POST['run_confirm'] ?? '') !== '1') {
            $messageStack->add_session('Tick the confirmation box to run sending now.', 'error');
        } else {
            $run = $manager->runSend('admin');
            if ($run['blocked']) {
                $messageStack->add_session('Sending blocked by gates: ' . json_encode($run['gates']), 'error');
            } else {
                $messageStack->add_session('Run complete: sent ' . $run['sent'] . ', failed ' . $run['failed'] . '.', 'success');
            }
        }
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    } elseif ($action === 'optout_add') {
        $ok = $manager->addOptout((int)($_POST['optout_customer'] ?? 0), (string)($_POST['optout_email'] ?? ''), 'admin');
        $messageStack->add_session($ok ? 'Opt-out added.' : 'Enter a valid email address.', $ok ? 'success' : 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    } elseif ($action === 'optout_remove') {
        $manager->removeOptout((string)($_POST['optout_email'] ?? ''));
        $messageStack->add_session('Opt-out removed.', 'success');
        zen_redirect(zen_href_link(FILENAME_JNS_ABANDONED_CART));
    }
}

$s = $manager->settings(true);
$approved = $manager->isApproved();
$enabled = $s['ENABLED'] === '1';
$coupon = $manager->couponStatus();
$dryCurrent = (string)$s['LAST_DRY_RUN_HASH'] !== '' && hash_equals((string)$s['LAST_DRY_RUN_HASH'], $manager->settingsHash($s));
$optouts = $manager->optouts();
$history = $manager->history(50);
$activeCoupons = $manager->activeCoupons();
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Abandoned Cart</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-ac{padding:18px 22px 28px}.zenx-ac h1{color:var(--zenx-primary,#1b3a5c);font-weight:700;margin-top:0}
body.zenx-admin-skin.zenx-dark .zenx-ac h1{color:#fff}
.zenx-ac .card{background:#fff;border:1px solid #e1e8f0;border-radius:10px;padding:16px 18px;margin:14px 0;box-shadow:0 1px 4px rgba(0,0,0,.06)}
body.zenx-admin-skin.zenx-dark .zenx-ac .card{background:#1e242e;border-color:#333c48;color:#dde3ea}
.zenx-ac .card h3{margin-top:0}.zenx-ac label{display:block;margin:10px 0 4px;font-weight:600}
.zenx-ac label.check{margin:12px 0}.zenx-ac .hint{font-size:12px;opacity:.75;margin:2px 0 8px}
.zenx-ac .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:0 18px}
.zenx-ac .form-control{width:100%;max-width:520px}
body.zenx-admin-skin.zenx-dark .zenx-ac .form-control{background:#232b36;color:#dde3ea;border-color:#3a4452}
.zenx-ac textarea.form-control{max-width:860px;font-family:inherit}
.zenx-ac .status{border-radius:10px;padding:14px 16px;margin:12px 0;border:1px solid #ffd49a;background:#fff7e8;color:#6b4a00}
.zenx-ac .status.on{border-color:#9fd3ae;background:#edf9f0;color:#14532d}
body.zenx-admin-skin.zenx-dark .zenx-ac .status{background:#2a2417;color:#f2d492}
body.zenx-admin-skin.zenx-dark .zenx-ac .status.on{background:#16281c;color:#a7e8bb}
.zenx-ac .steps{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0}
.zenx-ac .step{border:1px solid #d7e2ee;border-radius:999px;padding:6px 12px;font-size:13px}
body.zenx-admin-skin.zenx-dark .zenx-ac .step{border-color:#3a4452}
.zenx-ac .step.done{border-color:#9fd3ae;font-weight:700}
.zenx-ac .table>tbody>tr>td{vertical-align:top;padding:8px 12px}
.zenx-ac pre{white-space:pre-wrap;background:rgba(127,127,127,.08);padding:12px;border-radius:8px}
.zenx-ac .btn{min-height:34px}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zenx-ac">
<h1>zenX Abandoned Cart</h1>
<p>Automatic reminder emails for registered customers who left items in their cart.
Guests have no saved email, so they are not covered. Anyone who ordered since
leaving the cart, opted out, or is the guest/POS account is skipped.</p>

<div class="status<?php echo $enabled && $approved ? ' on' : ''; ?>">
<strong><?php echo $enabled && $approved ? 'Automatic sending is ON.' : 'Automatic sending is OFF.'; ?></strong>
Enabled: <?php echo $enabled ? 'yes' : 'no'; ?> ·
Approved for current settings: <?php echo $approved ? 'yes' : 'no'; ?> ·
Store SEND_EMAILS: <?php echo $manager->sendEmailsEnabled() ? 'true' : 'false'; ?> ·
Coupon: <?php echo $e($coupon['message']); ?>
<?php if ($s['LAST_DRY_RUN_AT'] !== '') { ?><br>Last dry run: <?php echo $e($s['LAST_DRY_RUN_AT']); ?>
(<?php echo $e($s['LAST_DRY_RUN_COUNT']); ?> recipient(s))<?php echo $dryCurrent ? ' — matches current settings.' : ' — settings changed since; dry-run again.'; ?><?php } ?>
</div>
<div class="steps">
<span class="step done">1. Set up below</span>
<span class="step<?php echo $dryCurrent ? ' done' : ''; ?>">2. Dry run &amp; review recipients</span>
<span class="step<?php echo $approved ? ' done' : ''; ?>">3. Approve</span>
<span class="step<?php echo $enabled && $approved ? ' done' : ''; ?>">4. Automatic sending</span>
</div>

<div class="card"><h3>Dry run, approval &amp; sending</h3>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>" style="display:inline-block;margin-right:8px">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="dry_run">
<button type="submit" class="btn btn-primary">Dry run — show recipients (sends nothing)</button></form>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>" style="display:inline-block">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="disable">
<button type="submit" class="btn btn-default">Pause automatic sending</button></form>

<?php if ($dryResult !== null) { ?>
<h4 style="margin-top:18px">Dry-run recipients: <?php echo count($dryResult['eligible']); ?></h4>
<p class="hint">Basket dates <?php echo $e($dryResult['oldest_date']); ?> to <?php echo $e($dryResult['due_date']); ?>.
Skipped in window: guest/POS <?php echo (int)$dryResult['excluded']['guest_or_pos']; ?>,
invalid email <?php echo (int)$dryResult['excluded']['invalid_email']; ?>,
opted out <?php echo (int)$dryResult['excluded']['opted_out']; ?>,
waiting for next-step interval <?php echo (int)$dryResult['excluded']['waiting_interval']; ?>.
Customers who ordered since the basket date are already excluded.</p>
<?php if ($dryResult['eligible'] === []) { ?><p>No one would be emailed right now.</p><?php } else { ?>
<table class="table table-striped"><thead><tr><th>Customer</th><th>Email</th><th>Basket date</th><th>Reminder</th><th>Items</th></tr></thead><tbody>
<?php foreach ($dryResult['eligible'] as $cand) { ?>
<tr><td><?php echo $e(trim($cand['customers_firstname'] . ' ' . $cand['customers_lastname'])); ?> (#<?php echo (int)$cand['customers_id']; ?>)</td>
<td><?php echo $e($cand['customers_email_address']); ?></td><td><?php echo $e($cand['basket_date']); ?></td>
<td>#<?php echo (int)$cand['step']; ?></td><td><?php foreach ($cand['items'] as $it) {
    echo $e(rtrim(rtrim(number_format((float)$it['qty'], 2, '.', ''), '0'), '.') . ' x ' . $it['name']
        . (!empty($it['model']) ? ' (' . $it['model'] . ')' : '')) . '<br>'; } ?></td></tr>
<?php } ?></tbody></table>
<?php if ($preview !== null) { ?><h4>Preview of first email</h4>
<p><strong>Subject:</strong> <?php echo $e($preview['subject']); ?></p><pre><?php echo $e($preview['body']); ?></pre><?php } ?>
<?php } } ?>

<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>" style="margin-top:16px">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="approve_enable">
<label class="check"><input type="checkbox" name="approve_confirm" value="1">
I reviewed the dry-run recipient list and approve automatic sending with these exact settings.</label>
<button type="submit" class="btn btn-success">Approve &amp; enable automatic sending</button>
<p class="hint">Changing any sending setting afterward turns automatic sending off until a new dry run is approved.</p></form>

<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>" style="margin-top:10px">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="run_now">
<label class="check"><input type="checkbox" name="run_confirm" value="1">
Send to the currently eligible recipients right now (only works when enabled + approved).</label>
<button type="submit" class="btn btn-warning">Run sending now</button></form>
</div>

<div class="card"><h3>Test email</h3>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="test_send">
<div class="grid"><div><label>Send test to</label>
<input class="form-control" type="email" name="test_to" value="<?php echo $e($s['TEST_EMAIL']); ?>"></div>
<div><label>Reminder number</label><select class="form-control" name="test_step">
<?php for ($i = 1; $i <= 3; $i++) { ?><option value="<?php echo $i; ?>">Reminder <?php echo $i; ?></option><?php } ?>
</select></div></div>
<p class="hint">Uses a sample product and a [TEST] subject. This explicit test sends even while automatic sending is off.</p>
<button type="submit" class="btn btn-primary">Send test email</button></form></div>

<div class="card"><h3>Settings</h3>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="settings">
<h4>Sequence &amp; timing</h4>
<div class="grid">
<div><label>First reminder delay (days)</label><input class="form-control" type="number" min="0" max="60" name="DELAY_DAYS" value="<?php echo $e($s['DELAY_DAYS']); ?>">
<p class="hint">Basket dates are date-only, so 1 = next day.</p></div>
<div><label>Second reminder after (days)</label><input class="form-control" type="number" min="0" max="60" name="INTERVAL2_DAYS" value="<?php echo $e($s['INTERVAL2_DAYS']); ?>"></div>
<div><label>Third reminder after (days)</label><input class="form-control" type="number" min="0" max="60" name="INTERVAL3_DAYS" value="<?php echo $e($s['INTERVAL3_DAYS']); ?>"></div>
<div><label>Maximum reminders per cart</label><select class="form-control" name="MAX_REMINDERS">
<?php for ($i = 1; $i <= 3; $i++) { ?><option value="<?php echo $i; ?>"<?php echo (int)$s['MAX_REMINDERS'] === $i ? ' selected' : ''; ?>><?php echo $i; ?></option><?php } ?></select></div>
<div><label>Ignore carts older than (days)</label><input class="form-control" type="number" min="1" max="365" name="MAX_AGE_DAYS" value="<?php echo $e($s['MAX_AGE_DAYS']); ?>"></div>
<div><label>Maximum emails per run</label><input class="form-control" type="number" min="1" max="500" name="MAX_PER_RUN" value="<?php echo $e($s['MAX_PER_RUN']); ?>"></div>
<div><label>Automatic send time</label><input class="form-control" type="time" name="SEND_TIME" value="<?php echo $e($s['SEND_TIME']); ?>">
<p class="hint">Hourly cron sends once a day at/after this time.</p></div>
<div><label>Auto-delete send history older than (days)</label><input class="form-control" type="number" min="0" max="3650" name="HISTORY_RETENTION_DAYS" value="<?php echo $e($s['HISTORY_RETENTION_DAYS']); ?>">
<p class="hint">Deletes old send-history/email-log rows only — never carts or opt-outs. 0 = off. Runs on this page and hourly cron.<?php if (($s['LAST_CLEANUP_AT'] ?? '') !== '') { ?> Last cleanup: <?php echo $e($s['LAST_CLEANUP_AT']); ?>, deleted <?php echo $e($s['LAST_CLEANUP_COUNT']); ?> row(s).<?php } ?></p></div>
<div><label>Timezone</label><input class="form-control" type="text" name="TIMEZONE" value="<?php echo $e($s['TIMEZONE']); ?>"></div>
</div>

<h4 style="margin-top:20px">Sender</h4>
<div class="grid">
<div><label>Sender name</label><input class="form-control" type="text" name="SENDER_NAME" value="<?php echo $e($s['SENDER_NAME']); ?>"></div>
<div><label>Sender email</label><input class="form-control" type="email" name="SENDER_EMAIL" value="<?php echo $e($s['SENDER_EMAIL']); ?>"></div>
<div><label>Reply-To email</label><input class="form-control" type="email" name="REPLY_TO" value="<?php echo $e($s['REPLY_TO']); ?>"></div>
<div><label>Test email address</label><input class="form-control" type="email" name="TEST_EMAIL" value="<?php echo $e($s['TEST_EMAIL']); ?>"></div>
</div>
<label>Store address shown in email</label>
<input class="form-control" type="text" name="STORE_ADDRESS" value="<?php echo $e($s['STORE_ADDRESS']); ?>">

<h4 style="margin-top:20px">Coupon (optional)</h4>
<label class="check"><input type="checkbox" name="COUPON_ENABLED" value="1"<?php echo $s['COUPON_ENABLED'] === '1' ? ' checked' : ''; ?>>
Include a coupon code in reminders</label>
<div class="grid">
<div><label>Coupon code (must already exist &amp; be active)</label>
<input class="form-control" type="text" name="COUPON_CODE" list="ac-coupons" value="<?php echo $e($s['COUPON_CODE']); ?>">
<datalist id="ac-coupons"><?php foreach ($activeCoupons as $code) { ?><option value="<?php echo $e($code); ?>"><?php } ?></datalist>
<p class="hint"><?php echo $e($coupon['message']); ?> Create coupons in Gift Certificates/Coupons first; this plugin never invents a discount.</p></div>
<div><label>Coupon appears starting in reminder</label><select class="form-control" name="COUPON_STEP">
<?php for ($i = 1; $i <= 3; $i++) { ?><option value="<?php echo $i; ?>"<?php echo (int)$s['COUPON_STEP'] === $i ? ' selected' : ''; ?>>Reminder <?php echo $i; ?></option><?php } ?></select></div>
</div>
<label>Coupon text</label>
<textarea class="form-control" name="COUPON_TEXT" rows="3"><?php echo $e($s['COUPON_TEXT']); ?></textarea>

<h4 style="margin-top:20px">Email templates</h4>
<p class="hint">Placeholders: {first_name} {last_name} {store_name} {items} {cart_url}
{coupon_code} {coupon_text} {store_address} {unsubscribe_url}</p>
<?php for ($i = 1; $i <= 3; $i++) { ?>
<label>Reminder <?php echo $i; ?> subject</label>
<input class="form-control" type="text" name="SUBJECT<?php echo $i; ?>" value="<?php echo $e($s['SUBJECT' . $i]); ?>">
<label>Reminder <?php echo $i; ?> body</label>
<textarea class="form-control" name="BODY<?php echo $i; ?>" rows="12"><?php echo $e($s['BODY' . $i]); ?></textarea>
<?php } ?>
<p style="margin-top:16px"><button type="submit" class="btn btn-primary">Save settings</button></p>
</form></div>

<div class="card"><h3>Opt-outs</h3>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>">
<?php echo $tokenField; ?><input type="hidden" name="ac_action" value="optout_add">
<div class="grid"><div><label>Email to opt out (STOP replies)</label>
<input class="form-control" type="email" name="optout_email"></div>
<div><label>Customer ID (optional)</label><input class="form-control" type="number" name="optout_customer" value="0"></div></div>
<button type="submit" class="btn btn-default" style="margin-top:10px">Add opt-out</button></form>
<?php if ($optouts === []) { ?><p style="margin-top:12px">No opt-outs recorded.</p><?php } else { ?>
<table class="table table-striped"><thead><tr><th>Email</th><th>Customer</th><th>Source</th><th>Date</th><th></th></tr></thead><tbody>
<?php foreach ($optouts as $o) { ?><tr><td><?php echo $e($o['email_address']); ?></td>
<td><?php echo (int)$o['customers_id'] ?: '—'; ?></td><td><?php echo $e($o['source']); ?></td><td><?php echo $e($o['date_added']); ?></td>
<td><form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ABANDONED_CART); ?>"><?php echo $tokenField; ?>
<input type="hidden" name="ac_action" value="optout_remove">
<input type="hidden" name="optout_email" value="<?php echo $e($o['email_address']); ?>">
<button type="submit" class="btn btn-xs btn-default">Remove</button></form></td></tr><?php } ?>
</tbody></table><?php } ?></div>

<div class="card"><h3>Send history</h3>
<?php if ($history === []) { ?><p>No sends recorded yet.</p><?php } else { ?>
<table class="table table-striped"><thead><tr><th>Date</th><th>Customer</th><th>Email</th><th>Step</th><th>Coupon</th><th>Status</th><th>Detail</th></tr></thead><tbody>
<?php foreach ($history as $h) { ?><tr><td><?php echo $e($h['date_added']); ?></td>
<td><?php echo (int)$h['customers_id'] ?: '—'; ?></td><td><?php echo $e($h['email_address']); ?></td>
<td><?php echo (int)$h['step']; ?></td><td><?php echo $e($h['coupon_code']); ?></td>
<td><?php echo $e($h['status']); ?></td><td><?php echo $e($h['detail']); ?></td></tr><?php } ?>
</tbody></table><?php } ?></div>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
