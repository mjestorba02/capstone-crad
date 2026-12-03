<?php
/*
| MODULE 1 – Research project record and workflow
| Overview, documents & versions, requirement checklist, reviews & decisions,
| feedback, revisions, milestones and history (CRADRevised.pdf 1.1 – 1.6),
| with the AI-Based Document Tracking panel.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/ai_tracking.php';
require_once 'includes/repository.php';

$id = crad_get_int('id') ?: crad_post_int('proposal_id');
$project = crad_proposal_access($id);
if (!$project) {
    crad_forbidden('This research record does not exist or is not available to your account.', 'Research record not available');
}
$can = $project['can'];
$rel = $project['rel'];
$back = 'research_project.php?id=' . $id;
$user = crad_current_user();
$userId = (int) $user['id'];
$reviewDays = crad_setting_int('review_days', 14);
$revisionDays = crad_setting_int('revision_days', 14);

/* =========================================================
   ACTIONS
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnTab = preg_match('/^[a-z]+$/', (string) ($_POST['return_tab'] ?? '')) ? $_POST['return_tab'] : 'overview';
    $redirect = $back . '&tab=' . $returnTab;
    crad_require_post_token($redirect);
    $action = (string) ($_POST['form_action'] ?? '');
    $deny = static function () use ($redirect) {
        crad_flash('error', 'Your account is not allowed to do that on this research record.');
        crad_redirect($redirect);
    };

    switch ($action) {
        case 'update_details':
            if (!$can['edit']) $deny();
            $programs = crad_programs();
            $terms = crad_terms();
            $title = crad_post_str('project_title', 255);
            $category = crad_post_str('category', 100);
            $programId = crad_post_int('program_id');
            $termId = crad_post_int('academic_term_id');
            $abstract = crad_post_str('abstract', 10000);
            $objectives = crad_post_str('objectives', 5000);
            $keywords = crad_post_str('keywords', 500);
            if ($title === '' || $abstract === '' || $objectives === '' || !in_array($category, crad_categories(), true)
                || !isset($programs[$programId]) || !isset($terms[$termId])) {
                crad_flash('error', 'Fill in the title, category, program, term, abstract and objectives.');
                crad_redirect($redirect);
            }
            $pdo->prepare(
                'UPDATE research_proposal_submissions SET project_title = ?, category = ?, program_id = ?, department_id = ?,
                    academic_term_id = ?, abstract = ?, objectives = ?, keywords = ?, last_activity_at = NOW() WHERE id = ?'
            )->execute([$title, $category, $programId, $programs[$programId]['department_id'], $termId, $abstract, $objectives, $keywords ?: null, $id]);
            if ((int) $project['academic_term_id'] !== $termId) {
                $reset = $pdo->prepare('UPDATE research_milestones SET due_date = ? WHERE proposal_id = ? AND milestone_key = ? AND completed_at IS NULL');
                foreach (array_keys(crad_milestone_definitions()) as $key) {
                    $reset->execute([crad_milestone_deadline($termId, $key), $id, $key]);
                }
            }
            crad_record_history($id, $project['status'], $project['status'], 'Research details updated');
            crad_flash('success', 'Research details saved.');
            break;

        case 'save_members':
            if (!$can['members']) $deny();
            $members = [];
            foreach ((array) ($_POST['members'] ?? []) as $member) {
                if (is_array($member) && trim((string) ($member['name'] ?? '')) !== '') {
                    $members[] = $member;
                }
            }
            if (!$members) {
                crad_flash('error', 'A research group needs at least one member.');
                crad_redirect($redirect);
            }
            crad_save_members($id, $members);
            $leader = $pdo->prepare("SELECT member_name FROM research_group_members WHERE proposal_id = ? AND member_role = 'Leader' LIMIT 1");
            $leader->execute([$id]);
            $pdo->prepare('UPDATE research_proposal_submissions SET principal_investigator = ?, last_activity_at = NOW() WHERE id = ?')
                ->execute([$leader->fetchColumn() ?: $members[0]['name'], $id]);
            crad_record_history($id, $project['status'], $project['status'], 'Research group members updated');
            crad_flash('success', 'Research group members saved.');
            break;

        case 'submit_proposal':
            if (!$can['submit']) $deny();
            $problems = crad_submission_problems($project);
            if ($problems) {
                crad_flash('error', 'The proposal cannot be submitted yet: ' . implode(' ', $problems));
                crad_redirect($redirect);
            }
            [$ok, $error] = crad_change_status($id, 'Submitted', 'Proposal submitted', crad_post_str('remarks', 1000) ?: null);
            if ($ok) {
                $reference = $pdo->prepare('SELECT reference_no FROM research_proposal_submissions WHERE id = ?');
                $reference->execute([$id]);
                crad_flash('success', 'Proposal submitted. Reference number: ' . $reference->fetchColumn() . '. You will be notified about the review.');
            } else {
                crad_flash('error', $error);
            }
            break;

        case 'upload_document':
            if (!$can['upload']) $deny();
            $requirementId = crad_post_int('requirement_type_id');
            $docTitle = crad_post_str('doc_title', 200);
            $notes = crad_post_str('change_notes', 500);
            $revisionId = crad_post_int('revision_id');
            $requirement = null;
            if ($requirementId > 0) {
                $find = $pdo->prepare("SELECT * FROM requirement_types WHERE id = ? AND applies_to IN ('Proposal', 'Final') AND status = 'Active'");
                $find->execute([$requirementId]);
                $requirement = $find->fetch(PDO::FETCH_ASSOC);
                if (!$requirement) {
                    crad_flash('error', 'Choose a valid requirement.');
                    crad_redirect($redirect);
                }
                $docTitle = $requirement['name'];
            } elseif ($docTitle === '') {
                crad_flash('error', 'Enter a title for the supporting document.');
                crad_redirect($redirect);
            }
            if ($revisionId > 0) {
                $checkRevision = $pdo->prepare("SELECT id FROM proposal_revisions WHERE id = ? AND proposal_id = ? AND status = 'Open'");
                $checkRevision->execute([$revisionId, $id]);
                $revisionId = (int) $checkRevision->fetchColumn();
            }
            $stored = crad_store_upload($_FILES['document'] ?? null, 'research_documents', 'research');
            if (!$stored['ok']) {
                crad_flash('error', $stored['error']);
                crad_redirect($redirect);
            }
            $next = $pdo->prepare(
                'SELECT COALESCE(MAX(version_no), 0) + 1 FROM proposal_documents
                 WHERE proposal_id = ? AND ((requirement_type_id IS NULL AND ? IS NULL AND title = ?) OR requirement_type_id = ?)'
            );
            $next->execute([$id, $requirement ? 1 : null, $docTitle, $requirement['id'] ?? 0]);
            $version = (int) $next->fetchColumn();
            $pdo->prepare(
                'INSERT INTO proposal_documents (proposal_id, requirement_type_id, title, version_no, original_filename, stored_filename, file_size, mime_type, change_notes, revision_id, uploaded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$id, $requirement['id'] ?? null, $docTitle, $version, $stored['original'], $stored['stored'], $stored['size'], $stored['mime'], $notes ?: null, $revisionId ?: null, $userId]);
            if ($requirement) {
                $pdo->prepare(
                    "INSERT INTO proposal_requirements (proposal_id, requirement_type_id, status) VALUES (?, ?, 'Submitted')
                     ON DUPLICATE KEY UPDATE status = IF(status = 'Waived', 'Waived', 'Submitted'), verified_by = NULL, verified_at = NULL"
                )->execute([$id, $requirement['id']]);
            }
            crad_touch_proposal($id);
            crad_sync_milestones($id);
            if ($project['status'] !== 'Draft') {
                crad_notify(
                    crad_proposal_audience($id, $rel['group'] ? ['adviser', 'office', 'reviewers'] : ['group', 'adviser']),
                    'Document', 'New document version: ' . $docTitle,
                    '"' . $project['project_title'] . '" – ' . $docTitle . ' version ' . $version . ' was uploaded by ' . $user['full_name'] . '.',
                    $back . '&tab=documents', 'proposals'
                );
            }
            crad_audit('document.upload', 'proposals', 'Project #' . $id . ': ' . $docTitle . ' v' . $version);
            crad_flash('success', $docTitle . ' uploaded as version ' . $version . '.');
            break;

        case 'verify_requirement':
            if (!$can['verify']) $deny();
            $requirementId = crad_post_int('requirement_type_id');
            $decision = crad_post_str('decision', 30);
            $remarks = crad_post_str('remarks', 500);
            if (!in_array($decision, ['Verified', 'Needs Revision', 'Waived', 'Reset'], true) || $requirementId < 1) {
                crad_flash('error', 'Choose a valid verification result.');
                crad_redirect($redirect);
            }
            if ($decision === 'Needs Revision' && $remarks === '') {
                crad_flash('error', 'Explain what must be corrected.');
                crad_redirect($redirect);
            }
            $type = $pdo->prepare('SELECT name FROM requirement_types WHERE id = ?');
            $type->execute([$requirementId]);
            $requirementName = $type->fetchColumn();
            if (!$requirementName) {
                crad_flash('error', 'Requirement not found.');
                crad_redirect($redirect);
            }
            if ($decision === 'Reset') {
                $pdo->prepare('DELETE FROM proposal_requirements WHERE proposal_id = ? AND requirement_type_id = ?')->execute([$id, $requirementId]);
            } else {
                $pdo->prepare(
                    'INSERT INTO proposal_requirements (proposal_id, requirement_type_id, status, remarks, verified_by, verified_at)
                     VALUES (?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), verified_by = VALUES(verified_by), verified_at = NOW()'
                )->execute([$id, $requirementId, $decision, $remarks ?: null, $userId]);
            }
            crad_touch_proposal($id);
            if ($decision === 'Needs Revision') {
                crad_notify(crad_proposal_audience($id, ['group']), 'Requirement', 'Requirement needs revision: ' . $requirementName,
                    '"' . $project['project_title'] . '" – ' . $requirementName . ': ' . $remarks, $back . '&tab=requirements', 'proposals');
            }
            crad_audit('requirement.verify', 'proposals', 'Project #' . $id . ': ' . $requirementName . ' → ' . $decision);
            crad_flash('success', $requirementName . ': ' . ($decision === 'Reset' ? 'verification cleared' : strtolower($decision)) . '.');
            break;

        case 'assign_reviewer':
            if (!$can['decide']) $deny();
            $reviewerId = crad_post_int('reviewer_id');
            $dueDate = crad_clean_date($_POST['due_date'] ?? '') ?? date('Y-m-d', strtotime("+$reviewDays days"));
            $reviewer = $pdo->prepare("SELECT id, full_name FROM users WHERE id = ? AND status = 'Active' AND role IN ('Coordinator', 'Academic Staff', 'Panelist', 'Admin', 'Super Admin')");
            $reviewer->execute([$reviewerId]);
            $reviewerRow = $reviewer->fetch(PDO::FETCH_ASSOC);
            if (!$reviewerRow) {
                crad_flash('error', 'Choose an active reviewer (Coordinator, Academic Staff or Panelist).');
                crad_redirect($redirect);
            }
            $isMember = $pdo->prepare('SELECT COUNT(*) FROM research_group_members WHERE proposal_id = ? AND user_id = ?');
            $isMember->execute([$id, $reviewerId]);
            if ((int) $isMember->fetchColumn() > 0 || (int) $project['user_id'] === $reviewerId) {
                crad_flash('error', 'A member of the research group cannot review the group\'s own proposal.');
                crad_redirect($redirect);
            }
            $pdo->prepare(
                "INSERT INTO proposal_reviews (proposal_id, reviewer_id, assigned_by, due_date, status) VALUES (?, ?, ?, ?, 'Pending')
                 ON DUPLICATE KEY UPDATE status = IF(status = 'Cancelled', 'Pending', status), due_date = VALUES(due_date), assigned_by = VALUES(assigned_by), assigned_at = NOW()"
            )->execute([$id, $reviewerId, $userId, $dueDate]);
            crad_record_history($id, $project['status'], $project['status'], 'Reviewer assigned', $reviewerRow['full_name'] . ' – due ' . date('M j, Y', strtotime($dueDate)));
            crad_notify([$reviewerId], 'Review', 'Review assignment: ' . crad_truncate($project['project_title'], 70),
                'You were assigned to review "' . $project['project_title'] . '". Due ' . date('M j, Y', strtotime($dueDate)) . '.', $back . '&tab=reviews', 'proposals');
            if (in_array($project['status'], ['Submitted', 'Resubmitted'], true)) {
                crad_change_status($id, 'Under Review', 'Review started');
            }
            crad_flash('success', $reviewerRow['full_name'] . ' was assigned as reviewer.');
            break;

        case 'cancel_review':
            if (!$can['decide']) $deny();
            $pdo->prepare("UPDATE proposal_reviews SET status = 'Cancelled' WHERE id = ? AND proposal_id = ? AND status <> 'Completed'")
                ->execute([crad_post_int('review_id'), $id]);
            crad_record_history($id, $project['status'], $project['status'], 'Review assignment cancelled');
            crad_flash('success', 'Review assignment cancelled.');
            break;

        case 'save_review':
            $review = $pdo->prepare("SELECT * FROM proposal_reviews WHERE id = ? AND proposal_id = ? AND reviewer_id = ? AND status IN ('Pending', 'In Progress')");
            $review->execute([crad_post_int('review_id'), $id, $userId]);
            $reviewRow = $review->fetch(PDO::FETCH_ASSOC);
            if (!$reviewRow || !can('research.review')) $deny();
            $complete = ($_POST['complete'] ?? '') === '1';
            $recommendation = crad_post_str('recommendation', 20);
            $summary = crad_post_str('summary', 5000);
            $visibility = crad_post_str('visibility', 10) === 'Internal' ? 'Internal' : 'Group';
            if ($complete && (!in_array($recommendation, ['Approve', 'Revise', 'Clarify'], true) || $summary === '')) {
                crad_flash('error', 'Choose a recommendation and write the review summary to complete the review.');
                crad_redirect($redirect);
            }
            $pdo->prepare(
                'UPDATE proposal_reviews SET status = ?, recommendation = ?, summary = ?, completed_at = ? WHERE id = ?'
            )->execute([
                $complete ? 'Completed' : 'In Progress',
                in_array($recommendation, ['Approve', 'Revise', 'Clarify'], true) ? $recommendation : null,
                $summary ?: null, $complete ? date('Y-m-d H:i:s') : null, $reviewRow['id'],
            ]);
            if ($complete) {
                $type = $recommendation === 'Clarify' ? 'Clarification Request' : 'Recommendation';
                $pdo->prepare(
                    'INSERT INTO proposal_comments (proposal_id, review_id, author_id, author_name, author_role, comment_type, visibility, body)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$id, $reviewRow['id'], $userId, $user['full_name'], $user['role'], $type, $visibility, 'Recommendation: ' . $recommendation . "\n\n" . $summary]);
                crad_record_history($id, $project['status'], $project['status'], 'Review completed', $user['full_name'] . ' recommended: ' . $recommendation);
                crad_notify(crad_proposal_audience($id, ['office', 'adviser']), 'Review', 'Review completed',
                    $user['full_name'] . ' completed the review of "' . $project['project_title'] . '" (recommendation: ' . $recommendation . ').', $back . '&tab=reviews', 'proposals');
                if ($visibility === 'Group') {
                    crad_notify(crad_proposal_audience($id, ['group']), $recommendation === 'Clarify' ? 'Review' : 'Review',
                        $recommendation === 'Clarify' ? 'Clarification requested' : 'New reviewer feedback',
                        'A reviewer left feedback on "' . $project['project_title'] . '".', $back . '&tab=feedback', 'proposals');
                }
            }
            crad_touch_proposal($id);
            crad_flash('success', $complete ? 'Review completed and recorded.' : 'Review progress saved.');
            break;

        case 'add_comment':
            $canComment = $can['review'] || $can['decide'] || $can['manage'] || ($rel['group'] && $can['respond']);
            if (!$canComment) $deny();
            $body = crad_post_str('body', 5000);
            if ($body === '') {
                crad_flash('error', 'Write a comment first.');
                crad_redirect($redirect);
            }
            if ($rel['group']) {
                $type = crad_post_str('comment_type', 30) === 'Response' ? 'Response' : 'Comment';
                $visibility = 'Group';
            } else {
                $type = in_array(crad_post_str('comment_type', 30), ['Comment', 'Recommendation', 'Clarification Request'], true) ? crad_post_str('comment_type', 30) : 'Comment';
                $visibility = crad_post_str('visibility', 10) === 'Internal' ? 'Internal' : 'Group';
            }
            $pdo->prepare(
                'INSERT INTO proposal_comments (proposal_id, author_id, author_name, author_role, comment_type, visibility, body) VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$id, $userId, $user['full_name'], $user['role'], $type, $visibility, $body]);
            crad_touch_proposal($id);
            $audience = $rel['group']
                ? crad_proposal_audience($id, ['adviser', 'reviewers', 'office'])
                : ($visibility === 'Group' ? crad_proposal_audience($id, ['group', 'adviser', 'reviewers']) : crad_proposal_audience($id, ['adviser', 'reviewers', 'office']));
            crad_notify($audience, 'Review', $type . ' on "' . crad_truncate($project['project_title'], 60) . '"',
                $user['full_name'] . ': ' . crad_truncate($body, 160), $back . '&tab=feedback', 'proposals');
            crad_flash('success', $type . ' posted.');
            break;

        case 'decision':
            if (!$can['decide']) $deny();
            $decision = crad_post_str('decision', 20);
            $remarks = crad_post_str('remarks', 5000);
            if ($decision === 'start_review') {
                [$ok, $error] = crad_change_status($id, 'Under Review', 'Review started', $remarks ?: null);
            } elseif ($decision === 'approve') {
                $problems = crad_approval_problems($id);
                if ($problems) {
                    crad_flash('error', 'Approval is blocked: ' . implode(' ', $problems));
                    crad_redirect($redirect);
                }
                [$ok, $error] = crad_change_status($id, 'Approved', 'Proposal approved', $remarks ?: null);
            } elseif ($decision === 'return') {
                $deadline = crad_clean_date($_POST['deadline'] ?? '');
                $title = crad_post_str('revision_title', 200) ?: 'Revise and resubmit the proposal';
                if ($remarks === '' || !$deadline || $deadline < date('Y-m-d')) {
                    crad_flash('error', 'Write the revision instructions and set a deadline that is today or later.');
                    crad_redirect($redirect);
                }
                if (!in_array('For Revision', crad_status_transitions()[$project['status']] ?? [], true)) {
                    crad_flash('error', 'A "' . $project['status'] . '" project cannot be returned for revision.');
                    crad_redirect($redirect);
                }
                $pdo->beginTransaction();
                $revisionId = crad_create_revision($id, 'Review', null, $title, $remarks, $deadline, false);
                [$ok, $error] = crad_change_status($id, 'For Revision', 'Returned for revision', $title . ' – due ' . date('M j, Y', strtotime($deadline)) . "\n" . $remarks);
                $ok ? $pdo->commit() : $pdo->rollBack();
            } elseif ($decision === 'complete') {
                $completionDate = crad_clean_date($_POST['completion_date'] ?? '') ?? date('Y-m-d');
                [$ok, $error] = crad_register_completion($id, $completionDate, crad_post_str('access_level', 20));
            } else {
                $ok = false;
                $error = 'Unknown decision.';
            }
            crad_flash($ok ? 'success' : 'error', $ok ? 'Decision recorded.' : $error);
            break;

        case 'request_revision':
            if (!$can['decide']) $deny();
            $deadline = crad_clean_date($_POST['deadline'] ?? '');
            $title = crad_post_str('revision_title', 200);
            $instructions = crad_post_str('instructions', 5000);
            if ($title === '' || $instructions === '' || !$deadline) {
                crad_flash('error', 'Enter the revision title, instructions and deadline.');
                crad_redirect($redirect);
            }
            crad_create_revision($id, 'Review', null, $title, $instructions, $deadline);
            crad_record_history($id, $project['status'], $project['status'], 'Revision requested', $title . ' – due ' . date('M j, Y', strtotime($deadline)));
            crad_flash('success', 'Revision request sent to the research group.');
            break;

        case 'submit_revision':
            if (!$can['respond']) $deny();
            $revision = $pdo->prepare("SELECT * FROM proposal_revisions WHERE id = ? AND proposal_id = ? AND status = 'Open'");
            $revision->execute([crad_post_int('revision_id'), $id]);
            $revisionRow = $revision->fetch(PDO::FETCH_ASSOC);
            $response = crad_post_str('response_notes', 5000);
            if (!$revisionRow || $response === '') {
                crad_flash('error', 'Describe the changes you made for this revision.');
                crad_redirect($redirect);
            }
            if (!empty($_FILES['document']) && ($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $requirementId = crad_post_int('requirement_type_id');
                $find = $pdo->prepare("SELECT * FROM requirement_types WHERE id = ? AND applies_to IN ('Proposal', 'Final')");
                $find->execute([$requirementId]);
                $requirement = $find->fetch(PDO::FETCH_ASSOC);
                $docTitle = $requirement['name'] ?? ('Revision: ' . $revisionRow['title']);
                $stored = crad_store_upload($_FILES['document'], 'research_documents', 'research');
                if (!$stored['ok']) {
                    crad_flash('error', $stored['error']);
                    crad_redirect($redirect);
                }
                $next = $pdo->prepare(
                    'SELECT COALESCE(MAX(version_no), 0) + 1 FROM proposal_documents
                     WHERE proposal_id = ? AND ((requirement_type_id IS NULL AND ? IS NULL AND title = ?) OR requirement_type_id = ?)'
                );
                $next->execute([$id, $requirement ? 1 : null, $docTitle, $requirement['id'] ?? 0]);
                $version = (int) $next->fetchColumn();
                $pdo->prepare(
                    'INSERT INTO proposal_documents (proposal_id, requirement_type_id, title, version_no, original_filename, stored_filename, file_size, mime_type, change_notes, revision_id, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$id, $requirement['id'] ?? null, $docTitle, $version, $stored['original'], $stored['stored'], $stored['size'], $stored['mime'], 'Revision: ' . $revisionRow['title'], $revisionRow['id'], $userId]);
                if ($requirement) {
                    $pdo->prepare(
                        "INSERT INTO proposal_requirements (proposal_id, requirement_type_id, status) VALUES (?, ?, 'Submitted')
                         ON DUPLICATE KEY UPDATE status = IF(status = 'Waived', 'Waived', 'Submitted'), verified_by = NULL, verified_at = NULL"
                    )->execute([$id, $requirement['id']]);
                }
            }
            $pdo->prepare(
                "UPDATE proposal_revisions SET status = 'Submitted', response_notes = ?, submitted_by = ?, submitted_at = NOW() WHERE id = ?"
            )->execute([$response, $userId, $revisionRow['id']]);
            crad_touch_proposal($id);
            crad_sync_milestones($id);
            crad_record_history($id, $project['status'], $project['status'], 'Revision submitted', $revisionRow['title']);
            crad_notify(crad_proposal_audience($id, ['office', 'adviser', 'reviewers']), 'Revision', 'Revision submitted',
                'The group submitted "' . $revisionRow['title'] . '" for "' . $project['project_title'] . '".', $back . '&tab=revisions', 'proposals');
            $remaining = $pdo->prepare("SELECT COUNT(*) FROM proposal_revisions WHERE proposal_id = ? AND status = 'Open' AND source <> 'Defense'");
            $remaining->execute([$id]);
            if ($project['status'] === 'For Revision' && (int) $remaining->fetchColumn() === 0) {
                crad_change_status($id, 'Resubmitted', 'Revisions resubmitted');
                crad_flash('success', 'Revision submitted. All revision requests are answered, so the proposal was resubmitted for review.');
            } else {
                crad_flash('success', 'Revision submitted for checking.');
            }
            break;

        case 'review_revision':
            if (!$can['decide']) $deny();
            $revision = $pdo->prepare("SELECT * FROM proposal_revisions WHERE id = ? AND proposal_id = ? AND status IN ('Open', 'Submitted')");
            $revision->execute([crad_post_int('revision_id'), $id]);
            $revisionRow = $revision->fetch(PDO::FETCH_ASSOC);
            $result = crad_post_str('result', 20);
            $remarks = crad_post_str('review_remarks', 5000);
            if (!$revisionRow || !in_array($result, ['accept', 'reopen', 'cancel'], true)) {
                crad_flash('error', 'Choose a valid revision.');
                crad_redirect($redirect);
            }
            if ($result === 'accept') {
                if ($revisionRow['status'] !== 'Submitted') {
                    crad_flash('error', 'Only submitted revisions can be accepted.');
                    crad_redirect($redirect);
                }
                $pdo->prepare("UPDATE proposal_revisions SET status = 'Accepted', reviewed_by = ?, reviewed_at = NOW(), review_remarks = ? WHERE id = ?")
                    ->execute([$userId, $remarks ?: null, $revisionRow['id']]);
                crad_record_history($id, $project['status'], $project['status'], 'Revision accepted', $revisionRow['title']);
                crad_notify(crad_proposal_audience($id, ['group']), 'Revision', 'Revision accepted', '"' . $revisionRow['title'] . '" was accepted.', $back . '&tab=revisions', 'proposals');
            } elseif ($result === 'reopen') {
                $deadline = crad_clean_date($_POST['deadline'] ?? '');
                if ($remarks === '' || !$deadline) {
                    crad_flash('error', 'Explain what is still missing and set a new deadline.');
                    crad_redirect($redirect);
                }
                $pdo->prepare("UPDATE proposal_revisions SET status = 'Open', deadline = ?, reviewed_by = ?, reviewed_at = NOW(), review_remarks = ? WHERE id = ?")
                    ->execute([$deadline, $userId, $remarks, $revisionRow['id']]);
                crad_record_history($id, $project['status'], $project['status'], 'Revision returned', $revisionRow['title'] . ': ' . $remarks);
                crad_notify(crad_proposal_audience($id, ['group']), 'Revision', 'Revision needs more work',
                    '"' . $revisionRow['title'] . '" was returned: ' . crad_truncate($remarks, 140) . ' New deadline: ' . date('M j, Y', strtotime($deadline)) . '.', $back . '&tab=revisions', 'proposals');
                if ($project['status'] === 'Resubmitted' && $revisionRow['source'] !== 'Defense') {
                    crad_change_status($id, 'For Revision', 'Returned for revision', $remarks);
                }
            } else {
                $pdo->prepare("UPDATE proposal_revisions SET status = 'Cancelled', reviewed_by = ?, reviewed_at = NOW(), review_remarks = ? WHERE id = ?")
                    ->execute([$userId, $remarks ?: null, $revisionRow['id']]);
                crad_record_history($id, $project['status'], $project['status'], 'Revision request cancelled', $revisionRow['title']);
            }
            crad_touch_proposal($id);
            crad_flash('success', 'Revision updated.');
            break;

        case 'save_milestone':
            if (!($can['manage'] || $can['decide'])) $deny();
            $key = crad_post_str('milestone_key', 40);
            if (!isset(crad_milestone_definitions()[$key])) {
                crad_flash('error', 'Unknown milestone.');
                crad_redirect($redirect);
            }
            $due = crad_clean_date($_POST['due_date'] ?? '');
            $notes = crad_post_str('notes', 255);
            $markDone = ($_POST['completed'] ?? '') === '1';
            $current = $pdo->prepare('SELECT * FROM research_milestones WHERE proposal_id = ? AND milestone_key = ?');
            $current->execute([$id, $key]);
            $milestone = $current->fetch(PDO::FETCH_ASSOC);
            if (!$milestone) {
                crad_ensure_milestones($id);
                $current->execute([$id, $key]);
                $milestone = $current->fetch(PDO::FETCH_ASSOC);
            }
            $completedAt = $milestone['completed_at'];
            $completedBy = $milestone['completed_by'];
            if ($markDone && !$completedAt) {
                $completedAt = date('Y-m-d H:i:s');
                $completedBy = $userId;
            } elseif (!$markDone && $completedAt && $completedBy) {
                $completedAt = null;
                $completedBy = null;
            }
            $pdo->prepare('UPDATE research_milestones SET due_date = ?, notes = ?, completed_at = ?, completed_by = ? WHERE id = ?')
                ->execute([$due, $notes ?: null, $completedAt, $completedBy, $milestone['id']]);
            crad_record_history($id, $project['status'], $project['status'], 'Milestone updated', $milestone['label'] . ($due ? ' – due ' . date('M j, Y', strtotime($due)) : '') . ($markDone ? ' – completed' : ''));
            crad_flash('success', 'Milestone saved.');
            break;

        case 'delete_draft':
            if (!$can['delete_draft']) $deny();
            $files = $pdo->prepare('SELECT stored_filename FROM proposal_documents WHERE proposal_id = ?');
            $files->execute([$id]);
            foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $file) {
                crad_remove_upload('research_documents', $file);
            }
            $pdo->prepare("DELETE FROM research_proposal_submissions WHERE id = ? AND status = 'Draft'")->execute([$id]);
            crad_audit('research.delete_draft', 'proposals', 'Deleted draft #' . $id . ': ' . $project['project_title']);
            crad_flash('success', 'Draft deleted.');
            crad_redirect('research_proposals.php');

        default:
            crad_flash('error', 'Unknown action.');
    }
    crad_redirect($redirect);
}

/* =========================================================
   DATA
========================================================= */
$status = $project['status'];
$members = crad_proposal_members($id);
$documents = crad_proposal_documents($id);
$checklists = ['Proposal' => crad_proposal_checklist($id, 'Proposal'), 'Final' => crad_proposal_checklist($id, 'Final')];
$reviews = crad_proposal_reviews($id);
$comments = crad_proposal_comments($id, $can['internal']);
$revisions = crad_proposal_revisions($id);
crad_ensure_milestones($id);
$milestones = crad_proposal_milestones($id);
$history = crad_proposal_history($id);
$panel = crad_proposal_panel($id);
$defenses = crad_proposal_defenses($id);
$ai = crad_ai_track_many([$project])[$id] ?? null;
$openRevisions = array_filter($revisions, static fn($r) => $r['status'] === 'Open');
$myReviews = array_filter($reviews, static fn($r) => (int) $r['reviewer_id'] === $userId && in_array($r['status'], ['Pending', 'In Progress'], true));
$submissionProblems = $can['submit'] ? crad_submission_problems($project) : [];
$approvalProblems = $can['decide'] && in_array($status, ['Submitted', 'Under Review', 'Resubmitted'], true) ? crad_approval_problems($id) : [];
$completionProblems = $can['decide'] && $status === 'Approved' ? crad_completion_problems($id) : [];
$reviewerCandidates = [];
if ($can['decide']) {
    $candidates = $pdo->prepare(
        "SELECT id, full_name, role FROM users WHERE status = 'Active' AND role IN ('Coordinator', 'Academic Staff', 'Panelist')
         AND (department_id IS NULL OR ? IS NULL OR department_id = ?) ORDER BY FIELD(role, 'Panelist', 'Academic Staff', 'Coordinator'), full_name"
    );
    $candidates->execute([$project['department_id'], $project['department_id']]);
    $reviewerCandidates = $candidates->fetchAll(PDO::FETCH_ASSOC);
}
$requirementOptions = [];
foreach (['Proposal', 'Final'] as $stage) {
    foreach (crad_requirement_types($stage) as $type) {
        $requirementOptions[$type['id']] = $stage . ': ' . $type['name'];
    }
}
$documentsByTitle = [];
foreach ($documents as $document) {
    $documentsByTitle[$document['requirement_type_id'] ? 'r' . $document['requirement_type_id'] : 't' . $document['title']][] = $document;
}

