<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_auth();
require_permission($user, 'page_roles');
require_permission($user, 'role_manage');
$activePage = 'roles';
$pageTitle = 'Roller ve yetkiler';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $roleKey = (string)($_POST['role_key'] ?? '');
    $name = trim((string)($_POST['name'] ?? ''));
    $scope = (string)($_POST['scope'] ?? '');
    $permissionKeys = array_values(array_unique(array_filter(
        (array)($_POST['permissions'] ?? []),
        static fn(mixed $value): bool => is_string($value)
    )));

    if ($action === 'save_role') {
        $roleQuery = db()->prepare(
            'SELECT r.role_key, r.is_system, r.scope, COUNT(u.id) AS user_count
             FROM roles r LEFT JOIN users u ON u.role = r.role_key
             WHERE r.role_key = ? GROUP BY r.role_key LIMIT 1'
        );
        $roleQuery->execute([$roleKey]);
        $existingRole = $roleQuery->fetch();
        $isCreate = $roleKey === '';
        if ($name === '' || mb_strlen($name) > 120) {
            $errors[] = 'Rol adı 1–120 karakter arasında olmalıdır.';
        }
        if (!in_array($scope, ['internal', 'developer', 'client'], true)) {
            $errors[] = 'Rol kapsamı geçersiz.';
        }
        if (!$isCreate && !$existingRole) {
            $errors[] = 'Düzenlenecek rol bulunamadı.';
        }
        if ($existingRole && (int)$existingRole['is_system'] === 1) {
            $scope = $existingRole['scope'];
        } elseif ($existingRole && $existingRole['scope'] !== $scope && (int)$existingRole['user_count'] > 0) {
            $errors[] = 'Kullanıcı atanmış bir rolün veri kapsamı değiştirilemez.';
        }
        $permissionQuery = db()->query('SELECT permission_key FROM permissions');
        $validPermissions = $permissionQuery->fetchAll(PDO::FETCH_COLUMN);
        $permissionKeys = array_values(array_intersect($permissionKeys, $validPermissions));
        if ($existingRole && in_array($roleKey, ['admin', 'manager'], true)) {
            $permissionKeys[] = 'role_manage';
            $permissionKeys[] = 'page_roles';
            $permissionKeys = array_values(array_unique($permissionKeys));
        }
        if ($existingRole && !in_array('role_manage', $permissionKeys, true)) {
            $currentRoleManagerQuery = db()->prepare(
                "SELECT COUNT(*) FROM role_permissions WHERE role_key = ? AND permission_key = 'role_manage'"
            );
            $currentRoleManagerQuery->execute([$roleKey]);
            if ((int)$currentRoleManagerQuery->fetchColumn() > 0) {
                $otherManagersQuery = db()->prepare(
                    "SELECT COUNT(*) FROM users u JOIN role_permissions rp ON rp.role_key = u.role
                     WHERE u.is_active = 1 AND rp.permission_key = 'role_manage' AND u.role <> ?"
                );
                $otherManagersQuery->execute([$roleKey]);
                if (!(int)$otherManagersQuery->fetchColumn()) {
                    $permissionKeys[] = 'role_manage';
                    $permissionKeys[] = 'page_roles';
                    $permissionKeys = array_values(array_unique($permissionKeys));
                }
            }
        }
        if (!array_filter($permissionKeys, static fn(string $key): bool => str_starts_with($key, 'page_'))
            && !in_array('template_use', $permissionKeys, true)) {
            $errors[] = 'Kullanıcıların erişebileceği en az bir sayfa seçin.';
        }
        if (in_array('role_manage', $permissionKeys, true) && !in_array('page_roles', $permissionKeys, true)) {
            $errors[] = 'Rol yönetme yetkisi için rol yönetimi sayfasına erişim de gerekir.';
        }
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($isCreate) {
                    $roleKey = 'custom_' . bin2hex(random_bytes(6));
                    $insert = $pdo->prepare('INSERT INTO roles (role_key, name, scope, is_system) VALUES (?, ?, ?, 0)');
                    $insert->execute([$roleKey, $name, $scope]);
                } else {
                    $update = $pdo->prepare('UPDATE roles SET name = ?, scope = ? WHERE role_key = ? AND is_system = 0');
                    if ((int)$existingRole['is_system'] === 0) {
                        $update->execute([$name, $scope, $roleKey]);
                    } else {
                        $update = $pdo->prepare('UPDATE roles SET name = ? WHERE role_key = ?');
                        $update->execute([$name, $roleKey]);
                    }
                    $pdo->prepare('DELETE FROM role_permissions WHERE role_key = ?')->execute([$roleKey]);
                }
                $grant = $pdo->prepare('INSERT INTO role_permissions (role_key, permission_key) VALUES (?, ?)');
                foreach ($permissionKeys as $permissionKey) {
                    $grant->execute([$roleKey, $permissionKey]);
                }
                $pdo->commit();
                set_flash($isCreate ? 'Rol oluşturuldu.' : 'Rol ve yetkileri güncellendi.');
                redirect('roles.php');
            } catch (Throwable $exception) {
                $pdo->rollBack();
                throw $exception;
            }
        }
    } elseif ($action === 'delete_role') {
        $deleteRole = db()->prepare('SELECT is_system FROM roles WHERE role_key = ? LIMIT 1');
        $deleteRole->execute([$roleKey]);
        $systemRole = $deleteRole->fetchColumn();
        $assignedCount = db()->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $assignedCount->execute([$roleKey]);
        if ($systemRole === false || (int)$systemRole === 1) {
            $errors[] = 'Varsayılan roller silinemez.';
        } elseif ((int)$assignedCount->fetchColumn() > 0) {
            $errors[] = 'Önce bu role atanmış kullanıcıların rollerini değiştirin.';
        } else {
            db()->prepare('DELETE FROM roles WHERE role_key = ?')->execute([$roleKey]);
            set_flash('Rol silindi.');
            redirect('roles.php');
        }
    } else {
        http_response_code(400);
        exit('Bilinmeyen işlem.');
    }
}

