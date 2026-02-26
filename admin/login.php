<?php
require_once __DIR__ . '/../config.php';

if (isAdminLoggedIn()) {
    header('Location: painel.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        $erro = 'Requisição inválida. Recarregue a página.';
    } else {
        $usuario = trim($_POST['usuario'] ?? '');
        $senha   = $_POST['senha'] ?? '';

        if (empty($usuario) || empty($senha)) {
            $erro = 'Preencha todos os campos.';
        } else {
            $pdo  = dbConnect();
            $stmt = $pdo->prepare("SELECT * FROM admins WHERE usuario = ?");
            $stmt->execute([$usuario]);
            $admin = $stmt->fetch();

            // Verificar bloqueio por tentativas
            if ($admin && $admin['bloqueado_ate'] && strtotime($admin['bloqueado_ate']) > time()) {
                $restante = ceil((strtotime($admin['bloqueado_ate']) - time()) / 60);
                $erro = "Conta bloqueada por excesso de tentativas. Tente novamente em {$restante} minuto(s).";
                auditLog('sistema', null, 'login_bloqueado', "Tentativa em conta bloqueada: {$usuario}");
            } elseif ($admin && password_verify($senha, $admin['senha'])) {
                // Login OK — resetar tentativas
                $pdo->prepare("UPDATE admins SET tentativas_login = 0, bloqueado_ate = NULL WHERE id = ?")
                    ->execute([$admin['id']]);

                session_regenerate_id(true);
                $_SESSION['admin_id']      = $admin['id'];
                $_SESSION['admin_usuario'] = $admin['usuario'];
                $_SESSION['last_activity'] = time();
                $_SESSION['regenerated']   = time();

                auditLog('admin', $admin['id'], 'login_sucesso', 'Login realizado com sucesso');
                header('Location: painel.php');
                exit;
            } else {
                // Login falhou
                if ($admin) {
                    $tentativas = $admin['tentativas_login'] + 1;
                    if ($tentativas >= LOGIN_MAX_ATTEMPTS) {
                        $pdo->prepare("UPDATE admins SET tentativas_login = ?, bloqueado_ate = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?")
                            ->execute([$tentativas, LOGIN_BLOCK_SECONDS, $admin['id']]);
                        $erro = 'Conta bloqueada por excesso de tentativas. Aguarde 15 minutos.';
                    } else {
                        $pdo->prepare("UPDATE admins SET tentativas_login = ? WHERE id = ?")
                            ->execute([$tentativas, $admin['id']]);
                        $restantes = LOGIN_MAX_ATTEMPTS - $tentativas;
                        $erro = "Usuário ou senha inválidos. ({$restantes} tentativa(s) restante(s))";
                    }
                } else {
                    $erro = 'Usuário ou senha inválidos.';
                }
                auditLog('sistema', null, 'login_falhou', "Tentativa de login falhou para: {$usuario}");

                // Rate limit em login
                if (!checkRateLimit('admin_login')) {
                    $erro = 'Muitas tentativas de login. Aguarde antes de tentar novamente.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Área Administrativa</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <div class="container">
        <div class="card card-center card-narrow">
            <div class="logo">
                <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
            </div>
            <h1>Área Administrativa</h1>

            <?php if ($erro): ?>
                <div class="alert alert-danger"><?= sanitize($erro) ?></div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <?= csrfField() ?>
                <div class="form-group">
                    <label for="usuario">Usuário</label>
                    <input type="text" id="usuario" name="usuario" required autofocus
                        value="<?= sanitize($_POST['usuario'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Entrar</button>
            </form>

            <div class="footer-link">
                <a href="../index.php">← Voltar ao site</a>
            </div>
        </div>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
