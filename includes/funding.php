<?php
/*
|--------------------------------------------------------------------------
| MODULE 3 helpers – Research Grants & Funding Assistance (PDF 3.1 – 3.3)
|--------------------------------------------------------------------------
| CRAD records and monitors funding information only. Payment processing,
| fund release and accounting remain with the finance/accounting office.
*/

function crad_funding_statuses(): array
{
    return ['Draft', 'Submitted', 'Under Review', 'For Compliance', 'Approved', 'Not Approved', 'Withdrawn'];
}

/** WHERE condition for funding applications visible to the current user. */
function crad_funding_scope(string $fa = 'fa', string $p = 'p'): array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    [$ownSql, $ownParams] = crad_own_research_sql();
    $adviserIds = crad_int_list(crad_user_adviser_ids());
    $parts = ["$fa.applicant_id = ?", "$fa.proposal_id IN ($ownSql)", "$fa.proposal_id IN (SELECT proposal_id FROM research_proposal_advisers WHERE adviser_id IN ($adviserIds))"];
    $params = array_merge([$userId], $ownParams);
    if (can('grants.manage') || can('grants.decide')) {
        [$unitSql, $unitParams] = crad_unit_condition($p);
        $parts[] = "($fa.status <> 'Draft' AND $unitSql)";
        $params = array_merge($params, $unitParams);
    }

    return ['(' . implode(' OR ', $parts) . ')', $params];
}

