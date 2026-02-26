-- ============================================
-- CHECK MY DATA - Schema do Banco de Dados
-- v2.0 - Com segurança e LGPD
-- ============================================

-- Altere 'check_my_data' para o nome configurado em .env (DB_NAME)
CREATE DATABASE IF NOT EXISTS check_my_data
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE check_my_data;

-- Tabela de administradores
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    tentativas_login INT DEFAULT 0,
    bloqueado_ate DATETIME DEFAULT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabela de pessoas
CREATE TABLE IF NOT EXISTS pessoas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome_completo VARCHAR(200) NOT NULL,
    cpf VARCHAR(14) NOT NULL UNIQUE,
    telefone VARCHAR(20) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    tipo_vinculo VARCHAR(200) DEFAULT NULL,
    observacoes TEXT DEFAULT NULL,
    confirmado TINYINT(1) DEFAULT 0,
    confirmado_em DATETIME DEFAULT NULL,
    lgpd_consentimento TINYINT(1) DEFAULT 0,
    lgpd_consentimento_em DATETIME DEFAULT NULL,
    lgpd_ip_consentimento VARCHAR(45) DEFAULT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabela de log de auditoria (LGPD)
CREATE TABLE IF NOT EXISTS audit_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    usuario_tipo ENUM('admin', 'pessoa', 'sistema') NOT NULL,
    usuario_id INT DEFAULT NULL,
    acao VARCHAR(100) NOT NULL,
    descricao TEXT DEFAULT NULL,
    dados_acessados TEXT DEFAULT NULL,
    ip VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(500) DEFAULT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_acao (acao),
    INDEX idx_criado_em (criado_em),
    INDEX idx_usuario (usuario_tipo, usuario_id)
) ENGINE=InnoDB;

-- Tabela de rate limiting
CREATE TABLE IF NOT EXISTS rate_limit (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    endpoint VARCHAR(100) NOT NULL,
    tentativas INT DEFAULT 1,
    primeira_tentativa DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_endpoint (ip, endpoint),
    INDEX idx_primeira_tentativa (primeira_tentativa)
) ENGINE=InnoDB;

-- Tabela de log de exportações (LGPD)
CREATE TABLE IF NOT EXISTS export_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    filtros_usados TEXT DEFAULT NULL,
    campos_exportados TEXT DEFAULT NULL,
    total_registros INT DEFAULT 0,
    formato VARCHAR(10) DEFAULT 'csv',
    ip VARCHAR(45) DEFAULT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id)
) ENGINE=InnoDB;

-- Inserir admin padrão (use setup_admin.php para gerar hash correto)
INSERT INTO admins (usuario, senha) VALUES
('admin', '$2y$10$placeholder_run_setup_admin_php_to_generate_real_hash')
ON DUPLICATE KEY UPDATE usuario = usuario;