$tabs = [
    'overview' => 'Overview',
    'documents' => ['Documents', count($documentsByTitle)],
    'requirements' => 'Requirements',
    'reviews' => ['Reviews', count(array_filter($reviews, static fn($r) => $r['status'] !== 'Cancelled'))],
    'feedback' => ['Feedback', count($comments)],
    'revisions' => ['Revisions', count($openRevisions)],
    'milestones' => 'Milestones',
    'history' => 'History',
];
$tab = crad_active_tab($tabs, 'overview');
$terms = crad_terms();
$programs = crad_programs();
$memberRows = $members ?: [['member_name' => '', 'student_no' => '', 'email' => '', 'member_role' => 'Leader']];

crad_page_start(($project['reference_no'] ?: 'Draft') . ' · Research record');
?>
<div class="crad-page-head">
    <div>
        <div class="crad-breadcrumb"><a href="research_proposals.php" style="color:inherit">Core Module 1 · Research Proposals</a> › <?= e($project['reference_no'] ?: 'Draft') ?></div>
        <h1><?= e($project['project_title']) ?></h1>
        <p>
            <?= crad_badge($status) ?>
            <?php if ($ai): ?><?= crad_badge('AI: ' . $ai['risk'], $ai['risk_tone']) ?><?php endif; ?>
            <span class="crad-muted"><?= e($project['program_code'] ?: 'No program') ?> · <?= e($project['term_label'] ?: 'No term') ?> · <?= e($project['category']) ?></span>
        </p>
    </div>
    <div class="crad-head-actions">
        <?php if ($can['edit']): ?><button class="crad-btn secondary" data-open="detailsDialog" data-reset="false">Edit details</button><?php endif; ?>
        <?php if ($can['submit']): ?>
            <form method="post" class="crad-inline-form" data-confirm="Submit this proposal to CRAD for review? You can still upload new document versions after submitting.">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="submit_proposal"><input type="hidden" name="proposal_id" value="<?= $id ?>">
                <button class="crad-btn"<?= $submissionProblems ? ' disabled title="Complete the items listed on the page first"' : '' ?>>Submit proposal</button>
            </form>
        <?php endif; ?>
        <?php if ($can['decide'] && in_array($status, ['Submitted', 'Resubmitted'], true)): ?>
            <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="decision"><input type="hidden" name="decision" value="start_review"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="reviews"><button class="crad-btn secondary">Start review</button></form>
        <?php endif; ?>
        <?php if ($can['decide'] && in_array($status, ['Submitted', 'Under Review', 'Resubmitted'], true)): ?>
            <button class="crad-btn warn" data-open="returnDialog">Return for revision</button>
            <button class="crad-btn good" data-open="approveDialog">Approve</button>
        <?php endif; ?>
        <?php if ($can['decide'] && $status === 'Approved'): ?>
            <button class="crad-btn secondary" data-open="requestRevisionDialog">Request revision</button>
            <button class="crad-btn good" data-open="completeDialog">Register as completed</button>
        <?php endif; ?>
        <?php if ($can['delete_draft']): ?>
            <form method="post" class="crad-inline-form" data-confirm="Delete this draft and its uploaded files? This cannot be undone.">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="delete_draft"><input type="hidden" name="proposal_id" value="<?= $id ?>">
                <button class="crad-btn danger">Delete draft</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($submissionProblems): ?>
    <div class="crad-alert warn"><strong>Before you can submit:</strong>
        <ul style="margin:6px 0 0;padding-left:18px"><?php foreach ($submissionProblems as $problem): ?><li><?= e($problem) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<?php if ($rel['group'] && $openRevisions && $can['respond']): ?>
    <div class="crad-alert warn"><strong><?= count($openRevisions) ?> revision request(s) need your response.</strong> Upload the revised documents and submit each revision in the <a href="<?= e($back) ?>&tab=revisions">Revisions</a> tab.</div>
