<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'page_notifications');
$activePage = '';
$pageTitle = 'Bildirimler';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'mark_read') {
        $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if ($notificationId) {
            $update = db()->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?');
            $update->execute([$notificationId, $user['id']]);
        }
    } elseif ($action === 'mark_all_read') {
        db()->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE user_id = ? AND read_at IS NULL')
            ->execute([$user['id']]);
    } else {
        http_response_code(400);
        exit('Bilinmeyen işlem.');
    }
    redirect('notifications.php');
}

$sql = 'SELECT r.id, r.body, r.created_at, u.display_name, t.title AS task_title, t.id AS task_id,
               p.name AS project_name
        FROM task_revisions r
        JOIN users u ON u.id = r.author_id
        JOIN tasks t ON t.id = r.task_id
        JOIN projects p ON p.id = t.project_id';
$where = ['r.author_id <> ?'];
$params = [$user['id']];
if (role_scope($user) === 'developer') {
    $where[] = 't.assignee_id = ?';
    $params[] = $user['id'];
} elseif (role_scope($user) === 'client') {
    $where[] = 'p.company_id = ? AND p.client_visible = 1 AND t.client_visible = 1';
    $params[] = $user['company_id'];
}
$companyId = selected_company_id($user);
if ($companyId) {
    $where[] = 'p.company_id = ?';
    $params[] = $companyId;
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY r.created_at DESC LIMIT 100';
$statement = db()->prepare($sql);
$statement->execute($params);
$legacyRevisions = $statement->fetchAll();
foreach ($legacyRevisions as $revision) {
    add_notification(
        (int)$user['id'],
        (int)$revision['task_id'],
        'legacy_revision_' . (int)$revision['id'],
        'Müşteri revizyonu',
        (string)$revision['body'],
        'tasks.php?task_id=' . (int)$revision['task_id']
    );
}

add_due_task_notifications($user);

$notificationQuery = db()->prepare(
    'SELECT id, title, body, link, read_at, created_at FROM notifications
     WHERE user_id = ? ORDER BY created_at DESC LIMIT 100'
);
$notificationQuery->execute([$user['id']]);
$notifications = $notificationQuery->fetchAll();
$unreadCount = count(array_filter($notifications, static fn(array $notification): bool => $notification['read_at'] === null));

require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div><span class="eyebrow">GÜNCEL AKIŞ</span><h1>Bildirimler</h1><p><?= $unreadCount ?> okunmamış · Revizyonlar, görev hareketleri ve yaklaşan teslimler.</p></div>
    <?php if ($unreadCount): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_all_read"><button class="button" type="submit">Tümünü okundu işaretle</button></form><?php endif; ?>
</section>
<section class="section-block">
    <?php if (!$notifications): ?><div class="empty-state"><strong>Yeni bildirim yok</strong><p>Görev hareketleri veya teslim tarihi yaklaştığında burada görünür.</p></div>
    <?php else: ?><div class="notification-list">
        <?php foreach ($notifications as $notification): ?><article class="notification-item <?= $notification['read_at'] === null ? 'notification-unread' : '' ?>"><span class="notification-mark">↗</span><div><p><strong><?= e($notification['title']) ?></strong></p><blockquote><?= e($notification['body']) ?></blockquote><small><?= e(date('d.m.Y H:i', strtotime($notification['created_at']))) ?></small></div><div class="notification-actions"><a class="button button-small" href="<?= e($notification['link']) ?>">Aç</a><?php if ($notification['read_at'] === null): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_read"><input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>"><button class="button button-small" type="submit">Okundu</button></form><?php endif; ?></div></article><?php endforeach; ?>
    </div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
