<?php
/*
| MODULE 3 – Research Grants & Funding Assistance (CRADRevised.pdf 3.1 – 3.3)
| Funding opportunities, funding requests/applications linked to research projects,
| and funding summaries/reports. CRAD records and monitors funding information only.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/funding.php';

$user = crad_current_user();
$userId = (int) $user['id'];
$canManage = can('grants.manage');
$canApply = can('grants.apply') || $canManage;
$canDecide = can('grants.decide');
$back = 'research_grants.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');
    crad_require_post_token($back);

    if ($action === 'save_opportunity') {
        if (!$canManage) {
            crad_forbidden('Only CRAD personnel can manage funding opportunities.');
        }
        $opportunityId = crad_post_int('opportunity_id');
        $data = [
            'title' => crad_post_str('title', 200),
            'sponsor' => crad_post_str('sponsor', 150),
            'description' => crad_post_str('description', 5000) ?: null,
            'guidelines' => crad_post_str('guidelines', 5000) ?: null,
            'eligibility' => crad_post_str('eligibility', 5000) ?: null,
            'max_amount' => crad_post_money('max_amount'),
            'total_budget' => crad_post_money('total_budget'),
            'open_date' => crad_clean_date($_POST['open_date'] ?? ''),
            'deadline' => crad_clean_date($_POST['deadline'] ?? ''),
            'status' => in_array(crad_post_str('status', 20), ['Upcoming', 'Open', 'Closed', 'Archived'], true) ? crad_post_str('status', 20) : 'Open',
        ];
        if ($data['title'] === '' || $data['sponsor'] === '') {
            crad_flash('error', 'Enter the funding program title and sponsor.');
            crad_redirect($back);
        }
        if ($data['open_date'] && $data['deadline'] && $data['deadline'] < $data['open_date']) {
            crad_flash('error', 'The application deadline cannot be before the opening date.');
            crad_redirect($back);
        }
        if ($opportunityId > 0) {
            $sets = implode(', ', array_map(static fn($k) => "`$k` = ?", array_keys($data)));
            $pdo->prepare("UPDATE funding_opportunities SET $sets WHERE id = ?")->execute(array_merge(array_values($data), [$opportunityId]));
        } else {
            $data['created_by'] = $userId;
            $pdo->prepare('INSERT INTO funding_opportunities (' . implode(', ', array_map(static fn($k) => "`$k`", array_keys($data))) . ') VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')')
                ->execute(array_values($data));
        }
        crad_audit('funding.opportunity', 'grants', ($opportunityId ? 'Updated' : 'Created') . ' funding opportunity: ' . $data['title']);
        crad_flash('success', 'Funding opportunity saved.');
        crad_redirect($back . '?tab=opportunities');
    }

    if ($action === 'create_application') {
        if (!$canApply) {
            crad_forbidden('Your account cannot submit funding requests.');
        }
        $opportunityId = crad_post_int('opportunity_id');
        $proposalId = crad_post_int('proposal_id');
        $amount = crad_post_money('requested_amount');
        $justification = crad_post_str('justification', 10000);
        $opportunity = $pdo->prepare("SELECT * FROM funding_opportunities WHERE id = ? AND status = 'Open' AND (deadline IS NULL OR deadline >= CURDATE())");
        $opportunity->execute([$opportunityId]);
        $opportunityRow = $opportunity->fetch(PDO::FETCH_ASSOC);
        $projectIds = array_map('intval', array_column(crad_fundable_projects(), 'id'));
        $errors = [];
        if (!$opportunityRow) $errors[] = 'Choose a funding opportunity that is open for applications.';
        if (!in_array($proposalId, $projectIds, true)) $errors[] = 'Choose one of your research projects.';
        if ($amount === null || $amount <= 0) $errors[] = 'Enter the requested amount.';
        if ($opportunityRow && $amount !== null && $opportunityRow['max_amount'] !== null && $amount > (float) $opportunityRow['max_amount']) {
            $errors[] = 'The requested amount is above the maximum of ' . crad_money((float) $opportunityRow['max_amount']) . ' for this program.';
        }
        if ($justification === '') $errors[] = 'Explain the justification for the requested amount.';
        if (!$errors) {
            $duplicate = $pdo->prepare("SELECT COUNT(*) FROM funding_applications WHERE opportunity_id = ? AND proposal_id = ? AND status NOT IN ('Withdrawn', 'Not Approved')");
            $duplicate->execute([$opportunityId, $proposalId]);
            if ((int) $duplicate->fetchColumn() > 0) {
                $errors[] = 'This project already has an active application for that funding program.';
            }
        }
        if ($errors) {
            $_SESSION['funding_old'] = $_POST;
            foreach ($errors as $error) {
                crad_flash('error', $error);
            }
            crad_redirect($back . '?tab=apply');
        }
        $pdo->prepare(
            'INSERT INTO funding_applications (reference_no, opportunity_id, proposal_id, applicant_id, requested_amount, justification, status)
             VALUES (?, ?, ?, ?, ?, ?, "Draft")'
        )->execute([crad_next_reference('FR', 'funding_applications'), $opportunityId, $proposalId, $userId, $amount, $justification]);
        $applicationId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO funding_status_history (application_id, from_status, to_status, remarks, changed_by, changed_by_name) VALUES (?, NULL, "Draft", "Funding request created", ?, ?)')
            ->execute([$applicationId, $userId, $user['full_name']]);
        crad_audit('funding.create', 'grants', 'Funding request #' . $applicationId . ' created');
        unset($_SESSION['funding_old']);
        crad_flash('success', 'Funding request saved as a draft. Upload the supporting documents, then submit it.');
        crad_redirect('funding_application.php?id=' . $applicationId);
    }

    crad_flash('error', 'Unknown action.');
    crad_redirect($back);
}

/* ---------- Data ---------- */
$tabs = ['opportunities' => 'Funding opportunities', 'applications' => 'Funding requests'];
if ($canApply) {
    $tabs['apply'] = '+ New funding request';
}
if ($canManage || $canDecide) {
    $tabs['reports'] = 'Funding reports';
}
$tab = crad_active_tab($tabs, 'opportunities');