<?php endif; ?>

<?= crad_tabs($tabs, $tab, ['id' => $id]) ?>

<?php if ($tab === 'overview'): ?>
<div class="crad-layout">
    <div>
        <section class="crad-card">
            <h2>Research information</h2>
            <dl class="crad-kv crad-mt">
                <div><dt>Reference no.</dt><dd><?= e($project['reference_no'] ?: 'Assigned on submission') ?></dd></div>
                <div><dt>Category</dt><dd><?= e($project['category']) ?></dd></div>
                <div><dt>Academic program</dt><dd><?= e($project['program_name'] ?: '—') ?></dd></div>
                <div><dt>Department</dt><dd><?= e($project['department_name'] ?: '—') ?></dd></div>
                <div><dt>Academic year · semester</dt><dd><?= e($project['term_label'] ?: '—') ?></dd></div>
                <div><dt>Group leader</dt><dd><?= e($project['principal_investigator']) ?></dd></div>
                <div><dt>Registered</dt><dd><?= e(crad_datetime($project['created_at'])) ?></dd></div>
                <div><dt>Submitted</dt><dd><?= e(crad_datetime($project['submitted_at'])) ?></dd></div>
                <?php if ($project['approved_at']): ?><div><dt>Approved</dt><dd><?= e(crad_datetime($project['approved_at'])) ?></dd></div><?php endif; ?>
                <?php if ($project['completion_date']): ?><div><dt>Completed</dt><dd><?= e(crad_date($project['completion_date'])) ?></dd></div><?php endif; ?>
            </dl>
            <h3 class="crad-mt" style="font-size:14px">Abstract</h3>
            <p class="crad-prose"><?= e($project['abstract']) ?></p>
            <h3 class="crad-mt" style="font-size:14px">Objectives</h3>
            <p class="crad-prose"><?= $project['objectives'] ? e($project['objectives']) : '<span class="crad-muted">Not recorded.</span>' ?></p>
            <?php if ($project['keywords']): ?>
                <h3 class="crad-mt" style="font-size:14px">Keywords</h3>
                <div class="crad-chips"><?php foreach (array_filter(array_map('trim', explode(',', $project['keywords']))) as $keyword): ?><span class="crad-chip"><?= e($keyword) ?></span><?php endforeach; ?></div>
            <?php endif; ?>
        </section>

        <section class="crad-card">
            <div class="crad-card-head">
                <div><h2>Research group</h2><p>Members with a linked student account can access the group's records.</p></div>
                <?php if ($can['members']): ?><button class="crad-btn secondary small" data-open="membersDialog" data-reset="false">Edit members</button><?php endif; ?>
            </div>
            <div class="crad-table-wrap">
                <table class="crad-table">
                    <thead><tr><th>Name</th><th>Role</th><th>Student no.</th><th>Email</th><th>CRAD account</th></tr></thead>
                    <tbody>
                    <?php foreach ($members as $member): ?>
                        <tr>
                            <td><strong><?= e($member['member_name']) ?></strong></td>
                            <td><?= crad_badge($member['member_role'], $member['member_role'] === 'Leader' ? 'info' : 'neutral') ?></td>
                            <td><?= e($member['student_no'] ?: '—') ?></td>
                            <td><?= e($member['email'] ?: '—') ?></td>
                            <td><?= $member['user_id'] ? crad_badge('Linked', 'good') : '<span class="crad-muted crad-small">No account</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="crad-card">
            <div class="crad-card-head">
                <div><h2>Adviser and panel</h2><p>Assigned by authorized CRAD personnel in Module 2.</p></div>
                <?php if (can('assignments.manage')): ?><a class="crad-btn secondary small" href="adviser_panel_assignment.php?tab=assign&proposal_id=<?= $id ?>">Manage assignment</a><?php endif; ?>
            </div>
            <dl class="crad-kv">
                <div><dt>Research adviser</dt><dd><?= $project['adviser_name'] ? e($project['adviser_name']) : '<span class="crad-muted">Not assigned yet</span>' ?></dd></div>
                <div><dt>Panel</dt><dd>
                    <?php if (!$panel): ?><span class="crad-muted">Not assigned yet</span><?php endif; ?>
                    <?php foreach ($panel as $panelist): ?><div><?= e($panelist['name']) ?> <span class="crad-muted crad-small">(<?= e($panelist['panel_role']) ?>)</span></div><?php endforeach; ?>
                </dd></div>
            </dl>
        </section>

        <section class="crad-card">
            <div class="crad-card-head">
                <div><h2>Defenses</h2><p>Requests, schedules and results are managed in Module 6.</p></div>
                <?php if (can('defense.request') && $rel['group'] && $status === 'Approved'): ?><a class="crad-btn secondary small" href="defense_scheduling.php?tab=requests&new=<?= $id ?>">Request defense</a><?php endif; ?>
            </div>
            <?php if (!$defenses): ?>
                <p class="crad-muted crad-small">No defense recorded for this research yet.</p>
            <?php else: ?>
                <div class="crad-table-wrap"><table class="crad-table">
                    <thead><tr><th>Type</th><th>Date</th><th>Venue</th><th>Status</th><th>Result</th></tr></thead>
                    <tbody>
                    <?php foreach ($defenses as $defense): ?>
                        <tr>
                            <td><a href="defense_view.php?id=<?= (int) $defense['id'] ?>"><?= e($defense['defense_type']) ?> defense</a></td>
                            <td><?= e(crad_date($defense['defense_date'])) ?> <span class="crad-muted crad-small"><?= e(date('g:i A', strtotime($defense['start_time']))) ?></span></td>
                            <td><?= e($defense['defense_room']) ?></td>
                            <td><?= crad_badge($defense['status']) ?></td>
                            <td><?= $defense['outcome'] ? crad_badge($defense['outcome']) : '<span class="crad-muted crad-small">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>

    <aside>
        <section class="crad-card">
            <h2>Status</h2>
            <p style="margin:8px 0"><?= crad_badge($status) ?></p>
            <p class="crad-small" style="line-height:1.5"><?= e(crad_status_explanation($status)) ?></p>
            <?php if ($project['review_notes'] && in_array($status, ['For Revision', 'Approved'], true)): ?>
                <div class="crad-timeline-body"><strong>Latest decision remarks:</strong><br><?= e($project['review_notes']) ?></div>
            <?php endif; ?>
        </section>
        <?php if ($ai): ?>
        <section class="crad-card crad-ai-panel">
            <div class="crad-card-head"><h2>AI document tracking</h2><span class="crad-ai-tag">✦ AI</span></div>
            <div style="display:flex;gap:10px;align-items:center"><?= crad_progress($ai['progress']) ?><strong><?= (int) $ai['progress'] ?>%</strong></div>
            <p class="crad-small crad-muted" style="margin:4px 0 0">Estimated progress · <?= crad_badge($ai['risk'], $ai['risk_tone']) ?></p>
            <div class="crad-ai-summary"><?= e($ai['summary']) ?></div>
            <?php if ($ai['next_steps'] && $rel['group']): ?>
                <p class="crad-small"><strong>Suggested next step:</strong> <?= e($ai['next_steps'][0]) ?></p>
            <?php endif; ?>
            <?= crad_insight_list(array_slice($ai['flags'], 0, 6), 'No missing requirements or delays detected.') ?>
            <?= crad_ai_note('Generated from recorded data to assist tracking. CRAD personnel validate findings and make all official decisions.') ?>
        </section>
        <?php endif; ?>
    </aside>
