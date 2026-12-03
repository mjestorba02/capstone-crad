<?php
/*
| User & Access Management – system configuration (CRADRevised.pdf 4.1):
| academic program, department, academic year and semester configuration,
| submission periods, requirement checklists and authorized workflow settings.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_permission('config.manage');

$tabs = ['academic' => 'Departments & programs', 'terms' => 'Academic years & semesters', 'periods' => 'Submission periods', 'requirements' => 'Requirement checklists', 'categories' => 'Research categories', 'workflow' => 'Workflow settings'];
$tab = crad_active_tab($tabs, 'academic');
$back = 'system_settings.php?tab=';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');
    $returnTab = array_key_exists((string) ($_POST['return_tab'] ?? ''), $tabs) ? $_POST['return_tab'] : 'academic';
    crad_require_post_token($back . $returnTab);
    $status = crad_post_str('status', 10) === 'Inactive' ? 'Inactive' : 'Active';
    try {
        switch ($action) {
            case 'save_department':
                $code = strtoupper(crad_post_str('code', 20));
                $name = crad_post_str('name', 150);
                if ($code === '' || $name === '') throw new RuntimeException('Enter the department code and name.');
                if ($id = crad_post_int('id')) {
                    $pdo->prepare('UPDATE departments SET code = ?, name = ?, status = ? WHERE id = ?')->execute([$code, $name, $status, $id]);
                } else {
                    $pdo->prepare('INSERT INTO departments (code, name, status) VALUES (?, ?, ?)')->execute([$code, $name, $status]);
                }
                break;
            case 'save_program':
                $code = strtoupper(crad_post_str('code', 20));
                $name = crad_post_str('name', 200);
                if ($code === '' || $name === '') throw new RuntimeException('Enter the program code and name.');
                $departmentId = crad_post_int('department_id') ?: null;
                if ($id = crad_post_int('id')) {
                    $pdo->prepare('UPDATE academic_programs SET code = ?, name = ?, department_id = ?, status = ? WHERE id = ?')->execute([$code, $name, $departmentId, $status, $id]);
                    $pdo->prepare('UPDATE research_proposal_submissions SET department_id = ? WHERE program_id = ?')->execute([$departmentId, $id]);
                } else {
                    $pdo->prepare('INSERT INTO academic_programs (code, name, department_id, status) VALUES (?, ?, ?, ?)')->execute([$code, $name, $departmentId, $status]);
                }
                break;
            case 'save_term':
                $year = crad_post_str('academic_year', 30);
                $semester = crad_post_str('semester', 30);
                $start = crad_clean_date($_POST['start_date'] ?? '');
                $end = crad_clean_date($_POST['end_date'] ?? '');
                $termStatus = in_array(crad_post_str('term_status', 20), ['Upcoming', 'Active', 'Completed'], true) ? crad_post_str('term_status', 20) : 'Upcoming';
                if (!preg_match('/^\d{4}-\d{4}$/', $year) || !in_array($semester, ['First Semester', 'Second Semester', 'Summer'], true)) {
                    throw new RuntimeException('Enter the academic year as YYYY-YYYY and choose the semester.');
                }
                if ($start && $end && $end < $start) throw new RuntimeException('The end date cannot be before the start date.');
                $pdo->beginTransaction();
                if ($termStatus === 'Active') {
                    $pdo->exec("UPDATE academic_terms SET status = 'Completed' WHERE status = 'Active'");
                }
                if ($id = crad_post_int('id')) {
                    $pdo->prepare('UPDATE academic_terms SET academic_year = ?, semester = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?')->execute([$year, $semester, $start, $end, $termStatus, $id]);
                } else {
                    $pdo->prepare('INSERT INTO academic_terms (academic_year, semester, start_date, end_date, status) VALUES (?, ?, ?, ?, ?)')->execute([$year, $semester, $start, $end, $termStatus]);
                }
                $pdo->commit();
                break;
            case 'save_period':
                $termId = crad_post_int('academic_term_id');
                $key = crad_post_str('milestone_key', 40);
                $deadline = crad_clean_date($_POST['deadline'] ?? '');
                $start = crad_clean_date($_POST['start_date'] ?? '');
                if (!$termId || !isset(crad_milestone_definitions()[$key]) || !$deadline) throw new RuntimeException('Choose the term and milestone and enter the deadline.');
                if ($start && $start > $deadline) throw new RuntimeException('The start date cannot be after the deadline.');
                $label = crad_post_str('label', 150) ?: crad_milestone_definitions()[$key]['label'];
                $pdo->prepare(
                    'INSERT INTO submission_periods (academic_term_id, milestone_key, label, start_date, deadline) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE label = VALUES(label), start_date = VALUES(start_date), deadline = VALUES(deadline)'
                )->execute([$termId, $key, $label, $start, $deadline]);
                if (($_POST['apply_to_projects'] ?? '') === '1') {
                    $pdo->prepare(
                        'UPDATE research_milestones m JOIN research_proposal_submissions p ON p.id = m.proposal_id
                         SET m.due_date = ? WHERE m.milestone_key = ? AND m.completed_at IS NULL AND p.academic_term_id IN (
                            SELECT id FROM academic_terms WHERE academic_year = (SELECT academic_year FROM academic_terms WHERE id = ?))'
                    )->execute([$deadline, $key, $termId]);
                }
                break;
            case 'delete_period':
                $pdo->prepare('DELETE FROM submission_periods WHERE id = ?')->execute([crad_post_int('id')]);
                break;
            case 'save_requirement':
                $name = crad_post_str('name', 150);
                $appliesTo = crad_post_str('applies_to', 20);
                if ($name === '' || !in_array($appliesTo, ['Proposal', 'Final', 'Funding'], true)) throw new RuntimeException('Enter the requirement name and stage.');
                $values = [$name, crad_post_str('description', 500) ?: null, $appliesTo, ($_POST['is_required'] ?? '') === '1' ? 1 : 0, crad_post_int('sort_order'), $status];
                if ($id = crad_post_int('id')) {
                    $pdo->prepare('UPDATE requirement_types SET name = ?, description = ?, applies_to = ?, is_required = ?, sort_order = ?, status = ? WHERE id = ?')->execute(array_merge($values, [$id]));
                } else {
                    $pdo->prepare('INSERT INTO requirement_types (name, description, applies_to, is_required, sort_order, status) VALUES (?, ?, ?, ?, ?, ?)')->execute($values);
                }
                break;
            case 'save_category':
                $name = crad_post_str('name', 100);
                if ($name === '') throw new RuntimeException('Enter the category name.');
                if ($id = crad_post_int('id')) {
                    $pdo->prepare('UPDATE research_categories SET name = ?, sort_order = ?, status = ? WHERE id = ?')->execute([$name, crad_post_int('sort_order'), $status, $id]);
                } else {
                    $pdo->prepare('INSERT INTO research_categories (name, sort_order, status) VALUES (?, ?, ?)')->execute([$name, crad_post_int('sort_order'), $status]);
                }
                break;
            case 'save_workflow':
                $numbers = ['review_days' => [1, 120], 'revision_days' => [1, 120], 'reminder_days_before' => [1, 30], 'default_max_advisees' => [1, 30], 'default_max_panels' => [1, 40]];
                foreach ($numbers as $key => [$min, $max]) {
                    $value = crad_post_int($key);
                    if ($value < $min || $value > $max) throw new RuntimeException('Enter values within the allowed ranges.');
                    crad_setting_save($key, (string) $value);
                }
                crad_setting_save('email_notifications', ($_POST['email_notifications'] ?? '') === '1' ? '1' : '0');
                break;
            default:
                throw new RuntimeException('Unknown action.');
        }
        crad_audit('config.' . $action, 'config', json_encode(array_diff_key($_POST, ['csrf_token' => 1]), JSON_UNESCAPED_UNICODE));
        crad_flash('success', 'Configuration saved.');
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        crad_flash('error', $exception->getMessage());
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        crad_flash('error', $exception->getCode() === '23000' ? 'That code or name already exists.' : 'The configuration could not be saved.');
    }
    crad_redirect($back . $returnTab);
}

$departments = crad_departments(false);
$programs = crad_programs(false);
$terms = crad_terms();

crad_page_start('System Configuration');
echo crad_page_header('Supporting service · User & Access Management', 'System configuration', 'Academic programs, departments, academic years and semesters, submission periods, requirement checklists and workflow settings.');
echo crad_tabs($tabs, $tab);

/** Renders a small editable table + dialog for simple lists. */
function crad_config_button(string $dialog, array $data, string $label = 'Edit', string $style = 'secondary small'): string
{
    return '<button type="button" class="crad-btn ' . $style . '" data-open="' . e($dialog) . '" data-fill=\'' . e(json_encode($data)) . '\'>' . e($label) . '</button>';
}
?>

