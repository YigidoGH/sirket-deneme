<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'page_tasks');
$activePage = 'tasks';
$pageTitle = 'Kanban panosu';
$errors = [];
$statuses = ['waiting', 'in_progress', 'review', 'completed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_permission($user, 'task_status');
    $taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string)($_POST['status'] ?? '');
    if (!$taskId || !can_access_task($user, $taskId) || !in_array($status, $statuses, true)) {
        $errors[] = 'Görev veya yeni durum geçersiz.';
    } else {
        $titleQuery = db()->prepare('SELECT title, status FROM tasks WHERE id = ?');
        $titleQuery->execute([$taskId]);
        $task = $titleQuery->fetch();
        if ($task['status'] !== $status) {
            $update = db()->prepare('UPDATE tasks SET status = ? WHERE id = ?');
            $update->execute([$status, $taskId]);
            notify_task_participants((int)$taskId, (int)$user['id'], 'Teslim durumu değişti', $task['title'] . ' · ' . status_label($status));
        }
        set_flash('Teslim panoda taşındı.');
        redirect('board.php');
    }
}

$tasks = visible_tasks($user);
$columns = array_fill_keys($statuses, []);
foreach ($tasks as $task) {
    $columns[$task['status']][] = $task;
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div><span class="eyebrow">GÖRSEL İŞ AKIŞI</span><h1>Kanban panosu</h1><p>Görevleri durumlarına göre görüntüle; kartı başka sütuna sürükleyerek taşı.</p></div>
    <a class="button" href="tasks.php">Liste görünümü</a>
</section>
<?php foreach ($errors as $error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endforeach; ?>
<section class="kanban-board" aria-label="Görev durum panosu">
    <?php foreach ($statuses as $status): ?>
    <div class="kanban-column" data-status="<?= e($status) ?>">
        <div class="kanban-column-heading"><h2><?= e(status_label($status)) ?></h2><span><?= count($columns[$status]) ?></span></div>
        <div class="kanban-cards">
            <?php foreach ($columns[$status] as $task): ?>
            <article class="kanban-card" draggable="<?= has_permission($user, 'task_status') ? 'true' : 'false' ?>">
                <h3><a href="tasks.php?task_id=<?= (int)$task['id'] ?>"><?= e($task['title']) ?></a></h3>
                <p><?= e($task['company_name']) ?> · <?= e($task['project_name']) ?></p>
                <div class="task-meta"><span class="priority-pill priority-<?= e($task['priority']) ?>"><?= e(priority_label($task['priority'])) ?></span><span class="task-date"><?= $task['due_date'] ? e(date('d.m.Y', strtotime($task['due_date']))) : 'Tarih yok' ?></span></div>
                <?php if (has_permission($user, 'task_status')): ?>
                <form method="post" class="kanban-move-form"><?= csrf_field() ?><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><label class="sr-only" for="move-<?= (int)$task['id'] ?>">Yeni durum</label><select id="move-<?= (int)$task['id'] ?>" name="status"><?php foreach ($statuses as $option): ?><option value="<?= e($option) ?>" <?= $option === $task['status'] ? 'selected' : '' ?>><?= e(status_label($option)) ?></option><?php endforeach; ?></select><button class="button button-small" type="submit">Taşı</button></form>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