</div>

<?php elseif ($tab === 'documents'): ?>
<div class="crad-layout">
    <section class="crad-card">
        <h2>Documents and versions</h2>
        <p class="crad-sub">Every upload is kept as a new version. The latest version of each document is marked.</p>
        <?php if (!$documentsByTitle): ?>
            <?= crad_empty('No documents uploaded yet', $can['upload'] ? 'Upload the required documents using the form.' : '') ?>
        <?php endif; ?>
        <?php foreach ($documentsByTitle as $versions): $latest = $versions[0]; ?>
            <details class="crad-details" <?= count($documentsByTitle) <= 4 ? 'open' : '' ?>>
                <summary>
                    <span><?= e($latest['title']) ?> <?php if ($latest['applies_to']): ?><span class="crad-muted crad-small">(<?= e($latest['applies_to']) ?> requirement)</span><?php endif; ?></span>
                    <span class="crad-badge info"><?= count($versions) ?> version(s)</span>
                </summary>
                <div class="crad-details-body crad-table-wrap">
                    <table class="crad-table">
                        <thead><tr><th>Version</th><th>File</th><th>Uploaded by</th><th>Date</th><th>Notes</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($versions as $index => $version): ?>
                            <tr>
                                <td class="crad-nowrap">v<?= (int) $version['version_no'] ?> <?= $index === 0 ? crad_badge('Latest', 'good') : '' ?></td>
                                <td><?= e($version['original_filename']) ?><div class="crad-muted crad-small"><?= e(crad_file_size_label((int) $version['file_size'])) ?></div></td>
                                <td><?= e($version['uploader_name'] ?: '—') ?></td>
                                <td class="crad-nowrap"><?= e(crad_datetime($version['uploaded_at'])) ?></td>
                                <td class="crad-small"><?= e($version['change_notes'] ?: '—') ?></td>
                                <td class="crad-nowrap"><a class="crad-btn secondary small" href="download_research_document.php?id=<?= (int) $version['id'] ?>">Download</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endforeach; ?>
    </section>
    <?php if ($can['upload']): ?>
    <aside>
        <section class="crad-card">
            <h2>Upload a document</h2>
            <p class="crad-sub">PDF, DOC or DOCX, up to 20 MB. Uploading the same requirement again creates a new version.</p>
            <form method="post" enctype="multipart/form-data">
                <?= crad_csrf_field() ?>
                <input type="hidden" name="form_action" value="upload_document">
                <input type="hidden" name="proposal_id" value="<?= $id ?>">
                <input type="hidden" name="return_tab" value="documents">
                <div class="crad-form-grid" style="grid-template-columns:1fr">
                    <label class="crad-field">Requirement
                        <select name="requirement_type_id"><?= crad_options($requirementOptions, crad_get_int('requirement') ?: '', true) ?><option value="0">Other supporting document</option></select>
                    </label>
                    <label class="crad-field">Title (for other documents)
                        <input type="text" name="doc_title" maxlength="200" placeholder="e.g. Survey results">
                    </label>
                    <?php if ($openRevisions): ?>
                        <label class="crad-field">Related revision request
                            <select name="revision_id"><option value="0">None</option><?php foreach ($openRevisions as $revision): ?><option value="<?= (int) $revision['id'] ?>"><?= e($revision['title']) ?></option><?php endforeach; ?></select>
                        </label>
                    <?php endif; ?>
                    <label class="crad-field">File <span class="req">*</span>
                        <input type="file" name="document" required accept="<?= e(crad_upload_accept('research')) ?>">
                    </label>
                    <label class="crad-field">What changed?
                        <input type="text" name="change_notes" maxlength="500" placeholder="e.g. Revised Chapter 2 per panel comments">
                    </label>
                </div>
                <div class="crad-form-actions"><button class="crad-btn">Upload</button></div>
            </form>
        </section>
    </aside>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'requirements'): ?>
    <?php foreach ($checklists as $stage => $checklist): $summary = crad_checklist_summary($checklist); ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div>
                <h2><?= e($stage) ?> requirements</h2>
                <p><?= $summary['complete'] ?> of <?= $summary['required'] ?> required documents submitted · <?= $summary['verified'] ?> verified<?= $stage === 'Final' && !in_array($status, ['Approved', 'Completed'], true) ? ' · applies after proposal approval' : '' ?></p>
            </div>
            <div style="min-width:180px"><?= crad_progress($summary['required'] ? (int) round($summary['complete'] / $summary['required'] * 100) : 100) ?></div>
        </div>
        <div class="crad-checklist">
            <?php foreach ($checklist as $item):
                $icon = ['Verified' => '✅', 'Submitted' => '📄', 'Needs Revision' => '✏️', 'Waived' => '➖', 'Missing' => (int) $item['is_required'] ? '⛔' : '○'][$item['status']] ?? '○'; ?>
                <div class="crad-check-item">
                    <div class="crad-check-icon" aria-hidden="true"><?= $icon ?></div>
                    <div>
                        <div class="crad-check-name"><?= e($item['name']) ?> <?= (int) $item['is_required'] ? '' : '<span class="crad-muted crad-small">(optional)</span>' ?></div>
                        <div class="crad-check-meta">
                            <?= e($item['description']) ?>
                            <?php if ($item['document_id']): ?><br>Latest: <a href="download_research_document.php?id=<?= (int) $item['document_id'] ?>"><?= e($item['original_filename']) ?></a> (v<?= (int) $item['version_no'] ?>, <?= e(crad_date($item['uploaded_at'])) ?>)<?php endif; ?>
                            <?php if ($item['remarks']): ?><br><strong>CRAD remarks:</strong> <?= e($item['remarks']) ?><?php endif; ?>
                            <?php if ($item['verified_by_name']): ?><br><?= e($item['status']) ?> by <?= e($item['verified_by_name']) ?> · <?= e(crad_datetime($item['verified_at'])) ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="crad-check-actions">
                        <?= crad_badge($item['status'], $item['status'] === 'Missing' && !(int) $item['is_required'] ? 'neutral' : null) ?>
                        <?php if ($can['upload']): ?><a class="crad-btn secondary small" href="<?= e($back) ?>&tab=documents&requirement=<?= (int) $item['id'] ?>">Upload</a><?php endif; ?>
                        <?php if ($can['verify']): ?>
                            <button class="crad-btn secondary small" data-open="verifyDialog" data-fill='<?= e(json_encode(['requirement_type_id' => $item['id'], 'requirement_name' => $item['name'], 'remarks' => $item['remarks'] ?? ''])) ?>'>Verify</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>

