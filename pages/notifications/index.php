<?php
require_once __DIR__ . '/../../includes/auth.php';
// Semua role bisa akses notifikasi
require_once __DIR__ . '/../../includes/notifications.php';
ensure_notification_table($conn);

$page_title = 'Notifikasi';

// Handle mark as read — POST only + CSRF (hindari state via GET / CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    check_csrf();
    mark_notification_read($conn, (int)$_POST['mark_read'], (int)$_SESSION['user_id']);
    header('Location: ' . base_url('/pages/notifications/index.php'));
    exit;
}

// Pagination
$perPage = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $perPage;

// Get total count
$countResult = $conn->prepare("SELECT COUNT(*) as c FROM notifications WHERE user_id = ?");
$countResult->bind_param("i", $_SESSION['user_id']);
$countResult->execute();
$totalCount = $countResult->get_result()->fetch_assoc()['c'];
$countResult->close();
$totalPages = ceil($totalCount / $perPage);

// Get notifications for current page
$notifications = get_all_notifications($conn, $_SESSION['user_id'], $perPage, $offset);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid">
    <div class="page-header">
        <h4><i class="bi bi-bell me-2"></i><?= e($page_title) ?></h4>
    </div>

    <?php if (empty($notifications)): ?>
        <div class="card">
            <div class="card-body text-center py-5">
                <i class="bi bi-inbox" style="font-size: 3rem; color: #94a3b8;"></i>
                <p class="text-muted mt-3">Tidak ada notifikasi</p>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <div class="list-group">
                    <?php foreach ($notifications as $n): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-start <?= $n['is_read'] ? '' : 'fw-bold' ?>">
                            <div>
                                <span class="badge bg-<?= e($n['type']) ?> me-2"><?= e($n['type']) ?></span>
                                <strong><?= e($n['title']) ?></strong>
                                <p class="mb-0 text-muted small"><?= e($n['message']) ?></p>
                                <small class="text-muted"><?= format_tanggal($n['created_at'], 'd M Y H:i') ?></small>
                            </div>
                            <?php if (!$n['is_read']): ?>
                                <form method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="mark_read" value="<?= $n['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Baca</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Notifikasi pagination" class="mt-3">
                        <ul class="pagination justify-content-center">
                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
