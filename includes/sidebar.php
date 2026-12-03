<?php
/*
| Sidebar: shows only the modules the signed-in user type can open
| (see crad_modules() / crad_permission_matrix() in includes/auth.php).
*/
$cradCurrentPage = strtolower(basename($_SERVER['PHP_SELF']));
$cradSidebarUser = function_exists('crad_current_user') ? crad_current_user() : null;
$cradSidebarSections = [];
foreach (crad_modules() as $cradModuleKey => $cradModule) {
    if (crad_can_open_module($cradModuleKey)) {
        $cradSidebarSections[$cradModule['section']][$cradModuleKey] = $cradModule;
    }
}
$cradPageModule = crad_page_module_map()[$cradCurrentPage] ?? '';

// View-only users: hide every form that would submit changes on this page.
$cradPostRule = crad_post_permissions()[$cradCurrentPage] ?? null;
$cradReadOnly = is_string($cradPostRule) && $cradPostRule !== CRAD_POST_SELF_CHECKED && !can($cradPostRule);
?>
<aside class="sidebar" id="sidebar" role="navigation" aria-label="CRAD main navigation">

    <div class="sidebar-header">
        <a href="dashboard.php" aria-label="CRAD Home">
            <img src="logo.png" class="sidebar-logo" alt="CRAD Logo">
        </a>
        <div style="margin-top:8px; text-align:center;">
            <div class="office-name">CRAD</div>
            <div class="office-subtitle">Research Management System</div>
        </div>
        <?php if ($cradSidebarUser): ?>
            <div class="sidebar-user" title="Signed in as <?= e($cradSidebarUser['full_name']) ?>">
                <span class="sidebar-user-name"><?= e($cradSidebarUser['full_name']) ?></span>
                <span class="sidebar-user-role"><?= e($cradSidebarUser['role']) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <nav class="sidebar-nav">

        <?php foreach ($cradSidebarSections as $cradSectionName => $cradSectionModules): ?>
            <div class="sidebar-section">
                <div class="sidebar-section-title"><?= e($cradSectionName) ?></div>
                <ul class="sidebar-menu">
                    <?php foreach ($cradSectionModules as $cradModuleKey => $cradModule): ?>
                        <?php $cradIsActive = $cradPageModule === $cradModuleKey; ?>
                        <li>
                            <a href="<?= e($cradModule['url']) ?>"
                               class="sidebar-link <?= $cradIsActive ? 'active' : '' ?>"
                               <?= $cradIsActive ? 'aria-current="page"' : '' ?>>
                                <span class="menu-icon" aria-hidden="true"><?= $cradModule['icon'] ?></span>
                                <span class="menu-text"><?= e($cradModule['short'] ?? $cradModule['label']) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($cradSectionName === 'Account'): ?>
                        <li><a href="logout.php" class="sidebar-link logout"><span class="menu-icon" aria-hidden="true">↪</span><span class="menu-text">Logout</span></a></li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endforeach; ?>

    </nav>

</aside>
<?php if ($cradReadOnly): ?>
<style>
    body.crad-readonly form[method="post" i] { display: none !important; }
    body.crad-readonly [data-crad-manage] { display: none !important; }
</style>
<script>
    document.body.classList.add('crad-readonly');
    document.addEventListener('DOMContentLoaded', function () {
        var target = document.querySelector('main .content, main .crad-page, main');
        if (!target) return;
        var note = document.createElement('div');
        note.className = 'crad-alert warn';
        note.setAttribute('role', 'note');
        note.style.margin = '16px 0';
        note.textContent = 'View only: your account (<?= e(crad_current_role()) ?>) can view this module but cannot add, edit or delete records.';
        target.insertBefore(note, target.firstElementChild ? target.firstElementChild.nextSibling : null);
    });
</script>
<?php endif; ?>
<script src="assets/crad.js?v=2"
        data-timeout="<?= (int) SESSION_IDLE_TIMEOUT ?>"
        data-warning="<?= (int) SESSION_IDLE_WARNING ?>"
        data-csrf="<?= e(crad_csrf_token()) ?>"></script>