<?php elseif ($tab === 'reviews'): ?>
<div class="crad-layout">
    <div>
        <?php foreach ($myReviews as $myReview): ?>
            <section class="crad-card" style="border-color:#b8cdf3">
                <h2>Your review</h2>
                <p class="crad-sub">Assigned <?= e(crad_date($myReview['assigned_at'])) ?> · due <?= e(crad_date($myReview['due_date'])) ?> (<?= e(crad_relative_days($myReview['due_date'])) ?>)</p>
                <form method="post">
                    <?= crad_csrf_field() ?>
                    <input type="hidden" name="form_action" value="save_review"><input type="hidden" name="proposal_id" value="<?= $id ?>">
                    <input type="hidden" name="review_id" value="<?= (int) $myReview['id'] ?>"><input type="hidden" name="return_tab" value="reviews">
                    <div class="crad-form-grid">
                        <label class="crad-field">Recommendation
                            <select name="recommendation"><?= crad_options(['Approve' => 'Approve', 'Revise' => 'Return for revision', 'Clarify' => 'Request clarification'], $myReview['recommendation'] ?? '', true, 'Choose…') ?></select>
                        </label>
                        <label class="crad-field">Who can see the summary
                            <select name="visibility"><option value="Group">Research group and CRAD</option><option value="Internal">CRAD and reviewers only</option></select>
                        </label>
                        <label class="crad-field full">Review summary and comments
                            <textarea name="summary" rows="6" maxlength="5000"><?= e($myReview['summary'] ?? '') ?></textarea>
                        </label>
                    </div>
                    <div class="crad-form-actions">
                        <button class="crad-btn secondary" name="complete" value="0">Save progress</button>
                        <button class="crad-btn" name="complete" value="1" data-confirm="Complete this review? Your recommendation will be recorded.">Complete review</button>
                    </div>
                </form>
            </section>
        <?php endforeach; ?>

        <section class="crad-card">
            <div class="crad-card-head">
                <div><h2>Review assignments and progress</h2><p>Target review time: <?= $reviewDays ?> days.</p></div>
                <?php if ($can['decide']): ?><button class="crad-btn secondary small" data-open="reviewerDialog">+ Assign reviewer</button><?php endif; ?>
            </div>
            <?php if (!$reviews): ?>
                <?= crad_empty('No reviewers assigned yet', $can['decide'] ? 'Assign reviewers to start the review.' : 'CRAD will assign reviewers after submission.') ?>
            <?php else: ?>
                <div class="crad-table-wrap"><table class="crad-table">
                    <thead><tr><th>Reviewer</th><th>Assigned</th><th>Due</th><th>Status</th><th>Recommendation</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($reviews as $review):
                        $late = in_array($review['status'], ['Pending', 'In Progress'], true) && $review['due_date'] && $review['due_date'] < date('Y-m-d'); ?>
                        <tr>
                            <td><strong><?= e($review['reviewer_name']) ?></strong><div class="crad-muted crad-small"><?= e($review['reviewer_role']) ?></div></td>
                            <td class="crad-small"><?= e(crad_date($review['assigned_at'])) ?><div class="crad-muted">by <?= e($review['assigned_by_name'] ?: '—') ?></div></td>
                            <td class="crad-small crad-nowrap"><?= e(crad_date($review['due_date'])) ?><?= $late ? '<div>' . crad_badge('Overdue', 'bad') . '</div>' : '' ?></td>
                            <td><?= crad_badge($review['status']) ?><?php if ($review['completed_at']): ?><div class="crad-muted crad-small"><?= e(crad_date($review['completed_at'])) ?></div><?php endif; ?></td>
                            <td><?= $review['recommendation'] ? crad_badge($review['recommendation'], ['Approve' => 'good', 'Revise' => 'warn', 'Clarify' => 'info'][$review['recommendation']]) : '—' ?></td>
                            <td>
                                <?php if ($can['decide'] && in_array($review['status'], ['Pending', 'In Progress'], true)): ?>
                                    <form method="post" class="crad-inline-form" data-confirm="Cancel this review assignment?">
                                        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="cancel_review"><input type="hidden" name="proposal_id" value="<?= $id ?>">
                                        <input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>"><input type="hidden" name="return_tab" value="reviews">
                                        <button class="crad-btn danger small">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
    <aside>
        <section class="crad-card">
            <h2>Decision record</h2>
            <p class="crad-sub">Approval or return-for-revision decisions by authorized personnel.</p>
            <?php $decisions = array_filter($history, static fn($h) => in_array($h['to_status'], ['Approved', 'For Revision', 'Completed'], true) && $h['from_status'] !== $h['to_status']); ?>
            <?php if (!$decisions): ?><p class="crad-muted crad-small">No decision recorded yet.</p><?php endif; ?>
            <ul class="crad-timeline">
                <?php foreach ($decisions as $decision): ?>
                    <li class="<?= e(crad_status_tone($decision['to_status'])) ?>">
                        <div class="crad-timeline-title"><?= e($decision['action']) ?></div>
                        <div class="crad-timeline-meta"><?= e($decision['changed_by_name'] ?: 'System') ?><?= $decision['changed_by_role'] ? ' (' . e($decision['changed_by_role']) . ')' : '' ?> · <?= e(crad_datetime($decision['changed_at'])) ?></div>
                        <?php if ($decision['remarks']): ?><div class="crad-timeline-body"><?= e($decision['remarks']) ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($approvalProblems): ?>
                <div class="crad-alert warn crad-small"><strong>Approval is blocked until:</strong><ul style="margin:4px 0 0;padding-left:16px"><?php foreach ($approvalProblems as $problem): ?><li><?= e($problem) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
        </section>
    </aside>
