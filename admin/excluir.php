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

$pdo  = dbConnect();
$stmt = $pdo->prepare("SELECT nome_completo, cpf FROM pessoas WHERE id = ?");
$stmt->execute([$id]);
$pessoa = $stmt->fetch();

if (!$pessoa) {
    setFlash('danger', 'Pessoa não encontrada.');
    header('Location: painel.php');
    exit;
}

$delete = $pdo->prepare("DELETE FROM pessoas WHERE id = ?");
$delete->execute([$id]);

auditLog('admin', $_SESSION['admin_id'], 'pessoa_excluida',
    "Excluiu: {$pessoa['nome_completo']} (CPF: {$pessoa['cpf']})");

setFlash('success', 'Cadastro de "' . $pessoa['nome_completo'] . '" excluído com sucesso.');
header('Location: painel.php');
exit;
