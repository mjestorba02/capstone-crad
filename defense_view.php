<?php
/*
| MODULE 6 – Defense record: participants and availability, schedule changes and history,
| panel comments, defense outcome, and forwarding of required revisions to Module 1 (PDF 6.2 – 6.4).
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/defense.php';

$id = crad_get_int('id') ?: crad_post_int('defense_id');
$defense = crad_defense_access($id);
if (!$defense) {
    crad_forbidden('This defense does not exist or is not available to your account.', 'Defense not available');
}
$can = $defense['can'];
$back = 'defense_view.php?id=' . $id;
$user = crad_current_user();
$proposalId = $defense['proposal_id'] ? (int) $defense['proposal_id'] : null;
$revisionDays = crad_setting_int('revision_days', 14);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crad_require_post_token($back);
    $action = (string) ($_POST['form_action'] ?? '');
    $deny = static function () use ($back) {
        crad_flash('error', 'Your account is not allowed to do that on this defense.');
        crad_redirect($back);
    };
    $notify = static function (string $title, string $message) use ($id, $proposalId) {
        crad_notify(crad_defense_audience($id, $proposalId), 'Defense', $title, $message, 'defense_view.php?id=' . $id, 'defense');
    };

    switch ($action) {
        case 'confirm':
            if (!$can['manage']) $deny();
            $pdo->prepare("UPDATE defense_schedules SET status = 'Confirmed', confirmed_at = NOW() WHERE id = ?")->execute([$id]);
            crad_defense_history($id, 'Confirmed', 'Schedule confirmed');
            $notify('Defense confirmed', '"' . $defense['research_title'] . '" on ' . crad_date($defense['defense_date']) . ' is confirmed.');
            crad_flash('success', 'Defense confirmed.');
            break;

        case 'reschedule':
            if (!$can['manage']) $deny();
            $date = crad_clean_date($_POST['defense_date'] ?? '');
            $start = preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['start_time'] ?? '')) ? $_POST['start_time'] . ':00' : '';
            $end = preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['end_time'] ?? '')) ? $_POST['end_time'] . ':00' : '';
            $venueId = crad_post_int('venue_id');
            $reason = crad_post_str('reason', 500);
            $venue = $pdo->prepare("SELECT * FROM defense_venues WHERE id = ? AND status = 'Active'");
            $venue->execute([$venueId]);
            $venueRow = $venue->fetch(PDO::FETCH_ASSOC);
            if (!$date || $date < date('Y-m-d') || !$start || !$end || $end <= $start || !$venueRow || $reason === '') {
                crad_flash('error', 'Enter a future date, a valid time range, a venue and the reason for the change.');
                crad_redirect($back);
            }
            $participantIds = $pdo->prepare('SELECT adviser_id FROM defense_panelists WHERE defense_id = ? AND adviser_id IS NOT NULL');
            $participantIds->execute([$id]);
            $conflicts = crad_defense_conflicts($date, $start, $end, $venueId, $participantIds->fetchAll(PDO::FETCH_COLUMN), $id);
            if ($conflicts['venue']) {
                crad_flash('error', 'Venue conflict: ' . implode(' ', $conflicts['venue']));
                crad_redirect($back);
            }
            if ($conflicts['people'] && ($_POST['confirm_conflicts'] ?? '') !== '1') {
                crad_flash('warning', 'Participant concerns: ' . implode(' ', $conflicts['people']) . ' Tick the confirmation box to reschedule anyway.');
                crad_redirect($back);
            }
            $pdo->prepare(
                "UPDATE defense_schedules SET previous_defense_date = defense_date, previous_start_time = start_time, previous_end_time = end_time,
                    defense_date = ?, start_time = ?, end_time = ?, venue_id = ?, defense_room = ?, meeting_link = ?, status = 'Rescheduled', reschedule_reason = ?, reminder_sent = 0
                 WHERE id = ?"
            )->execute([$date, $start, $end, $venueId, $venueRow['name'], crad_post_str('meeting_link', 500) ?: $defense['meeting_link'], $reason, $id]);
            $pdo->prepare("UPDATE defense_panelists SET availability_status = 'Checking', response_date = NULL WHERE defense_id = ?")->execute([$id]);
            $details = crad_date($defense['defense_date']) . ' ' . date('g:i A', strtotime($defense['start_time'])) . ', ' . $defense['defense_room']
                . ' → ' . date('M j, Y', strtotime($date)) . ' ' . date('g:i A', strtotime($start)) . ', ' . $venueRow['name'];
            crad_defense_history($id, 'Rescheduled', $details, $reason);
            if ($proposalId) {
                crad_record_history($proposalId, $defense['project_status'], $defense['project_status'], $defense['defense_type'] . ' defense rescheduled', $details);
            }
            $notify('Defense schedule changed', '"' . $defense['research_title'] . '" was moved: ' . $details . '. Reason: ' . $reason);
            crad_flash('success', 'Defense rescheduled. Participants were asked to confirm again.');
            break;

        case 'cancel':
            if (!$can['manage']) $deny();
            $reason = crad_post_str('reason', 500);
            if ($reason === '') {
                crad_flash('error', 'Enter the reason for cancelling.');
                crad_redirect($back);
            }
            $pdo->prepare("UPDATE defense_schedules SET status = 'Cancelled', cancelled_at = NOW(), cancellation_reason = ? WHERE id = ?")->execute([$reason, $id]);
            if ($defense['request_id']) {
                $pdo->prepare("UPDATE defense_requests SET status = 'Cancelled' WHERE id = ?")->execute([$defense['request_id']]);
            }
            crad_defense_history($id, 'Cancelled', null, $reason);
            $notify('Defense cancelled', '"' . $defense['research_title'] . '" on ' . crad_date($defense['defense_date']) . ' was cancelled. Reason: ' . $reason);
            crad_flash('success', 'Defense cancelled.');
            break;

        case 'participant':
            $participantId = crad_post_int('participant_id');
            $status = crad_post_str('availability_status', 20);
            $own = $participantId === (int) $defense['participant_id'];
            if (!(($own && $can['respond']) || $can['manage']) || !in_array($status, ['Checking', 'Available', 'Busy', 'Confirmed', 'Declined'], true)) $deny();
            $pdo->prepare('UPDATE defense_panelists SET availability_status = ?, remarks = ?, response_date = NOW() WHERE id = ? AND defense_id = ?')
                ->execute([$status, crad_post_str('remarks', 500) ?: null, $participantId, $id]);
            $name = $pdo->prepare('SELECT panelist_name FROM defense_panelists WHERE id = ?');
            $name->execute([$participantId]);
            crad_defense_history($id, 'Participant availability', $name->fetchColumn() . ': ' . $status);
            if ($status === 'Declined') {
                crad_notify(crad_user_ids_by_roles(['Coordinator', 'Staff'], $defense['department_id'] ? (int) $defense['department_id'] : null), 'Defense',
                    'Participant declined a defense', $user['full_name'] . ' declined "' . $defense['research_title'] . '" on ' . crad_date($defense['defense_date']) . '.', $back, 'defense');
            }
            crad_flash('success', 'Availability updated.');
            break;

        case 'add_comment':
            if (!$can['comment']) $deny();
            $comment = crad_post_str('comment', 5000);
            $recommendation = crad_post_str('recommendation', 30);
            if ($comment === '' || !in_array($recommendation, ['Approve', 'Approve with Revisions', 'Re-defense', 'No Recommendation'], true)) {
                crad_flash('error', 'Write your comment and choose a recommendation.');
                crad_redirect($back);
            }
            $role = $pdo->prepare('SELECT panelist_role FROM defense_panelists WHERE id = ?');
            $role->execute([(int) $defense['participant_id']]);
            $pdo->prepare('INSERT INTO defense_panel_comments (defense_id, author_id, author_name, author_role, comment, recommendation) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$id, $user['id'], $user['full_name'], $role->fetchColumn() ?: $user['role'], $comment, $recommendation]);
            crad_defense_history($id, 'Panel comment', $user['full_name'] . ': ' . $recommendation);
            if ($proposalId) {
                crad_notify(crad_proposal_audience($proposalId, ['group', 'adviser']), 'Defense', 'New panel comment', $user['full_name'] . ' commented on the ' . strtolower($defense['defense_type']) . ' defense.', $back, 'defense');
            }
            crad_flash('success', 'Panel comment recorded.');
            break;

        case 'record_result':
            if (!$can['decide']) $deny();
            $outcome = crad_post_str('outcome', 40);
            $summary = crad_post_str('summary', 5000);
            $score = ($_POST['score'] ?? '') === '' ? null : max(0, min(100, (float) $_POST['score']));
            $deadline = crad_clean_date($_POST['revision_deadline'] ?? '');
            $items = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($_POST['revision_items'] ?? '')))));
            $needsRevisions = in_array($outcome, ['Passed with Minor Revisions', 'Passed with Major Revisions'], true);
            if (!in_array($outcome, ['Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions', 'Re-defense Required', 'Deferred'], true) || $summary === '') {
                crad_flash('error', 'Choose the outcome and write the result summary.');
                crad_redirect($back);
            }
            if ($defense['defense_date'] > date('Y-m-d')) {
                crad_flash('error', 'A result can only be recorded on or after the defense date.');
                crad_redirect($back);
            }
            if ($needsRevisions && $proposalId && (!$items || !$deadline)) {
                crad_flash('error', 'List the required revisions (one per line) and set their deadline.');
                crad_redirect($back);
            }
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO defense_results (defense_id, outcome, score, summary, revision_deadline, recorded_by) VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE outcome = VALUES(outcome), score = VALUES(score), summary = VALUES(summary), revision_deadline = VALUES(revision_deadline), recorded_by = VALUES(recorded_by)'
                )->execute([$id, $outcome, $score, $summary, $deadline, $user['id']]);
                $pdo->prepare("UPDATE defense_schedules SET status = 'Completed', completed_at = COALESCE(completed_at, NOW()), remarks = ? WHERE id = ?")->execute([$summary, $id]);
                $forwarded = 0;
                if ($proposalId && $items) {
                    foreach ($items as $item) {
                        crad_create_revision($proposalId, 'Defense', $id, mb_substr($defense['defense_type'] . ' defense: ' . $item, 0, 200), $item, $deadline, false);
                        $forwarded++;
                    }
                }
                crad_defense_history($id, 'Result recorded', $outcome . ($score !== null ? ' (score ' . $score . ')' : '') . ($forwarded ? '; ' . $forwarded . ' revision(s) forwarded to Module 1' : ''));
                if ($proposalId) {
                    crad_record_history($proposalId, $defense['project_status'], $defense['project_status'], $defense['defense_type'] . ' defense result: ' . $outcome,
                        $summary . ($forwarded ? "\nRequired revisions forwarded: " . $forwarded . ' (due ' . date('M j, Y', strtotime($deadline)) . ')' : ''));
                    crad_sync_milestones($proposalId);
                    crad_touch_proposal($proposalId);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                $pdo->rollBack();
                error_log('Defense result failed: ' . $exception->getMessage());
                crad_flash('error', 'The result could not be recorded. Please try again.');
                crad_redirect($back);
            }
            $notify('Defense result recorded', '"' . $defense['research_title'] . '": ' . $outcome . '.' . ($items ? ' ' . count($items) . ' required revision(s) were added to the research record (due ' . date('M j, Y', strtotime($deadline)) . ').' : ''));
            crad_audit('defense.result', 'defense', 'Defense #' . $id . ': ' . $outcome);
            crad_flash('success', 'Result recorded.' . ($items ? ' Required revisions were forwarded to the research record for tracking.' : ''));
            break;

        default:
            crad_flash('error', 'Unknown action.');
    }
    crad_redirect($back);
}

$participants = crad_defense_participants($id);
$history = $pdo->prepare('SELECT * FROM defense_schedule_history WHERE defense_id = ? ORDER BY changed_at DESC, id DESC');
$history->execute([$id]);
$history = $history->fetchAll(PDO::FETCH_ASSOC);
$comments = $pdo->prepare('SELECT * FROM defense_panel_comments WHERE defense_id = ? ORDER BY created_at DESC');
$comments->execute([$id]);
$comments = $comments->fetchAll(PDO::FETCH_ASSOC);
$forwarded = [];
if ($proposalId) {
    $revisions = $pdo->prepare("SELECT * FROM proposal_revisions WHERE proposal_id = ? AND source = 'Defense' AND source_id = ? ORDER BY id");
    $revisions->execute([$proposalId, $id]);
    $forwarded = $revisions->fetchAll(PDO::FETCH_ASSOC);
}
$venues = $pdo->query("SELECT id, name, venue_type FROM defense_venues WHERE status = 'Active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$myParticipant = array_values(array_filter($participants, static fn($p) => (int) $p['id'] === (int) $defense['participant_id']))[0] ?? null;

crad_page_start($defense['defense_type'] . ' defense · ' . crad_truncate($defense['research_title'], 50));
?>
<div class="crad-page-head">
    <div>
        <div class="crad-breadcrumb"><a href="defense_scheduling.php" style="color:inherit">Core Module 6 · Defense Scheduling</a> › <?= e($defense['defense_type']) ?> defense</div>
        <h1><?= e($defense['research_title']) ?></h1>
        <p><?= crad_badge($defense['status']) ?> <?= $defense['outcome'] ? crad_badge($defense['outcome']) : '' ?>
            <span class="crad-muted"><?= e(crad_date($defense['defense_date'], 'l, F j, Y')) ?> · <?= e(date('g:i A', strtotime($defense['start_time']))) ?> – <?= e(date('g:i A', strtotime($defense['end_time']))) ?> · <?= e($defense['defense_room']) ?></span></p>
    </div>
    <div class="crad-head-actions">
        <?php if ($can['manage'] && $defense['status'] !== 'Confirmed'): ?>
            <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="confirm"><input type="hidden" name="defense_id" value="<?= $id ?>"><button class="crad-btn secondary">Confirm schedule</button></form>
        <?php endif; ?>
        <?php if ($can['manage']): ?>
            <button class="crad-btn secondary" data-open="rescheduleDialog">Reschedule</button>
            <button class="crad-btn danger" data-open="cancelDialog">Cancel</button>
        <?php endif; ?>
        <?php if ($can['decide'] && $defense['defense_date'] <= date('Y-m-d')): ?>
            <button class="crad-btn good" data-open="resultDialog" data-reset="false"><?= $defense['outcome'] ? 'Update result' : 'Record result' ?></button>
        <?php endif; ?>
    </div>
</div>
<?php if (!$proposalId): ?><div class="crad-alert warn">This schedule is not linked to a registered research project (record created before the revised CRAD workflow). Results cannot forward revisions.</div><?php endif; ?>
<?php if ($myParticipant && $can['respond'] && in_array($myParticipant['availability_status'], ['Checking', 'Available'], true)): ?>
    <div class="crad-alert info">You are a participant (<?= e($myParticipant['panelist_role']) ?>). Please confirm your attendance below.</div>
<?php endif; ?>

<div class="crad-layout">
    <div>
        <section class="crad-card">
            <h2>Schedule details</h2>
            <dl class="crad-kv crad-mt">
                <div><dt>Research</dt><dd><?= $proposalId ? '<a href="research_project.php?id=' . $proposalId . '">' . e($defense['reference_no']) . '</a>' : '—' ?></dd></div>
                <div><dt>Research group</dt><dd><?= e($defense['researcher_name']) ?></dd></div>
                <div><dt>Program</dt><dd><?= e($defense['course'] ?: '—') ?></dd></div>
                <div><dt>Term</dt><dd><?= e($defense['semester'] ?: '—') ?></dd></div>
                <div><dt>Venue</dt><dd><?= e($defense['defense_room']) ?><?= $defense['venue_type'] ? ' (' . e($defense['venue_type']) . ')' : '' ?></dd></div>
                <div><dt>Meeting link</dt><dd><?= $defense['meeting_link'] && preg_match('#^https://#i', $defense['meeting_link']) ? '<a href="' . e($defense['meeting_link']) . '" target="_blank" rel="noopener noreferrer">Join meeting</a>' : '—' ?></dd></div>
                <div><dt>Scheduled by</dt><dd><?= e($defense['scheduled_by_name'] ?: '—') ?> · <?= e(crad_date($defense['scheduled_at'])) ?></dd></div>
                <?php if ($defense['previous_defense_date']): ?><div><dt>Previous schedule</dt><dd><?= e(crad_date($defense['previous_defense_date'])) ?> <?= e($defense['previous_start_time'] ? date('g:i A', strtotime($defense['previous_start_time'])) : '') ?></dd></div><?php endif; ?>
                <?php if ($defense['cancellation_reason']): ?><div><dt>Cancellation reason</dt><dd><?= e($defense['cancellation_reason']) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($defense['defense_description']): ?><p class="crad-prose crad-small crad-mt"><?= e($defense['defense_description']) ?></p><?php endif; ?>
        </section>

        <section class="crad-card">
            <h2>Participants and availability</h2>
            <p class="crad-sub">Adviser and panelists with their attendance confirmation.</p>
            <div class="crad-table-wrap"><table class="crad-table">
                <thead><tr><th>Participant</th><th>Role</th><th>Availability</th><th>Response</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($participants as $participant): $isMe = (int) $participant['id'] === (int) $defense['participant_id']; ?>
                    <tr>
                        <td><strong><?= e($participant['panelist_name']) ?></strong><?= $isMe ? ' ' . crad_badge('You', 'info') : '' ?><div class="crad-muted crad-small"><?= e($participant['email'] ?: '') ?></div></td>
                        <td class="crad-small"><?= e($participant['panelist_role']) ?></td>
                        <td><?= crad_badge($participant['availability_status'], ['Confirmed' => 'good', 'Available' => 'good', 'Declined' => 'bad', 'Busy' => 'warn', 'Checking' => 'neutral'][$participant['availability_status']] ?? 'neutral') ?>
                            <?= $participant['profile_availability'] && $participant['profile_availability'] !== 'Available' ? '<div class="crad-small crad-muted">Profile: ' . e($participant['profile_availability']) . '</div>' : '' ?></td>
                        <td class="crad-small"><?= e(crad_datetime($participant['response_date'])) ?><?= $participant['remarks'] ? '<div class="crad-muted">' . e($participant['remarks']) . '</div>' : '' ?></td>
                        <td>
                            <?php if (($isMe && $can['respond']) || $can['manage']): ?>
                                <button class="crad-btn secondary small" data-open="participantDialog" data-fill='<?= e(json_encode(['participant_id' => $participant['id'], 'availability_status' => $participant['availability_status'], 'remarks' => $participant['remarks'], 'participant_label' => $participant['panelist_name']])) ?>'><?= $isMe ? 'Respond' : 'Update' ?></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </section>

        <section class="crad-card">
            <div class="crad-card-head"><div><h2>Defense result</h2><p>Outcome, panel recommendations and required revisions.</p></div></div>
            <?php if (!$defense['outcome']): ?>
                <p class="crad-muted"><?= $defense['defense_date'] > date('Y-m-d') ? 'The result can be recorded on or after the defense date.' : 'No result recorded yet.' ?></p>
            <?php else: ?>
                <dl class="crad-kv">
                    <div><dt>Outcome</dt><dd><?= crad_badge($defense['outcome']) ?></dd></div>
                    <div><dt>Score</dt><dd><?= $defense['score'] !== null ? e(rtrim(rtrim((string) $defense['score'], '0'), '.')) : '—' ?></dd></div>
                    <div><dt>Recorded</dt><dd><?= e($defense['result_recorded_by'] ?: '—') ?> · <?= e(crad_datetime($defense['result_recorded_at'])) ?></dd></div>
                    <div><dt>Revision deadline</dt><dd><?= e(crad_date($defense['revision_deadline'])) ?></dd></div>
                </dl>
                <p class="crad-prose crad-mt"><?= e($defense['result_summary']) ?></p>
            <?php endif; ?>
            <?php if ($forwarded): ?>
                <h3 class="crad-mt" style="font-size:14px">Required revisions forwarded to Module 1</h3>
                <?php foreach ($forwarded as $revision): ?>
                    <div class="crad-list-row"><span class="crad-small"><?= e($revision['instructions']) ?></span><span><?= crad_badge($revision['status']) ?> <span class="crad-small crad-muted">due <?= e(crad_date($revision['deadline'])) ?></span></span></div>
                <?php endforeach; ?>
                <p class="crad-small"><a href="research_project.php?id=<?= $proposalId ?>&tab=revisions">Track these revisions in the research record →</a></p>
            <?php endif; ?>
        </section>
    </div>
    <aside>
        <section class="crad-card">
            <h2>Panel comments</h2>
            <?php if (!$comments): ?><p class="crad-muted crad-small">No panel comments yet.</p><?php endif; ?>
            <?php foreach ($comments as $comment): ?>
                <article class="crad-comment">
                    <div class="crad-comment-head"><strong><?= e($comment['author_name']) ?></strong> <?= e($comment['author_role'] ?: '') ?> · <?= e(crad_datetime($comment['created_at'])) ?></div>
                    <div style="margin-top:4px"><?= crad_badge($comment['recommendation'], ['Approve' => 'good', 'Approve with Revisions' => 'info', 'Re-defense' => 'bad'][$comment['recommendation']] ?? 'neutral') ?></div>
                    <div class="crad-comment-body"><?= e($comment['comment']) ?></div>
                </article>
            <?php endforeach; ?>
            <?php if ($can['comment']): ?>
                <form method="post" class="crad-mt">
                    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="add_comment"><input type="hidden" name="defense_id" value="<?= $id ?>">
                    <label class="crad-field">Recommendation<select name="recommendation"><?= crad_options(['Approve', 'Approve with Revisions', 'Re-defense', 'No Recommendation'], 'Approve with Revisions') ?></select></label>
                    <label class="crad-field crad-mt">Comment<textarea name="comment" rows="4" required maxlength="5000"></textarea></label>
                    <div class="crad-form-actions"><button class="crad-btn small">Add comment</button></div>
                </form>
            <?php endif; ?>
        </section>
        <section class="crad-card">
            <h2>Change history</h2>
            <ul class="crad-timeline crad-mt">
                <?php foreach ($history as $row): ?>
                    <li class="<?= ['Cancelled' => 'bad', 'Rescheduled' => 'warn', 'Result recorded' => 'good', 'Confirmed' => 'good'][$row['change_type']] ?? '' ?>">
                        <div class="crad-timeline-title"><?= e($row['change_type']) ?></div>
                        <div class="crad-timeline-meta"><?= e($row['changed_by_name'] ?: 'System') ?> · <?= e(crad_datetime($row['changed_at'])) ?></div>
                        <?php if ($row['details'] || $row['reason']): ?><div class="crad-timeline-body"><?= e(trim($row['details'] . ($row['reason'] ? "\nReason: " . $row['reason'] : ''))) ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
                <?php if (!$history): ?><li><div class="crad-timeline-title">Schedule recorded</div><div class="crad-timeline-meta"><?= e(crad_datetime($defense['created_at'])) ?></div></li><?php endif; ?>
            </ul>
        </section>
    </aside>
</div>

<?php if ($can['manage']): ?>
<dialog class="crad-dialog" id="rescheduleDialog"><form method="post">
    <h2>Reschedule defense</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="reschedule"><input type="hidden" name="defense_id" value="<?= $id ?>">
    <div class="crad-form-grid">
        <label class="crad-field">Date<input type="date" name="defense_date" required min="<?= date('Y-m-d') ?>" value="<?= e(max($defense['defense_date'], date('Y-m-d'))) ?>"></label>
        <label class="crad-field">Start<input type="time" name="start_time" required value="<?= e(substr($defense['start_time'], 0, 5)) ?>"></label>
        <label class="crad-field">End<input type="time" name="end_time" required value="<?= e(substr($defense['end_time'], 0, 5)) ?>"></label>
        <label class="crad-field">Venue<select name="venue_id" required><?= crad_options(array_map(static fn($v) => $v['name'] . ' (' . $v['venue_type'] . ')', array_column($venues, null, 'id')), $defense['venue_id'], true) ?></select></label>
        <label class="crad-field full">Meeting link<input type="url" name="meeting_link" maxlength="500" value="<?= e($defense['meeting_link']) ?>"></label>
        <label class="crad-field full">Reason for the change <span class="req">*</span><input type="text" name="reason" maxlength="500" required></label>
        <label class="crad-check full"><input type="checkbox" name="confirm_conflicts" value="1"> Reschedule even if participant concerns are found</label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Close</button><button class="crad-btn">Reschedule</button></div>
</form></dialog>
<dialog class="crad-dialog" id="cancelDialog"><form method="post">
    <h2>Cancel defense</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="cancel"><input type="hidden" name="defense_id" value="<?= $id ?>">
    <label class="crad-field">Reason <span class="req">*</span><textarea name="reason" rows="3" required maxlength="500"></textarea></label>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Close</button><button class="crad-btn danger">Cancel defense</button></div>
</form></dialog>
<?php endif; ?>
<?php if ($can['manage'] || $can['respond']): ?>
<dialog class="crad-dialog" id="participantDialog"><form method="post">
    <h2>Availability: <span data-text="participant_label"></span></h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="participant"><input type="hidden" name="defense_id" value="<?= $id ?>"><input type="hidden" name="participant_id">
    <div class="crad-form-grid">
        <label class="crad-field">Attendance<select name="availability_status"><?= crad_options(['Confirmed' => 'Confirmed – will attend', 'Available' => 'Available', 'Busy' => 'Busy / conflict', 'Declined' => 'Declined', 'Checking' => 'Not yet confirmed'], 'Confirmed', true) ?></select></label>
        <label class="crad-field full">Remarks<input type="text" name="remarks" maxlength="500"></label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Close</button><button class="crad-btn">Save</button></div>
</form></dialog>
<?php endif; ?>
<?php if ($can['decide']): ?>
<dialog class="crad-dialog wide" id="resultDialog"><form method="post">
    <h2>Defense result</h2>
    <p class="crad-sub">Required revisions (one per line) are forwarded to the research record in Module 1 for tracking until accepted.</p>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="record_result"><input type="hidden" name="defense_id" value="<?= $id ?>">
    <div class="crad-dialog-body crad-form-grid">
        <label class="crad-field">Outcome<select name="outcome"><?= crad_options(['Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions', 'Re-defense Required', 'Deferred'], $defense['outcome'] ?: 'Passed with Minor Revisions') ?></select></label>
        <label class="crad-field">Score (optional, 0–100)<input type="number" name="score" min="0" max="100" step="0.01" value="<?= e($defense['score']) ?>"></label>
        <label class="crad-field">Revision deadline<input type="date" name="revision_deadline" min="<?= date('Y-m-d') ?>" value="<?= e($defense['revision_deadline'] ?: date('Y-m-d', strtotime("+$revisionDays days"))) ?>"></label>
        <label class="crad-field full">Result summary and panel recommendations <span class="req">*</span><textarea name="summary" rows="4" required><?= e($defense['result_summary']) ?></textarea></label>
        <?php if ($proposalId): ?>
            <label class="crad-field full">Required revisions (one per line)<?= $forwarded ? ' – new lines are added to the existing ' . count($forwarded) . ' revision(s)' : '' ?><textarea name="revision_items" rows="5" placeholder="Revise the scope and delimitation in Chapter 1&#10;Add the data privacy consent form to the appendices"></textarea></label>
        <?php endif; ?>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Close</button><button class="crad-btn good">Save result</button></div>
</form></dialog>
<?php endif; ?>
<?php
crad_page_end();