$opportunities = $pdo->query(
    "SELECT fo.*, (SELECT COUNT(*) FROM funding_applications fa WHERE fa.opportunity_id = fo.id AND fa.status <> 'Draft') AS applications,
            (SELECT COALESCE(SUM(approved_amount), 0) FROM funding_applications fa WHERE fa.opportunity_id = fo.id AND fa.status = 'Approved') AS approved_total
     FROM funding_opportunities fo
     WHERE fo.status <> 'Archived' OR " . ($canManage ? '1=1' : '0=1') . '
     ORDER BY FIELD(fo.status, "Open", "Upcoming", "Closed", "Archived"), fo.deadline'
)->fetchAll(PDO::FETCH_ASSOC);
$today = date('Y-m-d');
foreach ($opportunities as &$opportunity) {
    $effective = $opportunity['status'];
    if ($effective === 'Open' && $opportunity['deadline'] && $opportunity['deadline'] < $today) {
        $effective = 'Closed';
    } elseif ($effective === 'Upcoming' && $opportunity['open_date'] && $opportunity['open_date'] <= $today && (!$opportunity['deadline'] || $opportunity['deadline'] >= $today)) {
        $effective = 'Open';
    }
    $opportunity['effective_status'] = $effective;
}
unset($opportunity);

[$fundingScope, $fundingParams] = crad_funding_scope('fa', 'p');
$applicationFilters = ['status' => crad_get_str('status', 30), 'opportunity' => crad_get_int('opportunity')];
$where = [$fundingScope];
$params = $fundingParams;
if (in_array($applicationFilters['status'], crad_funding_statuses(), true)) {
    $where[] = 'fa.status = ?';
    $params[] = $applicationFilters['status'];
}
if ($applicationFilters['opportunity']) {
    $where[] = 'fa.opportunity_id = ?';
    $params[] = $applicationFilters['opportunity'];
}
$applicationStatement = $pdo->prepare(
    'SELECT fa.*, fo.title AS opportunity_title, fo.sponsor, p.reference_no AS project_reference, p.project_title, ap.code AS program_code, u.full_name AS applicant_name
     FROM funding_applications fa
     JOIN funding_opportunities fo ON fo.id = fa.opportunity_id
     JOIN research_proposal_submissions p ON p.id = fa.proposal_id
     LEFT JOIN academic_programs ap ON ap.id = p.program_id
     LEFT JOIN users u ON u.id = fa.applicant_id
     WHERE ' . implode(' AND ', $where) . ' ORDER BY fa.updated_at DESC'
);
$applicationStatement->execute($params);
$applications = $applicationStatement->fetchAll(PDO::FETCH_ASSOC);
$allScoped = $pdo->prepare("SELECT fa.status, fa.requested_amount, fa.approved_amount FROM funding_applications fa JOIN research_proposal_submissions p ON p.id = fa.proposal_id WHERE $fundingScope");
$allScoped->execute($fundingParams);
$scopedRows = $allScoped->fetchAll(PDO::FETCH_ASSOC);
$byStatus = array_count_values(array_column($scopedRows, 'status'));
$approvedTotal = array_sum(array_map(static fn($r) => $r['status'] === 'Approved' ? (float) $r['approved_amount'] : 0, $scopedRows));
$openCount = count(array_filter($opportunities, static fn($o) => $o['effective_status'] === 'Open'));

