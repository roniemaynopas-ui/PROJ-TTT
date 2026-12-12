<?php
/**
 * MatiSafe - Resident: Report an incident.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$userId = (int) $_SESSION['user_id'];
$error = '';
$success = '';
$form = [
    'incident_type' => '', 'title' => '', 'description' => '',
    'barangay_id' => $_SESSION['barangay_id'] ?? '', 'specific_location' => '',
    'incident_datetime' => date('Y-m-d\TH:i'), 'latitude' => '', 'longitude' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security token expired. Please reload and try again.';
    } else {
        foreach ($form as $k => $_) {
            if (isset($_POST[$k])) $form[$k] = trim($_POST[$k]);
        }

        // Validate upload first.
        $up = validate_incident_upload($_FILES['photo'] ?? []);
        if (!$up['ok']) {
            $error = $up['error'];
        } elseif ($form['incident_type'] === '' || $form['title'] === '' || $form['description'] === '' || (int)$form['barangay_id'] <= 0) {
            $error = 'Please complete all required fields.';
        } else {
            $lat = $form['latitude'] !== '' ? $form['latitude'] : null;
            $lng = $form['longitude'] !== '' ? $form['longitude'] : null;
            $stmt = db()->prepare(
                "INSERT INTO incident_reports
                 (user_id, incident_type, title, description, barangay_id, specific_location,
                  incident_datetime, latitude, longitude, photo_path, status, client_ref)
                 VALUES (?,?,?,?,?,?,?,?,?,?,'submitted',?)"
            );
            $stmt->execute([
                $userId, $form['incident_type'], $form['title'], $form['description'],
                (int)$form['barangay_id'], $form['specific_location'],
                $form['incident_datetime'] ? date('Y-m-d H:i:s', strtotime($form['incident_datetime'])) : date('Y-m-d H:i:s'),
                $lat, $lng, $up['path'], gen_client_ref(),
            ]);
            $newId = (int) db()->lastInsertId();

            // Initial status history entry.
            db()->prepare("INSERT INTO incident_status_history (incident_id, old_status, new_status, remarks, changed_by) VALUES (?,?,?,? ,?)")
                ->execute([$newId, null, 'submitted', 'Resident submitted report online.', $userId]);

            log_audit('INCIDENT_SUBMIT', 'incidents', 'Submitted incident #' . $newId . ' (' . $form['incident_type'] . ')');
            $success = 'Your incident report has been submitted. Reference: ' . gen_client_ref_for($newId);
            // Reset form for a fresh submission.
            $form = array_map(fn($_) => '', $form);
            $form['barangay_id'] = $_SESSION['barangay_id'] ?? '';
            $form['incident_datetime'] = date('Y-m-d\TH:i');
        }
    }
}

$barangays = barangays_list();
$pageTitle = 'Report Incident';
$activeNav = 'report';
require __DIR__ . '/../includes/header.php';

/** Show the stored client_ref for a freshly created report. */
function gen_client_ref_for(int $id): string {
    $s = db()->prepare('SELECT client_ref FROM incident_reports WHERE id = ?');
    $s->execute([$id]);
    return $s->fetchColumn() ?: ('#' . $id);
}
?>

<div class="page-head-row">
    <div>
        <h2 class="page-title">Report an Incident</h2>
        <p class="muted">Report emergencies so responders can act quickly. Provide accurate location details.</p>
    </div>
</div>

<?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>