<?php if ($tab === 'academic'): ?>
<div class="crad-two-col">
    <section class="crad-card">
        <div class="crad-card-head"><div><h2>Departments</h2></div><?= crad_config_button('departmentDialog', ['id' => 0, 'status' => 'Active'], '+ Add', 'small') ?></div>
        <table class="crad-table"><thead><tr><th>Code</th><th>Name</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($departments as $row): ?>
            <tr><td><?= e($row['code']) ?></td><td><?= e($row['name']) ?></td><td><?= crad_badge($row['status']) ?></td><td><?= crad_config_button('departmentDialog', $row) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </section>
    <section class="crad-card">
        <div class="crad-card-head"><div><h2>Academic programs</h2></div><?= crad_config_button('programDialog', ['id' => 0, 'status' => 'Active'], '+ Add', 'small') ?></div>
        <table class="crad-table"><thead><tr><th>Code</th><th>Program</th><th>Department</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($programs as $row): ?>
            <tr><td><?= e($row['code']) ?></td><td class="crad-small"><?= e($row['name']) ?></td><td class="crad-small"><?= e($row['department_name'] ?: '—') ?></td><td><?= crad_badge($row['status']) ?></td>
                <td><?= crad_config_button('programDialog', array_intersect_key($row, array_flip(['id', 'code', 'name', 'department_id', 'status']))) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </section>