crad_page_start('Research Grants & Funding');
echo crad_module_header('grants', 'Funding opportunities, funding requests linked to research projects, decisions and funding reports.',
    $canApply ? '<a class="crad-btn" href="?tab=apply">+ New funding request</a>' : '');
?>
<div class="crad-alert info" style="background:var(--crad-info-bg);color:var(--crad-info)">
    <strong>Scope:</strong> CRAD records and monitors funding information. Actual payment processing, fund release, accounting and financial transactions remain with the authorized finance or accounting office.
</div>
<div class="crad-stats">
    <?= crad_stat('Open opportunities', $openCount, 'Accepting applications', '?tab=opportunities', 'info') ?>
    <?= crad_stat('Requests in review', (int) ($byStatus['Submitted'] ?? 0) + (int) ($byStatus['Under Review'] ?? 0), 'Submitted or under review', '?tab=applications&status=Under+Review') ?>
    <?= crad_stat('For compliance', (int) ($byStatus['For Compliance'] ?? 0), 'Missing requirements', '?tab=applications&status=For+Compliance', ($byStatus['For Compliance'] ?? 0) ? 'warn' : '') ?>
    <?= crad_stat('Approved', (int) ($byStatus['Approved'] ?? 0), 'Funding approved', '?tab=applications&status=Approved', 'good') ?>
    <?= crad_stat('Approved amount', crad_money($approvedTotal), 'Recorded approvals', $canManage ? '?tab=reports' : null, 'good') ?>
</div>
<?= crad_tabs($tabs, $tab) ?>

