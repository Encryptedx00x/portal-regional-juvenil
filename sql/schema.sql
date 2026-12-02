-- ── Cargos dinâmicos ──────────────────────────
CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    scope_type ENUM('global','regional','capitulo','priorado','nenhum') DEFAULT 'nenhum',
    hierarchy_level INT DEFAULT 100,
    is_system TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Permissões ────────────────────────────────
CREATE TABLE permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(100) NOT NULL UNIQUE,
    label VARCHAR(150) NOT NULL,
    category VARCHAR(80) DEFAULT 'geral'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Permissões por cargo ──────────────────────
CREATE TABLE role_permissions (
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Graus configuráveis ───────────────────────
CREATE TABLE degrees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    has_knight_option TINYINT(1) DEFAULT 0,
    sort_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Graus de cavaleiro ────────────────────────
CREATE TABLE knight_grades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    sort_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Capítulos / Regionais / Priorados ─────────
CREATE TABLE chapters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    number VARCHAR(30) NOT NULL,
    type ENUM('chapter','priorado','regional') DEFAULT 'chapter',
    region_id INT NULL,
    state VARCHAR(50) NULL,
    leader_name VARCHAR(150) NOT NULL,
    term VARCHAR(50) NOT NULL,
    logo_path VARCHAR(255) DEFAULT NULL,
    history TEXT DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Usuários ──────────────────────────────────
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role_id INT NULL,
    degree_id INT NULL,
    is_knight TINYINT(1) DEFAULT 0,
    knight_grade_id INT NULL,
    priory_id INT NULL,
    managed_chapter_id INT NULL,
    active TINYINT(1) DEFAULT 0,
    status ENUM('pending','active','rejected') DEFAULT 'pending',
    must_change_password TINYINT(1) DEFAULT 0,
    member_id VARCHAR(50) DEFAULT NULL,
    notify_email TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE SET NULL,
    FOREIGN KEY (degree_id) REFERENCES degrees(id) ON DELETE SET NULL,
    FOREIGN KEY (knight_grade_id) REFERENCES knight_grades(id) ON DELETE SET NULL,
    FOREIGN KEY (priory_id) REFERENCES chapters(id) ON DELETE SET NULL,
    FOREIGN KEY (managed_chapter_id) REFERENCES chapters(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Relação usuário ↔ capítulos ───────────────
CREATE TABLE user_chapters (
    user_id INT NOT NULL,
    chapter_id INT NOT NULL,
    PRIMARY KEY (user_id, chapter_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Gestões ───────────────────────────────────
CREATE TABLE leadership_terms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT NOT NULL,
    label VARCHAR(50) NOT NULL,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    INDEX idx_leadership_terms_public_order (chapter_id, is_visible, sort_order, start_date, id),
    INDEX idx_leadership_terms_admin_order (chapter_id, sort_order, start_date, id),
    FOREIGN KEY (chapter_id) REFERENCES chapters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE term_officers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    term_id INT NOT NULL,
    role_title VARCHAR(100) NOT NULL,
    person_name VARCHAR(120) NOT NULL,
    order_index INT NOT NULL DEFAULT 0,
    INDEX idx_term_officers_term_order (term_id, order_index, id),
    FOREIGN KEY (term_id) REFERENCES leadership_terms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Comunicados ───────────────────────────────
CREATE TABLE news_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    content TEXT NOT NULL,
    category VARCHAR(60) NOT NULL,
    pinned TINYINT(1) DEFAULT 0,
    visibility ENUM('public','members') DEFAULT 'public',
    author_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_news_slug (slug),
    INDEX idx_news_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Álbuns e Fotos ────────────────────────────
CREATE TABLE albums (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    cover_photo_id INT NULL,
    visibility ENUM('public','members') DEFAULT 'public',
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_album_chapter (chapter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE photos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT NULL,
    album_id INT NULL,
    title VARCHAR(150) NOT NULL,
    tags VARCHAR(255) DEFAULT NULL,
    visibility ENUM('public','members') DEFAULT 'public',
    file_path VARCHAR(255) NOT NULL,
    uploaded_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_photos_album (album_id),
    INDEX idx_photos_chapter (chapter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Eventos ───────────────────────────────────
CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    location VARCHAR(200) NOT NULL,
    start_datetime DATETIME NOT NULL,
    end_datetime DATETIME DEFAULT NULL,
    category VARCHAR(80) NOT NULL,
    visibility ENUM('public','members') DEFAULT 'public',
    allow_rsvp TINYINT(1) DEFAULT 0,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_events_start (start_datetime),
    INDEX idx_events_chapter (chapter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE event_rsvp (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('yes','maybe','no') NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_event_user (event_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Documentos ────────────────────────────────
CREATE TABLE documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    category VARCHAR(80) NOT NULL,
    tags VARCHAR(255) DEFAULT NULL,
    visibility ENUM('public','members','admins') DEFAULT 'members',
    file_path VARCHAR(255) NOT NULL,
    uploaded_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_documents_chapter (chapter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Acesso granular de documentos ─────────────
CREATE TABLE document_access (
    id INT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    access_type ENUM('all','chapter','role','chapter_role','restricted') NOT NULL,
    chapter_id INT NULL,
    role_id INT NULL,
    FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Notificações ──────────────────────────────
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    link VARCHAR(255) DEFAULT NULL,
    read_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notifications_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Matriz de cargos gerenciáveis ────────────
CREATE TABLE IF NOT EXISTS role_can_manage (
    role_id INT NOT NULL,
    manageable_role_id INT NOT NULL,
    PRIMARY KEY (role_id, manageable_role_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (manageable_role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Audit Log ─────────────────────────────────
CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id INT NULL,
    details_json JSON NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_action (action),
    INDEX idx_audit_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