$permissions = db()->query('SELECT permission_key, label, category FROM permissions ORDER BY category, label')->fetchAll();
$roles = db()->query(
    'SELECT r.role_key, r.name, r.scope, r.is_system, COUNT(DISTINCT u.id) AS user_count
     FROM roles r LEFT JOIN users u ON u.role = r.role_key
     GROUP BY r.role_key ORDER BY r.is_system DESC, r.name'
)->fetchAll();
$rolePermissions = [];
foreach (db()->query('SELECT role_key, permission_key FROM role_permissions')->fetchAll() as $row) {
    $rolePermissions[$row['role_key']][] = $row['permission_key'];
}

require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div><span class="eyebrow">ERİŞİM KONTROLÜ</span><h1>Roller ve yetkiler</h1><p>Yeni roller oluştur; hangi sayfaları ve işlemleri kullanabileceklerini belirle.</p></div>
</section>
<?php foreach ($errors as $error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endforeach; ?>
<section class="section-block create-panel">
    <div class="section-heading"><div><span class="eyebrow">YENİ ROL</span><h2>Rol oluştur</h2></div></div>
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_role">
        <label>Rol adı<input name="name" maxlength="120" placeholder="Örn. Tasarımcı" required></label>
        <label>Veri kapsamı<select name="scope"><option value="internal">İç ekip (tüm şirketler)</option><option value="developer">Uzman (atanan işler)</option><option value="client">Müşteri (kendi şirketi)</option></select><small>Kapsam veri görünürlüğünü sınırlar; izinleri ayrıca aşağıdan seçin.</small></label>
        <div class="form-full permission-grid">
            <?php foreach (array_unique(array_column($permissions, 'category')) as $category): ?>
                <fieldset class="permission-group"><legend><?= e($category) ?></legend>
                    <?php foreach ($permissions as $permission): if ($permission['category'] !== $category) continue; ?>
                        <label class="checkbox-label"><input type="checkbox" name="permissions[]" value="<?= e($permission['permission_key']) ?>"> <?= e($permission['label']) ?></label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
        </div>
        <div class="form-full"><button class="button button-primary" type="submit">Rolü oluştur</button></div>
    </form>
</section>
<section class="section-block">
    <div class="section-heading"><div><span class="eyebrow">TANIMLI ROLLER</span><h2>Rol yetkilerini düzenle</h2></div></div>
    <?php foreach ($roles as $role): ?>
    <details class="create-panel role-editor">
        <summary><strong><?= e($role['name']) ?></strong><span><?= e($role['scope']) ?> · <?= (int)$role['user_count'] ?> kullanıcı<?= (int)$role['is_system'] ? ' · varsayılan rol' : '' ?></span></summary>
        <form method="post" class="form-grid">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_role"><input type="hidden" name="role_key" value="<?= e($role['role_key']) ?>">
            <label>Rol adı<input name="name" maxlength="120" value="<?= e($role['name']) ?>" required></label>
            <label>Veri kapsamı<select name="scope" <?= (int)$role['is_system'] ? 'disabled' : '' ?>>
                <option value="internal" <?= $role['scope'] === 'internal' ? 'selected' : '' ?>>İç ekip</option>
                <option value="developer" <?= $role['scope'] === 'developer' ? 'selected' : '' ?>>Uzman</option>
                <option value="client" <?= $role['scope'] === 'client' ? 'selected' : '' ?>>Müşteri</option>
            </select><?php if ((int)$role['is_system']): ?><input type="hidden" name="scope" value="<?= e($role['scope']) ?>"><?php endif; ?></label>
            <div class="form-full permission-grid">
                <?php foreach (array_unique(array_column($permissions, 'category')) as $category): ?>
                    <fieldset class="permission-group"><legend><?= e($category) ?></legend>
                        <?php foreach ($permissions as $permission): if ($permission['category'] !== $category) continue; ?>
                            <?php $checked = in_array($permission['permission_key'], $rolePermissions[$role['role_key']] ?? [], true); ?>
                            <label class="checkbox-label"><input type="checkbox" name="permissions[]" value="<?= e($permission['permission_key']) ?>" <?= $checked ? 'checked' : '' ?>> <?= e($permission['label']) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <div class="form-full role-actions"><button class="button button-primary" type="submit">Yetkileri kaydet</button>
                <?php if (!(int)$role['is_system']): ?><button class="button" type="submit" name="action" value="delete_role" onclick="return confirm('Bu rol silinsin mi?')">Rolü sil</button><?php endif; ?>
            </div>
        </form>
    </details>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
