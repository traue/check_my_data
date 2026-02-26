<?php
/**
 * CHECK MY DATA - Configuração Central
 * Segurança · LGPD · Helpers
 */

// ============================================
// Carregar variáveis de ambiente (.env)
// ============================================
function loadEnv(string $path): void
{
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') === false) continue;
        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value);
        // Remover aspas se houver
        if (preg_match('/^["\'](.*)["\']\s*$/', $value, $m)) {
            $value = $m[1];
        }
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key]    = $value;
            $_SERVER[$key] = $value;
        }
    }
}

loadEnv(__DIR__ . '/.env');

// ============================================
// Configurações do Banco de Dados
// ============================================
define('DB_HOST',    $_ENV['DB_HOST']    ?? 'localhost');
define('DB_NAME',    $_ENV['DB_NAME']    ?? 'check_my_data');
define('DB_USER',    $_ENV['DB_USER']    ?? 'root');
define('DB_PASS',    $_ENV['DB_PASS']    ?? '');
define('DB_CHARSET', $_ENV['DB_CHARSET'] ?? 'utf8mb4');

// ============================================
// Configurações de Segurança
// ============================================
define('RATE_LIMIT_MAX', 10);          // máx. tentativas por janela
define('RATE_LIMIT_WINDOW', 900);      // janela em segundos (15 min)
define('LOGIN_MAX_ATTEMPTS', 5);       // tentativas de login antes de bloquear
define('LOGIN_BLOCK_SECONDS', 900);    // bloqueio de 15 min
define('SESSION_LIFETIME', 3600);      // 1 hora
define('CSRF_TOKEN_NAME', '_csrf');

// ============================================
// Fuso horário (Brasília)
// ============================================
date_default_timezone_set('America/Sao_Paulo');

// ============================================
// Inicializar sessão segura
// ============================================
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

// ============================================
// Headers de Segurança
// ============================================
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:;");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

// ============================================
// Conexão com o banco via PDO
// ============================================
function dbConnect(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET time_zone = '-03:00'");
        } catch (PDOException $e) {
            error_log('DB Error: ' . $e->getMessage());
            die('Erro interno. Tente novamente mais tarde.');
        }
    }
    return $pdo;
}

// ============================================
// Sanitização & Helpers
// ============================================
function sanitize(string $value): string
{
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

function cpfMask(string $cpf): string
{
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) === 11) {
        return substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2);
    }
    return $cpf;
}

function cpfMaskPartial(string $cpf): string
{
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) === 11) {
        return '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**';
    }
    return '***';
}

function cpfClean(string $cpf): string
{
    return preg_replace('/\D/', '', $cpf);
}

function validarCPF(string $cpf): bool
{
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($t = 9; $t < 11; $t++) {
        $d = 0;
        for ($c = 0; $c < $t; $c++) {
            $d += $cpf[$c] * (($t + 1) - $c);
        }
        $d = ((10 * $d) % 11) % 10;
        if ($cpf[$t] != $d) {
            return false;
        }
    }
    return true;
}

function getClientIP(): string
{
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ips[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// ============================================
// Flash Messages
// ============================================
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ============================================
// CSRF Protection
// ============================================
function csrfToken(): string
{
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function csrfField(): string
{
    return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . csrfToken() . '">';
}

function csrfValidate(): bool
{
    $token = $_POST[CSRF_TOKEN_NAME] ?? '';
    if (empty($token) || !hash_equals($_SESSION[CSRF_TOKEN_NAME] ?? '', $token)) {
        return false;
    }
    // Regenerar token após uso
    unset($_SESSION[CSRF_TOKEN_NAME]);
    return true;
}

// ============================================
// Rate Limiting
// ============================================
function checkRateLimit(string $endpoint): bool
{
    $ip  = getClientIP();
    $pdo = dbConnect();

    // Limpar registros antigos
    $pdo->prepare("DELETE FROM rate_limit WHERE primeira_tentativa < DATE_SUB(NOW(), INTERVAL ? SECOND)")
        ->execute([RATE_LIMIT_WINDOW]);

    $stmt = $pdo->prepare("SELECT tentativas FROM rate_limit WHERE ip = ? AND endpoint = ?");
    $stmt->execute([$ip, $endpoint]);
    $row = $stmt->fetch();

    if ($row && $row['tentativas'] >= RATE_LIMIT_MAX) {
        return false; // bloqueado
    }

    if ($row) {
        $pdo->prepare("UPDATE rate_limit SET tentativas = tentativas + 1 WHERE ip = ? AND endpoint = ?")
            ->execute([$ip, $endpoint]);
    } else {
        $pdo->prepare("INSERT INTO rate_limit (ip, endpoint) VALUES (?, ?)")
            ->execute([$ip, $endpoint]);
    }

    return true;
}

// ============================================
// Audit Log (LGPD)
// ============================================
function auditLog(string $tipo, ?int $userId, string $acao, string $descricao = '', string $dadosAcessados = ''): void
{
    try {
        $pdo = dbConnect();
        $stmt = $pdo->prepare("
            INSERT INTO audit_log (usuario_tipo, usuario_id, acao, descricao, dados_acessados, ip, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $tipo,
            $userId,
            $acao,
            $descricao,
            $dadosAcessados,
            getClientIP(),
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)
        ]);
    } catch (Exception $e) {
        error_log('Audit log error: ' . $e->getMessage());
    }
}

// ============================================
// Autenticação Admin
// ============================================
function isAdminLoggedIn(): bool
{
    if (!isset($_SESSION['admin_id'])) {
        return false;
    }
    // Verificar timeout de sessão
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
        session_unset();
        session_destroy();
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}

function requireAdmin(): void
{
    if (!isAdminLoggedIn()) {
        header('Location: login.php');
        exit;
    }
    // Regenerar session ID periodicamente
    if (!isset($_SESSION['regenerated']) || (time() - $_SESSION['regenerated'] > 300)) {
        session_regenerate_id(true);
        $_SESSION['regenerated'] = time();
    }
}

// ============================================
// Mapa de campos exportáveis
// ============================================
function getExportableFields(): array
{
    return [
        'nome_completo' => 'Nome Completo',
        'cpf'           => 'CPF',
        'telefone'      => 'Telefone',
        'email'         => 'E-mail',
        'tipo_vinculo'  => 'Tipo de Vínculo',
        'observacoes'   => 'Observações',
        'confirmado'    => 'Status (Confirmado/Pendente)',
        'confirmado_em' => 'Data da Confirmação',
        'criado_em'     => 'Data de Cadastro',
        'atualizado_em' => 'Última Atualização',
    ];
}
