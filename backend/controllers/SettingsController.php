<?php
// Settings (admin only): daily limit, opening hours, email switches, reminders and the email log.

declare(strict_types=1);

require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../services/Mailer.php';

class SettingsController
{
    /** Settings are split into tabs; each tab's form only posts its own fields. */
    private const TABS = ['bookings', 'salon', 'notifications', 'security'];

    /** Checkboxes => the tab that shows them (an unticked box sends nothing, so only that tab may turn it off). */
    private const CHECKBOXES = [
        'booking_emails_enabled' => 'notifications',
        'reminders_enabled'      => 'notifications',
        'require_2fa_staff'      => 'security',
    ];

    public function index(): void
    {
        require_role(['admin']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $this->save($_POST);
            return;
        }

        $logs = db()->query(
            'SELECT l.created_at, l.type, l.recipient, l.status, l.error_message, a.appt_date, a.start_time
               FROM email_logs l
               LEFT JOIN appointments a ON a.id = l.appointment_id
              ORDER BY l.id DESC
              LIMIT 25'
        )->fetchAll();

        $values = [];
        foreach (array_keys(SETTING_DEFAULTS) as $key) {
            $values[$key] = setting($key);
        }

        $tab = (string) ($_GET['tab'] ?? 'bookings');
        if (!in_array($tab, self::TABS, true)) {
            $tab = 'bookings';
        }

        view('admin/settings', [
            'title'       => 'Settings',
            'values'      => $values,
            'logs'        => $logs,
            'tab'         => $tab,
            'mailProblem' => Mailer::setupProblem(),
            'mailFrom'    => Mailer::sender(),
        ]);
    }

