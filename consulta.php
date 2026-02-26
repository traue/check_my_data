<?php
require_once __DIR__ . '/config.php';

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$pdo  = dbConnect();
$stmt = $pdo->prepare("SELECT * FROM pessoas WHERE id = ?");
$stmt->execute([$id]);
$pessoa = $stmt->fetch();

if (!$pessoa) {
    setFlash('danger', 'Cadastro não encontrado.');
    header('Location: index.php');
    exit;
}

// Processar confirmação
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirmar'])) {
    if (!csrfValidate()) {
        setFlash('danger', 'Requisição inválida. Tente novamente.');
        header('Location: consulta.php?id=' . $id);
        exit;
    }

    if ($pessoa['confirmado']) {
        setFlash('warning', 'Seus dados já foram confirmados anteriormente.');
    } else {
        // Exigir consentimento LGPD junto com a confirmação
        $update = $pdo->prepare("
            UPDATE pessoas 
            SET confirmado = 1, confirmado_em = NOW(),
                lgpd_consentimento = 1, lgpd_consentimento_em = NOW(), lgpd_ip_consentimento = ?
            WHERE id = ?
        ");
        $update->execute([getClientIP(), $id]);

        auditLog('pessoa', $id, 'dados_confirmados', 'Pessoa confirmou seus dados e consentiu com tratamento LGPD');
        setFlash('success', 'Dados confirmados com sucesso! Obrigado.');
        header('Location: consulta.php?id=' . $id);
        exit;
    }
}

// Recarregar dados
$stmt->execute([$id]);
$pessoa = $stmt->fetch();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seus Dados - Verificação</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Seus Dados Cadastrais</h1>

            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] ?>"><?= sanitize($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($pessoa['confirmado']): ?>
                <div class="alert alert-success">
                    <strong>✔ Dados confirmados</strong> em <?= date('d/m/Y \à\s H:i', strtotime($pessoa['confirmado_em'])) ?>.
                </div>
            <?php endif; ?>

            <div class="data-display">
                <div class="data-row">
                    <span class="data-label">Nome Completo</span>
                    <span class="data-value"><?= sanitize($pessoa['nome_completo']) ?></span>
                </div>
                <div class="data-row">
                    <span class="data-label">CPF</span>
                    <span class="data-value"><?= sanitize(cpfMask($pessoa['cpf'])) ?></span>
                </div>
                <div class="data-row">
                    <span class="data-label">Telefone</span>
                    <span class="data-value"><?= $pessoa['telefone'] ? sanitize($pessoa['telefone']) : '<em>Não informado</em>' ?></span>
                </div>
                <div class="data-row">
                    <span class="data-label">E-mail</span>
                    <span class="data-value"><?= $pessoa['email'] ? sanitize($pessoa['email']) : '<em>Não informado</em>' ?></span>
                </div>
                <div class="data-row">
                    <span class="data-label">Tipo de Vínculo</span>
                    <span class="data-value"><?= $pessoa['tipo_vinculo'] ? sanitize($pessoa['tipo_vinculo']) : '<em>Não informado</em>' ?></span>
                </div>
                <div class="data-row">
                    <span class="data-label">Observações</span>
                    <span class="data-value"><?= $pessoa['observacoes'] ? nl2br(sanitize($pessoa['observacoes'])) : '<em>Nenhuma observação</em>' ?></span>
                </div>
            </div>

            <?php if (!$pessoa['confirmado']): ?>
                <div class="actions">
                    <form method="POST" action="" class="inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="confirmar" value="1">
                        <div class="lgpd-consent-box">
                            <label class="checkbox-label">
                                <input type="checkbox" id="lgpd_consent" required>
                                Li e concordo com a <a href="politica_privacidade.php" target="_blank">Política de Privacidade</a>
                                e autorizo o tratamento dos meus dados conforme a LGPD.
                            </label>
                        </div>
                        <button type="submit" class="btn btn-success" id="btnConfirmar" disabled
                                onclick="return confirm('Confirma que todos os seus dados estão corretos?')">
                            ✔ Confirmo meus dados
                        </button>
                    </form>
                    <a href="editar.php?id=<?= $pessoa['id'] ?>" class="btn btn-warning">
                        ✏ Editar meus dados
                    </a>
                </div>
            <?php else: ?>
                <div class="actions">
                    <p class="text-muted">Seus dados já foram confirmados e estão travados.</p>
                </div>
            <?php endif; ?>

            <div class="footer-link">
                <a href="index.php">← Voltar ao início</a>
            </div>
        </div>
    </div>

    <script>
    var cb = document.getElementById('lgpd_consent');
    var btn = document.getElementById('btnConfirmar');
    if (cb && btn) {
        cb.addEventListener('change', function () {
            btn.disabled = !this.checked;
        });
    }
    </script>
<?php include __DIR__ . '/includes/theme.php'; ?>
</body>
</html>
