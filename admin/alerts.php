<?php
/**
 * MatiSafe - Admin: Alert management.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/push_notifications.php';
require_admin();

$adminId = (int) $_SESSION['user_id'];
$msg = ''; $err = '';
$sendPublishedPush = static function (int $alertId) use (&$msg, &$err): void {
    $stmt = db()->prepare('SELECT * FROM alerts WHERE id=? AND status=\'published\'');
    $stmt->execute([$alertId]);
    $alert = $stmt->fetch();
    if (!$alert) {
        $err = 'Alert was published, but its notification details could not be loaded.';
        error_log('MatiSafe push skipped: published alert #' . $alertId . ' could not be loaded.');
        return;
    }

    try {
        $result = push_send_alert($alert);
    } catch (Throwable $error) {
        error_log('MatiSafe push delivery failed for alert #' . $alertId . ': ' . $error->getMessage());
        $err = 'Alert was published, but push delivery failed. Check the server error log.';
        return;
    }
    log_audit('ALERT_PUSH', 'alerts', 'Push delivery for alert #' . $alertId . ': ' . (int) $result['sent'] . ' device(s) sent, ' . (int) $result['failed'] . ' failed');
    if ($result['message'] !== '') {
        $err = 'Alert was published, but no push message was sent: ' . $result['message'];
    } elseif ($result['failed'] > 0) {
        $err = 'Alert was published and sent to ' . (int) $result['sent'] . ' device(s); ' . (int) $result['failed'] . ' delivery attempt(s) failed. See the server error log.';
    } else {
        $msg = 'Alert published and delivered to ' . (int) $result['sent'] . ' subscribed device(s).';
    }
};

// ---- Handle actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $err = 'Security token expired. Please reload.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $id     = (int) ($_POST['id'] ?? 0);
            $title  = trim($_POST['title'] ?? '');
            $type   = trim($_POST['alert_type'] ?? '');
            $sev    = trim($_POST['severity'] ?? '');
            $desc   = trim($_POST['description'] ?? '');
            $act    = trim($_POST['recommended_action'] ?? '');
            $src    = trim($_POST['source'] ?? '');
            $auth   = trim($_POST['issuing_authority'] ?? '');
            $status = trim($_POST['status'] ?? 'draft');
            $expires= trim($_POST['expires_at'] ?? '');
            $bgy    = $_POST['barangays'] ?? [];

            if ($title === '' || $type === '' || $sev === '' || $desc === '') {
                $err = 'Title, type, severity and description are required.';
            } else {
                $expSql = $expires !== '' ? date('Y-m-d H:i:s', strtotime($expires)) : null;
                $notifyResidents = false;
                if ($id > 0) {
                    $previous = db()->prepare('SELECT status FROM alerts WHERE id=?');
                    $previous->execute([$id]);
                    $previousStatus = $previous->fetchColumn();
                    $notifyResidents = $status === 'published' && $previousStatus !== 'published';
                    $stmt = db()->prepare(
                        "UPDATE alerts SET title=?, alert_type=?, severity=?, description=?, recommended_action=?, source=?, issuing_authority=?, status=?, expires_at=?, published_at=IF(?='published',COALESCE(published_at,NOW()),published_at) WHERE id=?"
                    );
                    $stmt->execute([$title, $type, $sev, $desc, $act, $src, $auth, $status, $expSql, $status, $id]);
                    // Rebuild barangay mapping
                    db()->prepare('DELETE FROM alert_barangays WHERE alert_id=?')->execute([$id]);
                    log_audit('ALERT_UPDATE', 'alerts', 'Updated alert #' . $id . ': ' . $title);
                } else {
                    $stmt = db()->prepare(
                        "INSERT INTO alerts (title, alert_type, severity, description, recommended_action, source, issuing_authority, status, expires_at, published_at, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?, ?, ?)"
                    );
                    $pubAt = ($status === 'published') ? date('Y-m-d H:i:s') : null;
                    $stmt->execute([$title, $type, $sev, $desc, $act, $src, $auth, $status, $expSql, $pubAt, $adminId]);
                    $id = (int) db()->lastInsertId();
                    $notifyResidents = $status === 'published';
                    log_audit('ALERT_CREATE', 'alerts', 'Created alert #' . $id . ': ' . $title);
                }
                $insB = db()->prepare('INSERT IGNORE INTO alert_barangays (alert_id, barangay_id) VALUES (?,?)');
                foreach ($bgy as $bid) { $insB->execute([$id, (int)$bid]); }
                $msg = 'Alert saved.';
                if ($notifyResidents) $sendPublishedPush($id);
            }
        } elseif ($action === 'publish') {
            $id = (int) ($_POST['id'] ?? 0);
            $current = db()->prepare("SELECT status FROM alerts WHERE id=?");
            $current->execute([$id]);
            $previousStatus = $current->fetchColumn();
            if ($previousStatus === false) {
                $err = 'Alert not found.';
            } else {
                db()->prepare("UPDATE alerts SET status='published', published_at=COALESCE(published_at, NOW()) WHERE id=?")->execute([$id]);
                log_audit('ALERT_PUBLISH', 'alerts', 'Published alert #' . $id);
                $msg = 'Alert published — now visible to residents.';
                if ($previousStatus !== 'published') $sendPublishedPush($id);
            }
        } elseif ($action === 'deactivate') {
            $id = (int) ($_POST['id'] ?? 0);
            db()->prepare("UPDATE alerts SET status='deactivated' WHERE id=?")->execute([$id]);
            log_audit('ALERT_DEACTIVATE', 'alerts', 'Deactivated alert #' . $id);
            $msg = 'Alert deactivated.';
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            db()->prepare('DELETE FROM alerts WHERE id=?')->execute([$id]);
            log_audit('ALERT_DELETE', 'alerts', 'Deleted alert #' . $id);
            $msg = 'Alert deleted.';
        }
    }
}

// ---- Filters ----
$fStatus = $_GET['status'] ?? '';
$fSev    = $_GET['severity'] ?? '';
$fType   = $_GET['type'] ?? '';
$q       = trim($_GET['q'] ?? '');

$sql = "SELECT a.*, GROUP_CONCAT(b.name SEPARATOR ', ') AS barangays
        FROM alerts a LEFT JOIN alert_barangays ab ON ab.alert_id=a.id
        LEFT JOIN barangays b ON b.id=ab.barangay_id";
$where = []; $params = [];
if ($fStatus !== '') { $where[] = 'a.status=?'; $params[] = $fStatus; }
if ($fSev !== '')    { $where[] = 'a.severity=?'; $params[] = $fSev; }
if ($fType !== '')   { $where[] = 'a.alert_type=?'; $params[] = $fType; }
if ($q !== '')       { $where[] = '(a.title LIKE ? OR a.description LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' GROUP BY a.id ORDER BY a.created_at DESC';

$st = db()->prepare($sql); $st->execute($params);
$alerts = $st->fetchAll();

$barangays = barangays_list();

// Edit target
$editId = (int) ($_GET['edit'] ?? 0);
$editAlert = null;
if ($editId) {
    $es = db()->prepare('SELECT * FROM alerts WHERE id=?');
    $es->execute([$editId]);
    $editAlert = $es->fetch();
    if ($editAlert) {
        $eb = db()->prepare('SELECT barangay_id FROM alert_barangays WHERE alert_id=?');
        $eb->execute([$editId]);
        $editAlert['barangay_ids'] = array_column($eb->fetchAll(), 'barangay_id');
    }
}

$pageTitle = 'Disaster Alerts';
$activeNav = 'alerts';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div><h2 class="page-title">Alert Management</h2><p class="muted">Create, publish, and manage emergency alerts visible to residents.</p></div>
    <button class="btn btn-primary" onclick="openModal('alertModal')"><?php echo ms_icon('plus'); ?> New Alert</button>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<form class="card filter-bar" method="get">
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search title/description…">
    <select name="status">
        <option value="">All statuses</option>
        <?php foreach (['draft','published','deactivated','expired'] as $s): ?>
        <option value="<?php echo e($s); ?>" <?php echo $fStatus===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option>
        <?php endforeach; ?>
    </select>
    <select name="severity">
        <option value="">All severities</option>
        <?php foreach (['information','advisory','warning','emergency'] as $s): ?>
        <option value="<?php echo e($s); ?>" <?php echo $fSev===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option>
        <?php endforeach; ?>
    </select>
    <select name="type">
        <option value="">All types</option>
        <?php foreach (['earthquake','tsunami','flood','landslide','typhoon','storm_surge','fire','other'] as $s): ?>
        <option value="<?php echo e($s); ?>" <?php echo $fType===$s?'selected':''; ?>><?php echo e(alert_type_label($s)); ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-primary" type="submit"><?php echo ms_icon('search'); ?> Filter</button>
    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/alerts.php')); ?>">Reset</a>
</form>

<section class="card">
    <div class="card-head"><h3>All Alerts (<?php echo count($alerts); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Title</th><th>Type</th><th>Severity</th><th>Status</th><th>Published</th><th>Expires</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($alerts as $a): $si = severity_info($a['severity']); ?>
            <tr>
                <td><strong><?php echo e($a['title']); ?></strong><br><span class="muted small"><?php echo e($a['barangays'] ?: 'No barangays'); ?></span></td>
                <td><?php echo e(alert_type_label($a['alert_type'])); ?></td>
                <td><span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span></td>
                <td><?php echo e(ucfirst($a['status'])); ?></td>
                <td><?php echo e(fmt_date($a['published_at'])); ?></td>
                <td><?php echo e(fmt_date($a['expires_at'])); ?></td>
                <td class="row-actions">
                    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/alerts.php?edit=' . (int)$a['id'])); ?>">Edit</a>
                    <?php if ($a['status'] !== 'published'): ?>
                    <form method="post" onsubmit="return confirm('Publish this alert? It becomes visible to residents.')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                        <button class="btn btn-sm btn-primary">Publish</button>
                    </form>
                    <?php else: ?>
                    <form method="post" onsubmit="return confirm('Deactivate this alert?')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                        <button class="btn btn-sm btn-ghost">Deactivate</button>
                    </form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('Permanently delete this alert?')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                        <button class="btn btn-sm btn-danger"><?php echo ms_icon('trash'); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<!-- Modal: create / edit -->
<div class="modal" id="alertModal" <?php if ($editAlert) echo 'data-open'; ?>>
  <div class="modal-card wide">
    <div class="modal-head">
        <h3><?php echo $editAlert ? 'Edit Alert' : 'New Emergency Alert'; ?></h3>
        <button class="icon-btn" onclick="closeModal('alertModal')"><?php echo ms_icon('x'); ?></button>
    </div>
    <form method="post" action="<?php echo e(base_url('admin/alerts.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo $editAlert ? (int)$editAlert['id'] : 0; ?>">
        <div class="grid-2">
            <div class="field"><label>Title *</label><input type="text" name="title" required value="<?php echo e($editAlert['title'] ?? ''); ?>"></div>
            <div class="field"><label>Type *</label>
                <select name="alert_type" required>
                    <?php foreach (['earthquake','tsunami','flood','landslide','typhoon','storm_surge','fire','other'] as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo ($editAlert['alert_type'] ?? '')===$s?'selected':''; ?>><?php echo e(alert_type_label($s)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Severity *</label>
                <select name="severity" required>
                    <?php foreach (['information','advisory','warning','emergency'] as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo ($editAlert['severity'] ?? '')===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['draft','published','deactivated'] as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo ($editAlert['status'] ?? 'draft')===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Expiration date/time</label><input type="datetime-local" name="expires_at" value="<?php echo $editAlert && $editAlert['expires_at'] ? date('Y-m-d\TH:i', strtotime($editAlert['expires_at'])) : ''; ?>"></div>
            <div class="field"><label>Source</label><input type="text" name="source" value="<?php echo e($editAlert['source'] ?? ''); ?>" placeholder="e.g. PAGASA"></div>
        </div>
        <div class="field"><label>Issuing authority</label><input type="text" name="issuing_authority" value="<?php echo e($editAlert['issuing_authority'] ?? ''); ?>" placeholder="e.g. Mati City DRRMO"></div>
        <div class="field"><label>Description *</label><textarea name="description" rows="3" required><?php echo e($editAlert['description'] ?? ''); ?></textarea></div>
        <div class="field"><label>Recommended action</label><textarea name="recommended_action" rows="2"><?php echo e($editAlert['recommended_action'] ?? ''); ?></textarea></div>
        <div class="field">
            <label>Affected barangays</label>
            <div class="checkbox-grid">
                <?php foreach ($barangays as $b): $checked = $editAlert && in_array((int)$b['id'], $editAlert['barangay_ids'] ?? [], true); ?>
                <label class="chk"><input type="checkbox" name="barangays[]" value="<?php echo (int)$b['id']; ?>" <?php echo $checked?'checked':''; ?>> <?php echo e($b['name']); ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="closeModal('alertModal')">Cancel</button>
            <button type="submit" class="btn btn-primary"><?php echo ms_icon('check'); ?> Save Alert</button>
        </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