</div>
<dialog class="crad-dialog" id="departmentDialog"><form method="post"><h2>Department</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_department"><input type="hidden" name="return_tab" value="academic"><input type="hidden" name="id">
    <div class="crad-form-grid"><label class="crad-field">Code<input name="code" maxlength="20" required></label><label class="crad-field">Name<input name="name" maxlength="150" required></label>
        <label class="crad-field">Status<select name="status"><option>Active</option><option>Inactive</option></select></label></div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div></form></dialog>
<dialog class="crad-dialog" id="programDialog"><form method="post"><h2>Academic program</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_program"><input type="hidden" name="return_tab" value="academic"><input type="hidden" name="id">
    <div class="crad-form-grid"><label class="crad-field">Code<input name="code" maxlength="20" required></label><label class="crad-field full">Name<input name="name" maxlength="200" required></label>
        <label class="crad-field">Department<select name="department_id"><?= crad_options(array_map(static fn($d) => $d['name'], $departments), '', true, '—') ?></select></label>
        <label class="crad-field">Status<select name="status"><option>Active</option><option>Inactive</option></select></label></div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div></form></dialog>

<?php elseif ($tab === 'terms'): ?>
<section class="crad-card">
    <div class="crad-card-head"><div><h2>Academic years and semesters</h2><p>Only one term can be active. New research defaults to the active term.</p></div><?= crad_config_button('termDialog', ['id' => 0, 'term_status' => 'Upcoming', 'semester' => 'First Semester'], '+ Add term', '') ?></div>
    <table class="crad-table"><thead><tr><th>Academic year</th><th>Semester</th><th>Start</th><th>End</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($terms as $row): ?>
        <tr><td><?= e($row['academic_year']) ?></td><td><?= e($row['semester']) ?></td><td><?= e(crad_date($row['start_date'])) ?></td><td><?= e(crad_date($row['end_date'])) ?></td><td><?= crad_badge($row['status'], $row['status'] === 'Active' ? 'good' : 'neutral') ?></td>
            <td><?= crad_config_button('termDialog', ['id' => $row['id'], 'academic_year' => $row['academic_year'], 'semester' => $row['semester'], 'start_date' => $row['start_date'], 'end_date' => $row['end_date'], 'term_status' => $row['status']]) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
