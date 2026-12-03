<?php
/* User & Access Management – database and research-document backup and recovery (PDF 4.1). Super Admin only. */
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/backup.php';
require_permission('backup.manage');

// Download a backup file.
if (($name = crad_get_str('download', 80)) !== '') {
    $path = crad_backup_path($name);
    if (!$path) {
        crad_forbidden('Backup file not found.', 'Backup not available');
    }
    crad_audit('backup.download', 'backup', $name);
    crad_stream_file($path, $name, str_ends_with($name, '.zip') ? 'application/zip' : 'application/sql');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crad_require_post_token('backup.php');
    $action = (string) ($_POST['form_action'] ?? '');
    @set_time_limit(300);
    try {
        if ($action === 'backup_db') {
            $file = crad_backup_database();
            crad_audit('backup.database', 'backup', $file);
            crad_flash('success', 'Database backup created: ' . $file);
        } elseif ($action === 'backup_files') {
            $file = crad_backup_documents();
            crad_audit('backup.documents', 'backup', $file);
            crad_flash('success', 'Document backup created: ' . $file);
        } elseif ($action === 'restore') {
            $name = crad_post_str('file', 80);
            $path = crad_backup_path($name);
            if (!$path) {
                throw new RuntimeException('Choose an existing backup file.');
            }
            if (crad_post_str('confirm', 20) !== 'RESTORE') {
                throw new RuntimeException('Type RESTORE to confirm the recovery.');
            }
            if (str_ends_with($name, '.zip')) {
                $count = crad_restore_documents($path);
                crad_audit('backup.restore_documents', 'backup', $name . ': ' . $count . ' file(s)');
                crad_flash('success', 'Restored ' . $count . ' document file(s) from ' . $name . '. A safety backup of the previous files was created first.');
            } else {
                [$count, $safety] = crad_restore_database($path);
                crad_audit('backup.restore_database', 'backup', $name . ': ' . $count . ' statements (safety backup ' . $safety . ')');
                crad_flash('success', 'Database restored from ' . $name . ' (' . $count . ' statements). The data before the restore was saved as ' . $safety . '.');
            }
        } elseif ($action === 'upload') {
            $file = $_FILES['backup'] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Choose a CRAD backup file to upload.');
            }
            $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
            if ($ext === 'sql') {
                $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 40);
                if (!str_starts_with($head, '-- CRAD database backup')) {
                    throw new RuntimeException('Only database backups created by CRAD can be uploaded.');
                }
                $target = 'crad-db-' . date('Ymd-His') . '-uploaded.sql';
            } elseif ($ext === 'zip') {
                $zip = new ZipArchive();
                if ($zip->open($file['tmp_name']) !== true || strpos((string) $zip->getArchiveComment(), 'CRAD research documents backup') !== 0) {
                    throw new RuntimeException('Only document backups created by CRAD can be uploaded.');
                }
                $zip->close();
                $target = 'crad-files-' . date('Ymd-His') . '-uploaded.zip';
            } else {
                throw new RuntimeException('Upload a .sql or .zip backup created by CRAD.');
            }
            move_uploaded_file($file['tmp_name'], crad_backup_dir() . DIRECTORY_SEPARATOR . $target);
            crad_audit('backup.upload', 'backup', $target);
            crad_flash('success', 'Backup uploaded as ' . $target . '. You can now restore it.');
        } elseif ($action === 'delete') {
            $name = crad_post_str('file', 80);
            $path = crad_backup_path($name);
            if (!$path) {
                throw new RuntimeException('Backup file not found.');
            }
            unlink($path);
            crad_audit('backup.delete', 'backup', $name);
            crad_flash('success', 'Backup deleted: ' . $name);
        }
    } catch (Throwable $exception) {
        error_log('Backup action failed: ' . $exception->getMessage());
        crad_flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'The backup operation failed: ' . $exception->getMessage());
    }
    crad_redirect('backup.php');
}

$files = crad_backup_files();
$lastDb = array_values(array_filter($files, static fn($f) => $f['type'] === 'Database'))[0] ?? null;
$lastFiles = array_values(array_filter($files, static fn($f) => $f['type'] === 'Documents'))[0] ?? null;

