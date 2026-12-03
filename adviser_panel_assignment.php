<?php
/*
| MODULE 2 – Adviser & Panel Assignment System (CRADRevised.pdf 2.1 – 2.3)
| Profiles, workload and availability, assignment with AI-Based Adviser
| Recommendation, duplicate/conflict checks and assignment history.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/ai_recommend.php';

$user = crad_current_user();
$userId = (int) $user['id'];
$canManage = can('assignments.manage');
$canViewAll = can('assignments.view');
$canProfiles = can('advisers.manage');
$canSelf = can('advisers.self');
$myAdviserIds = crad_user_adviser_ids();
$departments = crad_departments();
$programs = crad_programs();
$back = 'adviser_panel_assignment.php';

/* =========================================================
   ACTIONS
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');
    $returnTo = $back . '?' . http_build_query(array_filter([
        'tab' => preg_match('/^[a-z]+$/', (string) ($_POST['return_tab'] ?? '')) ? $_POST['return_tab'] : 'assignments',
        'proposal_id' => crad_post_int('proposal_id') ?: null,
    ]));
    crad_require_post_token($returnTo);

    if ($action === 'save_assignment') {
        $proposalId = crad_post_int('proposal_id');
        $project = crad_proposal_access($proposalId);
        if (!$canManage || !$project) {
            crad_forbidden('Only authorized CRAD personnel can assign advisers and panelists.');
        }
        if (in_array($project['status'], ['Draft', 'Completed'], true)) {
            crad_flash('error', 'Advisers and panels can only be assigned to submitted, ongoing research.');
            crad_redirect($returnTo);
        }
        $adviserId = crad_post_int('adviser_id');
        $chairId = crad_post_int('chair_id');
        $memberIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['member_ids'] ?? [])))));
        $remarks = crad_post_str('remarks', 500);
        $memberIds = array_values(array_diff($memberIds, [$chairId]));
        $panel = [];
        if ($chairId) {
            $panel[$chairId] = 'Chairperson';
        }
        foreach ($memberIds as $memberId) {
            $panel[$memberId] = 'Member';
        }

        // Duplicate checks.
        if ($adviserId && isset($panel[$adviserId])) {
            crad_flash('error', 'The research adviser cannot also sit on the same project\'s panel.');
            crad_redirect($returnTo);
        }
        $ids = array_filter(array_merge([$adviserId], array_keys($panel)));
        $profiles = [];
        if ($ids) {
            $lookup = $pdo->query('SELECT * FROM advisers WHERE status = "Active" AND id IN (' . crad_int_list($ids) . ')');
            foreach ($lookup->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $profiles[(int) $row['id']] = $row;
            }
            if (count($profiles) !== count(array_unique($ids))) {
                crad_flash('error', 'Choose only active adviser and panelist profiles.');
                crad_redirect($returnTo);
            }
        }

        // Workload, availability and schedule concerns need explicit confirmation.
        $concerns = [];
        $workloads = crad_adviser_workloads();
        $currentAdviser = (int) ($project['adviser_id'] ?? 0);
        $currentPanel = [];
        foreach (crad_proposal_panel($proposalId) as $member) {
            $currentPanel[(int) $member['id']] = $member['panel_role'];
        }
        if ($adviserId && $adviserId !== $currentAdviser) {
            $load = (int) ($workloads[$adviserId]['advisees'] ?? 0);
            if ($load >= (int) $profiles[$adviserId]['max_advisees']) {
                $concerns[] = $profiles[$adviserId]['name'] . ' already advises ' . $load . ' of ' . $profiles[$adviserId]['max_advisees'] . ' allowed projects.';
            }
        }
        foreach ($panel as $panelId => $role) {
            if (!isset($currentPanel[$panelId])) {
                $load = (int) ($workloads[$panelId]['panels'] ?? 0);
                if ($load >= (int) $profiles[$panelId]['max_panels']) {
                    $concerns[] = $profiles[$panelId]['name'] . ' already sits on ' . $load . ' of ' . $profiles[$panelId]['max_panels'] . ' allowed panels.';
                }
            }
        }
        foreach ($profiles as $profile) {
            if (in_array($profile['availability_status'], ['On Leave', 'Unavailable'], true)) {
                $concerns[] = $profile['name'] . ' is marked "' . $profile['availability_status'] . '".';
            }
        }
        $upcoming = $pdo->prepare(
            "SELECT id, defense_date, start_time, end_time FROM defense_schedules
             WHERE proposal_id = ? AND status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND defense_date >= CURDATE()"
        );
        $upcoming->execute([$proposalId]);
        foreach ($upcoming->fetchAll(PDO::FETCH_ASSOC) as $defense) {
            foreach ($profiles as $profileId => $profile) {
                $away = $pdo->prepare('SELECT reason FROM adviser_unavailability WHERE adviser_id = ? AND ? BETWEEN date_from AND date_to');
                $away->execute([$profileId, $defense['defense_date']]);
                if ($away->fetch()) {
                    $concerns[] = $profile['name'] . ' is unavailable on the defense date (' . crad_date($defense['defense_date']) . ').';
                }
                $clash = $pdo->prepare(
                    "SELECT ds.research_title FROM defense_panelists dp JOIN defense_schedules ds ON ds.id = dp.defense_id
                     WHERE dp.adviser_id = ? AND ds.id <> ? AND ds.defense_date = ? AND ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled')
                       AND ds.start_time < ? AND ds.end_time > ? LIMIT 1"
                );
                $clash->execute([$profileId, $defense['id'], $defense['defense_date'], $defense['end_time'], $defense['start_time']]);
                if ($other = $clash->fetchColumn()) {
                    $concerns[] = $profile['name'] . ' has another defense at the same time ("' . $other . '").';
                }
            }
        }
        if ($concerns && ($_POST['confirm_concerns'] ?? '') !== '1') {
            $_SESSION['assignment_pending'] = ['proposal_id' => $proposalId, 'adviser_id' => $adviserId, 'chair_id' => $chairId, 'member_ids' => $memberIds, 'remarks' => $remarks, 'concerns' => $concerns];
            crad_flash('warning', 'Please review the workload and schedule concerns below, then confirm the assignment.');
            crad_redirect($back . '?tab=assign&proposal_id=' . $proposalId);
        }
        unset($_SESSION['assignment_pending']);

        $actor = crad_actor();
        $history = $pdo->prepare(
            'INSERT INTO assignment_history (proposal_id, adviser_id, adviser_name, assignment_role, action, remarks, performed_by, performed_by_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $names = $pdo->query('SELECT id, name FROM advisers')->fetchAll(PDO::FETCH_KEY_PAIR);
        $changes = [];
        $newlyAssigned = [];
        $pdo->beginTransaction();
        try {
            if ($adviserId !== $currentAdviser) {
                if ($currentAdviser) {
                    $history->execute([$proposalId, $currentAdviser, $names[$currentAdviser] ?? '—', 'Adviser', 'Removed', $remarks ?: null, $actor['id'], $actor['name']]);
                    $changes[] = 'Adviser removed: ' . ($names[$currentAdviser] ?? '—');
                }
                if ($adviserId) {
                    $pdo->prepare(
                        'INSERT INTO research_proposal_advisers (proposal_id, adviser_id, assigned_by) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE adviser_id = VALUES(adviser_id), assigned_by = VALUES(assigned_by), assigned_at = CURRENT_TIMESTAMP'
                    )->execute([$proposalId, $adviserId, $userId]);
                    $history->execute([$proposalId, $adviserId, $names[$adviserId], 'Adviser', 'Assigned', $remarks ?: null, $actor['id'], $actor['name']]);
                    $changes[] = 'Adviser: ' . $names[$adviserId];
                    $newlyAssigned[$adviserId] = 'research adviser';
                } else {
                    $pdo->prepare('DELETE FROM research_proposal_advisers WHERE proposal_id = ?')->execute([$proposalId]);
                }
            }
            $roleLabel = static fn($role) => $role === 'Chairperson' ? 'Panel Chairperson' : 'Panel Member';
            foreach ($currentPanel as $panelId => $role) {
                if (!isset($panel[$panelId])) {
                    $history->execute([$proposalId, $panelId, $names[$panelId] ?? '—', $roleLabel($role), 'Removed', $remarks ?: null, $actor['id'], $actor['name']]);
                    $changes[] = 'Panel removed: ' . ($names[$panelId] ?? '—');
                }
            }
            foreach ($panel as $panelId => $role) {
                if (!isset($currentPanel[$panelId])) {
                    $history->execute([$proposalId, $panelId, $names[$panelId], $roleLabel($role), 'Assigned', $remarks ?: null, $actor['id'], $actor['name']]);
                    $changes[] = $roleLabel($role) . ': ' . $names[$panelId];
                    $newlyAssigned[$panelId] = strtolower($roleLabel($role));
                } elseif ($currentPanel[$panelId] !== $role) {
                    $history->execute([$proposalId, $panelId, $names[$panelId], $roleLabel($role), 'Role Changed', $remarks ?: null, $actor['id'], $actor['name']]);
                    $changes[] = $names[$panelId] . ' is now ' . strtolower($roleLabel($role));
                }
            }
            $pdo->prepare('DELETE FROM research_proposal_panelists WHERE proposal_id = ?')->execute([$proposalId]);
            $insertPanel = $pdo->prepare('INSERT INTO research_proposal_panelists (proposal_id, adviser_id, panel_role, assigned_by) VALUES (?, ?, ?, ?)');
            foreach ($panel as $panelId => $role) {
                $insertPanel->execute([$proposalId, $panelId, $role, $userId]);
            }
            if ($changes) {
                crad_record_history($proposalId, $project['status'], $project['status'], 'Adviser and panel assignment updated', implode("\n", $changes) . ($concerns ? "\nConcerns reviewed: " . implode(' ', $concerns) : ''));
                crad_touch_proposal($proposalId);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            error_log('Assignment failed: ' . $exception->getMessage());
            crad_flash('error', 'The assignment could not be saved. Please try again.');
            crad_redirect($returnTo);
        }

        if ($changes) {
            foreach ($newlyAssigned as $profileId => $roleText) {
                $profile = $profiles[$profileId];
                $recipient = $profile['user_id'] ? [(int) $profile['user_id']] : crad_user_ids_for_adviser($profile);
                crad_notify($recipient, 'Assignment', 'New assignment: ' . $roleText,
                    'You were assigned as ' . $roleText . ' of "' . $project['project_title'] . '".', 'research_project.php?id=' . $proposalId, 'assignments');
            }
            crad_notify(crad_proposal_audience($proposalId, ['group']), 'Assignment', 'Adviser and panel assignment updated',
                '"' . $project['project_title'] . '": ' . implode('; ', $changes) . '.', 'research_project.php?id=' . $proposalId, 'assignments');
            crad_audit('assignment.save', 'assignments', 'Project #' . $proposalId . ': ' . implode('; ', $changes));
            crad_flash('success', 'Assignment saved: ' . implode('; ', $changes) . '.');
        } else {
            crad_flash('info', 'No changes to save.');
        }
        crad_redirect($back . '?tab=assign&proposal_id=' . $proposalId);
    }

    if ($action === 'save_profile') {
        $profileId = crad_post_int('adviser_id');
        $isOwn = $profileId > 0 && in_array($profileId, $myAdviserIds, true);
        if (!($canProfiles || ($canSelf && $isOwn))) {
            crad_forbidden('You can only update your own adviser profile.');
        }
        $data = [
            'expertise' => crad_post_str('expertise', 500),
            'specialization' => crad_post_str('specialization', 200),
            'research_experience' => crad_post_str('research_experience', 5000),
            'availability_status' => in_array(crad_post_str('availability_status', 20), ['Available', 'Limited', 'On Leave', 'Unavailable'], true) ? crad_post_str('availability_status', 20) : 'Available',
            'availability_notes' => crad_post_str('availability_notes', 255),
        ];
        if ($canProfiles) {
            $data += [
                'name' => crad_post_str('name', 150),
                'email' => crad_post_str('email', 150),
                'position' => crad_post_str('position', 100),
                'department_id' => crad_post_int('department_id') ?: null,
                'program_id' => crad_post_int('program_id') ?: null,
                'years_experience' => ($_POST['years_experience'] ?? '') === '' ? null : max(0, min(60, crad_post_int('years_experience'))),
                'max_advisees' => max(1, min(30, crad_post_int('max_advisees') ?: 5)),
                'max_panels' => max(1, min(40, crad_post_int('max_panels') ?: 8)),
                'user_id' => crad_post_int('user_id') ?: null,
                'status' => crad_post_str('status', 10) === 'Inactive' ? 'Inactive' : 'Active',
            ];
            if ($data['name'] === '') {
                crad_flash('error', 'Enter the adviser\'s name.');
                crad_redirect($back . '?tab=profiles');
            }
            if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                crad_flash('error', 'Enter a valid email address.');
                crad_redirect($back . '?tab=profiles');
            }
            $data['department'] = $data['department_id'] ? ($departments[$data['department_id']]['name'] ?? null) : null;
            $data['academic_program'] = $data['program_id'] ? ($programs[$data['program_id']]['name'] ?? null) : null;
        }
        $data = array_map(static fn($v) => $v === '' ? null : $v, $data);
        if ($profileId > 0) {
            $sets = implode(', ', array_map(static fn($k) => "`$k` = ?", array_keys($data)));
            $pdo->prepare("UPDATE advisers SET $sets WHERE id = ?")->execute(array_merge(array_values($data), [$profileId]));
            crad_audit('adviser.update', 'assignments', 'Adviser profile #' . $profileId . ' updated');
        } elseif ($canProfiles) {
            $columns = implode(', ', array_map(static fn($k) => "`$k`", array_keys($data)));
            $marks = implode(', ', array_fill(0, count($data), '?'));
            $pdo->prepare("INSERT INTO advisers ($columns) VALUES ($marks)")->execute(array_values($data));
            crad_audit('adviser.create', 'assignments', 'Adviser profile created: ' . $data['name']);
        }
        crad_flash('success', 'Adviser profile saved.');
        crad_redirect($back . '?tab=' . ($canProfiles ? 'profiles' : 'mine'));
    }

    if ($action === 'add_unavailability' || $action === 'delete_unavailability') {
        $profileId = crad_post_int('adviser_id');
        $isOwn = in_array($profileId, $myAdviserIds, true);
        if (!($canProfiles || ($canSelf && $isOwn))) {
            crad_forbidden('You can only update your own availability.');
        }
        if ($action === 'add_unavailability') {
            $from = crad_clean_date($_POST['date_from'] ?? '');
            $to = crad_clean_date($_POST['date_to'] ?? '');
            if (!$from || !$to || $to < $from) {
                crad_flash('error', 'Enter a valid date range.');
            } else {
                $pdo->prepare('INSERT INTO adviser_unavailability (adviser_id, date_from, date_to, reason, created_by) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$profileId, $from, $to, crad_post_str('reason', 255) ?: null, $userId]);
                crad_flash('success', 'Unavailable dates saved.');
            }
        } else {
            $pdo->prepare('DELETE FROM adviser_unavailability WHERE id = ? AND adviser_id = ?')->execute([crad_post_int('unavailability_id'), $profileId]);
            crad_flash('success', 'Unavailable dates removed.');
        }
        crad_redirect($back . '?tab=' . ($canProfiles ? 'workload' : 'mine'));
    }

    if ($action === 'sync_faculty') {
        if (!$canProfiles) {
            crad_forbidden('Only profile managers can import faculty records.');
        }
        $faculty = $pdo->query('SELECT * FROM faculty')->fetchAll(PDO::FETCH_ASSOC);
        $deptByKey = [];
        foreach ($departments as $department) {
            $deptByKey[strtolower($department['code'])] = $department['id'];
            $deptByKey[strtolower($department['name'])] = $department['id'];
        }
        $exists = $pdo->prepare('SELECT COUNT(*) FROM advisers WHERE faculty_code = ? OR (email IS NOT NULL AND email = ?)');
        $insert = $pdo->prepare(
            "INSERT INTO advisers (name, faculty_code, first_name, middle_name, last_name, email, contact_number, department, department_id, position,
                                   specialization, expertise, years_experience, employment_type, hire_date, status, availability_notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Imported from Faculty Management (sample integration data)')"
        );
        $added = 0;
        foreach ($faculty as $row) {
            $exists->execute([$row['faculty_id'], $row['email']]);
            if ((int) $exists->fetchColumn() > 0) {
                continue;
            }
            $years = $row['date_hired'] ? max(0, (int) date_diff(date_create($row['date_hired']), date_create('today'))->y) : null;
            $insert->execute([
                trim($row['first_name'] . ' ' . $row['last_name']), $row['faculty_id'], $row['first_name'], $row['middle_name'], $row['last_name'],
                $row['email'], $row['contact_number'], $row['department'], $deptByKey[strtolower((string) $row['department'])] ?? null, $row['position'],
                $row['specialization'], $row['specialization'], $years, $row['employment_type'], $row['date_hired'], $row['status'],
            ]);
            $added++;
        }
        crad_audit('adviser.sync', 'assignments', 'Imported ' . $added . ' adviser profile(s) from faculty records (sample integration).');
        crad_flash('success', $added ? $added . ' faculty record(s) imported as adviser profiles (sample integration data – review their expertise).' : 'All faculty records are already in the adviser profiles.');
        crad_redirect($back . '?tab=profiles');
    }

    crad_flash('error', 'Unknown action.');
    crad_redirect($returnTo);
}

/** Accounts that match an adviser profile without a linked user (by email or exact name). */
function crad_user_ids_for_adviser(array $profile): array
{
    $statement = crad_db()->prepare("SELECT id FROM users WHERE status = 'Active' AND ((? <> '' AND email = ?) OR full_name = ?)");
    $statement->execute([(string) $profile['email'], (string) $profile['email'], (string) $profile['name']]);

    return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

/* =========================================================
   DATA
========================================================= */
$tabs = [];
if ($canViewAll || $canManage) {
    $tabs['assignments'] = 'Assignments';
}
if ($canManage) {
    $tabs['assign'] = 'Assign (AI recommendation)';
}
if (!$canViewAll) {
    $tabs['mine'] = can('assignments.view_own') ? 'My adviser & panel' : 'My assignments';
}
$tabs['profiles'] = 'Adviser & panelist profiles';
$tabs['workload'] = 'Workload & availability';
if ($canViewAll) {
    $tabs['history'] = 'Assignment history';
}
$tab = crad_active_tab($tabs, array_key_first($tabs));

[$scopeSql, $scopeParams] = crad_research_scope('p');
$assignmentRows = $pdo->prepare(
    "SELECT p.id, p.reference_no, p.project_title, p.principal_investigator, p.status, p.category, p.program_id, p.department_id,
            ap.code AS program_code, adv.id AS adviser_id, adv.name AS adviser_name, rpa.assigned_at,
            (SELECT GROUP_CONCAT(CONCAT(a2.name, IF(rpp.panel_role = 'Chairperson', ' (Chair)', '')) ORDER BY rpp.panel_role, a2.name SEPARATOR ', ')
               FROM research_proposal_panelists rpp JOIN advisers a2 ON a2.id = rpp.adviser_id WHERE rpp.proposal_id = p.id) AS panel_names,
            (SELECT COUNT(*) FROM research_proposal_panelists rpp WHERE rpp.proposal_id = p.id) AS panel_count
     FROM research_proposal_submissions p
     LEFT JOIN academic_programs ap ON ap.id = p.program_id
     LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id
     LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
     WHERE $scopeSql AND p.status <> 'Draft'
     ORDER BY (adv.id IS NULL AND p.status <> 'Completed') DESC, p.last_activity_at DESC"
);
$assignmentRows->execute($scopeParams);
$assignments = $assignmentRows->fetchAll(PDO::FETCH_ASSOC);
$workloads = crad_adviser_workloads();
$adviserProfiles = $pdo->query(
    "SELECT a.*, ap.code AS program_code, d.name AS department_name, u.username, u.full_name AS account_name
     FROM advisers a LEFT JOIN academic_programs ap ON ap.id = a.program_id
     LEFT JOIN departments d ON d.id = a.department_id LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.status, a.name"
)->fetchAll(PDO::FETCH_ASSOC);
$activeProfiles = array_values(array_filter($adviserProfiles, static fn($a) => $a['status'] === 'Active'));
$unassigned = count(array_filter($assignments, static fn($a) => !$a['adviser_id'] && $a['status'] !== 'Completed'));
$noPanel = count(array_filter($assignments, static fn($a) => (int) $a['panel_count'] === 0 && in_array($a['status'], ['Approved', 'Under Review'], true)));
$overCapacity = 0;
foreach ($activeProfiles as $profile) {
    $load = $workloads[(int) $profile['id']] ?? [];
    if (($load['advisees'] ?? 0) >= $profile['max_advisees'] || ($load['panels'] ?? 0) >= $profile['max_panels']) {
        $overCapacity++;
    }
}

crad_page_start('Adviser & Panel Assignment');
echo crad_module_header('assignments', 'Adviser and panelist profiles, expertise, workload, availability and research project assignments.');
?>
<div class="crad-stats">
    <?= crad_stat('Research projects', count($assignments), 'Submitted and ongoing in your scope', $canViewAll ? '?tab=assignments' : null) ?>
    <?= crad_stat('Without adviser', $unassigned, 'Need an adviser', $canViewAll ? '?tab=assignments&filter=unassigned' : null, $unassigned ? 'warn' : 'good') ?>
    <?= crad_stat('Without panel', $noPanel, 'Under review or approved', $canViewAll ? '?tab=assignments&filter=nopanel' : null, $noPanel ? 'warn' : 'good') ?>
    <?= crad_stat('Active advisers', count($activeProfiles), 'Adviser & panelist profiles', '?tab=profiles', 'info') ?>
    <?= crad_stat('At capacity', $overCapacity, 'Advising or panel limit reached', '?tab=workload', $overCapacity ? 'bad' : 'good') ?>
</div>

<?= crad_tabs($tabs, $tab) ?>

<?php if ($tab === 'assignments'): ?>
    <?php
    $filter = crad_get_str('filter', 20);
    $rows = $assignments;
    if ($filter === 'unassigned') {
        $rows = array_filter($rows, static fn($a) => !$a['adviser_id'] && $a['status'] !== 'Completed');
    } elseif ($filter === 'nopanel') {
        $rows = array_filter($rows, static fn($a) => (int) $a['panel_count'] === 0 && in_array($a['status'], ['Approved', 'Under Review'], true));
    }
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Research assignments</h2><p>Final adviser and panel assignments recorded by authorized personnel.</p></div>
            <div class="crad-head-actions">
                <form method="get" style="display:flex;gap:8px;align-items:end">
                    <input type="hidden" name="tab" value="assignments">
                    <label class="crad-field">Show
                        <select name="filter" data-autosubmit><?= crad_options(['' => 'All projects', 'unassigned' => 'Without adviser', 'nopanel' => 'Without panel'], $filter, true) ?></select>
                    </label>
                </form>
                <?= crad_export_buttons('assignments', array_filter(['filter' => $filter]), 'Export') ?>
            </div>
        </div>
        <?php if (!$rows): ?><?= crad_empty('No projects match this view') ?><?php else: ?>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Reference</th><th>Research</th><th>Status</th><th>Adviser</th><th>Panel</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="crad-nowrap"><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a></td>
                    <td><strong><?= e($row['project_title']) ?></strong><div class="crad-muted crad-small"><?= e($row['principal_investigator']) ?> · <?= e($row['program_code'] ?: '—') ?> · <?= e($row['category']) ?></div></td>
                    <td><?= crad_badge($row['status']) ?></td>
                    <td><?= $row['adviser_name'] ? e($row['adviser_name']) . '<div class="crad-muted crad-small">since ' . e(crad_date($row['assigned_at'])) . '</div>' : crad_badge('Not assigned', 'warn') ?></td>
                    <td class="crad-small"><?= $row['panel_names'] ? e($row['panel_names']) : '<span class="crad-muted">No panel</span>' ?></td>
                    <td><?php if ($canManage && $row['status'] !== 'Completed'): ?><a class="crad-btn secondary small" href="?tab=assign&proposal_id=<?= (int) $row['id'] ?>">Assign</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'assign' && $canManage): ?>
    <?php
    $selectedId = crad_get_int('proposal_id');
    $selected = $selectedId ? crad_proposal_access($selectedId) : null;
    $preset = array_key_exists(crad_get_str('preset', 20), crad_ai_reco_presets()) ? crad_get_str('preset', 20) : 'balanced';
    $pending = $_SESSION['assignment_pending'] ?? null;
    if ($pending && (int) $pending['proposal_id'] !== $selectedId) {
        $pending = null;
    }
    $assignable = array_filter($assignments, static fn($a) => $a['status'] !== 'Completed');
    ?>
    <section class="crad-card">
        <form method="get" class="crad-filters" style="margin:0">
            <input type="hidden" name="tab" value="assign">
            <label class="crad-field" style="grid-column:span 2">Research project
                <select name="proposal_id" data-autosubmit>
                    <option value="">Choose a project…</option>
                    <?php foreach ($assignable as $row): ?>
                        <option value="<?= (int) $row['id'] ?>"<?= (int) $row['id'] === $selectedId ? ' selected' : '' ?>><?= e($row['reference_no'] . ' – ' . crad_truncate($row['project_title'], 80) . ($row['adviser_id'] ? '' : ' (no adviser)')) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="crad-field">AI ranking focus
                <select name="preset" data-autosubmit><?= crad_options(array_map(static fn($p) => $p['label'], crad_ai_reco_presets()), $preset, true) ?></select>
            </label>
        </form>
    </section>

    <?php if (!$selected): ?>
        <?= crad_empty('Choose a research project', 'The AI ranks advisers using the research title, abstract, objectives, keywords and category against each adviser\'s expertise, specialization, experience, workload and availability.', '🧭') ?>
    <?php elseif (in_array($selected['status'], ['Draft', 'Completed'], true)): ?>
        <div class="crad-alert warn">This project is "<?= e($selected['status']) ?>" and cannot be assigned.</div>
    <?php else: ?>
        <?php
        $project = [
            'id' => $selected['id'], 'title' => $selected['project_title'], 'keywords' => $selected['keywords'], 'category' => $selected['category'],
            'abstract' => $selected['abstract'], 'objectives' => $selected['objectives'], 'program_id' => $selected['program_id'], 'department_id' => $selected['department_id'],
        ];
        $recommendations = crad_ai_recommend($project, $preset, 'adviser');
        $currentPanel = [];
        foreach (crad_proposal_panel($selectedId) as $member) {
            $currentPanel[(int) $member['id']] = $member['panel_role'];
        }
        $formAdviser = $pending ? (int) $pending['adviser_id'] : (int) ($selected['adviser_id'] ?? 0);
        $formChair = $pending ? (int) $pending['chair_id'] : (int) (array_search('Chairperson', $currentPanel, true) ?: 0);
        $formMembers = $pending ? $pending['member_ids'] : array_keys(array_filter($currentPanel, static fn($r) => $r === 'Member'));
        $panelRecommendations = array_slice(crad_ai_recommend($project, $preset, 'panel', array_filter([$formAdviser])), 0, 5);
        ?>
        <div class="crad-layout">
            <div>
                <section class="crad-card crad-ai-panel">
                    <div class="crad-card-head">
                        <div><h2>AI-based adviser recommendation</h2><p><?= e(crad_ai_reco_presets()[$preset]['description']) ?></p></div>
                        <span class="crad-ai-tag">✦ AI capability 2 of 3</span>
                    </div>
                    <?= crad_ai_note('Recommendations only. Authorized CRAD personnel review the suggestions and make the final adviser assignment; panel assignments also remain with authorized personnel.') ?>
                    <?php if (!$recommendations): ?>
                        <?= crad_empty('Not enough research details', 'Add keywords, an abstract or objectives to the research record to calculate recommendations.') ?>
                    <?php endif; ?>
                    <?php foreach (array_slice($recommendations, 0, 6) as $rank => $candidate): $adviser = $candidate['adviser']; ?>
                        <article class="crad-rec<?= $rank === 0 && !$candidate['blocked'] ? ' top' : '' ?>">
                            <div class="crad-rec-head">
                                <span class="crad-rec-rank"><?= $rank + 1 ?></span>
                                <div>
                                    <div class="crad-rec-name"><?= e($adviser['name']) ?> <?= (int) $adviser['id'] === (int) ($selected['adviser_id'] ?? 0) ? crad_badge('Current adviser', 'info') : '' ?></div>
                                    <div class="crad-muted crad-small"><?= e($adviser['specialization'] ?: 'No specialization recorded') ?> · <?= e($adviser['department_name'] ?: $adviser['department'] ?: '—') ?> · <?= crad_badge($adviser['availability_status']) ?></div>
                                </div>
                                <div class="crad-rec-score"><strong><?= (int) $candidate['score'] ?></strong><span class="crad-muted crad-small">/100</span><div class="crad-muted crad-small"><?= (int) $candidate['coverage'] ?>% data coverage</div></div>
                            </div>
                            <div class="crad-factor-grid">
                                <?php foreach (['expertise' => 'Expertise', 'specialization' => 'Specialization', 'experience' => 'Experience', 'workload' => 'Workload', 'availability' => 'Availability', 'affinity' => 'Program fit'] as $key => $label): ?>
                                    <div class="crad-factor"><b><?= $candidate['factors'][$key] === null ? '—' : (int) round($candidate['factors'][$key]) ?></b><?= e($label) ?> · <?= (int) $candidate['weights'][$key] ?>%
                                        <?= $candidate['factors'][$key] === null ? '' : crad_progress((int) round($candidate['factors'][$key]), 'info') ?></div>
                                <?php endforeach; ?>
                            </div>
                            <ul>
                                <?php foreach ($candidate['reasons'] as $reason): ?><li><?= e($reason) ?></li><?php endforeach; ?>
                                <?php foreach ($candidate['flags'] as $flag): ?><li class="flag">⚠ <?= e($flag) ?></li><?php endforeach; ?>
                            </ul>
                            <div class="crad-form-actions" style="margin-top:8px">
                                <button type="button" class="crad-btn secondary small" data-pick-adviser="<?= (int) $adviser['id'] ?>">Use as adviser</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            </div>
            <aside>
                <section class="crad-card">
                    <h2><?= e($selected['reference_no']) ?></h2>
                    <p class="crad-sub"><?= e($selected['project_title']) ?></p>
                    <dl class="crad-kv" style="grid-template-columns:1fr 1fr">
                        <div><dt>Status</dt><dd><?= crad_badge($selected['status']) ?></dd></div>
                        <div><dt>Program</dt><dd><?= e($selected['program_code'] ?: '—') ?></dd></div>
                        <div><dt>Category</dt><dd><?= e($selected['category']) ?></dd></div>
                        <div><dt>Keywords</dt><dd class="crad-small"><?= e($selected['keywords'] ?: '—') ?></dd></div>
                    </dl>
                </section>
                <section class="crad-card">
                    <h2>Final assignment</h2>
                    <p class="crad-sub">Recorded by you as authorized personnel. Changes are kept in the assignment history.</p>
                    <?php if ($pending): ?>
                        <div class="crad-alert warn crad-small"><strong>Concerns to review:</strong><ul style="margin:4px 0 0;padding-left:16px"><?php foreach ($pending['concerns'] as $concern): ?><li><?= e($concern) ?></li><?php endforeach; ?></ul></div>
                    <?php endif; ?>
                    <form method="post" id="assignmentForm">
                        <?= crad_csrf_field() ?>
                        <input type="hidden" name="form_action" value="save_assignment"><input type="hidden" name="return_tab" value="assign">
                        <input type="hidden" name="proposal_id" value="<?= $selectedId ?>">
                        <div class="crad-form-grid" style="grid-template-columns:1fr">
                            <label class="crad-field">Research adviser
                                <select name="adviser_id" id="adviserSelect">
                                    <option value="0">— No adviser —</option>
                                    <?php foreach ($activeProfiles as $profile): $load = $workloads[(int) $profile['id']] ?? []; ?>
                                        <option value="<?= (int) $profile['id'] ?>"<?= (int) $profile['id'] === $formAdviser ? ' selected' : '' ?>><?= e($profile['name']) ?> (<?= (int) ($load['advisees'] ?? 0) ?>/<?= (int) $profile['max_advisees'] ?> advisees)</option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="crad-field">Panel chairperson
                                <select name="chair_id">
                                    <option value="0">— None —</option>
                                    <?php foreach ($activeProfiles as $profile): $load = $workloads[(int) $profile['id']] ?? []; ?>
                                        <option value="<?= (int) $profile['id'] ?>"<?= (int) $profile['id'] === $formChair ? ' selected' : '' ?>><?= e($profile['name']) ?> (<?= (int) ($load['panels'] ?? 0) ?>/<?= (int) $profile['max_panels'] ?> panels)</option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <fieldset class="crad-field" style="border:0;padding:0;margin:0">Panel members
                                <?php foreach ($activeProfiles as $profile): $load = $workloads[(int) $profile['id']] ?? []; ?>
                                    <label class="crad-check"><input type="checkbox" name="member_ids[]" value="<?= (int) $profile['id'] ?>"<?= in_array((int) $profile['id'], array_map('intval', $formMembers), true) ? ' checked' : '' ?>>
                                        <span><?= e($profile['name']) ?> <span class="crad-muted crad-small"><?= (int) ($load['panels'] ?? 0) ?>/<?= (int) $profile['max_panels'] ?> panels<?= $profile['availability_status'] !== 'Available' ? ' · ' . e($profile['availability_status']) : '' ?></span></span></label>
                                <?php endforeach; ?>
                            </fieldset>
                            <label class="crad-field">Remarks<input type="text" name="remarks" maxlength="500" value="<?= e($pending['remarks'] ?? '') ?>" placeholder="Reason for the assignment or change"></label>
                            <?php if ($pending): ?>
                                <label class="crad-check"><input type="checkbox" name="confirm_concerns" value="1" required> I reviewed the concerns above and confirm this assignment.</label>
                            <?php endif; ?>
                        </div>
                        <div class="crad-form-actions"><button class="crad-btn">Save assignment</button></div>
                    </form>
                </section>
                <?php if ($panelRecommendations): ?>
                <section class="crad-card crad-ai-panel">
                    <h2>Suggested panel members</h2>
                    <p class="crad-sub">Ranked by topic fit and panel load (excluding the selected adviser).</p>
                    <?php foreach ($panelRecommendations as $candidate): ?>
                        <div class="crad-list-row">
                            <div><div class="crad-list-title"><?= e($candidate['adviser']['name']) ?></div>
                                <div class="crad-list-meta"><?= e($candidate['load']['panels']) ?>/<?= e($candidate['load']['max_panels']) ?> panels<?= $candidate['flags'] ? ' · ⚠ ' . e($candidate['flags'][0]) : '' ?></div></div>
                            <strong style="color:#6b3fb8"><?= (int) $candidate['score'] ?></strong>
                        </div>
                    <?php endforeach; ?>
                </section>
                <?php endif; ?>
            </aside>
        </div>
        <script>
            document.querySelectorAll('[data-pick-adviser]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var select = document.getElementById('adviserSelect');
                    select.value = button.dataset.pickAdviser;
                    select.focus();
                    select.scrollIntoView({behavior: 'smooth', block: 'center'});
                });
            });
        </script>
    <?php endif; ?>

