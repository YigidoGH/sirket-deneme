<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'page_tasks');
$activePage = 'tasks';
$pageTitle = 'Teslim kalemleri';
$errors = [];
$taskIdFilter = filter_var($_GET['task_id'] ?? null, FILTER_VALIDATE_INT);
$projectIdFilter = filter_var($_GET['project_id'] ?? null, FILTER_VALIDATE_INT);
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT);

    if ($action === 'create_task') {
        require_permission($user, 'task_create');
        $projectId = filter_var($_POST['project_id'] ?? null, FILTER_VALIDATE_INT);
        $assigneeId = filter_var($_POST['assignee_id'] ?? null, FILTER_VALIDATE_INT);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $priority = (string)($_POST['priority'] ?? 'medium');
        $dueDate = trim((string)($_POST['due_date'] ?? ''));
        $clientVisible = isset($_POST['client_visible']) ? 1 : 0;
        if (!$projectId || !can_access_project($user, $projectId)) {
            $errors[] = 'Bir yetkili proje seçin.';
        }
        if ($title === '' || mb_strlen($title) > 180) {
            $errors[] = 'İş kalemi adı 1–180 karakter arasında olmalıdır.';
        }
        if (mb_strlen($description) > 4000) {
            $errors[] = 'Açıklama en fazla 4000 karakter olabilir.';
        }
        if (!in_array($priority, ['low', 'medium', 'high'], true)) {
            $errors[] = 'Öncelik değeri geçersiz.';
        }
        if ($dueDate !== '' && (!DateTime::createFromFormat('Y-m-d', $dueDate) || DateTime::createFromFormat('Y-m-d', $dueDate)->format('Y-m-d') !== $dueDate)) {
            $errors[] = 'Teslim tarihi geçersiz.';
        }
        if ($assigneeId) {
            $assigneeCheck = db()->prepare(
                "SELECT u.id FROM users u JOIN roles r ON r.role_key = u.role
                 WHERE u.id = ? AND r.scope = 'developer' AND u.is_active = 1"
            );
            $assigneeCheck->execute([$assigneeId]);
            if (!$assigneeCheck->fetchColumn()) {
                $errors[] = 'Atanacak uzman bulunamadı.';
            }
        }
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                'INSERT INTO tasks (project_id, assignee_id, created_by, title, description, priority, due_date, client_visible)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$projectId, $assigneeId ?: null, $user['id'], $title, $description, $priority, $dueDate ?: null, $clientVisible]);
            $createdTaskId = (int)$pdo->lastInsertId();
            if ($assigneeId) {
                $member = $pdo->prepare('INSERT IGNORE INTO project_members (project_id, user_id) VALUES (?, ?)');
                $member->execute([$projectId, $assigneeId]);
            }
            $pdo->commit();
            notify_task_participants($createdTaskId, (int)$user['id'], 'Yeni teslim atandı', $title);
            set_flash('Teslim kalemi oluşturuldu.');
            redirect('tasks.php?project_id=' . $projectId);
        }
    } elseif ($action === 'update_task') {
        require_permission($user, 'task_edit');
        $priority = (string)($_POST['priority'] ?? '');
        $dueDate = trim((string)($_POST['due_date'] ?? ''));
        $clientVisible = isset($_POST['client_visible']) ? 1 : 0;
        if (!$taskId || !can_access_task($user, $taskId)) {
            $errors[] = 'Teslim kalemi bulunamadı.';
        } elseif (!in_array($priority, ['low', 'medium', 'high'], true)) {
            $errors[] = 'Öncelik değeri geçersiz.';
        } elseif ($dueDate !== '' && (!DateTime::createFromFormat('Y-m-d', $dueDate) || DateTime::createFromFormat('Y-m-d', $dueDate)->format('Y-m-d') !== $dueDate)) {
            $errors[] = 'Teslim tarihi geçersiz.';
        } else {
            $update = db()->prepare('UPDATE tasks SET priority = ?, due_date = ?, client_visible = ? WHERE id = ?');
            $update->execute([$priority, $dueDate ?: null, $clientVisible, $taskId]);
            set_flash('Teslim kalemi güncellendi.');
            redirect('tasks.php');
        }
    } elseif ($action === 'update_status') {
        $status = (string)($_POST['status'] ?? '');
        if (!$taskId || !can_access_task($user, $taskId)
            || !has_permission($user, 'task_status')
            || !in_array($status, ['waiting', 'in_progress', 'review', 'completed'], true)) {
            $errors[] = 'Bu teslim kaleminin durumunu değiştirme yetkiniz yok.';
        } else {
            $taskTitleQuery = db()->prepare('SELECT title, status FROM tasks WHERE id = ?');
            $taskTitleQuery->execute([$taskId]);
            $task = $taskTitleQuery->fetch();
            if ($task['status'] !== $status) {
                $update = db()->prepare('UPDATE tasks SET status = ? WHERE id = ?');
                $update->execute([$status, $taskId]);
                notify_task_participants((int)$taskId, (int)$user['id'], 'Teslim durumu değişti', $task['title'] . ' · ' . status_label($status));
            }
            set_flash('Görev durumu güncellendi.');
            redirect('tasks.php');
        }
    } elseif ($action === 'save_internal_note') {
        if (!$taskId || !can_access_task($user, $taskId)
            || !has_permission($user, 'task_internal_note')) {
            $errors[] = 'Bu iş için iç not düzenleme yetkiniz yok.';
        } else {
            $note = trim((string)($_POST['internal_note'] ?? ''));
            if (mb_strlen($note) > 2000) {
                $errors[] = 'İç not en fazla 2000 karakter olabilir.';
            } else {
                $update = db()->prepare('UPDATE tasks SET internal_note = ? WHERE id = ?');
                $update->execute([$note, $taskId]);
                set_flash('Ekip içi not kaydedildi.');
                redirect('tasks.php');
            }
        }
    } elseif ($action === 'add_revision') {
        if (!has_permission($user, 'task_revision') || !$taskId || !can_access_task($user, $taskId)) {
            $errors[] = 'Bu teslim kalemi için revizyon gönderme yetkiniz yok.';
        } else {
            $revision = trim((string)($_POST['revision'] ?? ''));
            if ($revision === '' || mb_strlen($revision) > 1000) {
                $errors[] = 'Revizyon notu 1–1000 karakter arasında olmalıdır.';
            } else {
                $insert = db()->prepare('INSERT INTO task_revisions (task_id, author_id, body) VALUES (?, ?, ?)');
                $insert->execute([$taskId, $user['id'], $revision]);
                notify_task_participants((int)$taskId, (int)$user['id'], 'Yeni müşteri revizyonu', $revision);
                set_flash('Revizyon notunuz ekibe iletildi.');
                redirect('tasks.php');
            }
        }
    } elseif ($action === 'add_comment') {
        if (!has_permission($user, 'task_comment') || !$taskId || !can_access_task($user, $taskId)) {
            $errors[] = 'Bu teslimde yorum yazma yetkiniz yok.';
        } else {
            $body = trim((string)($_POST['body'] ?? ''));
            $visibility = role_scope($user) === 'client' ? 'client' : (string)($_POST['visibility'] ?? 'client');
            if ($body === '' || mb_strlen($body) > 2000) {
                $errors[] = 'Yorum 1–2000 karakter arasında olmalıdır.';
            } elseif (!in_array($visibility, ['team', 'client'], true)) {
                $errors[] = 'Yorum görünürlüğü geçersiz.';
            } else {
                $insert = db()->prepare('INSERT INTO task_comments (task_id, author_id, body, visibility) VALUES (?, ?, ?, ?)');
                $insert->execute([$taskId, $user['id'], $body, $visibility]);
                notify_task_participants((int)$taskId, (int)$user['id'], 'Yeni teslim yorumu', $body, $visibility === 'client');
                set_flash('Yorum eklendi.');
                redirect('tasks.php');
            }
        }
    } elseif ($action === 'upload_attachment') {
        if (!has_permission($user, 'task_attachment') || !$taskId || !can_access_task($user, $taskId)) {
            $errors[] = 'Bu teslim için dosya ekleme yetkiniz yok.';
        } elseif (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Dosya yüklenemedi. Tekrar deneyin.';
        } elseif ((int)$_FILES['attachment']['size'] > 10 * 1024 * 1024) {
            $errors[] = 'Dosya boyutu 10 MB sınırını aşamaz.';
        } else {
            $temporaryPath = (string)$_FILES['attachment']['tmp_name'];
            $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
            $allowedMimeTypes = [
                'application/pdf', 'application/zip', 'image/jpeg', 'image/png', 'image/webp',
                'text/plain', 'text/csv',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            ];
            if (!in_array($mimeType, $allowedMimeTypes, true)) {
                $errors[] = 'Bu dosya türüne izin verilmiyor.';
            } else {
                $originalName = basename(str_replace('\\', '/', (string)$_FILES['attachment']['name']));
                $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: '';
                $originalName = mb_substr($originalName, 0, 255);
                if ($originalName === '') {
                    $errors[] = 'Dosya adı geçersiz.';
                } else {
                    $versionQuery = db()->prepare('SELECT COALESCE(MAX(version_no), 0) + 1 FROM task_attachments WHERE task_id = ? AND original_name = ?');
                    $versionQuery->execute([$taskId, $originalName]);
                    $version = (int)$versionQuery->fetchColumn();
                    $directory = private_storage_directory() . DIRECTORY_SEPARATOR . 'attachments';
                    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                        throw new RuntimeException('Dosya saklama klasörü oluşturulamadı.');
                    }
                    $storedName = bin2hex(random_bytes(32));
                    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
                    if (!move_uploaded_file($temporaryPath, $destination)) {
                        $errors[] = 'Dosya güvenli depoya taşınamadı.';
                    } else {
                        try {
                            $visibleToClient = role_scope($user) === 'client' ? 1 : (isset($_POST['client_visible']) ? 1 : 0);
                            $insert = db()->prepare(
                                'INSERT INTO task_attachments (task_id, uploaded_by, original_name, stored_name, mime_type, size_bytes, version_no, client_visible)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                            );
                            $insert->execute([$taskId, $user['id'], $originalName, $storedName, (string)$mimeType, (int)$_FILES['attachment']['size'], $version, $visibleToClient]);
                        } catch (Throwable $exception) {
                            if (is_file($destination)) {
                                unlink($destination);
                            }
                            throw $exception;
                        }
                        notify_task_participants((int)$taskId, (int)$user['id'], 'Yeni teslim dosyası', $originalName, (bool)$visibleToClient);
                        set_flash('Dosya yüklendi.');
                        redirect('tasks.php');
                    }
                }
            }
        }
    } else {
        http_response_code(400);
        exit('Bilinmeyen işlem.');
    }
}

