<?php
/**
 * CHECK MY DATA — Excluir Usuário Administrativo
 */
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo = dbConnect();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    setFlash('error', 'Usuário não encontrado.');
    header('Location: usuarios.php');
    exit;
}

// Validar CSRF
$token = $_GET[CSRF_TOKEN_NAME] ?? '';
if (empty($token) || !hash_equals($_SESSION[CSRF_TOKEN_NAME] ?? '', $token)) {
    setFlash('error', 'Token CSRF inválido.');
    header('Location: usuarios.php');
    exit;
}

// Não permitir se excluir
if ($id == $_SESSION['admin_id']) {
    setFlash('error', 'Você não pode excluir sua própria conta.');
    header('Location: usuarios.php');
    exit;
}

// Buscar admin
$stmt = $pdo->prepare("SELECT id, usuario FROM admins WHERE id = ?");
$stmt->execute([$id]);
$admin = $stmt->fetch();

if (!$admin) {
    setFlash('error', 'Usuário não encontrado.');
    header('Location: usuarios.php');
    exit;
}

// Verificar se é o último admin
$total = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
if ($total <= 1) {
    setFlash('error', 'Não é possível excluir o último administrador do sistema.');
    header('Location: usuarios.php');
    exit;
}

// Excluir
$pdo->prepare("DELETE FROM admins WHERE id = ?")->execute([$id]);

auditLog('admin', $_SESSION['admin_id'], 'usuario_excluir',
    "Admin excluído: {$admin['usuario']} (ID: {$id})");

// Regenerar token
unset($_SESSION[CSRF_TOKEN_NAME]);

setFlash('success', "Usuário \"{$admin['usuario']}\" excluído com sucesso.");
header('Location: usuarios.php');
exit;