</div>

<?php elseif ($tab === 'feedback'): ?>
<div class="crad-layout">
    <section class="crad-card">
        <h2>Feedback and comments</h2>
        <p class="crad-sub">Reviewer comments, recommendations, clarification requests and the group's responses.<?= $can['internal'] ? ' Yellow items are internal and hidden from the research group.' : '' ?></p>
        <?php if (!$comments): ?><?= crad_empty('No feedback yet') ?><?php endif; ?>
        <?php foreach ($comments as $comment): ?>
            <article class="crad-comment<?= $comment['visibility'] === 'Internal' ? ' internal' : '' ?>">
                <div class="crad-comment-head">
                    <strong><?= e($comment['author_name']) ?></strong> <?= e($comment['author_role'] ?: '') ?> ·
                    <?= crad_badge($comment['comment_type'], ['Recommendation' => 'info', 'Clarification Request' => 'warn', 'Response' => 'good'][$comment['comment_type']] ?? 'neutral') ?>
                    <?= $comment['visibility'] === 'Internal' ? crad_badge('Internal', 'warn') : '' ?>
                    · <?= e(crad_datetime($comment['created_at'])) ?>
                </div>
                <div class="crad-comment-body"><?= e($comment['body']) ?></div>
            </article>
        <?php endforeach; ?>
    </section>
    <?php if ($can['review'] || $can['decide'] || $can['manage'] || ($rel['group'] && $can['respond'])): ?>
    <aside>
        <section class="crad-card">
            <h2><?= $rel['group'] ? 'Reply to feedback' : 'Add feedback' ?></h2>
            <form method="post">
                <?= crad_csrf_field() ?>
                <input type="hidden" name="form_action" value="add_comment"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="feedback">
                <div class="crad-form-grid" style="grid-template-columns:1fr">
                    <label class="crad-field">Type
                        <select name="comment_type">
                            <?= $rel['group'] ? crad_options(['Response', 'Comment'], 'Response') : crad_options(['Comment', 'Recommendation', 'Clarification Request'], 'Comment') ?>
                        </select>
                    </label>
                    <?php if (!$rel['group']): ?>
                        <label class="crad-field">Visible to
                            <select name="visibility"><option value="Group">Research group and CRAD</option><option value="Internal">CRAD and reviewers only</option></select>
                        </label>
                    <?php endif; ?>
                    <label class="crad-field">Message <span class="req">*</span>
                        <textarea name="body" rows="6" maxlength="5000" required></textarea>
                    </label>
                </div>
                <div class="crad-form-actions"><button class="crad-btn">Post</button></div>
            </form>
        </section>
    </aside>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'revisions'): ?>