crad_page_start('Backup & Recovery');
echo crad_page_header('Supporting service · User & Access Management', 'Backup and recovery', 'Database and research-document backups. Backup files contain confidential research data and are restricted to the Super Admin.');
?>
<div class="crad-stats">
    <?= crad_stat('Last database backup', $lastDb ? crad_relative_days(date('Y-m-d', $lastDb['time'])) : 'Never', $lastDb ? date('M j, Y g:i A', $lastDb['time']) : 'Create one now', null, $lastDb && time() - $lastDb['time'] < 7 * 86400 ? 'good' : 'warn') ?>
    <?= crad_stat('Last document backup', $lastFiles ? crad_relative_days(date('Y-m-d', $lastFiles['time'])) : 'Never', $lastFiles ? date('M j, Y g:i A', $lastFiles['time']) : 'Create one now', null, $lastFiles && time() - $lastFiles['time'] < 7 * 86400 ? 'good' : 'warn') ?>
    <?= crad_stat('Stored backups', count($files), crad_file_size_label(array_sum(array_column($files, 'size')))) ?>
</div>
<div class="crad-layout">
    <div>
        <section class="crad-card">
            <div class="crad-card-head">
                <div><h2>Backups</h2><p>Stored in <code>storage/backups</code> (web access denied). Download copies to secure offline storage.</p></div>
                <div class="crad-head-actions">
                    <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="backup_db"><button class="crad-btn">Back up database</button></form>
                    <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="backup_files"><button class="crad-btn secondary">Back up documents</button></form>
                </div>
            </div>
            <?php if (!$files): ?><?= crad_empty('No backups yet', 'Create a database and a document backup.', '💾') ?><?php else: ?>
            <div class="crad-table-wrap"><table class="crad-table">
                <thead><tr><th>File</th><th>Type</th><th>Size</th><th>Created</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($files as $file): ?>
                    <tr>
                        <td><strong><?= e($file['name']) ?></strong></td><td><?= crad_badge($file['type'], $file['type'] === 'Database' ? 'info' : 'neutral') ?></td>
                        <td><?= e(crad_file_size_label($file['size'])) ?></td><td class="crad-small"><?= e(date('M j, Y g:i A', $file['time'])) ?></td>
                        <td class="crad-nowrap">
                            <a class="crad-btn secondary small" href="?download=<?= e(urlencode($file['name'])) ?>">Download</a>
                            <button class="crad-btn warn small" data-open="restoreDialog" data-fill='<?= e(json_encode(['file' => $file['name'], 'file_label' => $file['name']])) ?>'>Restore</button>
                            <form method="post" class="crad-inline-form" data-confirm="Delete this backup file permanently?"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="delete"><input type="hidden" name="file" value="<?= e($file['name']) ?>"><button class="crad-btn danger small">Delete</button></form>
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
            <h2>Recovery procedure</h2>
            <ol class="crad-small" style="line-height:1.6;padding-left:18px;margin:8px 0 0">
                <li>Back up the database and documents regularly (at least weekly and before major changes).</li>
                <li>Download the backups and keep them in a secure, access-controlled location.</li>
                <li>To recover on this server, choose a backup and click <strong>Restore</strong>, then type <strong>RESTORE</strong>. A safety backup of the current data is taken first.</li>
                <li>To recover on a new server, install CRAD, upload the backup files here and restore them, or import the <code>.sql</code> file with the MySQL client.</li>
                <li>Restore the matching document backup so stored files match the database records.</li>
            </ol>
        </section>
        <section class="crad-card">
            <h2>Upload a backup</h2>
            <p class="crad-sub">Only backups created by CRAD (.sql or .zip) are accepted.</p>
            <form method="post" enctype="multipart/form-data">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="upload">
                <label class="crad-field">Backup file<input type="file" name="backup" accept=".sql,.zip" required></label>
                <div class="crad-form-actions"><button class="crad-btn secondary">Upload</button></div>
            </form>
        </section>
    </aside>
</div>
<dialog class="crad-dialog" id="restoreDialog"><form method="post">
    <h2>Restore <span data-text="file_label"></span></h2>
    <div class="crad-alert bad crad-small">Restoring a database backup replaces all current CRAD data with the data in the backup. Records created after the backup will be lost (a safety backup is taken first).</div>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="restore"><input type="hidden" name="file">
    <label class="crad-field">Type RESTORE to confirm<input type="text" name="confirm" required pattern="RESTORE" autocomplete="off"></label>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn danger">Restore</button></div>
</form></dialog>
<?php
crad_page_end();
