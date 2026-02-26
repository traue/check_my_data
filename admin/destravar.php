<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$id   = intval($_GET['id'] ?? 0);
$csrf = $_GET['csrf'] ?? '';

if ($id <= 0 || !hash_equals(csrfToken(), $csrf)) {
    setFlash('danger', 'Requisição inválida.');
    header('Location: painel.php');
    exit;
}

$pdo = dbConnect();

$stmt = $pdo->prepare("SELECT nome_completo FROM pessoas WHERE id = ?");
$stmt->execute([$id]);
$pessoa = $stmt->fetch();

if (!$pessoa) {
    setFlash('danger', 'Pessoa não encontrada.');
    header('Location: painel.php');
    exit;
}

$update = $pdo->prepare("UPDATE pessoas SET confirmado = 0, confirmado_em = NULL WHERE id = ?");
$update->execute([$id]);

auditLog('admin', $_SESSION['admin_id'], 'dados_destravados',
    "Destravou dados de: {$pessoa['nome_completo']} (ID: {$id})");

setFlash('success', 'Dados destravados. A pessoa poderá editar e confirmar novamente.');
header('Location: painel.php');
exit;
