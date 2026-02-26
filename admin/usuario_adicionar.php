<?php
/**
 * CHECK MY DATA — Adicionar Usuário Administrativo
 */
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo   = dbConnect();
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        setFlash('error', 'Token CSRF inválido.');
        header('Location: usuario_adicionar.php');
        exit;
    }

    $usuario = trim($_POST['usuario'] ?? '');
    $senha   = $_POST['senha'] ?? '';
    $senha2  = $_POST['senha2'] ?? '';

    // Validações
    if (empty($usuario)) {
        $erros[] = 'O nome de usuário é obrigatório.';
    } elseif (strlen($usuario) < 3 || strlen($usuario) > 50) {
        $erros[] = 'O usuário deve ter entre 3 e 50 caracteres.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]+$/', $usuario)) {
        $erros[] = 'O usuário pode conter apenas letras, números, pontos, hífens e underscores.';
    }

    if (empty($senha)) {
        $erros[] = 'A senha é obrigatória.';
    } elseif (strlen($senha) < 8) {
        $erros[] = 'A senha deve ter no mínimo 8 caracteres.';
    } elseif (!preg_match('/[A-Z]/', $senha)) {
        $erros[] = 'A senha deve conter pelo menos uma letra maiúscula.';
    } elseif (!preg_match('/[0-9]/', $senha)) {
        $erros[] = 'A senha deve conter pelo menos um número.';
    }

    if ($senha !== $senha2) {
        $erros[] = 'As senhas não coincidem.';
    }

    // Verificar duplicidade
    if (empty($erros)) {
        $stmt = $pdo->prepare("SELECT id FROM admins WHERE usuario = ?");
        $stmt->execute([$usuario]);
        if ($stmt->fetch()) {
            $erros[] = 'Já existe um usuário com esse nome.';
        }
    }

    if (empty($erros)) {
        $hash = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $pdo->prepare("INSERT INTO admins (usuario, senha) VALUES (?, ?)");
        $stmt->execute([$usuario, $hash]);

        auditLog('admin', $_SESSION['admin_id'], 'usuario_criar',
            "Novo admin criado: {$usuario}");

        setFlash('success', "Usuário \"{$usuario}\" criado com sucesso!");
        header('Location: usuarios.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Novo Usuário — Painel Admin</title>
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
                <a href="usuarios.php" class="navbar-link active">Usuários</a>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
    </nav>

    <div class="container admin-container">
        <div class="card card-narrow">
            <h1>👤 Novo Usuário Administrativo</h1>

            <?php if (!empty($erros)): ?>
                <div class="alert alert-danger">
                    <ul><?php foreach ($erros as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="usuario">Nome de Usuário</label>
                    <input type="text" id="usuario" name="usuario" required
                           value="<?= sanitize($usuario ?? '') ?>"
                           pattern="[a-zA-Z0-9._-]+"
                           minlength="3" maxlength="50"
                           placeholder="Ex: joao.silva"
                           autocomplete="off">
                    <small>Letras, números, pontos, hífens e underscores (3-50 caracteres)</small>
                </div>

                <div class="form-group">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" required
                           minlength="8" autocomplete="new-password"
                           placeholder="Mínimo 8 caracteres">
                    <small>Mín. 8 caracteres, 1 maiúscula e 1 número</small>
                </div>

                <div class="form-group">
                    <label for="senha2">Confirmar Senha</label>
                    <input type="password" id="senha2" name="senha2" required
                           minlength="8" autocomplete="new-password"
                           placeholder="Repita a senha">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">✅ Criar Usuário</button>
                    <a href="usuarios.php" class="btn btn-secondary">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
