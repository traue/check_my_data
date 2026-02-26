<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: painel.php'); exit; }

$pdo  = dbConnect();
$stmt = $pdo->prepare("SELECT * FROM pessoas WHERE id = ?");
$stmt->execute([$id]);
$pessoa = $stmt->fetch();

if (!$pessoa) {
    setFlash('danger', 'Pessoa não encontrada.');
    header('Location: painel.php');
    exit;
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        $erros[] = 'Requisição inválida.';
    } else {
        $nome     = trim($_POST['nome_completo'] ?? '');
        $telefone = trim($_POST['telefone'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $vinculo  = trim($_POST['tipo_vinculo'] ?? '');
        $obs      = trim($_POST['observacoes'] ?? '');

        if (empty($nome))       $erros[] = 'O nome completo é obrigatório.';
        if (strlen($nome) > 200) $erros[] = 'Nome muito longo.';
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail inválido.';

        if (empty($erros)) {
            $update = $pdo->prepare("
                UPDATE pessoas SET nome_completo = ?, telefone = ?, email = ?, tipo_vinculo = ?, observacoes = ?
                WHERE id = ?
            ");
            $update->execute([$nome, $telefone, $email, $vinculo, $obs, $id]);

            auditLog('admin', $_SESSION['admin_id'], 'pessoa_editada', "Editou dados de: {$nome} (ID: {$id})");
            setFlash('success', 'Dados atualizados com sucesso!');
            header('Location: painel.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Pessoa - Admin</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <nav class="navbar">
        <div class="navbar-inner">
            <a href="painel.php" class="navbar-brand">
                <svg viewBox="0 0 20 20" width="18" height="18" fill="currentColor"><path fill-rule="evenodd" d="M11.49 3.17c-.38-1.56-2.6-1.56-2.98 0a1.532 1.532 0 01-2.286.948c-1.372-.836-2.942.734-2.106 2.106.54.886.061 2.042-.947 2.287-1.561.379-1.561 2.6 0 2.978a1.532 1.532 0 01.947 2.287c-.836 1.372.734 2.942 2.106 2.106a1.532 1.532 0 012.287.947c.379 1.561 2.6 1.561 2.978 0a1.533 1.533 0 012.287-.947c1.372.836 2.942-.734 2.106-2.106a1.533 1.533 0 01.947-2.287c1.561-.379 1.561-2.6 0-2.978a1.532 1.532 0 01-.947-2.287c.836-1.372-.734-2.942-2.106-2.106a1.532 1.532 0 01-2.287-.947zM10 13a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd"/></svg>
                Painel Admin
            </a>
            <div class="navbar-links">
                <a href="painel.php" class="navbar-link">Painel</a>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
    </nav>

    <div class="container admin-container">
        <div class="card">
            <h1>Editar Pessoa</h1>

            <?php if ($pessoa['confirmado']): ?>
                <div class="alert alert-info">
                    <strong>ℹ️ Dados confirmados</strong> pela pessoa em <?= date('d/m/Y', strtotime($pessoa['confirmado_em'])) ?>.
                    Como admin, você ainda pode editar.
                </div>
            <?php endif; ?>

            <?php if (!empty($erros)): ?>
                <div class="alert alert-danger">
                    <ul><?php foreach ($erros as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <?= csrfField() ?>
                <div class="form-row">
                    <div class="form-group form-group-2">
                        <label for="nome_completo">Nome Completo <span class="required">*</span></label>
                        <input type="text" id="nome_completo" name="nome_completo" required maxlength="200"
                            value="<?= sanitize($_POST['nome_completo'] ?? $pessoa['nome_completo']) ?>">
                    </div>
                    <div class="form-group">
                        <label>CPF</label>
                        <input type="text" value="<?= sanitize(cpfMask($pessoa['cpf'])) ?>" disabled class="input-disabled">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="telefone">Telefone</label>
                        <input type="text" id="telefone" name="telefone" maxlength="15"
                            value="<?= sanitize($_POST['telefone'] ?? $pessoa['telefone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="email">E-mail</label>
                        <input type="email" id="email" name="email"
                            value="<?= sanitize($_POST['email'] ?? $pessoa['email'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="tipo_vinculo">Tipo de Vínculo</label>
                    <input type="text" id="tipo_vinculo" name="tipo_vinculo" maxlength="200"
                        value="<?= sanitize($_POST['tipo_vinculo'] ?? $pessoa['tipo_vinculo'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="observacoes">Observações</label>
                    <textarea id="observacoes" name="observacoes" rows="4"><?= sanitize($_POST['observacoes'] ?? $pessoa['observacoes'] ?? '') ?></textarea>
                </div>

                <div class="actions">
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                    <a href="painel.php" class="btn btn-secondary">Cancelar</a>
                </div>
            </form>
        </div>
    </div>

    <script>
    document.getElementById('telefone').addEventListener('input', function (e) {
        let v = e.target.value.replace(/\D/g, '');
        if (v.length > 11) v = v.slice(0, 11);
        if (v.length > 10) v = v.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
        else if (v.length > 6) v = v.replace(/(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
        else if (v.length > 2) v = v.replace(/(\d{2})(\d{0,5})/, '($1) $2');
        e.target.value = v;
    });
    </script>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