<?php if ($tab === 'opportunities'): ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Funding opportunities</h2><p>Funding programs, guidelines, eligibility criteria, available grants and deadlines.</p></div>
            <div class="crad-head-actions">
                <?= crad_export_buttons('funding_opportunities', [], 'Export') ?>
                <?php if ($canManage): ?><button class="crad-btn" data-open="opportunityDialog" data-fill='<?= e(json_encode(['opportunity_id' => 0, 'status' => 'Open'])) ?>'>+ Add opportunity</button><?php endif; ?>
            </div>
        </div>
        <?php if (!$opportunities): ?><?= crad_empty('No funding opportunities recorded') ?><?php endif; ?>
        <?php foreach ($opportunities as $opportunity): ?>
            <details class="crad-details">
                <summary>
                    <span><?= e($opportunity['title']) ?> <span class="crad-muted crad-small">· <?= e($opportunity['sponsor']) ?></span> <?= (int) $opportunity['is_sample'] ? '<span class="crad-sample">Sample data</span>' : '' ?></span>
                    <span style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                        <span class="crad-small crad-muted">Deadline <?= e(crad_date($opportunity['deadline'])) ?></span>
                        <?= crad_badge($opportunity['effective_status']) ?>
                    </span>
                </summary>
                <div class="crad-details-body">
                    <dl class="crad-kv">
                        <div><dt>Maximum per request</dt><dd><?= e(crad_money($opportunity['max_amount'] !== null ? (float) $opportunity['max_amount'] : null)) ?></dd></div>
                        <div><dt>Total budget</dt><dd><?= e(crad_money($opportunity['total_budget'] !== null ? (float) $opportunity['total_budget'] : null)) ?></dd></div>
                        <div><dt>Application period</dt><dd><?= e(crad_date($opportunity['open_date'])) ?> – <?= e(crad_date($opportunity['deadline'])) ?></dd></div>
                        <div><dt>Applications</dt><dd><?= (int) $opportunity['applications'] ?> · <?= e(crad_money((float) $opportunity['approved_total'])) ?> approved</dd></div>
                    </dl>
                    <?php foreach (['description' => 'Description', 'guidelines' => 'Program guidelines', 'eligibility' => 'Eligibility criteria'] as $field => $label): ?>
                        <?php if ($opportunity[$field]): ?><h3 class="crad-mt" style="font-size:13px"><?= $label ?></h3><p class="crad-prose crad-small"><?= e($opportunity[$field]) ?></p><?php endif; ?>
                    <?php endforeach; ?>
                    <div class="crad-form-actions">
                        <?php if ($canApply && $opportunity['effective_status'] === 'Open'): ?><a class="crad-btn small" href="?tab=apply&opportunity=<?= (int) $opportunity['id'] ?>">Apply</a><?php endif; ?>
                        <?php if ($canManage): ?>
                            <a class="crad-btn secondary small" href="?tab=applications&opportunity=<?= (int) $opportunity['id'] ?>">View requests</a>
                            <button class="crad-btn secondary small" data-open="opportunityDialog" data-fill='<?= e(json_encode(array_intersect_key($opportunity, array_flip(['title', 'sponsor', 'description', 'guidelines', 'eligibility', 'max_amount', 'total_budget', 'open_date', 'deadline', 'status'])) + ['opportunity_id' => $opportunity['id']])) ?>'>Edit</button>
                        <?php endif; ?>
                    </div>
                </div>
            </details>
        <?php endforeach; ?>
    </section>
    <?php if ($canManage): ?>
    <dialog class="crad-dialog wide" id="opportunityDialog">
        <form method="post">
            <h2>Funding opportunity</h2>
            <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_opportunity"><input type="hidden" name="opportunity_id">
            <div class="crad-dialog-body crad-form-grid">
                <label class="crad-field full">Funding program title <span class="req">*</span><input type="text" name="title" maxlength="200" required></label>
                <label class="crad-field">Sponsor / agency <span class="req">*</span><input type="text" name="sponsor" maxlength="150" required></label>
                <label class="crad-field">Status<select name="status"><?= crad_options(['Upcoming', 'Open', 'Closed', 'Archived'], 'Open') ?></select></label>
                <label class="crad-field">Maximum per request (₱)<input type="number" name="max_amount" min="0" step="0.01"></label>
                <label class="crad-field">Total budget (₱)<input type="number" name="total_budget" min="0" step="0.01"></label>
                <label class="crad-field">Opens on<input type="date" name="open_date"></label>
                <label class="crad-field">Application deadline<input type="date" name="deadline"></label>
                <label class="crad-field full">Description<textarea name="description" rows="3"></textarea></label>
                <label class="crad-field full">Program guidelines<textarea name="guidelines" rows="3"></textarea></label>
                <label class="crad-field full">Eligibility criteria<textarea name="eligibility" rows="3"></textarea></label>
            </div>
            <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
        </form>
    </dialog>
    <?php endif; ?>