/** Research projects the current user may request funding for. */
function crad_fundable_projects(): array
{
    if (!can('grants.apply') && !can('grants.manage')) {
        return [];
    }
    $pdo = crad_db();
    if (can('grants.manage')) {
        [$scopeSql, $scopeParams] = crad_research_scope('p');
    } else {
        [$ownSql, $ownParams] = crad_own_research_sql();
        $adviserIds = crad_int_list(crad_user_adviser_ids());
        $scopeSql = "(p.id IN ($ownSql) OR p.id IN (SELECT proposal_id FROM research_proposal_advisers WHERE adviser_id IN ($adviserIds)))";
        $scopeParams = $ownParams;
    }
    $statement = $pdo->prepare(
        "SELECT p.id, p.reference_no, p.project_title, p.status FROM research_proposal_submissions p
         WHERE $scopeSql AND p.status NOT IN ('Draft', 'Completed') AND p.archived_at IS NULL ORDER BY p.project_title"
    );
    $statement->execute($scopeParams);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_funding_access(int $applicationId): ?array
{
    [$scopeSql, $scopeParams] = crad_funding_scope('fa', 'p');
    $statement = crad_db()->prepare(
        "SELECT fa.*, fo.title AS opportunity_title, fo.sponsor, fo.max_amount, fo.deadline AS opportunity_deadline, fo.status AS opportunity_status,
                fo.is_sample, p.reference_no AS project_reference, p.project_title, p.department_id, p.program_id, p.user_id AS project_owner,
                u.full_name AS applicant_name, du.full_name AS decided_by_name
         FROM funding_applications fa
         JOIN funding_opportunities fo ON fo.id = fa.opportunity_id
         JOIN research_proposal_submissions p ON p.id = fa.proposal_id
         LEFT JOIN users u ON u.id = fa.applicant_id
         LEFT JOIN users du ON du.id = fa.decided_by
         WHERE fa.id = ? AND $scopeSql"
    );
    $statement->execute(array_merge([$applicationId], $scopeParams));
    $application = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$application) {
        return null;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    [$ownSql, $ownParams] = crad_own_research_sql();
    $own = crad_db()->prepare("SELECT COUNT(*) FROM research_proposal_submissions WHERE id = ? AND id IN ($ownSql)");
    $own->execute(array_merge([(int) $application['proposal_id']], $ownParams));
    $adviser = crad_db()->prepare('SELECT COUNT(*) FROM research_proposal_advisers WHERE proposal_id = ? AND adviser_id IN (' . crad_int_list(crad_user_adviser_ids()) . ')');
    $adviser->execute([(int) $application['proposal_id']]);
    $isApplicantSide = (int) $application['applicant_id'] === $userId || (int) $own->fetchColumn() > 0 || (int) $adviser->fetchColumn() > 0;
    $status = $application['status'];
    $application['can'] = [
        'edit' => $isApplicantSide && can('grants.apply') && in_array($status, ['Draft', 'For Compliance'], true),
        'upload' => ($isApplicantSide && can('grants.apply') && in_array($status, ['Draft', 'Submitted', 'For Compliance'], true))
            || (can('grants.manage') && !in_array($status, ['Approved', 'Not Approved', 'Withdrawn'], true)),
        'submit' => $isApplicantSide && can('grants.apply') && in_array($status, ['Draft', 'For Compliance'], true),
        'withdraw' => $isApplicantSide && can('grants.apply') && in_array($status, ['Draft', 'Submitted', 'Under Review', 'For Compliance'], true),
        'review' => can('grants.manage') && in_array($status, ['Submitted', 'Under Review'], true),
        'decide' => can('grants.decide') && in_array($status, ['Submitted', 'Under Review', 'For Compliance'], true),
    ];

    return $application;
}

function crad_funding_checklist(int $applicationId): array
{
    $statement = crad_db()->prepare(
        "SELECT rt.id, rt.name, rt.description, rt.is_required,
                (SELECT d.id FROM funding_application_documents d WHERE d.application_id = ? AND d.requirement_type_id = rt.id ORDER BY d.id DESC LIMIT 1) AS document_id,
                (SELECT COUNT(*) FROM funding_application_documents d WHERE d.application_id = ? AND d.requirement_type_id = rt.id) AS files
         FROM requirement_types rt WHERE rt.applies_to = 'Funding' AND rt.status = 'Active' ORDER BY rt.sort_order, rt.name"
    );
    $statement->execute([$applicationId, $applicationId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_funding_change_status(int $applicationId, string $to, ?string $remarks = null, array $extra = []): void
{
    $pdo = crad_db();
    $current = $pdo->prepare('SELECT fa.status, fa.proposal_id, fa.reference_no, fa.applicant_id, fo.title FROM funding_applications fa JOIN funding_opportunities fo ON fo.id = fa.opportunity_id WHERE fa.id = ?');
    $current->execute([$applicationId]);
    $row = $current->fetch(PDO::FETCH_ASSOC);
    $sets = ['status = ?'];
    $params = [$to];
    foreach ($extra as $column => $value) {
        $sets[] = "`$column` = ?";
        $params[] = $value;
    }
    $params[] = $applicationId;
    $pdo->prepare('UPDATE funding_applications SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    $actor = crad_actor();
    $pdo->prepare(
        'INSERT INTO funding_status_history (application_id, from_status, to_status, remarks, changed_by, changed_by_name) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$applicationId, $row['status'], $to, $remarks !== '' ? $remarks : null, $actor['id'], $actor['name']]);
    crad_audit('funding.status', 'grants', ($row['reference_no'] ?? '#' . $applicationId) . ': ' . $row['status'] . ' → ' . $to);

    // Funding application status notifications (PDF 4.2).
    $link = 'funding_application.php?id=' . $applicationId;
    $audience = array_merge([(int) $row['applicant_id']], crad_proposal_audience((int) $row['proposal_id'], ['group', 'adviser']));
    if ($to === 'Submitted') {
        $audience = array_merge($audience, crad_proposal_audience((int) $row['proposal_id'], ['office']));
    }
    crad_notify($audience, 'Funding', 'Funding application ' . strtolower($to),
        ($row['reference_no'] ?? 'Your application') . ' for "' . $row['title'] . '" is now ' . $to . ($remarks ? ': ' . crad_truncate($remarks, 140) : '.'), $link, 'grants');
}
