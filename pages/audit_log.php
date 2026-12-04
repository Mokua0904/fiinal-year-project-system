<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';
if ($_SESSION['role'] !== 'Admin') { header("Location: dashboard.php"); exit(); }
$logs = $pdo->query("SELECT a.*, u.username FROM audit_log a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.id DESC LIMIT 200")->fetchAll();
require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>
<div class="sq-page">
    <div class="sq-dash-head"><div><h1 class="sq-h1">Audit log</h1><p class="sq-sub">Every sensitive action tied to a user and timestamp.</p></div></div>
    <div class="sq-card sq-card--flat">
        <table class="sq-table">
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
            <tbody>
                <?php foreach($logs as $l): ?>
                    <tr><td class="sq-mono"><?= date('M d H:i', strtotime($l['created_at'])) ?></td><td><?= htmlspecialchars($l['username'] ?? '—') ?></td><td><span class="sq-badge sq-badge--neutral"><?= htmlspecialchars($l['action']) ?></span></td><td style="font-size:12px; color:var(--sq-slate);"><?= htmlspecialchars($l['details'] ?? '') ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once '../includes/footer.php'; ?>