    /** "Send test email" button: sends one email so the admin can check the mail setup. */
    public function testEmail(): void
    {
        $me = require_role(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('admin/settings', ['tab' => 'notifications']);
        }
        csrf_check();

        $to = strtolower(trim((string) ($_POST['to'] ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email address to send the test to.');
            redirect('admin/settings', ['tab' => 'notifications']);
        }
        if ($problem = Mailer::setupProblem()) {
            flash('error', 'Email is not set up yet: ' . $problem);
            redirect('admin/settings', ['tab' => 'notifications']);
        }

        $html = render_email('test', ['name' => $me['name']]);
        $text = "This is a test email from AMOURÉ SALON.\nIf you can read this, booking, cancellation, completion and reminder emails will work too.";
        $error = Mailer::send($to, $to, 'Test email from AMOURÉ SALON', $html, $text);

        log_activity('settings', 'test_email', "Test email to $to: " . ($error === null ? 'sent' : 'failed'));
        if ($error === null) {
            flash('success', "Test email sent to $to. Check the inbox (and the Spam folder).");
        } else {
            $hint = Mailer::hint($error);
            flash('error', 'The test email failed: ' . $error . ($hint ? ' → ' . $hint : ''));
        }
        redirect('admin/settings', ['tab' => 'notifications']);
    }

    /** "Send due reminders now" button: same logic as the scheduled job. */
    public function sendReminders(): void
    {
        require_role(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('admin/settings');
        }
        csrf_check();

        if (setting('reminders_enabled') !== '1') {
            flash('error', 'Reminders are turned off. Turn them on first.');
            redirect('admin/settings', ['tab' => 'notifications']);
        }

        $result = NotificationService::sendDueReminders();
        log_activity('settings', 'send_reminders', "Sent due reminders manually: {$result['sent']} sent, {$result['failed']} failed.");
        if ($result['sent'] === 0 && $result['failed'] === 0) {
            flash('success', 'No reminders are due right now.');
        } else {
            flash($result['failed'] ? 'error' : 'success',
                "Reminders sent: {$result['sent']}. Failed: {$result['failed']}." . ($result['failed'] ? ' See the email log below.' : ''));
        }
        redirect('admin/settings', ['tab' => 'notifications']);
    }

    private function save(array $in): void
    {
        $tab = in_array($in['tab'] ?? '', self::TABS, true) ? $in['tab'] : 'bookings';

        // Fields not on this tab keep their current value.
        foreach (array_keys(SETTING_DEFAULTS) as $key) {
            if (!array_key_exists($key, $in) && !isset(self::CHECKBOXES[$key])) {
                $in[$key] = setting($key);
            }
        }
        // Checkboxes: unticked boxes send nothing, so only read them on the tab that shows them.
        foreach (self::CHECKBOXES as $key => $boxTab) {
            if ($tab !== $boxTab) {
                if (setting($key) === '1') {
                    $in[$key] = '1';
                } else {
                    unset($in[$key]);
                }
            }
        }

        $v = [
            'daily_appointment_limit' => trim((string) ($in['daily_appointment_limit'] ?? '')),
            'opening_time'            => trim((string) ($in['opening_time'] ?? '')),
            'closing_time'            => trim((string) ($in['closing_time'] ?? '')),
            'slot_interval_minutes'   => trim((string) ($in['slot_interval_minutes'] ?? '')),
            'booking_days_ahead'      => trim((string) ($in['booking_days_ahead'] ?? '')),
            'booking_emails_enabled'  => isset($in['booking_emails_enabled']) ? '1' : '0',
            'reminders_enabled'       => isset($in['reminders_enabled']) ? '1' : '0',
            'reminder_hours_before'   => trim((string) ($in['reminder_hours_before'] ?? '')),
            'salon_phone'             => trim((string) ($in['salon_phone'] ?? '')),
            'salon_email'             => strtolower(trim((string) ($in['salon_email'] ?? ''))),
            'salon_address'           => trim((string) ($in['salon_address'] ?? '')),
            'instagram_url'           => trim((string) ($in['instagram_url'] ?? '')),
            'facebook_url'            => trim((string) ($in['facebook_url'] ?? '')),
            'tiktok_url'              => trim((string) ($in['tiktok_url'] ?? '')),
            'site_url'                => trim((string) ($in['site_url'] ?? '')),
            'require_2fa_staff'       => isset($in['require_2fa_staff']) ? '1' : '0',
        ];

        $errors = [];
        if (!ctype_digit($v['daily_appointment_limit']) || (int) $v['daily_appointment_limit'] < 1 || (int) $v['daily_appointment_limit'] > 500) {
            $errors[] = 'Daily appointment limit must be between 1 and 500.';
        }
        $timeOk = static fn (string $t) => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
        if (!$timeOk($v['opening_time']) || !$timeOk($v['closing_time'])) {
            $errors[] = 'Enter opening and closing times like 09:00.';
        } elseif ($v['closing_time'] <= $v['opening_time']) {
            $errors[] = 'Closing time must be later than opening time.';
        }
        if (!in_array($v['slot_interval_minutes'], ['15', '30', '60'], true)) {
            $errors[] = 'Time slot interval must be 15, 30 or 60 minutes.';
        }
        if (!ctype_digit($v['booking_days_ahead']) || (int) $v['booking_days_ahead'] < 1 || (int) $v['booking_days_ahead'] > 60) {
            $errors[] = 'Customers can book between 1 and 60 days ahead.';
        }
        if (!ctype_digit($v['reminder_hours_before']) || (int) $v['reminder_hours_before'] < 1 || (int) $v['reminder_hours_before'] > 72) {
            $errors[] = 'Send reminders between 1 and 72 hours before.';
        }

        if ($v['salon_phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,25}$/', $v['salon_phone'])) {
            $errors[] = 'Enter a valid salon phone number, or leave it empty.';
        }
        if ($v['salon_email'] !== '' && !filter_var($v['salon_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid salon email, or leave it empty.';
        }
        if (mb_strlen($v['salon_address']) > 200) {
            $errors[] = 'The address can be up to 200 characters.';
        }
        foreach (['instagram_url' => 'Instagram', 'facebook_url' => 'Facebook', 'tiktok_url' => 'TikTok'] as $key => $label) {
            if ($v[$key] !== '' && (!filter_var($v[$key], FILTER_VALIDATE_URL) || !str_starts_with($v[$key], 'https://') || strlen($v[$key]) > 250)) {
                $errors[] = "The $label link must be a full address starting with https://, or empty.";
            }
        }

        if ($v['site_url'] !== '' && (!filter_var($v['site_url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#', $v['site_url']))) {
            $errors[] = 'The website address must start with http:// or https://.';
        } elseif ($v['site_url'] !== '') {
            $v['site_url'] = rtrim($v['site_url'], '/') . '/';
        }

        if ($errors) {
            remember_old($in);
            foreach ($errors as $error) {
                flash('error', $error);
            }
            redirect('admin/settings', ['tab' => $tab]);
        }

        $pdo    = db();
        $exists = $pdo->prepare('SELECT 1 FROM settings WHERE setting_key = :k');
        $update = $pdo->prepare('UPDATE settings SET setting_value = :v WHERE setting_key = :k');
        $insert = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)');

        $pdo->beginTransaction();
        foreach ($v as $key => $value) {
            $exists->execute(['k' => $key]);
            ($exists->fetchColumn() ? $update : $insert)->execute(['k' => $key, 'v' => $value]);
        }
        $pdo->commit();

        logged_flash('settings', 'update', 'Settings saved (' . $tab . ' tab).');
        redirect('admin/settings', ['tab' => $tab]);
    }
}
