<?php
require_once __DIR__ . '/config.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        $erro = 'Requisição inválida. Recarregue a página e tente novamente.';
    } elseif (!checkRateLimit('cpf_lookup')) {
        $erro = 'Muitas tentativas. Aguarde alguns minutos antes de tentar novamente.';
    } else {
        $cpf = cpfClean($_POST['cpf'] ?? '');

        if (empty($cpf)) {
            $erro = 'Por favor, informe seu CPF.';
        } elseif (!validarCPF($cpf)) {
            $erro = 'CPF inválido. Verifique e tente novamente.';
        } else {
            $pdo  = dbConnect();
            $stmt = $pdo->prepare("SELECT id FROM pessoas WHERE REPLACE(REPLACE(cpf, '.', ''), '-', '') = ?");
            $stmt->execute([$cpf]);
            $pessoa = $stmt->fetch();

            if ($pessoa) {
                // Log de acesso (LGPD)
                auditLog('pessoa', $pessoa['id'], 'consulta_cpf', 'Consulta via CPF na página pública');
                header('Location: consulta.php?id=' . $pessoa['id'] . '&t=' . bin2hex(random_bytes(8)));
                exit;
            } else {
                auditLog('sistema', null, 'consulta_cpf_nao_encontrado', 'CPF não encontrado (hash: ' . hash('sha256', $cpf) . ')');
                // Redirecionar para formulário de auto-cadastro com CPF pré-preenchido
                header('Location: cadastrar.php?cpf=' . urlencode($cpf));
                exit;
            }
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificação de Dados</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <div class="card card-center">
            <div class="logo">
                <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
            </div>
            <h1>Verificação de Dados</h1>
            <p class="subtitle">Informe seu CPF para consultar e confirmar seus dados cadastrais.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] ?>"><?= sanitize($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($erro): ?>
                <div class="alert alert-danger"><?= sanitize($erro) ?></div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <?= csrfField() ?>
                <div class="form-group">
                    <label for="cpf">CPF</label>
                    <input type="text" id="cpf" name="cpf" placeholder="000.000.000-00"
                           maxlength="14" required autofocus inputmode="numeric"
                           value="<?= isset($_POST['cpf']) ? sanitize($_POST['cpf']) : '' ?>">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Consultar</button>
            </form>

            <div class="lgpd-notice">
                <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor"><path d="M10 2a8 8 0 100 16 8 8 0 000-16zm1 11H9v-2h2v2zm0-4H9V5h2v4z"/></svg>
                Seus dados são tratados conforme a <strong>LGPD</strong> (Lei 13.709/2018).
                <a href="politica_privacidade.php">Política de Privacidade</a>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('cpf').addEventListener('input', function (e) {
        let v = e.target.value.replace(/\D/g, '');
        if (v.length > 11) v = v.slice(0, 11);
        if (v.length > 9) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
        else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
        else if (v.length > 3) v = v.replace(/(\d{3})(\d{1,3})/, '$1.$2');
        e.target.value = v;
    });
    </script>
<?php include __DIR__ . '/includes/theme.php'; ?>
</body>
</html>
