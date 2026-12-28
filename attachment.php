<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'task_attachment');
$attachmentId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$attachmentId) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

$statement = db()->prepare(
    'SELECT a.task_id, a.original_name, a.stored_name, a.client_visible
     FROM task_attachments a WHERE a.id = ? LIMIT 1'
);
$statement->execute([$attachmentId]);
$attachment = $statement->fetch();
if (!$attachment || !can_access_task($user, (int)$attachment['task_id'])
    || (role_scope($user) === 'client' && !(int)$attachment['client_visible'])) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

if (!preg_match('/\A[a-f0-9]{64}\z/', $attachment['stored_name'])) {
    throw new RuntimeException('Dosya kaydı geçersiz.');
}
$filePath = private_storage_directory() . DIRECTORY_SEPARATOR . 'attachments' . DIRECTORY_SEPARATOR . $attachment['stored_name'];
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

$downloadName = basename(str_replace('\\', '/', (string)$attachment['original_name']));
$downloadName = preg_replace('/[\r\n"]/', '', $downloadName) ?: 'download';
header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($filePath));
header('Content-Disposition: attachment; filename="' . addcslashes($downloadName, '\\') . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
readfile($filePath);