$tasks = visible_tasks($user, $search, $statusFilter);
if ($projectIdFilter) {
    $tasks = array_values(array_filter($tasks, static fn(array $task): bool => (int)$task['project_id'] === $projectIdFilter));
}
if ($taskIdFilter) {
    $tasks = array_values(array_filter($tasks, static fn(array $task): bool => (int)$task['id'] === $taskIdFilter));
}
$projects = visible_projects($user);
$developers = has_permission($user, 'task_create')
    ? db()->query("SELECT u.id, u.display_name FROM users u JOIN roles r ON r.role_key = u.role WHERE r.scope = 'developer' AND u.is_active = 1 ORDER BY u.display_name")->fetchAll()
    : [];
$revisionsByTask = [];
$commentsByTask = [];
$attachmentsByTask = [];
if ($tasks) {
    $taskIds = array_map(static fn(array $task): int => (int)$task['id'], $tasks);
    $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
    $revisionQuery = db()->prepare(
        "SELECT r.task_id, r.body, r.created_at, u.display_name
         FROM task_revisions r JOIN users u ON u.id = r.author_id
         WHERE r.task_id IN ($placeholders) ORDER BY r.created_at"
    );
    $revisionQuery->execute($taskIds);
    foreach ($revisionQuery->fetchAll() as $revision) {
        $revisionsByTask[$revision['task_id']][] = $revision;
    }
    $visibilityFilter = role_scope($user) === 'client' ? " AND c.visibility = 'client'" : '';
    $commentQuery = db()->prepare(
        "SELECT c.task_id, c.body, c.visibility, c.created_at, u.display_name
         FROM task_comments c JOIN users u ON u.id = c.author_id
         WHERE c.task_id IN ($placeholders)$visibilityFilter ORDER BY c.created_at"
    );
    $commentQuery->execute($taskIds);
    foreach ($commentQuery->fetchAll() as $comment) {
        $commentsByTask[$comment['task_id']][] = $comment;
    }
    $attachmentVisibility = role_scope($user) === 'client' ? ' AND a.client_visible = 1' : '';
    $attachmentQuery = db()->prepare(
        "SELECT a.id, a.task_id, a.original_name, a.version_no, a.client_visible, a.created_at, u.display_name
         FROM task_attachments a JOIN users u ON u.id = a.uploaded_by
         WHERE a.task_id IN ($placeholders)$attachmentVisibility ORDER BY a.created_at"
    );
    $attachmentQuery->execute($taskIds);
    foreach ($attachmentQuery->fetchAll() as $attachment) {
        $attachmentsByTask[$attachment['task_id']][] = $attachment;
    }
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div><span class="eyebrow">İŞ TAKİBİ</span><h1>Teslim kalemleri</h1><p>Durumları, sorumluları ve müşteri revizyonlarını tek listeden yönet.</p></div>
    <a class="button" href="board.php">Kanban panosu →</a>
    <?php if (has_permission($user, 'task_create')): ?><a class="button button-primary" href="#new-task">+ İş kalemi ekle</a><?php endif; ?>
</section>
<?php foreach ($errors as $error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endforeach; ?>
<?php if (has_permission($user, 'task_create')): ?>
<section class="section-block create-panel" id="new-task">
    <div class="section-heading"><div><span class="eyebrow">YENİ TESLİM</span><h2>İş kalemi oluştur</h2></div></div>
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="create_task">
        <label>Proje<select name="project_id" required><option value="">Proje seçin</option><?php foreach ($projects as $project): ?><option value="<?= (int)$project['id'] ?>" <?= $projectIdFilter === (int)$project['id'] ? 'selected' : '' ?>><?= e($project['company_name'] . ' · ' . $project['name']) ?></option><?php endforeach; ?></select></label>
        <label>Atanacak uzman<select name="assignee_id"><option value="">Henüz atama</option><?php foreach ($developers as $developer): ?><option value="<?= (int)$developer['id'] ?>"><?= e($developer['display_name']) ?></option><?php endforeach; ?></select></label>
        <label>İş kalemi adı<input name="title" maxlength="180" placeholder="İş kalemi 7" required></label>
        <label>Öncelik<select name="priority"><option value="medium">Orta</option><option value="high">Yüksek</option><option value="low">Düşük</option></select></label>
        <label>Teslim tarihi<input name="due_date" type="date"></label>
        <label class="checkbox-label"><input type="checkbox" name="client_visible" value="1"> Müşteriyle paylaş</label>
        <label class="form-full">Açıklama<textarea name="description" rows="2" maxlength="4000" placeholder="İşin kapsamı ve teslim ölçütleri." required></textarea></label>
        <div class="form-full"><button class="button button-primary" type="submit">İş kalemini oluştur</button></div>
    </form>
</section>
<?php endif; ?>
<section class="section-block">
    <div class="section-heading"><div><span class="eyebrow">TESLİMLER</span><h2><?= count($tasks) ?> kalem</h2></div></div>
    <form class="filter-bar" method="get" action="tasks.php">
        <label class="search-control"><span>⌕</span><input type="search" name="search" value="<?= e($search) ?>" placeholder="İş kalemi veya proje ara"></label>
        <label class="filter-select"><span class="sr-only">Duruma göre filtrele</span><select name="status"><option value="">Tüm durumlar</option><option value="waiting" <?= $statusFilter === 'waiting' ? 'selected' : '' ?>>Bekliyor</option><option value="in_progress" <?= $statusFilter === 'in_progress' ? 'selected' : '' ?>>Devam ediyor</option><option value="review" <?= $statusFilter === 'review' ? 'selected' : '' ?>>İncelemede</option><option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Tamamlandı</option></select></label>
        <?php if ($projectIdFilter): ?><input type="hidden" name="project_id" value="<?= $projectIdFilter ?>"><?php endif; ?>
        <?php if ($taskIdFilter): ?><input type="hidden" name="task_id" value="<?= $taskIdFilter ?>"><?php endif; ?>
        <button class="button" type="submit">Filtrele</button>
        <?php if ($search !== '' || $statusFilter !== ''): ?><a class="button button-quiet" href="tasks.php">Temizle</a><?php endif; ?>
    </form>
    <?php if (!$tasks): ?>
        <div class="empty-state"><strong>Bu filtreyle teslim bulunamadı</strong><p>Aramanı veya durum filtresini değiştirebilirsin.</p></div>
    <?php else: ?>
        <div class="task-list">
        <?php foreach ($tasks as $task): ?>
            <article class="task-card">
                <div class="task-card-heading">
                    <div class="task-title-group"><h3><?= e($task['title']) ?></h3><p><a href="project.php?id=<?= (int)$task['project_id'] ?>"><?= e($task['company_name']) ?> · <?= e($task['project_name']) ?></a></p></div>
                    <span class="status-pill status-<?= e($task['status']) ?>"><?= e(status_label($task['status'])) ?></span>
                </div>
                <?php if ($task['description'] !== ''): ?><p class="task-description"><?= e($task['description']) ?></p><?php endif; ?>
                <div class="task-meta">
                    <span class="priority-pill priority-<?= e($task['priority']) ?>"><?= e(priority_label($task['priority'])) ?> öncelik</span>
                    <span class="task-date"><?= $task['due_date'] ? 'Teslim: ' . e(date('d.m.Y', strtotime($task['due_date']))) : 'Tarih belirlenmedi' ?></span>
                    <span class="assignee-label">Atanan: <?= e($task['assignee_name'] ?: 'Atanmadı') ?></span>
                    <?php if ((int)$task['client_visible'] && (int)$task['project_client_visible']): ?><span class="visibility-pill">Müşteriye açık</span><?php endif; ?>
                </div>
                <?php if ((has_permission($user, 'task_status') || has_permission($user, 'task_internal_note') || has_permission($user, 'task_edit'))
                    && (role_scope($user) !== 'developer' || (int)$task['assignee_id'] === (int)$user['id'])): ?>
                    <div class="task-actions">
                        <?php if (has_permission($user, 'task_status')): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><label class="sr-only" for="status-<?= (int)$task['id'] ?>">Durum</label><select id="status-<?= (int)$task['id'] ?>" name="status"><option value="waiting" <?= $task['status'] === 'waiting' ? 'selected' : '' ?>>Bekliyor</option><option value="in_progress" <?= $task['status'] === 'in_progress' ? 'selected' : '' ?>>Devam ediyor</option><option value="review" <?= $task['status'] === 'review' ? 'selected' : '' ?>>İncelemede</option><option value="completed" <?= $task['status'] === 'completed' ? 'selected' : '' ?>>Tamamlandı</option></select><button class="button button-small" type="submit">Durumu kaydet</button></form><?php endif; ?>
                        <?php if (has_permission($user, 'task_internal_note')): ?><details class="action-details"><summary>İç not</summary><form method="post" class="note-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_internal_note"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><textarea name="internal_note" rows="2" maxlength="2000" placeholder="Yalnızca ekip tarafından görülür"><?= e($task['internal_note'] ?? '') ?></textarea><button class="button button-small" type="submit">Notu kaydet</button></form></details><?php endif; ?>
                        <?php if (has_permission($user, 'task_edit')): ?>
                            <details class="action-details"><summary>Düzenle</summary><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><select name="priority"><option value="low" <?= $task['priority'] === 'low' ? 'selected' : '' ?>>Düşük</option><option value="medium" <?= $task['priority'] === 'medium' ? 'selected' : '' ?>>Orta</option><option value="high" <?= $task['priority'] === 'high' ? 'selected' : '' ?>>Yüksek</option></select><input name="due_date" type="date" value="<?= e($task['due_date'] ?? '') ?>"><label class="checkbox-label"><input type="checkbox" name="client_visible" value="1" <?= (int)$task['client_visible'] ? 'checked' : '' ?>> Müşteriye açık</label><button class="button button-small" type="submit">Kaydet</button></form></details>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($revisionsByTask[$task['id']] ?? [] as $revision): ?>
                    <div class="revision-item"><strong><?= e($revision['display_name']) ?> <span>· <?= e(date('d.m.Y H:i', strtotime($revision['created_at']))) ?></span></strong><p><?= e($revision['body']) ?></p></div>
                <?php endforeach; ?>
                <?php foreach ($commentsByTask[$task['id']] ?? [] as $comment): ?>
                    <div class="revision-item comment-item"><strong><?= e($comment['display_name']) ?> <span>· <?= e(date('d.m.Y H:i', strtotime($comment['created_at']))) ?><?= $comment['visibility'] === 'team' ? ' · Ekip içi' : '' ?></span></strong><p><?= e($comment['body']) ?></p></div>
                <?php endforeach; ?>
                <?php if (has_permission($user, 'task_comment')): ?>
                    <form method="post" class="revision-form comment-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_comment"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><label class="sr-only" for="comment-<?= (int)$task['id'] ?>">Yorum</label><input id="comment-<?= (int)$task['id'] ?>" name="body" maxlength="2000" placeholder="Bu teslim hakkında yorum yaz..." required><?php if (role_scope($user) !== 'client'): ?><select name="visibility"><option value="client">Müşteriyle paylaş</option><option value="team">Yalnız ekip</option></select><?php endif; ?><button class="button button-small" type="submit">Yorum ekle</button></form>
                <?php endif; ?>
                <?php if (has_permission($user, 'task_attachment')): ?>
                    <div class="attachment-list">
                        <?php foreach ($attachmentsByTask[$task['id']] ?? [] as $attachment): ?><a href="attachment.php?id=<?= (int)$attachment['id'] ?>"><?= e($attachment['original_name']) ?> · v<?= (int)$attachment['version_no'] ?></a><?php endforeach; ?>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="revision-form attachment-form"><?= csrf_field() ?><input type="hidden" name="action" value="upload_attachment"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><input type="file" name="attachment" required><?php if (role_scope($user) !== 'client'): ?><label class="checkbox-label"><input type="checkbox" name="client_visible" value="1"> Müşteri görebilsin</label><?php endif; ?><button class="button button-small" type="submit">Dosya yükle</button><small>PDF, görsel, metin, ZIP veya Office dosyası · en fazla 10 MB</small></form>
                <?php endif; ?>
                <?php if (has_permission($user, 'task_revision')): ?>
                    <form method="post" class="revision-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_revision"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><label class="sr-only" for="revision-<?= (int)$task['id'] ?>">Revizyon notu</label><input id="revision-<?= (int)$task['id'] ?>" name="revision" maxlength="1000" placeholder="Bu teslim için bir revizyon notu yaz..." required><button class="button button-small button-primary" type="submit">Not gönder →</button></form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
