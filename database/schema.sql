CREATE DATABASE IF NOT EXISTS deliverdesk
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE deliverdesk;

CREATE TABLE IF NOT EXISTS companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles (
    role_key VARCHAR(64) PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    scope ENUM('internal', 'developer', 'client') NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NULL,
    display_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(64) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL,
    CONSTRAINT fk_users_role FOREIGN KEY (role) REFERENCES roles(role_key),
    INDEX idx_users_role (role)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permissions (
    permission_key VARCHAR(64) PRIMARY KEY,
    label VARCHAR(160) NOT NULL,
    category VARCHAR(80) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_key VARCHAR(64) NOT NULL,
    permission_key VARCHAR(64) NOT NULL,
    PRIMARY KEY (role_key, permission_key),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_key) REFERENCES roles(role_key) ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_key) REFERENCES permissions(permission_key) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS projects (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    manager_id BIGINT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    internal_note TEXT NULL,
    status ENUM('active', 'paused', 'completed') NOT NULL DEFAULT 'active',
    client_visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_projects_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_projects_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_project_company_name (company_id, name),
    INDEX idx_projects_company_status (company_id, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_members (
    project_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (project_id, user_id),
    CONSTRAINT fk_project_members_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    assignee_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    status ENUM('waiting', 'in_progress', 'review', 'completed') NOT NULL DEFAULT 'waiting',
    priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    due_date DATE NULL,
    client_visible TINYINT(1) NOT NULL DEFAULT 0,
    internal_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tasks_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_task_project_title (project_id, title),
    INDEX idx_tasks_project_status (project_id, status),
    INDEX idx_tasks_assignee_status (assignee_id, status),
    INDEX idx_tasks_due_date (due_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS task_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(1000) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_revisions_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_revisions_author FOREIGN KEY (author_id) REFERENCES users(id),
    INDEX idx_revisions_task_created (task_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    task_id BIGINT UNSIGNED NULL,
    notification_key VARCHAR(160) NOT NULL,
    title VARCHAR(180) NOT NULL,
    body VARCHAR(500) NOT NULL,
    link VARCHAR(255) NOT NULL,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    UNIQUE KEY uq_notification_user_key (user_id, notification_key),
    INDEX idx_notifications_user_created (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS task_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(2000) NOT NULL,
    visibility ENUM('team', 'client') NOT NULL DEFAULT 'client',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_task_comments_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_comments_author FOREIGN KEY (author_id) REFERENCES users(id),
    INDEX idx_task_comments_task_created (task_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS task_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name CHAR(64) NOT NULL UNIQUE,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL,
    client_visible TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_task_attachments_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_attachments_user FOREIGN KEY (uploaded_by) REFERENCES users(id),
    UNIQUE KEY uq_task_attachment_version (task_id, original_name, version_no),
    INDEX idx_task_attachments_task_created (task_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL UNIQUE,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_project_templates_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_template_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    due_offset_days SMALLINT UNSIGNED NULL,
    client_visible TINYINT(1) NOT NULL DEFAULT 0,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_template_tasks_template FOREIGN KEY (template_id) REFERENCES project_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO roles (role_key, name, scope, is_system) VALUES
    ('admin', 'Yönetici', 'internal', 1),
    ('manager', 'Proje yöneticisi', 'internal', 1),
    ('developer', 'Uzman', 'developer', 1),
    ('client', 'Müşteri temsilcisi', 'client', 1);

INSERT IGNORE INTO permissions (permission_key, label, category) VALUES
    ('page_dashboard', 'Genel bakışı aç', 'Sayfa erişimi'),
    ('page_projects', 'Projeleri görüntüle', 'Sayfa erişimi'),
    ('page_tasks', 'Teslimleri görüntüle', 'Sayfa erişimi'),
    ('page_profile', 'Profil ayarlarını aç', 'Sayfa erişimi'),
    ('page_team', 'Ekip sayfasını aç', 'Sayfa erişimi'),
    ('page_notifications', 'Bildirimleri görüntüle', 'Sayfa erişimi'),
    ('page_reports', 'Raporları görüntüle', 'Sayfa erişimi'),
    ('page_roles', 'Rol ve yetkileri yönet', 'Sayfa erişimi'),
    ('project_create', 'Proje oluştur', 'Proje işlemleri'),
    ('project_edit', 'Proje ayarlarını düzenle', 'Proje işlemleri'),
    ('task_create', 'Teslim oluştur', 'Teslim işlemleri'),
    ('task_edit', 'Teslim bilgilerini düzenle', 'Teslim işlemleri'),
    ('task_status', 'Teslim durumunu değiştir', 'Teslim işlemleri'),
    ('task_internal_note', 'Ekip içi notları yönet', 'Teslim işlemleri'),
    ('task_revision', 'Müşteri revizyonu gönder', 'Teslim işlemleri'),
    ('task_comment', 'Teslim konuşmasına yaz', 'Teslim işlemleri'),
    ('task_attachment', 'Teslim dosyalarını görüntüle ve ekle', 'Teslim işlemleri'),
    ('user_manage', 'Kullanıcı ve ekip atamalarını yönet', 'Yönetim'),
    ('user_role_assign', 'Kullanıcılara rol ata', 'Yönetim'),
    ('role_manage', 'Rolleri ve yetkileri düzenle', 'Yönetim'),
    ('template_use', 'Proje şablonlarını kullan', 'Yönetim'),
    ('template_manage', 'Proje şablonlarını düzenle', 'Yönetim'),
    ('report_export', 'Raporları CSV olarak indir', 'Raporlar');

INSERT IGNORE INTO role_permissions (role_key, permission_key)
SELECT 'admin', permission_key FROM permissions;
INSERT IGNORE INTO role_permissions (role_key, permission_key)
SELECT 'manager', permission_key FROM permissions;
INSERT IGNORE INTO role_permissions (role_key, permission_key) VALUES
    ('developer', 'page_dashboard'),
    ('developer', 'page_projects'),
    ('developer', 'page_tasks'),
    ('developer', 'page_profile'),
    ('developer', 'page_notifications'),
    ('developer', 'task_status'),
    ('developer', 'task_internal_note'),
    ('developer', 'task_comment'),
    ('developer', 'task_attachment'),
    ('client', 'page_dashboard'),
    ('client', 'page_projects'),
    ('client', 'page_tasks'),
    ('client', 'page_profile'),
    ('client', 'page_notifications'),
    ('client', 'task_revision'),
    ('client', 'task_comment'),
    ('client', 'task_attachment');