<section class="crad-card">
    <div class="crad-card-head">
        <div><h2>Revision requests</h2><p>Required revisions from reviews and defenses, with deadlines, until they are accepted.</p></div>
        <?php if ($can['decide'] && $status !== 'Draft'): ?><button class="crad-btn secondary small" data-open="requestRevisionDialog">+ Request revision</button><?php endif; ?>
    </div>
    <?php if (!$revisions): ?><?= crad_empty('No revision requests') ?><?php endif; ?>
    <?php foreach ($revisions as $revision):
        $late = $revision['status'] === 'Open' && $revision['deadline'] && $revision['deadline'] < date('Y-m-d');
        $revisionUploads = array_filter($documents, static fn($d) => (int) $d['revision_id'] === (int) $revision['id']); ?>
        <article class="crad-comment">
            <div class="crad-card-head" style="margin-bottom:6px">
                <div>
                    <strong><?= e($revision['title']) ?></strong>
                    <div class="crad-comment-head"><?= crad_badge($revision['source'] . ' revision', $revision['source'] === 'Defense' ? 'info' : 'neutral') ?>
                        requested by <?= e($revision['requested_by_name'] ?: 'CRAD') ?> · <?= e(crad_datetime($revision['requested_at'])) ?></div>
                </div>
                <div style="text-align:right">
                    <?= crad_badge($revision['status']) ?>
                    <div class="crad-small <?= $late ? '' : 'crad-muted' ?>" style="margin-top:4px"><?= $late ? crad_badge('Overdue', 'bad') . ' ' : '' ?>Deadline: <?= e(crad_date($revision['deadline'])) ?><?= $revision['status'] === 'Open' && $revision['deadline'] ? ' (' . e(crad_relative_days($revision['deadline'])) . ')' : '' ?></div>
                </div>
            </div>
            <div class="crad-comment-body"><?= e($revision['instructions']) ?></div>
            <?php if ($revision['response_notes']): ?>
                <div class="crad-timeline-body"><strong>Group response</strong> (<?= e($revision['submitted_by_name'] ?: '—') ?>, <?= e(crad_datetime($revision['submitted_at'])) ?>):<br><?= e($revision['response_notes']) ?></div>
            <?php endif; ?>
            <?php if ($revisionUploads): ?>
                <p class="crad-small" style="margin:8px 0 0">Documents for this revision:
                    <?php foreach ($revisionUploads as $upload): ?><a class="crad-chip" href="download_research_document.php?id=<?= (int) $upload['id'] ?>">📄 <?= e($upload['title']) ?> v<?= (int) $upload['version_no'] ?></a><?php endforeach; ?></p>
            <?php endif; ?>
            <?php if ($revision['review_remarks']): ?>
                <div class="crad-timeline-body"><strong>CRAD remarks</strong> (<?= e($revision['reviewed_by_name'] ?: '—') ?>, <?= e(crad_datetime($revision['reviewed_at'])) ?>):<br><?= e($revision['review_remarks']) ?></div>
            <?php endif; ?>
            <div class="crad-form-actions" style="margin-top:10px">
                <?php if ($revision['status'] === 'Open' && $can['respond']): ?>
                    <button class="crad-btn small" data-open="submitRevisionDialog" data-fill='<?= e(json_encode(['revision_id' => $revision['id'], 'revision_label' => $revision['title']])) ?>'>Submit revision</button>
                <?php endif; ?>
                <?php if ($can['decide'] && $revision['status'] === 'Submitted'): ?>
                    <button class="crad-btn good small" data-open="reviewRevisionDialog" data-fill='<?= e(json_encode(['revision_id' => $revision['id'], 'result' => 'accept', 'revision_label' => $revision['title']])) ?>'>Accept</button>
                <?php endif; ?>
                <?php if ($can['decide'] && in_array($revision['status'], ['Open', 'Submitted'], true)): ?>
                    <button class="crad-btn warn small" data-open="reviewRevisionDialog" data-fill='<?= e(json_encode(['revision_id' => $revision['id'], 'result' => 'reopen', 'revision_label' => $revision['title'], 'deadline' => date('Y-m-d', strtotime("+$revisionDays days"))])) ?>'>Return / extend</button>
                    <button class="crad-btn danger small" data-open="reviewRevisionDialog" data-fill='<?= e(json_encode(['revision_id' => $revision['id'], 'result' => 'cancel', 'revision_label' => $revision['title']])) ?>'>Cancel request</button>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<?php elseif ($tab === 'milestones'): ?>
<section class="crad-card">
    <h2>Research milestones</h2>
    <p class="crad-sub">Deadlines come from the submission periods of <?= e($project['term_label'] ?: 'the project\'s term') ?>. Completion is recorded automatically from submissions, decisions, defense results and final documents.</p>
    <ol class="crad-steps">
        <?php foreach ($milestones as $milestone): ?>
            <li class="crad-step <?= e($milestone['state']) ?>">
                <div class="crad-step-label"><?= e($milestone['label']) ?></div>
                <div class="crad-step-meta">Due: <?= e(crad_date($milestone['due_date'])) ?><?= $milestone['due_date'] && !$milestone['completed_at'] ? ' (' . e(crad_relative_days($milestone['due_date'])) . ')' : '' ?></div>
                <div class="crad-step-meta">
                    <?php if ($milestone['completed_at']): ?>✅ Completed <?= e(crad_date($milestone['completed_at'])) ?><?= $milestone['completed_by_name'] ? ' · marked by ' . e($milestone['completed_by_name']) : '' ?>
                    <?php elseif ($milestone['state'] === 'overdue'): ?><?= crad_badge('Overdue', 'bad') ?>
                    <?php else: ?>Pending<?php endif; ?>
                </div>
                <?php if ($milestone['notes']): ?><div class="crad-step-meta"><?= e($milestone['notes']) ?></div><?php endif; ?>
                <?php if ($can['manage'] || $can['decide']): ?>
                    <button class="crad-btn ghost small" style="padding-left:0" data-open="milestoneDialog" data-fill='<?= e(json_encode(['milestone_key' => $milestone['milestone_key'], 'milestone_label' => $milestone['label'], 'due_date' => $milestone['due_date'], 'notes' => $milestone['notes'], 'completed' => $milestone['completed_at'] ? '1' : '0'])) ?>'>Edit</button>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<?php elseif ($tab === 'history'): ?>
    <?php
    $events = [];
    foreach ($history as $row) {
        $isChange = $row['from_status'] !== $row['to_status'];
        $events[] = ['at' => $row['changed_at'], 'tone' => $isChange ? crad_status_tone($row['to_status']) : 'info',
            'title' => $row['action'] . ($isChange ? ' (' . ($row['from_status'] ?: 'New') . ' → ' . $row['to_status'] . ')' : ''),
            'meta' => ($row['changed_by_name'] ?: 'System') . ($row['changed_by_role'] ? ' · ' . $row['changed_by_role'] : ''), 'body' => $row['remarks']];
    }
    foreach ($documents as $document) {
        $events[] = ['at' => $document['uploaded_at'], 'tone' => 'info', 'title' => 'Uploaded ' . $document['title'] . ' v' . $document['version_no'],
            'meta' => $document['uploader_name'] ?: '—', 'body' => $document['change_notes']];
    }
    $assignmentLog = $pdo->prepare('SELECT * FROM assignment_history WHERE proposal_id = ?');
    $assignmentLog->execute([$id]);
    foreach ($assignmentLog->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $events[] = ['at' => $row['performed_at'], 'tone' => $row['action'] === 'Removed' ? 'warn' : 'good',
            'title' => $row['assignment_role'] . ' ' . strtolower($row['action']) . ': ' . $row['adviser_name'], 'meta' => $row['performed_by_name'] ?: 'CRAD', 'body' => $row['remarks']];
    }
    usort($events, static fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    ?>
    <section class="crad-card">
        <h2>Status history and activity</h2>
        <p class="crad-sub">Status changes, decisions, uploads and assignments with timestamps.</p>
        <ul class="crad-timeline">
            <?php foreach ($events as $event): ?>
                <li class="<?= e($event['tone']) ?>">
                    <div class="crad-timeline-title"><?= e($event['title']) ?></div>
                    <div class="crad-timeline-meta"><?= e(crad_datetime($event['at'])) ?> · <?= e($event['meta']) ?></div>
                    <?php if ($event['body']): ?><div class="crad-timeline-body"><?= e($event['body']) ?></div><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php /* ================= DIALOGS ================= */ ?>
<?php if ($can['edit']): ?>
<dialog class="crad-dialog wide" id="detailsDialog">
    <form method="post">
        <h2>Edit research details</h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="update_details"><input type="hidden" name="proposal_id" value="<?= $id ?>">
        <div class="crad-dialog-body crad-form-grid">
            <label class="crad-field full">Research title <span class="req">*</span><input type="text" name="project_title" maxlength="255" required value="<?= e($project['project_title']) ?>"></label>
            <label class="crad-field">Category<select name="category" required><?= crad_options(crad_categories(), $project['category']) ?></select></label>
            <label class="crad-field">Academic program<select name="program_id" required><?= crad_options(array_map(static fn($p) => $p['code'] . ' – ' . $p['name'], $programs), $project['program_id'], true, 'Choose') ?></select></label>
            <label class="crad-field">Academic term<select name="academic_term_id" required><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $project['academic_term_id'], true, 'Choose') ?></select></label>
            <label class="crad-field full">Abstract<textarea name="abstract" rows="5" required><?= e($project['abstract']) ?></textarea></label>
            <label class="crad-field full">Objectives<textarea name="objectives" rows="4" required><?= e($project['objectives']) ?></textarea></label>
            <label class="crad-field full">Keywords<input type="text" name="keywords" maxlength="500" value="<?= e($project['keywords']) ?>"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($can['members']): ?>
