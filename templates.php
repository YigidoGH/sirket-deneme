<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'template_use');
$activePage = 'templates';
$pageTitle = 'Proje şablonları';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_permission($user, 'template_manage');
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create_template') {
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $taskLines = preg_split('/\R/u', trim((string)($_POST['tasks'] ?? ''))) ?: [];
        $templateTasks = [];
        if ($name === '' || mb_strlen($name) > 160) {
            $errors[] = 'Şablon adı 1–160 karakter arasında olmalıdır.';
        }
        if (mb_strlen($description) > 1000) {
            $errors[] = 'Açıklama en fazla 1000 karakter olabilir.';
        }
        if (count($taskLines) > 30) {
            $errors[] = 'Bir şablonda en fazla 30 teslim kalemi olabilir.';
        }
        $seenTitles = [];
        foreach ($taskLines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $title = $parts[0] ?? '';
            $taskDescription = $parts[1] ?? '';
            $priority = $parts[2] ?? 'medium';
            $offsetText = $parts[3] ?? '';
            $clientVisible = isset($parts[4]) && strtolower($parts[4]) === 'client' ? 1 : 0;
            $offset = $offsetText === '' ? null : filter_var($offsetText, FILTER_VALIDATE_INT);
            if ($title === '' || mb_strlen($title) > 180 || mb_strlen($taskDescription) > 4000
                || !in_array($priority, ['low', 'medium', 'high'], true)
                || ($offsetText !== '' && ($offset === false || $offset < 0 || $offset > 365))) {
                $errors[] = 'Şablon kalemi ' . ($index + 1) . ' geçersiz. Format: Ad | Açıklama | low/medium/high | gün | client';
                continue;
            }
            if (in_array(mb_strtolower($title), $seenTitles, true)) {
                $errors[] = 'Aynı şablonda teslim kalemi adları tekrarlanamaz.';
                continue;
            }
            $seenTitles[] = mb_strtolower($title);
            $templateTasks[] = [$title, $taskDescription, $priority, $offset, $clientVisible, $index];
        }
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $insert = $pdo->prepare('INSERT INTO project_templates (name, description, created_by) VALUES (?, ?, ?)');
                $insert->execute([$name, $description, $user['id']]);
                $templateId = (int)$pdo->lastInsertId();
                $taskInsert = $pdo->prepare(
                    'INSERT INTO project_template_tasks (template_id, title, description, priority, due_offset_days, client_visible, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($templateTasks as [$title, $taskDescription, $priority, $offset, $clientVisible, $sortOrder]) {
                    $taskInsert->execute([$templateId, $title, $taskDescription, $priority, $offset, $clientVisible, $sortOrder]);
                }
                $pdo->commit();
                set_flash('Proje şablonu oluşturuldu.');
                redirect('templates.php');
            } catch (PDOException $exception) {
                $pdo->rollBack();
                if ($exception->getCode() === '23000') {
                    $errors[] = 'Bu isimde bir şablon zaten var.';
                } else {
                    throw $exception;
                }
            } catch (Throwable $exception) {
                $pdo->rollBack();
                throw $exception;
            }
        }
    } elseif ($action === 'delete_template') {
        $templateId = filter_var($_POST['template_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$templateId) {
            $errors[] = 'Silinecek şablon geçersiz.';
        } else {
            $delete = db()->prepare('DELETE FROM project_templates WHERE id = ?');
            $delete->execute([$templateId]);
            set_flash('Şablon silindi.');
            redirect('templates.php');
        }
    } else {
        http_response_code(400);
        exit('Bilinmeyen işlem.');
    }
}

$templates = db()->query(
    'SELECT t.id, t.name, t.description, COUNT(tt.id) AS task_count
     FROM project_templates t LEFT JOIN project_template_tasks tt ON tt.template_id = t.id
     GROUP BY t.id ORDER BY t.name'
)->fetchAll();
$templateTasks = [];
foreach (db()->query(
    'SELECT template_id, title, description, priority, due_offset_days, client_visible
     FROM project_template_tasks ORDER BY sort_order, id'
)->fetchAll() as $task) {
    $templateTasks[$task['template_id']][] = $task;
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div><span class="eyebrow">TEKRAR KULLANILABİLİR AKIŞLAR</span><h1>Proje şablonları</h1><p>Standart teslim kalemlerini kaydet ve yeni projelerde otomatik oluştur.</p></div>
</section>
<?php foreach ($errors as $error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endforeach; ?>
<?php if (has_permission($user, 'template_manage')): ?>
<section class="section-block create-panel">
    <div class="section-heading"><div><span class="eyebrow">YENİ ŞABLON</span><h2>Şablon oluştur</h2></div></div>
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="create_template">
        <label>Şablon adı<input name="name" maxlength="160" required></label>
        <label>Açıklama<input name="description" maxlength="1000"></label>
        <label class="form-full">Teslim kalemleri<textarea name="tasks" rows="6" placeholder="Brief | İçerik ve hedef kitle | medium | 3&#10;Tasarım | İlk tasarım sürümü | high | 7&#10;Onay | Müşteri onayı | low | 10 | client"></textarea><small>Her satıra: Ad | Açıklama | low/medium/high | teslimden sonra gün | client (isteğe bağlı)</small></label>
        <div class="form-full"><button class="button button-primary" type="submit">Şablonu kaydet</button></div>
    </form>
</section>
<?php endif; ?>
<section class="section-block">
    <div class="section-heading"><div><span class="eyebrow">KAYITLI ŞABLONLAR</span><h2><?= count($templates) ?> şablon</h2></div></div>
    <?php if (!$templates): ?><div class="empty-state"><strong>Henüz şablon yok</strong><p>Yeni proje için tekrar kullanacağın teslim akışını ekleyebilirsin.</p></div>
    <?php else: ?><div class="table-wrap"><table class="data-table"><thead><tr><th>Şablon</th><th>Açıklama</th><th>Teslim kalemi</th><th>Önizleme</th><th></th></tr></thead><tbody>
        <?php foreach ($templates as $template): ?><tr><td><strong><?= e($template['name']) ?></strong></td><td><?= e($template['description']) ?></td><td><?= (int)$template['task_count'] ?></td><td><?= e(implode(', ', array_column($templateTasks[$template['id']] ?? [], 'title'))) ?></td><td><?php if (has_permission($user, 'template_manage')): ?><form method="post" onsubmit="return confirm('Bu şablon silinsin mi?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_template"><input type="hidden" name="template_id" value="<?= (int)$template['id'] ?>"><button class="button button-small" type="submit">Sil</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
