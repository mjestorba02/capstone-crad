<?php
/*
|--------------------------------------------------------------------------
| AI CAPABILITY 1 – AI-BASED DOCUMENT TRACKING (Module 1)
|--------------------------------------------------------------------------
| CRADRevised.pdf, Module 1 and section 6:
| - Analyze recorded proposal and document information to monitor status and progress
| - Identify potentially missing or incomplete requirements
| - Assist in monitoring revisions and document versions
| - Generate brief research progress summaries and status explanations
| - Flag possible delays based on recorded progress and deadlines
|
| The analysis only uses recorded data. It flags items for review; authorized
| CRAD personnel validate findings and make all official decisions.
*/

/**
 * Loads tracking context for many projects with a fixed number of queries.
 * @param array $proposals rows of research_proposal_submissions (id, status, dates, title, reference_no)
 * @return array proposal_id => context
 */
function crad_ai_tracking_context(array $proposals): array
{
    $pdo = crad_db();
    $contexts = [];
    foreach ($proposals as $proposal) {
        $contexts[(int) $proposal['id']] = [
            'proposal' => $proposal,
            'requirements' => ['Proposal' => [], 'Final' => []],
            'revisions' => [], 'reviews' => [], 'milestones' => [], 'defenses' => [],
            'has_adviser' => false, 'status_since' => null, 'last_upload' => null, 'uploads' => [],
        ];
    }
    if (!$contexts) {
        return [];
    }
    $ids = crad_int_list(array_keys($contexts));

    // Requirement checklist (active types + recorded status + whether a file exists).
    $types = $pdo->query(
        "SELECT id, name, applies_to, is_required FROM requirement_types WHERE status = 'Active' AND applies_to IN ('Proposal', 'Final') ORDER BY sort_order"
    )->fetchAll(PDO::FETCH_ASSOC);
    $recorded = [];
    foreach ($pdo->query("SELECT proposal_id, requirement_type_id, status FROM proposal_requirements WHERE proposal_id IN ($ids)") as $row) {
        $recorded[(int) $row['proposal_id']][(int) $row['requirement_type_id']] = $row['status'];
    }
    $files = [];
    foreach ($pdo->query(
        "SELECT proposal_id, requirement_type_id, MAX(version_no) AS versions, MAX(uploaded_at) AS last_at
         FROM proposal_documents WHERE proposal_id IN ($ids) GROUP BY proposal_id, requirement_type_id"
    ) as $row) {
        $files[(int) $row['proposal_id']][(int) $row['requirement_type_id']] = $row;
    }
    foreach ($contexts as $id => &$context) {
        foreach ($types as $type) {
            $state = $recorded[$id][(int) $type['id']] ?? null;
            $file = $files[$id][(int) $type['id']] ?? null;
            $status = in_array($state, ['Verified', 'Needs Revision', 'Waived'], true) ? $state : ($file ? 'Submitted' : 'Missing');
            $context['requirements'][$type['applies_to']][] = [
                'name' => $type['name'],
                'required' => (int) $type['is_required'] === 1,
                'status' => $status,
                'versions' => $file ? (int) $file['versions'] : 0,
            ];
        }
    }
    unset($context);

    foreach ($pdo->query("SELECT proposal_id, uploaded_at FROM proposal_documents WHERE proposal_id IN ($ids) ORDER BY uploaded_at") as $row) {
        $contexts[(int) $row['proposal_id']]['uploads'][] = $row['uploaded_at'];
        $contexts[(int) $row['proposal_id']]['last_upload'] = $row['uploaded_at'];
    }
    foreach ($pdo->query("SELECT id, proposal_id, source, title, status, deadline, requested_at, submitted_at FROM proposal_revisions WHERE proposal_id IN ($ids) AND status <> 'Cancelled'") as $row) {
        $contexts[(int) $row['proposal_id']]['revisions'][] = $row;
    }
    foreach ($pdo->query("SELECT proposal_id, status, due_date, recommendation, completed_at FROM proposal_reviews WHERE proposal_id IN ($ids) AND status <> 'Cancelled'") as $row) {
        $contexts[(int) $row['proposal_id']]['reviews'][] = $row;
    }
    foreach ($pdo->query("SELECT proposal_id, milestone_key, label, due_date, completed_at FROM research_milestones WHERE proposal_id IN ($ids) ORDER BY sort_order") as $row) {
        $contexts[(int) $row['proposal_id']]['milestones'][] = $row;
    }
    foreach ($pdo->query("SELECT proposal_id FROM research_proposal_advisers WHERE proposal_id IN ($ids)") as $row) {
        $contexts[(int) $row['proposal_id']]['has_adviser'] = true;
    }
    foreach ($pdo->query(
        "SELECT h.proposal_id, MAX(h.changed_at) AS since FROM proposal_status_history h
         JOIN research_proposal_submissions p ON p.id = h.proposal_id AND p.status = h.to_status
         WHERE h.proposal_id IN ($ids) GROUP BY h.proposal_id"
    ) as $row) {
        $contexts[(int) $row['proposal_id']]['status_since'] = $row['since'];
    }
    foreach ($pdo->query(
        "SELECT ds.id, ds.proposal_id, ds.defense_type, ds.status, ds.defense_date, r.outcome
         FROM defense_schedules ds LEFT JOIN defense_results r ON r.defense_id = ds.id WHERE ds.proposal_id IN ($ids)"
    ) as $row) {
        $contexts[(int) $row['proposal_id']]['defenses'][] = $row;
    }
    foreach ($pdo->query(
        "SELECT proposal_id, defense_type, status FROM defense_requests WHERE proposal_id IN ($ids) AND status NOT IN ('Cancelled', 'Returned')"
    ) as $row) {
        $contexts[(int) $row['proposal_id']]['defense_requests'][] = $row;
    }

    return $contexts;
}

