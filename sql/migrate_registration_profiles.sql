-- Migração: criar tabela de perfis de cadastro
-- Execute este arquivo no banco de produção se a tabela não existir ainda.

CREATE TABLE IF NOT EXISTS user_registration_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    member_id VARCHAR(40) DEFAULT NULL,
    degree ENUM('iniciático','pleno') DEFAULT NULL,
    is_cavaleiro TINYINT(1) DEFAULT 0,
    chivalric_ceremony VARCHAR(80) DEFAULT NULL,
    chapter_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
