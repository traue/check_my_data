<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo     = dbConnect();
$erros   = [];
$sucesso = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        $erros[] = 'Requisição inválida.';
    } else {
        $senhaAtual = $_POST['senha_atual'] ?? '';
        $novaSenha  = $_POST['nova_senha'] ?? '';
        $confirmar  = $_POST['confirmar_senha'] ?? '';

        $stmt = $pdo->prepare("SELECT senha FROM admins WHERE id = ?");
        $stmt->execute([$_SESSION['admin_id']]);
        $admin = $stmt->fetch();

        if (!password_verify($senhaAtual, $admin['senha'])) {
            $erros[] = 'Senha atual incorreta.';
        }
        if (strlen($novaSenha) < 8) {
            $erros[] = 'A nova senha deve ter pelo menos 8 caracteres.';
        }
        if (!preg_match('/[A-Z]/', $novaSenha) || !preg_match('/[0-9]/', $novaSenha)) {
            $erros[] = 'A senha deve conter pelo menos uma letra maiúscula e um número.';
        }
        if ($novaSenha !== $confirmar) {
            $erros[] = 'A confirmação de senha não confere.';
        }

        if (empty($erros)) {
            $hash   = password_hash($novaSenha, PASSWORD_BCRYPT, ['cost' => 12]);
            $update = $pdo->prepare("UPDATE admins SET senha = ? WHERE id = ?");
            $update->execute([$hash, $_SESSION['admin_id']]);
            $sucesso = true;

            auditLog('admin', $_SESSION['admin_id'], 'senha_alterada', 'Admin alterou a própria senha');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alterar Senha - Admin</title>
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
                <a href="usuarios.php" class="navbar-link">Usuários</a>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
    </nav>

    <div class="container admin-container">
        <div class="card card-narrow">
            <h1>Alterar Senha</h1>

            <?php if ($sucesso): ?>
                <div class="alert alert-success">Senha alterada com sucesso!</div>
            <?php endif; ?>

            <?php if (!empty($erros)): ?>
                <div class="alert alert-danger">
                    <ul><?php foreach ($erros as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrfField() ?>
                <div class="form-group">
                    <label for="senha_atual">Senha Atual</label>
                    <input type="password" id="senha_atual" name="senha_atual" required>
                </div>
                <div class="form-group">
                    <label for="nova_senha">Nova Senha</label>
                    <input type="password" id="nova_senha" name="nova_senha" required minlength="8">
                    <small class="help-text">Mínimo 8 caracteres, com pelo menos 1 maiúscula e 1 número.</small>
                </div>
                <div class="form-group">
                    <label for="confirmar_senha">Confirmar Nova Senha</label>
                    <input type="password" id="confirmar_senha" name="confirmar_senha" required>
                </div>
                <div class="actions">
                    <button type="submit" class="btn btn-primary">Alterar Senha</button>
                    <a href="painel.php" class="btn btn-secondary">Voltar</a>
                </div>
            </form>
        </div>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
