<?php
/*
|--------------------------------------------------------------------------
| NOTIFICATION & COMMUNICATION SERVICE (CRADRevised.pdf 4.2)
|--------------------------------------------------------------------------
| - In-system notifications with read/unread status and history
| - Recipients follow the workflow and each user's role/assignment
| - Deadline and overdue reminders (deduplicated)
| - Email copies when SMTP is configured and email notifications are on
*/

require_once __DIR__ . '/mailer.php';

function crad_notification_types(): array
{
    return [
        'Submission' => '📨', 'Status' => '🔄', 'Requirement' => '📋', 'Revision' => '✏️',
        'Assignment' => '👥', 'Review' => '🔍', 'Funding' => '💰', 'Document' => '📚',
        'Completion' => '🎓', 'Defense' => '📆', 'Reminder' => '⏰', 'Overdue' => '⚠️', 'System' => '⚙️',
        'General' => '🔔', 'Defense Schedule' => '📆',
    ];
}

/**
 * Sends an in-system notification to each user (active accounts only).
 * The acting user is skipped unless $includeActor is true.
 * $dedupeKey prevents the same reminder from being sent twice to a user.
 */
function crad_notify(
    array $userIds,
    string $type,
    string $title,
    string $message,
    ?string $link = null,
    ?string $module = null,
    ?string $dedupeKey = null,
    bool $includeActor = false
): int {
    global $pdo;
    $actorId = (int) ($_SESSION['user_id'] ?? 0);
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0 && ($includeActor || $id !== $actorId))));
    if (!$ids) {
        return 0;
    }

    try {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $users = $pdo->prepare("SELECT id, email FROM users WHERE status = 'Active' AND id IN ($placeholders)");
        $users->execute($ids);
        $recipients = $users->fetchAll(PDO::FETCH_KEY_PAIR);

        $emailOn = crad_email_notifications_enabled();
        $insert = $pdo->prepare(
            'INSERT IGNORE INTO notifications (user_id, title, message, notification_type, module, link, dedupe_key, email_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $sent = 0;
        foreach ($recipients as $userId => $email) {
            $insert->execute([
                (int) $userId,
                mb_substr($title, 0, 200),
                $message,
                mb_substr($type, 0, 50),
                $module,
                $link !== null ? mb_substr($link, 0, 255) : null,
                $dedupeKey !== null ? mb_substr($dedupeKey . ':' . $userId, 0, 150) : null,
                ($emailOn && filter_var((string) $email, FILTER_VALIDATE_EMAIL)) ? 'pending' : null,
            ]);
            $sent += $insert->rowCount();
        }
        if ($sent > 0 && $emailOn) {
            crad_schedule_notification_emails();
        }

        return $sent;
    } catch (PDOException $exception) {
        error_log('Notification failed: ' . $exception->getMessage());

        return 0;
    }
}

function crad_email_notifications_enabled(): bool
{
    if (!crad_mail_configured()) {
        return false;
    }
    if (function_exists('crad_setting')) {
        return crad_setting('email_notifications', '1') === '1';
    }

    return true;
}

/** Sends pending notification emails after the page has been produced. */
function crad_schedule_notification_emails(): void
{
    static $scheduled = false;
    if ($scheduled) {
        return;
    }
    $scheduled = true;
    register_shutdown_function('crad_send_pending_notification_emails');
}

function crad_send_pending_notification_emails(int $limit = 10): void
{
    global $pdo;
    if (!crad_email_notifications_enabled()) {
        return;
    }
    try {
        $rows = $pdo->query(
            "SELECT n.id, n.title, n.message, n.link, u.email, u.full_name
             FROM notifications n JOIN users u ON u.id = n.user_id
             WHERE n.email_status = 'pending' ORDER BY n.id LIMIT " . (int) $limit
        )->fetchAll(PDO::FETCH_ASSOC);
        $mark = $pdo->prepare('UPDATE notifications SET email_status = ? WHERE id = ?');
        foreach ($rows as $row) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = isset($_SERVER['HTTP_HOST'])
                ? $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/'
                : '';
            $url = $row['link'] ? $base . $row['link'] : $base . 'notifications.php';
            $html = '<div style="font-family:Arial,sans-serif;color:#1f2a3d;max-width:560px">'
                . '<h2 style="color:#173b78;font-size:18px">' . htmlspecialchars($row['title']) . '</h2>'
                . '<p style="line-height:1.5">' . nl2br(htmlspecialchars($row['message'])) . '</p>'
                . ($base !== '' ? '<p><a href="' . htmlspecialchars($url) . '" style="background:#173b78;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">Open in CRAD</a></p>' : '')
                . '<p style="color:#5b6779;font-size:12px">CRAD Research Management System · Bestlink College of the Philippines</p></div>';
            [$ok] = crad_send_mail((string) $row['email'], (string) $row['full_name'], 'CRAD: ' . $row['title'], $html, $row['message'] . "\n\n" . $url);
            $mark->execute([$ok ? 'sent' : 'failed', (int) $row['id']]);
        }
    } catch (Throwable $exception) {
        error_log('Notification email failed: ' . $exception->getMessage());
    }
}