<?php elseif ($tab === 'mine'): ?>
    <?php if (can('assignments.view_own')): ?>
        <section class="crad-card">
            <h2>Your research group's adviser and panel</h2>
            <p class="crad-sub">Assigned by authorized CRAD personnel.</p>
            <?php if (!$assignments): ?><?= crad_empty('No submitted research yet', 'Your adviser and panel appear here after CRAD assigns them.') ?><?php endif; ?>
            <?php foreach ($assignments as $row): ?>
                <div class="crad-list-row">
                    <div>
                        <div class="crad-list-title"><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a> · <?= e($row['project_title']) ?></div>
                        <div class="crad-list-meta">Adviser: <strong><?= e($row['adviser_name'] ?: 'Not assigned yet') ?></strong> · Panel: <?= e($row['panel_names'] ?: 'Not assigned yet') ?></div>
                    </div>
                    <?= crad_badge($row['status']) ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <?php
        $myRoles = [];
        if ($myAdviserIds) {
            $roles = $pdo->query(
                "SELECT proposal_id, 'Research adviser' AS role FROM research_proposal_advisers WHERE adviser_id IN (" . crad_int_list($myAdviserIds) . ")
                 UNION ALL SELECT proposal_id, CONCAT('Panel ', LOWER(panel_role)) FROM research_proposal_panelists WHERE adviser_id IN (" . crad_int_list($myAdviserIds) . ')'
            );
            foreach ($roles->fetchAll(PDO::FETCH_ASSOC) as $role) {
                $myRoles[(int) $role['proposal_id']][] = $role['role'];
            }
        }
        $myProfile = null;
        foreach ($adviserProfiles as $profile) {
            if (in_array((int) $profile['id'], $myAdviserIds, true)) {
                $myProfile = $profile;
                break;
            }
        }
        ?>
        <section class="crad-card">
            <h2>Projects assigned to you</h2>
            <p class="crad-sub">Your adviser and panel duties, plus proposals you were asked to review.</p>
            <?php if (!$assignments): ?><?= crad_empty('No assignments yet') ?><?php endif; ?>
            <?php foreach ($assignments as $row): ?>
                <div class="crad-list-row">
                    <div>
                        <div class="crad-list-title"><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a> · <?= e($row['project_title']) ?></div>
                        <div class="crad-list-meta"><?= e(implode(', ', $myRoles[(int) $row['id']] ?? ['Reviewer / defense participant'])) ?> · <?= e($row['principal_investigator']) ?></div>
                    </div>
                    <?= crad_badge($row['status']) ?>
                </div>
            <?php endforeach; ?>
        </section>
        <?php if ($canSelf): ?>
        <section class="crad-card">
            <div class="crad-card-head">
                <div><h2>My adviser profile</h2><p>Keep your expertise and availability current – the AI recommendation uses them.</p></div>
                <?php if ($myProfile): ?>
                    <button class="crad-btn secondary small" data-open="selfDialog" data-reset="false">Update profile & availability</button>
                <?php endif; ?>
            </div>
            <?php if (!$myProfile): ?>
                <p class="crad-muted">No adviser profile is linked to your account yet. Ask the CRAD Office to link your profile.</p>
            <?php else: $load = $workloads[(int) $myProfile['id']] ?? []; ?>
                <dl class="crad-kv">
                    <div><dt>Expertise</dt><dd><?= e($myProfile['expertise'] ?: '—') ?></dd></div>
                    <div><dt>Specialization</dt><dd><?= e($myProfile['specialization'] ?: '—') ?></dd></div>
                    <div><dt>Availability</dt><dd><?= crad_badge($myProfile['availability_status']) ?> <?= e($myProfile['availability_notes'] ?: '') ?></dd></div>
                    <div><dt>Workload</dt><dd><?= (int) ($load['advisees'] ?? 0) ?>/<?= (int) $myProfile['max_advisees'] ?> advisees · <?= (int) ($load['panels'] ?? 0) ?>/<?= (int) $myProfile['max_panels'] ?> panels</dd></div>
                </dl>
                <dialog class="crad-dialog wide" id="selfDialog">
                    <form method="post">
                        <h2>My adviser profile</h2>
                        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_profile"><input type="hidden" name="adviser_id" value="<?= (int) $myProfile['id'] ?>">
                        <div class="crad-dialog-body crad-form-grid">
                            <label class="crad-field full">Expertise (comma separated)<input type="text" name="expertise" maxlength="500" value="<?= e($myProfile['expertise']) ?>"></label>
                            <label class="crad-field">Specialization<input type="text" name="specialization" maxlength="200" value="<?= e($myProfile['specialization']) ?>"></label>
                            <label class="crad-field">Availability<select name="availability_status"><?= crad_options(['Available', 'Limited', 'On Leave', 'Unavailable'], $myProfile['availability_status']) ?></select></label>
                            <label class="crad-field full">Availability notes<input type="text" name="availability_notes" maxlength="255" value="<?= e($myProfile['availability_notes']) ?>"></label>
                            <label class="crad-field full">Research experience<textarea name="research_experience" rows="4"><?= e($myProfile['research_experience']) ?></textarea></label>
                        </div>
                        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
                    </form>
                </dialog>
                <?php
                $myAway = $pdo->prepare('SELECT * FROM adviser_unavailability WHERE adviser_id = ? AND date_to >= CURDATE() ORDER BY date_from');
                $myAway->execute([(int) $myProfile['id']]);
                $awayRows = $myAway->fetchAll(PDO::FETCH_ASSOC);
                ?>
                <h3 class="crad-mt" style="font-size:14px">Unavailable dates</h3>
                <?php foreach ($awayRows as $away): ?>
                    <div class="crad-list-row"><span><?= e(crad_date($away['date_from'])) ?> – <?= e(crad_date($away['date_to'])) ?> <span class="crad-muted"><?= e($away['reason'] ?: '') ?></span></span>
                        <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="delete_unavailability"><input type="hidden" name="adviser_id" value="<?= (int) $myProfile['id'] ?>"><input type="hidden" name="unavailability_id" value="<?= (int) $away['id'] ?>"><button class="crad-btn danger small">Remove</button></form></div>
                <?php endforeach; ?>
                <form method="post" class="crad-filters crad-mt">
                    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="add_unavailability"><input type="hidden" name="adviser_id" value="<?= (int) $myProfile['id'] ?>">
                    <label class="crad-field">From<input type="date" name="date_from" required min="<?= date('Y-m-d') ?>"></label>
                    <label class="crad-field">To<input type="date" name="date_to" required min="<?= date('Y-m-d') ?>"></label>
                    <label class="crad-field">Reason<input type="text" name="reason" maxlength="255"></label>
                    <button class="crad-btn secondary">Add dates</button>
                </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    <?php endif; ?>

<?php elseif ($tab === 'profiles'): ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Adviser and panelist profiles</h2><p>Program and department, expertise, specialization, research experience and availability.</p></div>
            <div class="crad-head-actions">
                <?= crad_export_buttons('advisers', [], 'Export') ?>
                <?php if ($canProfiles): ?>
                    <form method="post" class="crad-inline-form" data-confirm="Import faculty records that are not yet adviser profiles? Imported records are marked as sample integration data.">
                        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="sync_faculty">
                        <button class="crad-btn secondary">Import from Faculty records</button>
                    </form>
                    <button class="crad-btn" data-open="profileDialog" data-fill='<?= e(json_encode(['adviser_id' => 0, 'max_advisees' => crad_setting_int('default_max_advisees', 5), 'max_panels' => crad_setting_int('default_max_panels', 8), 'status' => 'Active', 'availability_status' => 'Available'])) ?>'>+ Add profile</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Name</th><th>Department / Program</th><th>Expertise & specialization</th><th>Experience</th><th>Availability</th><th>Load</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($adviserProfiles as $profile): $load = $workloads[(int) $profile['id']] ?? []; ?>
                <tr>
                    <td><strong><?= e($profile['name']) ?></strong> <?= $profile['status'] === 'Inactive' ? crad_badge('Inactive') : '' ?>
                        <div class="crad-muted crad-small"><?= e($profile['position'] ?: '') ?><?= $profile['account_name'] ? ' · account: ' . e($profile['username']) : '' ?></div>
                        <?php if (str_contains((string) $profile['availability_notes'], 'sample integration')): ?><span class="crad-sample">Sample integration</span><?php endif; ?></td>
                    <td class="crad-small"><?= e($profile['department_name'] ?: $profile['department'] ?: '—') ?><div class="crad-muted"><?= e($profile['program_code'] ?: '') ?></div></td>
                    <td class="crad-small"><?= e(crad_truncate($profile['expertise'] ?: '—', 90)) ?><div class="crad-muted"><?= e($profile['specialization'] ?: '') ?></div></td>
                    <td class="crad-small"><?= $profile['years_experience'] !== null ? (int) $profile['years_experience'] . ' yrs' : '—' ?><?= (int) ($load['completed'] ?? 0) ? '<div class="crad-muted">' . (int) $load['completed'] . ' completed</div>' : '' ?></td>
                    <td><?= crad_badge($profile['availability_status']) ?></td>
                    <td class="crad-small crad-nowrap"><?= (int) ($load['advisees'] ?? 0) ?>/<?= (int) $profile['max_advisees'] ?> advisees<br><?= (int) ($load['panels'] ?? 0) ?>/<?= (int) $profile['max_panels'] ?> panels</td>
                    <td><?php if ($canProfiles): ?>
                        <button class="crad-btn secondary small" data-open="profileDialog" data-fill='<?= e(json_encode([
                            'adviser_id' => $profile['id'], 'name' => $profile['name'], 'email' => $profile['email'], 'position' => $profile['position'],
                            'department_id' => $profile['department_id'], 'program_id' => $profile['program_id'], 'expertise' => $profile['expertise'],
                            'specialization' => $profile['specialization'], 'years_experience' => $profile['years_experience'], 'research_experience' => $profile['research_experience'],
                            'availability_status' => $profile['availability_status'], 'availability_notes' => $profile['availability_notes'],
                            'max_advisees' => $profile['max_advisees'], 'max_panels' => $profile['max_panels'], 'user_id' => $profile['user_id'], 'status' => $profile['status'],
                        ])) ?>'>Edit</button>
                    <?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php if ($canProfiles):
        $accounts = $pdo->query("SELECT id, full_name, role FROM users WHERE status = 'Active' AND role IN ('Academic Staff', 'Panelist', 'Coordinator') ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC); ?>
    <dialog class="crad-dialog wide" id="profileDialog">
        <form method="post">
            <h2>Adviser / panelist profile</h2>
            <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_profile"><input type="hidden" name="adviser_id">
            <div class="crad-dialog-body crad-form-grid">
                <label class="crad-field">Name <span class="req">*</span><input type="text" name="name" maxlength="150" required></label>
                <label class="crad-field">Email<input type="email" name="email" maxlength="150"></label>
                <label class="crad-field">Position<input type="text" name="position" maxlength="100"></label>
                <label class="crad-field">Linked CRAD account<select name="user_id"><option value="0">— None —</option><?php foreach ($accounts as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['full_name']) ?> (<?= e($account['role']) ?>)</option><?php endforeach; ?></select></label>
                <label class="crad-field">Department<select name="department_id"><?= crad_options(array_map(static fn($d) => $d['name'], $departments), '', true, '—') ?></select></label>
                <label class="crad-field">Academic program<select name="program_id"><?= crad_options(array_map(static fn($p) => $p['code'] . ' – ' . $p['name'], $programs), '', true, '—') ?></select></label>
                <label class="crad-field full">Expertise (comma separated)<input type="text" name="expertise" maxlength="500"></label>
                <label class="crad-field">Specialization<input type="text" name="specialization" maxlength="200"></label>
                <label class="crad-field">Years of experience<input type="number" name="years_experience" min="0" max="60"></label>
                <label class="crad-field full">Research experience (publications, advised studies)<textarea name="research_experience" rows="3"></textarea></label>
                <label class="crad-field">Availability<select name="availability_status"><?= crad_options(['Available', 'Limited', 'On Leave', 'Unavailable'], 'Available') ?></select></label>
                <label class="crad-field">Availability notes<input type="text" name="availability_notes" maxlength="255"></label>
                <label class="crad-field">Max advisees<input type="number" name="max_advisees" min="1" max="30"></label>
                <label class="crad-field">Max panels<input type="number" name="max_panels" min="1" max="40"></label>
                <label class="crad-field">Status<select name="status"><option>Active</option><option>Inactive</option></select></label>
            </div>
            <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save profile</button></div>
        </form>
    </dialog>
    <?php endif; ?>

<?php elseif ($tab === 'workload'): ?>
    <?php
    $away = $pdo->query('SELECT u.*, a.name FROM adviser_unavailability u JOIN advisers a ON a.id = u.adviser_id WHERE u.date_to >= CURDATE() ORDER BY u.date_from')->fetchAll(PDO::FETCH_ASSOC);
    $awayByAdviser = [];
    foreach ($away as $row) {
        $awayByAdviser[(int) $row['adviser_id']][] = $row;
    }
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Workload and availability</h2><p>Current advisees and panel assignments against each adviser's capacity, upcoming defenses and unavailable dates.</p></div>
            <?= crad_export_buttons('workload', [], 'Export') ?>
        </div>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Adviser</th><th style="width:20%">Advising load</th><th style="width:20%">Panel load</th><th>Upcoming defenses</th><th>Availability</th><th>Unavailable dates</th></tr></thead>
            <tbody>
            <?php foreach ($activeProfiles as $profile):
                $load = $workloads[(int) $profile['id']] ?? [];
                $advPct = (int) round(($load['advisees'] ?? 0) / max(1, $profile['max_advisees']) * 100);
                $panPct = (int) round(($load['panels'] ?? 0) / max(1, $profile['max_panels']) * 100); ?>
                <tr>
                    <td><strong><?= e($profile['name']) ?></strong><div class="crad-muted crad-small"><?= e($profile['department_name'] ?: $profile['department'] ?: '') ?></div></td>
                    <td><?= crad_progress(min(100, $advPct), $advPct >= 100 ? 'bad' : ($advPct >= 80 ? 'warn' : 'good')) ?><span class="crad-small"><?= (int) ($load['advisees'] ?? 0) ?> / <?= (int) $profile['max_advisees'] ?></span></td>
                    <td><?= crad_progress(min(100, $panPct), $panPct >= 100 ? 'bad' : ($panPct >= 80 ? 'warn' : 'good')) ?><span class="crad-small"><?= (int) ($load['panels'] ?? 0) ?> / <?= (int) $profile['max_panels'] ?></span></td>
                    <td><?= (int) ($load['defenses'] ?? 0) ?></td>
                    <td><?= crad_badge($profile['availability_status']) ?><div class="crad-muted crad-small"><?= e($profile['availability_notes'] ?: '') ?></div></td>
                    <td class="crad-small">
                        <?php foreach ($awayByAdviser[(int) $profile['id']] ?? [] as $window): ?>
                            <div><?= e(crad_date($window['date_from'])) ?> – <?= e(crad_date($window['date_to'])) ?> <?= e($window['reason'] ?: '') ?>
                                <?php if ($canProfiles): ?><form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="delete_unavailability"><input type="hidden" name="adviser_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="unavailability_id" value="<?= (int) $window['id'] ?>"><button class="crad-btn ghost small" aria-label="Remove">✕</button></form><?php endif; ?></div>
                        <?php endforeach; ?>
                        <?php if ($canProfiles): ?><button class="crad-btn ghost small" style="padding-left:0" data-open="awayDialog" data-fill='<?= e(json_encode(['adviser_id' => $profile['id'], 'adviser_label' => $profile['name']])) ?>'>+ Add dates</button><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php if ($canProfiles): ?>
    <dialog class="crad-dialog" id="awayDialog">
        <form method="post">
            <h2>Unavailable dates: <span data-text="adviser_label"></span></h2>
            <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="add_unavailability"><input type="hidden" name="adviser_id">
            <div class="crad-form-grid">
                <label class="crad-field">From<input type="date" name="date_from" required></label>
                <label class="crad-field">To<input type="date" name="date_to" required></label>
                <label class="crad-field full">Reason<input type="text" name="reason" maxlength="255"></label>
            </div>
            <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
        </form>
    </dialog>
    <?php endif; ?>

<?php elseif ($tab === 'history' && $canViewAll): ?>
    <?php
    $historyRows = $pdo->prepare(
        "SELECT h.*, p.reference_no, p.project_title FROM assignment_history h
         JOIN research_proposal_submissions p ON p.id = h.proposal_id
         WHERE $scopeSql ORDER BY h.performed_at DESC, h.id DESC LIMIT 300"
    );
    $historyRows->execute($scopeParams);
    ?>
    <section class="crad-card">
        <h2>Assignment history</h2>
        <p class="crad-sub">Assignments, removals, reassignments and role changes with the person who recorded them.</p>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Date</th><th>Project</th><th>Person</th><th>Role</th><th>Action</th><th>Recorded by</th><th>Remarks</th></tr></thead>
            <tbody>
            <?php foreach ($historyRows->fetchAll(PDO::FETCH_ASSOC) as $row): ?>
                <tr>
                    <td class="crad-nowrap crad-small"><?= e(crad_datetime($row['performed_at'])) ?></td>
                    <td class="crad-small"><a href="research_project.php?id=<?= (int) $row['proposal_id'] ?>"><?= e($row['reference_no']) ?></a> <?= e(crad_truncate($row['project_title'], 50)) ?></td>
                    <td><?= e($row['adviser_name']) ?></td>
                    <td class="crad-small"><?= e($row['assignment_role']) ?></td>
                    <td><?= crad_badge($row['action'], ['Assigned' => 'good', 'Removed' => 'warn', 'Role Changed' => 'info'][$row['action']]) ?></td>
                    <td class="crad-small"><?= e($row['performed_by_name'] ?: '—') ?></td>
                    <td class="crad-small"><?= e($row['remarks'] ?: '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
<?php
crad_page_end();
