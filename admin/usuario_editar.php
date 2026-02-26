<?php
/**
 * CHECK MY DATA — Editar Usuário Administrativo
 * Permite alterar nome de usuário, senha e desbloquear conta
 */
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo = dbConnect();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) {
    setFlash('error', 'Usuário não encontrado.');
    header('Location: usuarios.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->execute([$id]);
$admin = $stmt->fetch();

if (!$admin) {
    setFlash('error', 'Usuário não encontrado.');
    header('Location: usuarios.php');
    exit;
}

$erros  = [];
$isMe   = ($admin['id'] == $_SESSION['admin_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        setFlash('error', 'Token CSRF inválido.');
        header('Location: usuario_editar.php?id=' . $id);
        exit;
    }

    $acao = $_POST['acao'] ?? 'editar';

    // ---- Desbloquear ----
    if ($acao === 'desbloquear') {
        $pdo->prepare("UPDATE admins SET tentativas_login = 0, bloqueado_ate = NULL WHERE id = ?")
            ->execute([$id]);

        auditLog('admin', $_SESSION['admin_id'], 'usuario_desbloquear',
            "Admin desbloqueado: {$admin['usuario']} (ID: {$id})");

        setFlash('success', "Usuário \"{$admin['usuario']}\" desbloqueado.");
        header('Location: usuarios.php');
        exit;
    }

    // ---- Editar dados ----
    $novoUsuario = trim($_POST['usuario'] ?? '');
    $novaSenha   = $_POST['senha'] ?? '';
    $novaSenha2  = $_POST['senha2'] ?? '';

    // Validar nome de usuário
    if (empty($novoUsuario)) {
        $erros[] = 'O nome de usuário é obrigatório.';
    } elseif (strlen($novoUsuario) < 3 || strlen($novoUsuario) > 50) {
        $erros[] = 'O usuário deve ter entre 3 e 50 caracteres.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]+$/', $novoUsuario)) {
        $erros[] = 'O usuário pode conter apenas letras, números, pontos, hífens e underscores.';
    }

    // Verificar duplicidade de nome
    if (empty($erros) && $novoUsuario !== $admin['usuario']) {
        $check = $pdo->prepare("SELECT id FROM admins WHERE usuario = ? AND id != ?");
        $check->execute([$novoUsuario, $id]);
        if ($check->fetch()) {
            $erros[] = 'Já existe outro usuário com esse nome.';
        }
    }

    // Senha (opcional na edição)
    if (!empty($novaSenha)) {
        if (strlen($novaSenha) < 8) {
            $erros[] = 'A senha deve ter no mínimo 8 caracteres.';
        } elseif (!preg_match('/[A-Z]/', $novaSenha)) {
            $erros[] = 'A senha deve conter pelo menos uma letra maiúscula.';
        } elseif (!preg_match('/[0-9]/', $novaSenha)) {
            $erros[] = 'A senha deve conter pelo menos um número.';
        }
        if ($novaSenha !== $novaSenha2) {
            $erros[] = 'As senhas não coincidem.';
        }
    }

    if (empty($erros)) {
        $mudancas = [];

        if ($novoUsuario !== $admin['usuario']) {
            $pdo->prepare("UPDATE admins SET usuario = ? WHERE id = ?")->execute([$novoUsuario, $id]);
            $mudancas[] = "usuário: {$admin['usuario']} → {$novoUsuario}";

            // Se editou a si mesmo, atualizar sessão
            if ($isMe) {
                $_SESSION['admin_usuario'] = $novoUsuario;
            }
        }

        if (!empty($novaSenha)) {
            $hash = password_hash($novaSenha, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare("UPDATE admins SET senha = ? WHERE id = ?")->execute([$hash, $id]);
            $mudancas[] = 'senha alterada';
        }

        if (empty($mudancas)) {
            setFlash('info', 'Nenhuma alteração realizada.');
        } else {
            auditLog('admin', $_SESSION['admin_id'], 'usuario_editar',
                "Admin editado (ID: {$id}): " . implode(', ', $mudancas));
            setFlash('success', "Usuário atualizado! (" . implode(', ', $mudancas) . ")");
        }

        header('Location: usuarios.php');
        exit;
    }
}

$bloqueado = $admin['bloqueado_ate'] && strtotime($admin['bloqueado_ate']) > time();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Usuário — Painel Admin</title>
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
            <h1>✏️ Editar Usuário</h1>

            <?php if ($isMe): ?>
                <div class="alert alert-info">Você está editando <strong>sua própria conta</strong>.</div>
            <?php endif; ?>

            <?php if ($bloqueado): ?>
                <div class="alert alert-warning">
                    <strong>🔒 Conta bloqueada</strong> até <?= date('d/m/Y H:i', strtotime($admin['bloqueado_ate'])) ?>
                    (<?= (int)$admin['tentativas_login'] ?> tentativas falhas)
                    <form method="POST" style="display:inline; margin-left:1rem;">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="acao" value="desbloquear">
                        <button type="submit" class="btn btn-sm btn-warning">🔓 Desbloquear</button>
                    </form>
                </div>
            <?php elseif ($admin['tentativas_login'] > 0): ?>
                <div class="alert alert-warning">
                    <?= (int)$admin['tentativas_login'] ?> tentativa(s) de login falha(s).
                    <form method="POST" style="display:inline; margin-left:1rem;">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="acao" value="desbloquear">
                        <button type="submit" class="btn btn-sm btn-secondary">Resetar tentativas</button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if (!empty($erros)): ?>
                <div class="alert alert-danger">
                    <ul><?php foreach ($erros as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="acao" value="editar">

                <div class="form-group">
                    <label for="usuario">Nome de Usuário</label>
                    <input type="text" id="usuario" name="usuario" required
                           value="<?= sanitize($novoUsuario ?? $admin['usuario']) ?>"
                           pattern="[a-zA-Z0-9._-]+"
                           minlength="3" maxlength="50"
                           autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="senha">Nova Senha <small>(deixe em branco para não alterar)</small></label>
                    <input type="password" id="senha" name="senha"
                           minlength="8" autocomplete="new-password"
                           placeholder="Mínimo 8 caracteres">
                    <small>Mín. 8 caracteres, 1 maiúscula e 1 número</small>
                </div>

                <div class="form-group">
                    <label for="senha2">Confirmar Nova Senha</label>
                    <input type="password" id="senha2" name="senha2"
                           minlength="8" autocomplete="new-password"
                           placeholder="Repita a nova senha">
                </div>

                <p class="text-muted" style="font-size:0.85rem; margin-bottom:1rem;">
                    Criado em: <?= date('d/m/Y H:i', strtotime($admin['criado_em'])) ?>
                </p>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Salvar Alterações</button>
                    <a href="usuarios.php" class="btn btn-secondary">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
