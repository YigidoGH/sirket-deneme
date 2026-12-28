<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'page_reports');
$activePage = 'reports';
$pageTitle = 'Raporlar';
$tasks = visible_tasks($user);
$today = new DateTimeImmutable('today');
$counts = ['waiting' => 0, 'in_progress' => 0, 'review' => 0, 'completed' => 0];
$overdue = [];
$byAssignee = [];
foreach ($tasks as $task) {
    $counts[$task['status']]++;
    if ($task['status'] !== 'completed' && $task['due_date'] && new DateTimeImmutable($task['due_date']) < $today) {
        $overdue[] = $task;
    }
    $assignee = $task['assignee_name'] ?: 'Atanmadı';
    $byAssignee[$assignee] = ($byAssignee[$assignee] ?? 0) + ($task['status'] !== 'completed' ? 1 : 0);
}

if (($_GET['export'] ?? '') === 'csv') {
    require_permission($user, 'report_export');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="deliverdesk-rapor-' . date('Ymd') . '.csv"');
    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('CSV çıktısı açılamadı.');
    }
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Proje', 'Şirket', 'İş kalemi', 'Atanan', 'Durum', 'Öncelik', 'Teslim tarihi'], ';', '"', '\\');
    foreach ($tasks as $task) {
        fputcsv($output, [
            $task['project_name'],
            $task['company_name'],
            $task['title'],
            $task['assignee_name'] ?: 'Atanmadı',
            status_label($task['status']),
            priority_label($task['priority']),
            $task['due_date'] ?: '',
        ], ';', '"', '\\');
    }
    fclose($output);
    exit;
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div><span class="eyebrow">İŞ YÜKÜ VE TESLİMLER</span><h1>Raporlar</h1><p>Yalnızca erişebildiğin projelerin özetini gösterir.</p></div>
    <?php if (has_permission($user, 'report_export')): ?><a class="button button-primary" href="reports.php?export=csv">CSV indir</a><?php endif; ?>
</section>
<section class="stats-grid" aria-label="Görev durum özeti">
    <?php foreach ($counts as $status => $count): ?><article class="stat-card"><div class="stat-top"><span><?= e(status_label($status)) ?></span><span class="status-pill status-<?= e($status) ?>">İş</span></div><strong><?= $count ?></strong><small>Görüntülenen kapsam</small></article><?php endforeach; ?>
</section>
<section class="section-block">
    <div class="section-heading"><div><span class="eyebrow">TAKVİM</span><h2><?= count($overdue) ?> gecikmiş teslim</h2></div></div>
    <?php if (!$overdue): ?><div class="empty-state"><strong>Gecikmiş teslim yok</strong><p>Açık işlerin teslim tarihleri güncel.</p></div>
    <?php else: ?><div class="table-wrap"><table class="data-table"><thead><tr><th>İş</th><th>Proje</th><th>Atanan</th><th>Teslim tarihi</th><th>Durum</th></tr></thead><tbody>
        <?php foreach ($overdue as $task): ?><tr><td><a class="table-link" href="tasks.php?task_id=<?= (int)$task['id'] ?>"><?= e($task['title']) ?></a></td><td><?= e($task['project_name']) ?></td><td><?= e($task['assignee_name'] ?: 'Atanmadı') ?></td><td><?= e(date('d.m.Y', strtotime($task['due_date']))) ?></td><td><span class="status-pill status-<?= e($task['status']) ?>"><?= e(status_label($task['status'])) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<section class="section-block">
    <div class="section-heading"><div><span class="eyebrow">EKİP İŞ YÜKÜ</span><h2>Açık işler</h2></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Sorumlu</th><th>Açık teslim sayısı</th></tr></thead><tbody>
        <?php foreach ($byAssignee as $assignee => $openCount): ?><tr><td><?= e($assignee) ?></td><td><?= $openCount ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