<dialog class="crad-dialog" id="termDialog"><form method="post"><h2>Academic term</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_term"><input type="hidden" name="return_tab" value="terms"><input type="hidden" name="id">
    <div class="crad-form-grid"><label class="crad-field">Academic year<input name="academic_year" pattern="\d{4}-\d{4}" placeholder="2027-2028" required></label>
        <label class="crad-field">Semester<select name="semester"><option>First Semester</option><option>Second Semester</option><option>Summer</option></select></label>
        <label class="crad-field">Start date<input type="date" name="start_date"></label><label class="crad-field">End date<input type="date" name="end_date"></label>
        <label class="crad-field">Status<select name="term_status"><option>Upcoming</option><option>Active</option><option>Completed</option></select></label></div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div></form></dialog>

<?php elseif ($tab === 'periods'): ?>
<?php $periods = $pdo->query("SELECT sp.*, CONCAT(t.academic_year, ' · ', t.semester) AS term_label FROM submission_periods sp JOIN academic_terms t ON t.id = sp.academic_term_id ORDER BY t.start_date DESC, sp.deadline")->fetchAll(PDO::FETCH_ASSOC); ?>
<section class="crad-card">
    <div class="crad-card-head"><div><h2>Submission periods and milestone deadlines</h2><p>Each project's milestones take their deadlines from its term (or the next term that defines the milestone).</p></div><?= crad_config_button('periodDialog', ['id' => 0], '+ Add period', '') ?></div>
    <table class="crad-table"><thead><tr><th>Term</th><th>Milestone</th><th>Label</th><th>Opens</th><th>Deadline</th><th></th></tr></thead><tbody>
    <?php foreach ($periods as $row): ?>
        <tr><td class="crad-small"><?= e($row['term_label']) ?></td><td class="crad-small"><?= e(crad_milestone_definitions()[$row['milestone_key']]['label'] ?? $row['milestone_key']) ?></td><td><?= e($row['label']) ?></td>
            <td class="crad-small"><?= e(crad_date($row['start_date'])) ?></td><td><strong><?= e(crad_date($row['deadline'])) ?></strong></td>
            <td class="crad-nowrap"><?= crad_config_button('periodDialog', ['academic_term_id' => $row['academic_term_id'], 'milestone_key' => $row['milestone_key'], 'label' => $row['label'], 'start_date' => $row['start_date'], 'deadline' => $row['deadline']]) ?>
                <form method="post" class="crad-inline-form" data-confirm="Remove this period?"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="delete_period"><input type="hidden" name="return_tab" value="periods"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="crad-btn danger small">Remove</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
<dialog class="crad-dialog" id="periodDialog"><form method="post"><h2>Submission period</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_period"><input type="hidden" name="return_tab" value="periods">
    <div class="crad-form-grid">
        <label class="crad-field">Academic term<select name="academic_term_id" required><?= crad_options(array_map(static fn($t) => $t['label'], $terms), '', true, 'Choose') ?></select></label>
        <label class="crad-field">Milestone<select name="milestone_key" required><?= crad_options(array_map(static fn($m) => $m['label'], crad_milestone_definitions()), '', true, 'Choose') ?></select></label>
        <label class="crad-field full">Label<input name="label" maxlength="150" placeholder="Defaults to the milestone name"></label>
        <label class="crad-field">Opens<input type="date" name="start_date"></label><label class="crad-field">Deadline<input type="date" name="deadline" required></label>
        <label class="crad-check full"><input type="checkbox" name="apply_to_projects" value="1"> Also update the pending milestone of existing projects in this academic year</label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div></form></dialog>

<?php elseif ($tab === 'requirements'): ?>
<?php $requirements = $pdo->query("SELECT * FROM requirement_types ORDER BY FIELD(applies_to, 'Proposal', 'Final', 'Funding'), sort_order, name")->fetchAll(PDO::FETCH_ASSOC); ?>
<section class="crad-card">
    <div class="crad-card-head"><div><h2>Requirement checklists</h2><p>Documents required at each stage: proposal submission, final requirements and funding requests.</p></div><?= crad_config_button('requirementDialog', ['id' => 0, 'applies_to' => 'Proposal', 'is_required' => '1', 'status' => 'Active'], '+ Add requirement', '') ?></div>
    <table class="crad-table"><thead><tr><th>Stage</th><th>Requirement</th><th>Required</th><th>Order</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($requirements as $row): ?>
        <tr><td><?= crad_badge($row['applies_to'], 'info') ?></td><td><strong><?= e($row['name']) ?></strong><div class="crad-muted crad-small"><?= e($row['description'] ?: '') ?></div></td>
            <td><?= (int) $row['is_required'] ? 'Yes' : 'Optional' ?></td><td><?= (int) $row['sort_order'] ?></td><td><?= crad_badge($row['status']) ?></td>
            <td><?= crad_config_button('requirementDialog', array_intersect_key($row, array_flip(['id', 'name', 'description', 'applies_to', 'is_required', 'sort_order', 'status']))) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