/** Analyzes one project's tracking context. */
function crad_ai_analyze(array $context): array
{
    $p = $context['proposal'];
    $id = (int) $p['id'];
    $status = (string) $p['status'];
    $today = date('Y-m-d');
    $reviewDays = max(1, crad_setting_int('review_days', 14));
    $remindDays = max(1, crad_setting_int('reminder_days_before', 3));
    $url = 'research_project.php?id=' . $id;
    $flags = [];
    $add = static function (string $level, string $code, string $title, string $detail, string $tab = 'overview', string $action = 'Open') use (&$flags, $url) {
        $flags[] = ['level' => $level, 'code' => $code, 'title' => $title, 'detail' => $detail, 'url' => $url . '&tab=' . $tab, 'action' => $action];
    };

    if ($status === 'Completed') {
        return [
            'progress' => 100, 'risk' => 'Completed', 'risk_tone' => 'good', 'flags' => [], 'missing' => [],
            'summary' => ($p['reference_no'] ?? '') . ' was completed' . (!empty($p['completed_at']) ? ' on ' . crad_date($p['completed_at']) : '') . '. All tracking items are closed.',
            'next_steps' => [],
        ];
    }

    // Requirements of the stage that applies now.
    $stage = in_array($status, ['Approved'], true) ? 'Final' : 'Proposal';
    $requirements = $context['requirements'][$stage] ?? [];
    $required = array_filter($requirements, static fn($r) => $r['required']);
    $complete = array_filter($required, static fn($r) => in_array($r['status'], ['Submitted', 'Verified', 'Waived'], true));
    $verified = array_filter($required, static fn($r) => in_array($r['status'], ['Verified', 'Waived'], true));
    $missing = array_values(array_map(static fn($r) => $r['name'], array_filter($required, static fn($r) => $r['status'] === 'Missing')));
    $returned = array_values(array_map(static fn($r) => $r['name'], array_filter($requirements, static fn($r) => $r['status'] === 'Needs Revision')));
    $unverified = array_values(array_map(static fn($r) => $r['name'], array_filter($required, static fn($r) => $r['status'] === 'Submitted')));

    // Milestones.
    $milestones = $context['milestones'];
    $done = array_filter($milestones, static fn($m) => !empty($m['completed_at']));
    $overdueMilestones = array_filter($milestones, static fn($m) => empty($m['completed_at']) && $m['due_date'] && $m['due_date'] < $today);
    $nextMilestone = null;
    foreach ($milestones as $milestone) {
        if (empty($milestone['completed_at'])) {
            $nextMilestone = $milestone;
            break;
        }
    }

    if ($missing) {
        $finalSoon = $stage === 'Final' && $nextMilestone && $nextMilestone['due_date']
            && crad_days_between($today, $nextMilestone['due_date']) <= 30;
        $level = $status === 'Draft' ? 'info' : (($stage === 'Proposal' || $finalSoon) ? 'warning' : 'info');
        $add($level, 'missing', count($missing) . ' required ' . strtolower($stage) . ' document(s) missing',
            'Not yet uploaded: ' . implode(', ', $missing) . '.', 'requirements', 'Open checklist');
    }
    if ($returned) {
        $add('warning', 'returned', 'Requirement(s) returned for revision', implode(', ', $returned) . ' must be corrected and uploaded again.', 'requirements', 'Open checklist');
    }
    if ($unverified && !in_array($status, ['Draft'], true)) {
        $add('info', 'unverified', count($unverified) . ' submitted document(s) awaiting CRAD verification', implode(', ', $unverified) . '.', 'requirements', 'Verify');
    }

    // Revisions and document versions.
    $openRevisions = 0;
    foreach ($context['revisions'] as $revision) {
        $newUpload = false;
        foreach ($context['uploads'] as $uploadedAt) {
            if ($uploadedAt > $revision['requested_at']) {
                $newUpload = true;
                break;
            }
        }
        if ($revision['status'] === 'Open') {
            $openRevisions++;
            if ($revision['deadline'] && $revision['deadline'] < $today) {
                $add('critical', 'revision_overdue', 'Revision overdue by ' . abs(crad_days_between($today, $revision['deadline'])) . ' day(s)',
                    '"' . $revision['title'] . '" was due ' . crad_date($revision['deadline']) . ($newUpload ? '. A new document version was uploaded but the revision is not yet submitted.' : ' and no new document version has been uploaded.'),
                    'revisions', 'Open revisions');
            } elseif ($revision['deadline'] && crad_days_between($today, $revision['deadline']) <= $remindDays) {
                $add('warning', 'revision_due', 'Revision due ' . crad_relative_days($revision['deadline']), '"' . $revision['title'] . '" is due ' . crad_date($revision['deadline']) . '.', 'revisions', 'Open revisions');
            } elseif (!$newUpload) {
                $add('info', 'revision_no_version', 'No new document version since the revision request',
                    '"' . $revision['title'] . '" was requested ' . crad_date($revision['requested_at']) . '. Upload the revised document as a new version.', 'documents', 'Upload');
            }
        } elseif ($revision['status'] === 'Submitted') {
            $waiting = crad_days_between($revision['submitted_at']) ?? 0;
            if (!$newUpload) {
                $add('warning', 'revision_without_version', 'Revision submitted without a new document version',
                    '"' . $revision['title'] . '" was marked submitted, but no document was uploaded after the request. Check before accepting.', 'revisions', 'Check revision');
            }
            if ($waiting > $reviewDays) {
                $add('warning', 'revision_waiting', 'Submitted revision waiting ' . $waiting . ' days for acceptance',
                    '"' . $revision['title'] . '" was submitted ' . crad_date($revision['submitted_at']) . '.', 'revisions', 'Review revision');
            }
        }
    }

    // Time in the current status.
    $since = $context['status_since'] ?: ($p['submitted_at'] ?? null);
    $daysInStatus = $since ? (crad_days_between($since) ?? 0) : 0;
    if (in_array($status, ['Submitted', 'Under Review', 'Resubmitted'], true) && $daysInStatus > $reviewDays) {
        $add('warning', 'review_delay', 'Waiting ' . $daysInStatus . ' days in "' . $status . '"',
            'The review target is ' . $reviewDays . ' days. A review decision may be delayed.', 'reviews', 'Open reviews');
    }
    if ($status === 'Draft' && $daysInStatus > 14) {
        $add('info', 'draft_idle', 'Draft not submitted for ' . $daysInStatus . ' days', 'The group has not submitted this proposal yet.', 'overview');
    }

    // Reviews.
    $activeReviews = array_filter($context['reviews'], static fn($r) => in_array($r['status'], ['Pending', 'In Progress'], true));
    $completedReviews = array_filter($context['reviews'], static fn($r) => $r['status'] === 'Completed');
    if (in_array($status, ['Submitted', 'Resubmitted'], true) && !$activeReviews && $daysInStatus >= 2) {
        $add('info', 'no_reviewer', 'No reviewer assigned yet', 'Assign reviewers so the review can start.', 'reviews', 'Assign reviewers');
    }
    foreach ($activeReviews as $review) {
        if ($review['due_date'] && $review['due_date'] < $today) {
            $add('warning', 'review_overdue', 'A review is overdue', 'A reviewer\'s evaluation was due ' . crad_date($review['due_date']) . '.', 'reviews', 'Open reviews');
            break;
        }
    }
    if ($completedReviews && !$activeReviews && in_array($status, ['Under Review', 'Resubmitted'], true)) {
        $recommendations = array_count_values(array_filter(array_map(static fn($r) => $r['recommendation'], $completedReviews)));
        arsort($recommendations);
        $add('info', 'decision_pending', 'All reviews completed – decision pending',
            'Reviewer recommendations: ' . ($recommendations ? implode(', ', array_map(static fn($k, $v) => $v . ' × ' . $k, array_keys($recommendations), $recommendations)) : 'none recorded') . '. An authorized decision is needed.', 'reviews', 'Record decision');
    }

    // Adviser.
    if (!$context['has_adviser'] && in_array($status, ['Submitted', 'Under Review', 'Resubmitted', 'Approved'], true)) {
        $add('warning', 'no_adviser', 'No adviser assigned', 'Use the AI adviser recommendation in Module 2 to assign an adviser.', 'overview', 'Assign adviser');
    }

    // Milestones and deadlines.
    foreach ($overdueMilestones as $milestone) {
        $add('critical', 'milestone_overdue', 'Milestone overdue: ' . $milestone['label'],
            'Due ' . crad_date($milestone['due_date']) . ' (' . crad_relative_days($milestone['due_date']) . ') and not yet completed.', 'milestones', 'Open milestones');
    }
    if ($nextMilestone && $nextMilestone['due_date'] && $nextMilestone['due_date'] >= $today && crad_days_between($today, $nextMilestone['due_date']) <= 14) {
        $add('info', 'milestone_soon', 'Next milestone ' . crad_relative_days($nextMilestone['due_date']) . ': ' . $nextMilestone['label'],
            'Due ' . crad_date($nextMilestone['due_date']) . '.', 'milestones', 'Open milestones');
    }

    // Defense follow-up.
    foreach ($context['defenses'] as $defense) {
        if ($defense['status'] === 'Completed' && !$defense['outcome']) {
            $add('warning', 'defense_no_result', ucfirst($defense['defense_type']) . ' defense completed without a recorded result',
                'Record the outcome and panel comments so revisions can be tracked.', 'overview', 'Open defense');
        }
    }
    $proposalDefenseDone = false;
    foreach ($milestones as $milestone) {
        if ($milestone['milestone_key'] === 'proposal_defense' && !empty($milestone['completed_at'])) {
            $proposalDefenseDone = true;
        }
    }
    $hasDefenseActivity = !empty($context['defense_requests']) || array_filter($context['defenses'], static fn($d) => $d['defense_type'] === 'Proposal');
    if ($status === 'Approved' && !$proposalDefenseDone && !$hasDefenseActivity) {
        $add('info', 'request_defense', 'Ready to request the proposal defense', 'The proposal is approved but no proposal defense was requested or scheduled yet.', 'overview', 'Request defense');
    }

    // Progress estimate: milestones (70%) + current-stage requirement completion (30%).
    $milestoneShare = $milestones ? count($done) / count($milestones) : 0;
    $requirementShare = $required ? count($complete) / count($required) : 1;
    $progress = (int) round($milestoneShare * 70 + $requirementShare * 30);
    if ($status === 'Draft') {
        $progress = min($progress, 10);
    }

    $levels = array_column($flags, 'level');
    $delayCodes = ['revision_overdue', 'milestone_overdue'];
    $hasDelay = (bool) array_filter($flags, static fn($f) => in_array($f['code'], $delayCodes, true));
    $risk = $hasDelay ? 'Delayed' : (in_array('warning', $levels, true) ? 'At risk' : 'On track');
    $riskTone = ['Delayed' => 'bad', 'At risk' => 'warn', 'On track' => 'good'][$risk];

    // Brief progress summary (natural language, from recorded data only).
    $sentences = [];
    $sentences[] = trim(($p['reference_no'] ?? 'This project') . ' is "' . $status . '"' . ($since && $status !== 'Draft' ? ' for ' . $daysInStatus . ' day(s)' : '') . '.');
    if ($required) {
        $sentences[] = count($complete) . ' of ' . count($required) . ' required ' . strtolower($stage) . ' documents are submitted'
            . ' (' . count($verified) . ' verified)' . ($missing ? '; missing: ' . implode(', ', $missing) : '') . '.';
    }
    if ($openRevisions) {
        $sentences[] = $openRevisions . ' revision request(s) still open.';
    }
    if ($activeReviews) {
        $sentences[] = count($activeReviews) . ' review(s) in progress' . ($completedReviews ? ', ' . count($completedReviews) . ' completed' : '') . '.';
    }
    if ($nextMilestone) {
        $sentences[] = 'Next milestone: ' . $nextMilestone['label'] . ($nextMilestone['due_date'] ? ' (due ' . crad_date($nextMilestone['due_date']) . ', ' . crad_relative_days($nextMilestone['due_date']) . ')' : ' (no deadline set)') . '.';
    }
    $sentences[] = 'Assessment: ' . strtolower($risk) . ($flags ? ' – ' . count($flags) . ' item(s) flagged for review.' : '.');

    // Next steps for the group.
    $steps = [];
    if ($status === 'Draft') {
        $steps[] = $missing ? 'Upload the missing required documents, then submit the proposal.' : 'Review the details and submit the proposal.';
    } elseif ($status === 'For Revision') {
        $steps[] = 'Upload the revised documents as new versions and submit each open revision request.';
    } elseif (in_array($status, ['Submitted', 'Under Review', 'Resubmitted'], true)) {
        $steps[] = 'Wait for the review; respond to clarification requests in the Feedback tab.';
    } elseif ($status === 'Approved') {
        $steps[] = $proposalDefenseDone ? 'Complete the final requirements and request the final defense.' : 'Request the proposal defense in Module 6.';
    }

    usort($flags, static fn($a, $b) => (['critical' => 0, 'warning' => 1, 'info' => 2][$a['level']] ?? 3) <=> (['critical' => 0, 'warning' => 1, 'info' => 2][$b['level']] ?? 3));

    return [
        'progress' => $progress,
        'risk' => $risk,
        'risk_tone' => $riskTone,
        'flags' => $flags,
        'missing' => array_merge($missing, $returned),
        'stage' => $stage,
        'days_in_status' => $daysInStatus,
        'summary' => implode(' ', $sentences),
        'next_steps' => $steps,
    ];
}

/** Tracking analysis for a list of projects: proposal_id => analysis. */
function crad_ai_track_many(array $proposals): array
{
    $results = [];
    foreach (crad_ai_tracking_context($proposals) as $id => $context) {
        $results[$id] = crad_ai_analyze($context);
    }

    return $results;
}