<dialog class="crad-dialog wide" id="membersDialog">
    <form method="post">
        <h2>Research group members</h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_members"><input type="hidden" name="proposal_id" value="<?= $id ?>">
        <div class="crad-dialog-body">
            <div class="crad-members" data-rows="editmembers">
                <?php foreach ($memberRows as $index => $member): ?>
                    <div class="crad-member-row" data-row>
                        <input type="text" name="members[<?= $index ?>][name]" placeholder="Full name" value="<?= e($member['member_name']) ?>" aria-label="Member name">
                        <input type="text" name="members[<?= $index ?>][student_no]" placeholder="Student no." value="<?= e($member['student_no']) ?>" aria-label="Student number">
                        <input type="email" name="members[<?= $index ?>][email]" placeholder="Email" value="<?= e($member['email']) ?>" aria-label="Email">
                        <select name="members[<?= $index ?>][role]" aria-label="Role"><?= crad_options(['Member', 'Leader'], $member['member_role']) ?></select>
                        <button type="button" data-remove-row aria-label="Remove member">✕</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <template data-row-template="editmembers">
                <div class="crad-member-row" data-row>
                    <input type="text" name="members[__i__][name]" placeholder="Full name" aria-label="Member name">
                    <input type="text" name="members[__i__][student_no]" placeholder="Student no." aria-label="Student number">
                    <input type="email" name="members[__i__][email]" placeholder="Email" aria-label="Email">
                    <select name="members[__i__][role]" aria-label="Role"><option>Member</option><option>Leader</option></select>
                    <button type="button" data-remove-row aria-label="Remove member">✕</button>
                </div>
            </template>
            <button type="button" class="crad-btn secondary small crad-mt" data-add-row="editmembers">+ Add member</button>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save members</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($can['decide']): ?>
<dialog class="crad-dialog" id="approveDialog">
    <form method="post">
        <h2>Approve proposal</h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="decision"><input type="hidden" name="decision" value="approve"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="reviews">
        <?php if ($approvalProblems): ?>
            <div class="crad-alert warn crad-small">Approval is blocked: <?= e(implode(' ', $approvalProblems)) ?></div>
        <?php endif; ?>
        <label class="crad-field">Decision remarks<textarea name="remarks" rows="4" maxlength="5000" placeholder="Optional notes recorded with the approval"></textarea></label>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn good"<?= $approvalProblems ? ' disabled' : '' ?>>Approve</button></div>
    </form>
</dialog>
<dialog class="crad-dialog" id="returnDialog">
    <form method="post">
        <h2>Return for revision</h2>
        <p class="crad-sub">The research group is notified and must resubmit. The submission workflow does not reject proposals.</p>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="decision"><input type="hidden" name="decision" value="return"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="revisions">
        <div class="crad-form-grid">
            <label class="crad-field full">Revision title<input type="text" name="revision_title" maxlength="200" value="Revise and resubmit the proposal"></label>
            <label class="crad-field full">Required revisions <span class="req">*</span><textarea name="remarks" rows="5" required maxlength="5000"></textarea></label>
            <label class="crad-field">Deadline <span class="req">*</span><input type="date" name="deadline" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime("+$revisionDays days")) ?>"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn warn">Return for revision</button></div>
    </form>
</dialog>
<dialog class="crad-dialog" id="requestRevisionDialog">
    <form method="post">
        <h2>Request a revision</h2>
        <p class="crad-sub">Adds a revision request without changing the official status.</p>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="request_revision"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="revisions">
        <div class="crad-form-grid">
            <label class="crad-field full">Title <span class="req">*</span><input type="text" name="revision_title" maxlength="200" required></label>
            <label class="crad-field full">Instructions <span class="req">*</span><textarea name="instructions" rows="5" required maxlength="5000"></textarea></label>
            <label class="crad-field">Deadline <span class="req">*</span><input type="date" name="deadline" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime("+$revisionDays days")) ?>"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Send request</button></div>
    </form>
</dialog>
<dialog class="crad-dialog" id="completeDialog">
    <form method="post">
        <h2>Register as completed research</h2>
        <p class="crad-sub">The latest Final Manuscript is stored in the research repository (Module 4) and the official status becomes Completed.</p>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="decision"><input type="hidden" name="decision" value="complete"><input type="hidden" name="proposal_id" value="<?= $id ?>">
        <?php if ($completionProblems): ?><div class="crad-alert warn crad-small">Not yet possible: <?= e(implode(' ', $completionProblems)) ?></div><?php endif; ?>
        <?php
        $finalDefensePassed = (bool) array_filter($defenses, static fn($d) => $d['defense_type'] === 'Final' && $d['status'] === 'Completed' && in_array($d['outcome'], ['Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions'], true));
        if (!$finalDefensePassed): ?><div class="crad-alert warn crad-small">No passed final defense is recorded in CRAD. Confirm the final defense result before registering completion.</div><?php endif; ?>
        <div class="crad-form-grid">
            <label class="crad-field">Completion date<input type="date" name="completion_date" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
            <label class="crad-field">Repository access<select name="access_level"><?= crad_options(crad_access_levels(), 'Internal', true) ?></select></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn good"<?= $completionProblems ? ' disabled' : '' ?>>Register completion</button></div>
    </form>
</dialog>
<dialog class="crad-dialog" id="reviewerDialog">
    <form method="post">
        <h2>Assign a reviewer</h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="assign_reviewer"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="reviews">
        <div class="crad-form-grid">
            <label class="crad-field full">Reviewer
                <select name="reviewer_id" required>
                    <option value="">Choose a reviewer</option>
                    <?php foreach ($reviewerCandidates as $candidate): ?><option value="<?= (int) $candidate['id'] ?>"><?= e($candidate['full_name']) ?> (<?= e($candidate['role']) ?>)</option><?php endforeach; ?>
                </select>
            </label>
            <label class="crad-field">Due date<input type="date" name="due_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime("+$reviewDays days")) ?>"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Assign</button></div>
    </form>
</dialog>
<dialog class="crad-dialog" id="reviewRevisionDialog">
    <form method="post">
        <h2>Revision: <span data-text="revision_label"></span></h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="review_revision"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="revisions">
        <input type="hidden" name="revision_id">
        <div class="crad-form-grid">
            <label class="crad-field">Result<select name="result"><option value="accept">Accept the revision</option><option value="reopen">Return to the group / extend deadline</option><option value="cancel">Cancel the request</option></select></label>
            <label class="crad-field">New deadline (when returning)<input type="date" name="deadline" min="<?= date('Y-m-d') ?>"></label>
            <label class="crad-field full">Remarks<textarea name="review_remarks" rows="4" maxlength="5000"></textarea></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($can['verify']): ?>
<dialog class="crad-dialog" id="verifyDialog">
    <form method="post">
        <h2>Verify: <span data-text="requirement_name"></span></h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="verify_requirement"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="requirements">
        <input type="hidden" name="requirement_type_id">
        <div class="crad-form-grid">
            <label class="crad-field">Result
                <select name="decision"><option value="Verified">Verified – complete and correct</option><option value="Needs Revision">Needs revision</option><option value="Waived">Waived / not applicable</option><option value="Reset">Clear verification</option></select>
            </label>
            <label class="crad-field full">Remarks (required for "Needs revision")<textarea name="remarks" rows="3" maxlength="500"></textarea></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($can['respond']): ?>
<dialog class="crad-dialog" id="submitRevisionDialog">
    <form method="post" enctype="multipart/form-data">
        <h2>Submit revision: <span data-text="revision_label"></span></h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="submit_revision"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="revisions">
        <input type="hidden" name="revision_id">
        <div class="crad-form-grid">
            <label class="crad-field full">What did you change? <span class="req">*</span><textarea name="response_notes" rows="5" required maxlength="5000"></textarea></label>
            <label class="crad-field">Revised document for<select name="requirement_type_id"><?= crad_options($requirementOptions, '', true) ?><option value="0">Other (revision attachment)</option></select></label>
            <label class="crad-field">File (optional if already uploaded)<input type="file" name="document" accept="<?= e(crad_upload_accept('research')) ?>"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Submit revision</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($can['manage'] || $can['decide']): ?>
<dialog class="crad-dialog" id="milestoneDialog">
    <form method="post">
        <h2>Milestone: <span data-text="milestone_label"></span></h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_milestone"><input type="hidden" name="proposal_id" value="<?= $id ?>"><input type="hidden" name="return_tab" value="milestones">
        <input type="hidden" name="milestone_key">
        <div class="crad-form-grid">
            <label class="crad-field">Due date<input type="date" name="due_date"></label>
            <label class="crad-field full">Notes<input type="text" name="notes" maxlength="255"></label>
            <label class="crad-check full"><input type="checkbox" name="completed" value="1"> Mark as completed (manual record)</label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
    </form>
</dialog>
<?php endif; ?>
<?php
crad_page_end();