<dialog class="crad-dialog" id="requirementDialog"><form method="post"><h2>Requirement</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_requirement"><input type="hidden" name="return_tab" value="requirements"><input type="hidden" name="id">
    <div class="crad-form-grid">
        <label class="crad-field full">Name<input name="name" maxlength="150" required></label>
        <label class="crad-field full">Description<input name="description" maxlength="500"></label>
        <label class="crad-field">Stage<select name="applies_to"><option>Proposal</option><option>Final</option><option>Funding</option></select></label>
        <label class="crad-field">Order<input type="number" name="sort_order" min="0" max="999"></label>
        <label class="crad-field">Status<select name="status"><option>Active</option><option>Inactive</option></select></label>
        <label class="crad-check"><input type="checkbox" name="is_required" value="1"> Required</label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div></form></dialog>

<?php elseif ($tab === 'categories'): ?>
<?php $categories = $pdo->query('SELECT * FROM research_categories ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC); ?>
<section class="crad-card">
    <div class="crad-card-head"><div><h2>Research categories</h2></div><?= crad_config_button('categoryDialog', ['id' => 0, 'status' => 'Active', 'sort_order' => 10], '+ Add category', '') ?></div>
    <table class="crad-table"><thead><tr><th>Category</th><th>Order</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($categories as $row): ?>
        <tr><td><?= e($row['name']) ?></td><td><?= (int) $row['sort_order'] ?></td><td><?= crad_badge($row['status']) ?></td><td><?= crad_config_button('categoryDialog', $row) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
<dialog class="crad-dialog" id="categoryDialog"><form method="post"><h2>Research category</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_category"><input type="hidden" name="return_tab" value="categories"><input type="hidden" name="id">
    <div class="crad-form-grid"><label class="crad-field">Name<input name="name" maxlength="100" required></label><label class="crad-field">Order<input type="number" name="sort_order" min="0"></label>
        <label class="crad-field">Status<select name="status"><option>Active</option><option>Inactive</option></select></label></div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div></form></dialog>

<?php elseif ($tab === 'workflow'): ?>
<section class="crad-card">
    <h2>Workflow settings</h2>
    <p class="crad-sub">Targets and defaults used by the review workflow, the reminders and the AI capabilities.</p>
    <form method="post">
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_workflow"><input type="hidden" name="return_tab" value="workflow">
        <div class="crad-form-grid">
            <label class="crad-field">Review target (days)<input type="number" name="review_days" min="1" max="120" value="<?= crad_setting_int('review_days', 14) ?>"><span class="crad-hint">Default review due date; reviews slower than this are flagged.</span></label>
            <label class="crad-field">Revision period (days)<input type="number" name="revision_days" min="1" max="120" value="<?= crad_setting_int('revision_days', 14) ?>"><span class="crad-hint">Default deadline when returning a proposal for revision.</span></label>
            <label class="crad-field">Reminder lead time (days)<input type="number" name="reminder_days_before" min="1" max="30" value="<?= crad_setting_int('reminder_days_before', 3) ?>"><span class="crad-hint">Deadline reminders are sent this many days before.</span></label>
            <label class="crad-field">Default max advisees<input type="number" name="default_max_advisees" min="1" max="30" value="<?= crad_setting_int('default_max_advisees', 5) ?>"></label>
            <label class="crad-field">Default max panels<input type="number" name="default_max_panels" min="1" max="40" value="<?= crad_setting_int('default_max_panels', 8) ?>"></label>
            <label class="crad-check full"><input type="checkbox" name="email_notifications" value="1"<?= crad_setting('email_notifications', '1') === '1' ? ' checked' : '' ?>> Also send notifications by email (requires the SMTP settings in Security Settings)</label>
        </div>
        <div class="crad-form-actions"><button class="crad-btn">Save settings</button></div>
    </form>
</section>
<?php endif; ?>
<?php
crad_page_end();