<div class="grid-2">
    <form class="card" method="post" action="<?php echo e(base_url('resident/report-incident.php')); ?>" enctype="multipart/form-data" id="incidentForm" novalidate>
        <?php echo csrf_field(); ?>

        <div class="field">
            <label for="incident_type">Incident type *</label>
            <select id="incident_type" name="incident_type" required>
                <option value="">— Select type —</option>
                <option value="flooding"        <?php echo $form['incident_type']==='flooding'?'selected':''; ?>>Flooding</option>
                <option value="fallen_tree"    <?php echo $form['incident_type']==='fallen_tree'?'selected':''; ?>>Fallen Tree</option>
                <option value="blocked_road"   <?php echo $form['incident_type']==='blocked_road'?'selected':''; ?>>Blocked Road</option>
                <option value="landslide"      <?php echo $form['incident_type']==='landslide'?'selected':''; ?>>Landslide</option>
                <option value="fire"           <?php echo $form['incident_type']==='fire'?'selected':''; ?>>Fire</option>
                <option value="building_damage"<?php echo $form['incident_type']==='building_damage'?'selected':''; ?>>Building Damage</option>
                <option value="other"          <?php echo $form['incident_type']==='other'?'selected':''; ?>>Other Emergency</option>
            </select>
        </div>

        <div class="field">
            <label for="title">Incident title *</label>
            <input type="text" id="title" name="title" value="<?php echo e($form['title']); ?>" required maxlength="200">
        </div>

        <div class="field">
            <label for="description">Description *</label>
            <textarea id="description" name="description" rows="4" required><?php echo e($form['description']); ?></textarea>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="barangay_id">Barangay *</label>
                <select id="barangay_id" name="barangay_id" required>
                    <option value="">— Select —</option>
                    <?php foreach ($barangays as $b): ?>
                    <option value="<?php echo (int)$b['id']; ?>" <?php echo (int)$form['barangay_id']===(int)$b['id']?'selected':''; ?>><?php echo e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="incident_datetime">Date &amp; time *</label>
                <input type="datetime-local" id="incident_datetime" name="incident_datetime" value="<?php echo e($form['incident_datetime']); ?>" required>
            </div>
        </div>

        <div class="field">
            <label for="specific_location">Specific location</label>
            <input type="text" id="specific_location" name="specific_location" value="<?php echo e($form['specific_location']); ?>" placeholder="Street, landmark, building…">
        </div>

        <div class="field">
            <label>GPS coordinates (optional)</label>
            <div class="gps-row">
                <input type="text" id="latitude" name="latitude" value="<?php echo e($form['latitude']); ?>" placeholder="Latitude" readonly>
                <input type="text" id="longitude" name="longitude" value="<?php echo e($form['longitude']); ?>" placeholder="Longitude" readonly>
                <button type="button" class="btn btn-sm btn-ghost" id="captureGps"><?php echo ms_icon('locate'); ?> Capture</button>
            </div>
            <p class="muted small" id="gpsHint">Click "Capture" to attach your current location (requires permission).</p>
        </div>

        <div class="field">
            <label for="photo">Attach a photo (optional, max 5 MB, JPG/PNG/WEBP/GIF)</label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp,image/gif">
        </div>

        <button type="submit" class="btn btn-primary btn-block"><?php echo ms_icon('report'); ?> Submit Report</button>
    </form>

    <aside class="card note-card">
        <h4>Before you submit</h4>
        <ul class="bullet">
            <li>Only report incidents you have personally witnessed.</li>
            <li>Do not put yourself in danger to gather information.</li>
            <li>For life-threatening emergencies, call the hotline first, then file this report.</li>
            <li>Uploaded photos may be used by responders to assess the situation.</li>
            <li>You can track the status of your report under <a href="<?php echo e(base_url('resident/my-reports.php')); ?>">My Reports</a>.</li>
        </ul>
        <p class="muted small">If you lose connectivity, your report is saved locally and synced automatically when you reconnect (see the Offline indicator).</p>
    </aside>
</div>

<script>
document.getElementById('captureGps').addEventListener('click', function () {
    if (!navigator.geolocation) { document.getElementById('gpsHint').textContent = 'Geolocation not supported by this browser.'; return; }
    this.disabled = true; this.textContent = 'Locating…';
    navigator.geolocation.getCurrentPosition(function (pos) {
        document.getElementById('latitude').value  = pos.coords.latitude.toFixed(6);
        document.getElementById('longitude').value = pos.coords.longitude.toFixed(6);
        document.getElementById('gpsHint').textContent = 'Location captured.';
        var b = document.getElementById('captureGps'); b.disabled = false; b.innerHTML = '<?php echo ms_icon('locate'); ?> Capture';
    }, function (err) {
        document.getElementById('gpsHint').textContent = 'Could not capture location: ' + err.message;
        var b = document.getElementById('captureGps'); b.disabled = false; b.innerHTML = '<?php echo ms_icon('locate'); ?> Capture';
    }, { enableHighAccuracy: true, timeout: 10000 });
});

// Offline submission: if the browser is offline, queue the report locally
// instead of posting to the server. It syncs automatically when reconnected.
document.getElementById('incidentForm').addEventListener('submit', function (ev) {
    if (navigator.onLine) return;            // let the normal PHP POST proceed
    ev.preventDefault();
    var form = this;
    var photoInput = document.getElementById('photo');
    var file = photoInput && photoInput.files && photoInput.files[0];
    function finish(photoDataUrl) {
        var ref = MatiSafe.Offline.queueFromForm(form, photoDataUrl);
        MatiSafe.toast('You are offline. Report saved locally (ref ' + ref + '). It will be delivered when you reconnect.', 'info');
        setTimeout(function () { window.location.href = '<?php echo e(base_url("resident/my-reports.php?pending=1")); ?>'; }, 1200);
    }
    if (file) { MatiSafe.Offline.downscaleImage(file, finish); } else { finish(null); }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
