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

if ($pessoa['confirmado']) {
    setFlash('warning', 'Seus dados já foram confirmados e não podem mais ser editados.');
    header('Location: consulta.php?id=' . $id);
    exit;
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        $erros[] = 'Requisição inválida. Recarregue a página.';
    } else {
        $nome     = trim($_POST['nome_completo'] ?? '');
        $telefone = trim($_POST['telefone'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $vinculo  = trim($_POST['tipo_vinculo'] ?? '');
        $obs      = trim($_POST['observacoes'] ?? '');

        if (empty($nome)) {
            $erros[] = 'O nome completo é obrigatório.';
        }
        if (strlen($nome) > 200) {
            $erros[] = 'O nome deve ter no máximo 200 caracteres.';
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'E-mail inválido.';
        }
        if (strlen($telefone) > 20) {
            $erros[] = 'Telefone deve ter no máximo 20 caracteres.';
        }

        if (empty($erros)) {
            $update = $pdo->prepare("
                UPDATE pessoas SET nome_completo = ?, telefone = ?, email = ?, tipo_vinculo = ?, observacoes = ?
                WHERE id = ?
            ");
            $update->execute([$nome, $telefone, $email, $vinculo, $obs, $id]);

            auditLog('pessoa', $id, 'dados_editados', 'Pessoa editou seus dados pela página pública');
            setFlash('success', 'Dados atualizados com sucesso! Revise e confirme.');
            header('Location: consulta.php?id=' . $id);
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
    <title>Editar Dados - Verificação</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Editar Seus Dados</h1>
            <p class="subtitle">Corrija as informações necessárias e salve.</p>

            <?php if (!empty($erros)): ?>
                <div class="alert alert-danger">
                    <ul><?php foreach ($erros as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <?= csrfField() ?>
                <div class="form-group">
                    <label for="nome_completo">Nome Completo <span class="required">*</span></label>
                    <input type="text" id="nome_completo" name="nome_completo" required maxlength="200"
                        value="<?= sanitize($_POST['nome_completo'] ?? $pessoa['nome_completo']) ?>">
                </div>

                <div class="form-group">
                    <label for="cpf_display">CPF</label>
                    <input type="text" id="cpf_display" value="<?= sanitize(cpfMask($pessoa['cpf'])) ?>" disabled class="input-disabled">
                    <small class="help-text">O CPF não pode ser alterado.</small>
                </div>

                <div class="form-group">
                    <label for="telefone">Telefone</label>
                    <input type="text" id="telefone" name="telefone" placeholder="(00) 00000-0000" maxlength="15"
                        value="<?= sanitize($_POST['telefone'] ?? $pessoa['telefone'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="email">E-mail</label>
                    <input type="email" id="email" name="email" placeholder="seu@email.com"
                        value="<?= sanitize($_POST['email'] ?? $pessoa['email'] ?? '') ?>">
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
                    <a href="consulta.php?id=<?= $pessoa['id'] ?>" class="btn btn-secondary">Cancelar</a>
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
<?php include __DIR__ . '/includes/theme.php'; ?>
</body>
</html>
