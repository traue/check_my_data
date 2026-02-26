<?php
/**
 * Script utilitário para configurar o banco e criar o admin.
 * Acesse pelo navegador uma vez, depois APAGUE este arquivo.
 */

// Mostrar todos os erros (debug)
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

echo "<pre style='font-family:monospace;font-size:14px;background:#1a1a2e;color:#e0e0e0;padding:2rem;border-radius:8px;max-width:700px;margin:2rem auto;'>";
echo "===========================================\n";
echo "  CHECK MY DATA — Setup Inicial\n";
echo "===========================================\n\n";

// ---- Carregar .env ----
$envFile = __DIR__ . '/.env';
$envVars = [];
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = explode('=', $line, 2);
        $envVars[trim($k)] = trim($v);
    }
}

// ---- 1. Testar conexão ----
echo "[1/3] Testando conexão com o banco...\n";

$dbHost    = $envVars['DB_HOST']    ?? 'localhost';
$dbName    = $envVars['DB_NAME']    ?? 'check_my_data';
$dbUser    = $envVars['DB_USER']    ?? 'root';
$dbPass    = $envVars['DB_PASS']    ?? '';
$dbCharset = $envVars['DB_CHARSET'] ?? 'utf8mb4';

echo "  Host: {$dbHost} | Banco: {$dbName} | User: {$dbUser}\n";

try {
    $dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    echo "<span style='color:#4ade80;'>  ✅ Conexão OK!</span>\n\n";
} catch (PDOException $e) {
    echo "<span style='color:#f87171;'>  ❌ ERRO DE CONEXÃO:</span>\n";
    echo "  " . $e->getMessage() . "\n\n";
    echo "Verifique:\n";
    echo "  • Banco '{$dbName}' existe no painel da hospedagem?\n";
    echo "  • Usuário '{$dbUser}' tem permissão nesse banco?\n";
    echo "  • Senha está correta?\n";
    echo "  • Host é 'localhost'? (Na Hostinger geralmente é)\n";
    echo "</pre>";
    exit;
}

// ---- 2. Criar tabelas ----
echo "[2/3] Criando tabelas (se não existirem)...\n";

$sqls = [
    "admins" => "CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(50) NOT NULL UNIQUE,
        senha VARCHAR(255) NOT NULL,
        tentativas_login INT DEFAULT 0,
        bloqueado_ate DATETIME DEFAULT NULL,
        criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "pessoas" => "CREATE TABLE IF NOT EXISTS pessoas (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "audit_log" => "CREATE TABLE IF NOT EXISTS audit_log (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "rate_limit" => "CREATE TABLE IF NOT EXISTS rate_limit (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        endpoint VARCHAR(100) NOT NULL,
        tentativas INT DEFAULT 1,
        primeira_tentativa DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ip_endpoint (ip, endpoint),
        INDEX idx_primeira_tentativa (primeira_tentativa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "export_log" => "CREATE TABLE IF NOT EXISTS export_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        filtros_usados TEXT DEFAULT NULL,
        campos_exportados TEXT DEFAULT NULL,
        total_registros INT DEFAULT 0,
        formato VARCHAR(10) DEFAULT 'csv',
        ip VARCHAR(45) DEFAULT NULL,
        criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (admin_id) REFERENCES admins(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];

$tabelasOk = 0;
foreach ($sqls as $tabela => $sql) {
    try {
        $pdo->exec($sql);
        echo "  <span style='color:#4ade80;'>✅ {$tabela}</span>\n";
        $tabelasOk++;
    } catch (PDOException $e) {
        echo "  <span style='color:#f87171;'>❌ {$tabela}: " . $e->getMessage() . "</span>\n";
    }
}
echo "  {$tabelasOk}/" . count($sqls) . " tabelas OK\n\n";

// ---- 3. Criar/atualizar admin ----
echo "[3/3] Criando usuário administrador...\n";

$usuario = 'admin';
$senha   = 'admin123';
$hash    = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);

try {
    $stmt = $pdo->prepare("SELECT id FROM admins WHERE usuario = ?");
    $stmt->execute([$usuario]);

    if ($stmt->fetch()) {
        $update = $pdo->prepare("UPDATE admins SET senha = ?, tentativas_login = 0, bloqueado_ate = NULL WHERE usuario = ?");
        $update->execute([$hash, $usuario]);
        echo "  <span style='color:#fbbf24;'>🔄 Admin já existia — senha redefinida</span>\n";
    } else {
        $insert = $pdo->prepare("INSERT INTO admins (usuario, senha) VALUES (?, ?)");
        $insert->execute([$usuario, $hash]);
        echo "  <span style='color:#4ade80;'>✅ Admin criado com sucesso!</span>\n";
    }

    echo "\n  <span style='color:#60a5fa;'>👤 Usuário: {$usuario}</span>\n";
    echo "  <span style='color:#60a5fa;'>🔑 Senha:   {$senha}</span>\n";
} catch (PDOException $e) {
    echo "  <span style='color:#f87171;'>❌ Erro: " . $e->getMessage() . "</span>\n";
}

echo "\n===========================================\n";
echo "<span style='color:#4ade80;font-weight:bold;'>  Setup concluído!</span>\n";
echo "  Acesse: <a href='admin/login.php' style='color:#60a5fa;'>admin/login.php</a>\n";
echo "\n  <span style='color:#f87171;'>⚠️  APAGUE este arquivo após o uso!</span>\n";
echo "===========================================\n";
echo "</pre>";