/**
 * User IDs connected to a research project.
 * Groups: group (creator + members with accounts), adviser, panel, reviewers,
 * office (Coordinators and Staff of the project's department, or with no department).
 */
function crad_proposal_audience(int $proposalId, array $groups): array
{
    global $pdo;
    $ids = [];
    try {
        if (in_array('group', $groups, true)) {
            $statement = $pdo->prepare(
                'SELECT user_id FROM research_proposal_submissions WHERE id = ?
                 UNION SELECT user_id FROM research_group_members WHERE proposal_id = ? AND user_id IS NOT NULL'
            );
            $statement->execute([$proposalId, $proposalId]);
            $ids = array_merge($ids, $statement->fetchAll(PDO::FETCH_COLUMN));
        }
        if (in_array('adviser', $groups, true)) {
            $statement = $pdo->prepare(
                'SELECT COALESCE(a.user_id, u.id) FROM research_proposal_advisers rpa
                 JOIN advisers a ON a.id = rpa.adviser_id
                 LEFT JOIN users u ON a.user_id IS NULL AND ((a.email <> "" AND u.email = a.email) OR u.full_name = a.name)
                 WHERE rpa.proposal_id = ?'
            );
            $statement->execute([$proposalId]);
            $ids = array_merge($ids, $statement->fetchAll(PDO::FETCH_COLUMN));
        }
        if (in_array('panel', $groups, true)) {
            $statement = $pdo->prepare(
                'SELECT COALESCE(a.user_id, u.id) FROM research_proposal_panelists rpp
                 JOIN advisers a ON a.id = rpp.adviser_id
                 LEFT JOIN users u ON a.user_id IS NULL AND ((a.email <> "" AND u.email = a.email) OR u.full_name = a.name)
                 WHERE rpp.proposal_id = ?'
            );
            $statement->execute([$proposalId]);
            $ids = array_merge($ids, $statement->fetchAll(PDO::FETCH_COLUMN));
        }
        if (in_array('reviewers', $groups, true)) {
            $statement = $pdo->prepare("SELECT reviewer_id FROM proposal_reviews WHERE proposal_id = ? AND status IN ('Pending', 'In Progress')");
            $statement->execute([$proposalId]);
            $ids = array_merge($ids, $statement->fetchAll(PDO::FETCH_COLUMN));
        }
        if (in_array('office', $groups, true)) {
            $statement = $pdo->prepare('SELECT department_id FROM research_proposal_submissions WHERE id = ?');
            $statement->execute([$proposalId]);
            $departmentId = $statement->fetchColumn();
            $ids = array_merge($ids, crad_user_ids_by_roles(['Coordinator', 'Staff'], $departmentId ? (int) $departmentId : null));
        }
    } catch (PDOException $exception) {
        error_log('Notification audience failed: ' . $exception->getMessage());
    }

    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

function crad_unread_count(int $userId): int
{
    global $pdo;
    try {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $statement->execute([$userId]);

        return (int) $statement->fetchColumn();
    } catch (PDOException $exception) {
        return 0;
    }
}

function crad_latest_notifications(int $userId, int $limit = 8): array
{
    global $pdo;
    try {
        $statement = $pdo->prepare(
            'SELECT id, title, message, notification_type, link, is_read, notification_date
             FROM notifications WHERE user_id = ? ORDER BY notification_date DESC, id DESC LIMIT ' . max(1, min(50, $limit))
        );
        $statement->execute([$userId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        return [];
    }
}

/**
 * Deadline and overdue reminders. Runs at most every 15 minutes (on any page view).
 * Each reminder is sent once per user per deadline (dedupe key).
 */
function crad_notifications_sweep(bool $force = false): void
{
    global $pdo;
    if (!function_exists('crad_setting')) {
        return;
    }
    $last = (int) crad_setting('last_reminder_sweep', '0');
    if (!$force && time() - $last < 900) {
        return;
    }
    try {
        crad_setting_save('last_reminder_sweep', (string) time());
        $days = max(1, crad_setting_int('reminder_days_before', 3));
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime("+$days days"));

        // Revisions due soon / overdue.
        $revisions = $pdo->prepare(
            "SELECT r.id, r.proposal_id, r.title, r.deadline, p.project_title
             FROM proposal_revisions r JOIN research_proposal_submissions p ON p.id = r.proposal_id
             WHERE r.status = 'Open' AND r.deadline IS NOT NULL AND r.deadline <= ?"
        );
        $revisions->execute([$soon]);
        foreach ($revisions->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $link = 'research_project.php?id=' . $row['proposal_id'] . '&tab=revisions';
            if ($row['deadline'] < $today) {
                crad_notify(
                    crad_proposal_audience((int) $row['proposal_id'], ['group', 'adviser', 'office']),
                    'Overdue', 'Revision overdue', '"' . $row['title'] . '" for "' . $row['project_title'] . '" was due ' . date('M j, Y', strtotime($row['deadline'])) . '.',
                    $link, 'proposals', 'rev-overdue:' . $row['id'] . ':' . $row['deadline'], true
                );
            } else {
                crad_notify(
                    crad_proposal_audience((int) $row['proposal_id'], ['group']),
                    'Reminder', 'Revision due ' . crad_relative_days($row['deadline']), '"' . $row['title'] . '" for "' . $row['project_title'] . '" is due ' . date('M j, Y', strtotime($row['deadline'])) . '.',
                    $link, 'proposals', 'rev-due:' . $row['id'] . ':' . $row['deadline'], true
                );
            }
        }

        // Reviews due soon / overdue.
        $reviews = $pdo->prepare(
            "SELECT r.id, r.proposal_id, r.reviewer_id, r.due_date, p.project_title
             FROM proposal_reviews r JOIN research_proposal_submissions p ON p.id = r.proposal_id
             WHERE r.status IN ('Pending', 'In Progress') AND r.due_date IS NOT NULL AND r.due_date <= ?"
        );
        $reviews->execute([$soon]);
        foreach ($reviews->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $overdue = $row['due_date'] < $today;
            crad_notify(
                [(int) $row['reviewer_id']],
                $overdue ? 'Overdue' : 'Reminder',
                $overdue ? 'Review overdue' : 'Review due ' . crad_relative_days($row['due_date']),
                'Your review of "' . $row['project_title'] . '" ' . ($overdue ? 'was' : 'is') . ' due ' . date('M j, Y', strtotime($row['due_date'])) . '.',
                'research_project.php?id=' . $row['proposal_id'] . '&tab=reviews', 'proposals',
                ($overdue ? 'review-overdue:' : 'review-due:') . $row['id'] . ':' . $row['due_date'], true
            );
        }

        // Upcoming defenses.
        $defenses = $pdo->prepare(
            "SELECT id, proposal_id, research_title, defense_type, defense_date, start_time, defense_room
             FROM defense_schedules
             WHERE status IN ('Scheduled', 'Confirmed', 'Rescheduled') AND defense_date BETWEEN ? AND ?"
        );
        $defenses->execute([$today, $soon]);
        $participants = $pdo->prepare('SELECT user_id FROM defense_panelists WHERE defense_id = ? AND user_id IS NOT NULL');
        foreach ($defenses->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $participants->execute([(int) $row['id']]);
            $audience = $participants->fetchAll(PDO::FETCH_COLUMN);
            if ($row['proposal_id']) {
                $audience = array_merge($audience, crad_proposal_audience((int) $row['proposal_id'], ['group', 'adviser']));
            }
            crad_notify(
                $audience, 'Reminder', $row['defense_type'] . ' defense ' . crad_relative_days($row['defense_date']),
                '"' . $row['research_title'] . '" – ' . date('M j, Y', strtotime($row['defense_date'])) . ' at '
                    . date('g:i A', strtotime($row['start_time'])) . ', ' . $row['defense_room'] . '.',
                'defense_view.php?id=' . $row['id'], 'defense', 'defense-upcoming:' . $row['id'] . ':' . $row['defense_date'], true
            );
        }

        // Milestones due soon / overdue.
        $milestones = $pdo->prepare(
            "SELECT m.proposal_id, m.milestone_key, m.label, m.due_date, p.project_title
             FROM research_milestones m JOIN research_proposal_submissions p ON p.id = m.proposal_id
             WHERE m.completed_at IS NULL AND m.due_date IS NOT NULL AND m.due_date <= ?
               AND p.status NOT IN ('Draft', 'Completed') AND p.archived_at IS NULL"
        );
        $milestones->execute([$soon]);
        foreach ($milestones->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $overdue = $row['due_date'] < $today;
            crad_notify(
                crad_proposal_audience((int) $row['proposal_id'], $overdue ? ['group', 'adviser'] : ['group']),
                $overdue ? 'Overdue' : 'Reminder',
                ($overdue ? 'Milestone overdue: ' : 'Milestone due ' . crad_relative_days($row['due_date']) . ': ') . $row['label'],
                '"' . $row['project_title'] . '" – ' . $row['label'] . ' ' . ($overdue ? 'was' : 'is') . ' due ' . date('M j, Y', strtotime($row['due_date'])) . '.',
                'research_project.php?id=' . $row['proposal_id'] . '&tab=milestones', 'proposals',
                ($overdue ? 'ms-overdue:' : 'ms-due:') . $row['proposal_id'] . ':' . $row['milestone_key'] . ':' . $row['due_date'], true
            );
        }

        if (crad_email_notifications_enabled()) {
            crad_schedule_notification_emails();
        }
    } catch (Throwable $exception) {
        error_log('Reminder sweep failed: ' . $exception->getMessage());
    }
}