<?php elseif ($tab === 'applications'): ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Funding requests</h2><p><?= $canManage ? 'Applications submitted for research projects in your scope.' : 'Funding requests for your research projects.' ?></p></div>
            <?= crad_export_buttons('funding', array_filter($applicationFilters), 'Export') ?>
        </div>
        <form method="get" class="crad-filters">
            <input type="hidden" name="tab" value="applications">
            <label class="crad-field">Status<select name="status" data-autosubmit><?= crad_options(crad_funding_statuses(), $applicationFilters['status'], false, 'All statuses') ?></select></label>
            <label class="crad-field">Funding program<select name="opportunity" data-autosubmit><?= crad_options(array_column($opportunities, 'title', 'id'), $applicationFilters['opportunity'] ?: '', true, 'All programs') ?></select></label>
        </form>
        <?php if (!$applications): ?><?= crad_empty('No funding requests found') ?><?php else: ?>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Reference</th><th>Research project</th><th>Funding program</th><th class="crad-right">Requested</th><th class="crad-right">Approved</th><th>Status</th><th>Updated</th></tr></thead>
            <tbody>
            <?php foreach ($applications as $application): ?>
                <tr>
                    <td class="crad-nowrap"><a href="funding_application.php?id=<?= (int) $application['id'] ?>"><strong><?= e($application['reference_no']) ?></strong></a></td>
                    <td><?= e($application['project_title']) ?><div class="crad-muted crad-small"><?= e($application['project_reference']) ?> · <?= e($application['program_code'] ?: '') ?> · by <?= e($application['applicant_name'] ?: '—') ?></div></td>
                    <td class="crad-small"><?= e($application['opportunity_title']) ?><div class="crad-muted"><?= e($application['sponsor']) ?></div></td>
                    <td class="crad-right crad-nowrap"><?= e(crad_money((float) $application['requested_amount'])) ?></td>
                    <td class="crad-right crad-nowrap"><?= $application['approved_amount'] !== null ? e(crad_money((float) $application['approved_amount'])) : '—' ?></td>
                    <td><?= crad_badge($application['status']) ?></td>
                    <td class="crad-small crad-nowrap"><?= e(crad_date($application['updated_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'apply' && $canApply): ?>
    <?php
    $old = $_SESSION['funding_old'] ?? [];
    unset($_SESSION['funding_old']);
    $projects = crad_fundable_projects();
    $openOpportunities = array_filter($opportunities, static fn($o) => $o['effective_status'] === 'Open' && $o['status'] === 'Open');
    ?>
    <section class="crad-card">
        <h2>New funding request</h2>
        <p class="crad-sub">Link the request to a research project, state the amount and justification, then upload the required documents on the next page.</p>
        <?php if (!$projects): ?>
            <?= crad_empty('No eligible research project', 'Funding requests are linked to a submitted research project that is not yet completed.') ?>
        <?php elseif (!$openOpportunities): ?>
            <?= crad_empty('No funding program is open right now', 'Check the funding opportunities for upcoming programs.') ?>
        <?php else: ?>
        <form method="post">
            <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="create_application">
            <div class="crad-form-grid">
                <label class="crad-field">Funding program <span class="req">*</span>
                    <select name="opportunity_id" required><?= crad_options(array_map(static fn($o) => $o['title'] . ' – ' . $o['sponsor'] . ($o['max_amount'] ? ' (max ' . crad_money((float) $o['max_amount']) . ')' : ''), array_column($openOpportunities, null, 'id')), $old['opportunity_id'] ?? crad_get_int('opportunity'), true, 'Choose a program') ?></select>
                </label>
                <label class="crad-field">Research project <span class="req">*</span>
                    <select name="proposal_id" required><?= crad_options(array_map(static fn($p) => $p['reference_no'] . ' – ' . $p['project_title'], array_column($projects, null, 'id')), $old['proposal_id'] ?? '', true, 'Choose a project') ?></select>
                </label>
                <label class="crad-field">Requested amount (₱) <span class="req">*</span><input type="number" name="requested_amount" min="1" step="0.01" required value="<?= e($old['requested_amount'] ?? '') ?>"></label>
                <label class="crad-field full">Justification <span class="req">*</span><textarea name="justification" rows="6" required maxlength="10000" placeholder="What the funds are needed for and how the amount was computed"><?= e($old['justification'] ?? '') ?></textarea></label>
            </div>
            <div class="crad-form-actions"><button class="crad-btn">Save as draft</button></div>
        </form>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'reports' && ($canManage || $canDecide)): ?>
    <?php
    $report = $pdo->prepare(
        "SELECT fo.title, fo.sponsor, COUNT(fa.id) AS requests, SUM(fa.status = 'Approved') AS approved, SUM(fa.status = 'Not Approved') AS not_approved,
                SUM(fa.status IN ('Submitted', 'Under Review', 'For Compliance')) AS pending,
                COALESCE(SUM(fa.requested_amount), 0) AS requested, COALESCE(SUM(IF(fa.status = 'Approved', fa.approved_amount, 0)), 0) AS approved_amount
         FROM funding_applications fa JOIN funding_opportunities fo ON fo.id = fa.opportunity_id JOIN research_proposal_submissions p ON p.id = fa.proposal_id
         WHERE $fundingScope AND fa.status <> 'Draft' GROUP BY fo.id, fo.title, fo.sponsor ORDER BY approved_amount DESC"
    );
    $report->execute($fundingParams);
    $byProgram = $pdo->prepare(
        "SELECT COALESCE(ap.code, '—') AS program, COUNT(*) AS requests, SUM(fa.status = 'Approved') AS approved,
                COALESCE(SUM(IF(fa.status = 'Approved', fa.approved_amount, 0)), 0) AS approved_amount
         FROM funding_applications fa JOIN research_proposal_submissions p ON p.id = fa.proposal_id LEFT JOIN academic_programs ap ON ap.id = p.program_id
         WHERE $fundingScope AND fa.status <> 'Draft' GROUP BY program ORDER BY approved_amount DESC"
    );
    $byProgram->execute($fundingParams);
    $decided = array_filter($scopedRows, static fn($r) => in_array($r['status'], ['Approved', 'Not Approved'], true));
    $approvalRate = $decided ? (int) round(count(array_filter($decided, static fn($r) => $r['status'] === 'Approved')) / count($decided) * 100) : null;
    $requestedTotal = array_sum(array_map(static fn($r) => $r['status'] !== 'Draft' ? (float) $r['requested_amount'] : 0, $scopedRows));
    ?>
    <div class="crad-stats">
        <?= crad_stat('Requests submitted', count(array_filter($scopedRows, static fn($r) => $r['status'] !== 'Draft'))) ?>
        <?= crad_stat('Total requested', crad_money($requestedTotal)) ?>
        <?= crad_stat('Total approved', crad_money($approvedTotal), '', null, 'good') ?>
        <?= crad_stat('Approval rate', $approvalRate === null ? '—' : $approvalRate . '%', 'Of decided requests', null, 'info') ?>
        <?= crad_stat('Not approved', (int) ($byStatus['Not Approved'] ?? 0), '', '?tab=applications&status=Not+Approved') ?>
    </div>
    <section class="crad-card">
        <div class="crad-card-head"><div><h2>Funding summary by program</h2><p>Funding application summaries and approved amounts.</p></div><?= crad_export_buttons('funding', [], 'Export all requests') ?></div>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Funding program</th><th>Requests</th><th>Pending</th><th>Approved</th><th>Not approved</th><th class="crad-right">Requested</th><th class="crad-right">Approved amount</th></tr></thead>
            <tbody>
            <?php foreach ($report->fetchAll(PDO::FETCH_ASSOC) as $row): ?>
                <tr><td><strong><?= e($row['title']) ?></strong><div class="crad-muted crad-small"><?= e($row['sponsor']) ?></div></td>
                    <td><?= (int) $row['requests'] ?></td><td><?= (int) $row['pending'] ?></td><td><?= (int) $row['approved'] ?></td><td><?= (int) $row['not_approved'] ?></td>
                    <td class="crad-right"><?= e(crad_money((float) $row['requested'])) ?></td><td class="crad-right"><strong><?= e(crad_money((float) $row['approved_amount'])) ?></strong></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <section class="crad-card">
        <h2>Funding by academic program</h2>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Program</th><th>Requests</th><th>Approved</th><th class="crad-right">Approved amount</th></tr></thead>
            <tbody>
            <?php foreach ($byProgram->fetchAll(PDO::FETCH_ASSOC) as $row): ?>
                <tr><td><?= e($row['program']) ?></td><td><?= (int) $row['requests'] ?></td><td><?= (int) $row['approved'] ?></td><td class="crad-right"><?= e(crad_money((float) $row['approved_amount'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
<?php
crad_page_end();
