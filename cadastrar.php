<?php
/**
 * CHECK MY DATA — Auto-cadastro pela pessoa
 *
 * Quando o CPF não é encontrado, a pessoa pode se cadastrar.
 * Inclui CAPTCHA matemático para evitar floods.
 * Dados já entram como confirmados + consentimento LGPD.
 */
require_once __DIR__ . '/config.php';

$pdo   = dbConnect();
$erros = [];
$sucesso = false;

// CPF vindo da busca
$cpfRecebido = cpfClean($_GET['cpf'] ?? $_POST['cpf_hidden'] ?? '');

// Gerar CAPTCHA matemático
function gerarCaptcha(): array
{
    $ops = ['+', '-', '×'];
    $op  = $ops[array_rand($ops)];
    switch ($op) {
        case '+':
            $a = rand(1, 30);
            $b = rand(1, 20);
            $r = $a + $b;
            break;
        case '-':
            $a = rand(10, 40);
            $b = rand(1, $a);
            $r = $a - $b;
            break;
        case '×':
            $a = rand(2, 9);
            $b = rand(2, 9);
            $r = $a * $b;
            break;
    }
    return ['pergunta' => "{$a} {$op} {$b} = ?", 'resposta' => $r];
}

// Inicializar CAPTCHA na sessão
if (!isset($_SESSION['captcha_resposta']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $captcha = gerarCaptcha();
    $_SESSION['captcha_resposta'] = $captcha['resposta'];
    $_SESSION['captcha_pergunta'] = $captcha['pergunta'];
}

$captchaPergunta = $_SESSION['captcha_pergunta'];

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValidate()) {
        $erros[] = 'Requisição inválida. Recarregue a página.';
    } elseif (!checkRateLimit('cadastro')) {
        $erros[] = 'Muitas tentativas. Aguarde alguns minutos.';
    } else {
        $nome     = trim($_POST['nome_completo'] ?? '');
        $cpfRaw   = trim($_POST['cpf'] ?? '');
        $telefone = trim($_POST['telefone'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $vinculo  = trim($_POST['tipo_vinculo'] ?? '');
        $obs      = trim($_POST['observacoes'] ?? '');
        $captchaResp = trim($_POST['captcha'] ?? '');
        $lgpdConsent = isset($_POST['lgpd_consentimento']);

        $cpfLimpo = cpfClean($cpfRaw);

        // Validações
        if (empty($nome)) {
            $erros[] = 'O nome completo é obrigatório.';
        } elseif (mb_strlen($nome) < 5) {
            $erros[] = 'Informe o nome completo (mínimo 5 caracteres).';
        }

        if (empty($cpfLimpo)) {
            $erros[] = 'O CPF é obrigatório.';
        } elseif (!validarCPF($cpfLimpo)) {
            $erros[] = 'CPF inválido.';
        }

        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'E-mail inválido.';
        }

        // Validar CAPTCHA
        if ($captchaResp === '' || (int)$captchaResp !== ($_SESSION['captcha_resposta'] ?? -1)) {
            $erros[] = 'Resposta do CAPTCHA incorreta. Tente novamente.';
        }

        // Consentimento LGPD obrigatório
        if (!$lgpdConsent) {
            $erros[] = 'Você precisa concordar com o tratamento de dados (LGPD) para se cadastrar.';
        }

        // Verificar se CPF já existe
        if (empty($erros)) {
            $stmt = $pdo->prepare("SELECT id FROM pessoas WHERE REPLACE(REPLACE(cpf, '.', ''), '-', '') = ?");
            $stmt->execute([$cpfLimpo]);
            if ($stmt->fetch()) {
                $erros[] = 'Este CPF já está cadastrado no sistema.';
            }
        }

        if (empty($erros)) {
            // Formatar CPF
            $cpfFormatado = substr($cpfLimpo, 0, 3) . '.' . substr($cpfLimpo, 3, 3) . '.'
                          . substr($cpfLimpo, 6, 3) . '-' . substr($cpfLimpo, 9, 2);

            $stmt = $pdo->prepare("
                INSERT INTO pessoas (nome_completo, cpf, telefone, email, tipo_vinculo, observacoes,
                    confirmado, confirmado_em, lgpd_consentimento, lgpd_consentimento_em, lgpd_ip_consentimento)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), 1, NOW(), ?)
            ");
            $stmt->execute([
                $nome, $cpfFormatado, $telefone, $email, $vinculo, $obs, getClientIP()
            ]);

            $novoId = $pdo->lastInsertId();

            auditLog('pessoa', $novoId, 'auto_cadastro',
                "Auto-cadastro pela página pública. LGPD consentido. Dados já confirmados.");

            // Limpar CAPTCHA
            unset($_SESSION['captcha_resposta'], $_SESSION['captcha_pergunta']);

            $sucesso = true;
            $novoIdRedir = $novoId;
        } else {
            // Gerar novo CAPTCHA após erro
            $captcha = gerarCaptcha();
            $_SESSION['captcha_resposta'] = $captcha['resposta'];
            $_SESSION['captcha_pergunta'] = $captcha['pergunta'];
            $captchaPergunta = $captcha['pergunta'];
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
    <title>Cadastrar Meus Dados</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <div class="card card-center" style="max-width:600px;">
            <div class="logo">
                <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>
            </div>

            <?php if ($sucesso): ?>
                <!-- Sucesso -->
                <h1>✅ Cadastro Realizado!</h1>
                <p class="subtitle">Seus dados foram cadastrados e confirmados com sucesso.</p>
                <div class="alert alert-success">
                    Obrigado! Suas informações já estão confirmadas no sistema.
                </div>
                <div class="form-actions" style="justify-content:center; margin-top:1.5rem;">
                    <a href="consulta.php?id=<?= (int)$novoIdRedir ?>&t=<?= bin2hex(random_bytes(8)) ?>" class="btn btn-primary">Ver Meus Dados</a>
                    <a href="index.php" class="btn btn-secondary">Voltar ao Início</a>
                </div>
            <?php else: ?>
                <!-- Formulário -->
                <h1>Cadastrar Meus Dados</h1>
                <p class="subtitle">Seu CPF não foi encontrado. Preencha o formulário abaixo para se cadastrar.</p>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] ?>"><?= sanitize($flash['message']) ?></div>
                <?php endif; ?>

                <?php if (!empty($erros)): ?>
                    <div class="alert alert-danger">
                        <ul style="margin:0;padding-left:1.2rem;">
                            <?php foreach ($erros as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="cadastrar.php" autocomplete="off">
                    <?= csrfField() ?>
                    <input type="hidden" name="cpf_hidden" value="<?= sanitize($cpfRecebido) ?>">

                    <div class="form-group">
                        <label for="nome_completo">Nome Completo <span class="required">*</span></label>
                        <input type="text" id="nome_completo" name="nome_completo" required
                               minlength="5" maxlength="200"
                               value="<?= sanitize($nome ?? '') ?>"
                               placeholder="Seu nome completo">
                    </div>

                    <div class="form-group">
                        <label for="cpf">CPF <span class="required">*</span></label>
                        <input type="text" id="cpf" name="cpf" required
                               maxlength="14" inputmode="numeric"
                               value="<?= sanitize($cpfRaw ?? ($cpfRecebido ? cpfMask($cpfRecebido) : '')) ?>"
                               placeholder="000.000.000-00"
                               <?= $cpfRecebido ? 'readonly' : '' ?>>
                        <?php if ($cpfRecebido): ?>
                            <small>CPF pré-preenchido da busca anterior</small>
                        <?php endif; ?>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="telefone">Telefone</label>
                            <input type="text" id="telefone" name="telefone"
                                   maxlength="15" inputmode="tel"
                                   value="<?= sanitize($telefone ?? '') ?>"
                                   placeholder="(11) 99999-9999">
                        </div>
                        <div class="form-group">
                            <label for="email">E-mail</label>
                            <input type="email" id="email" name="email"
                                   maxlength="150"
                                   value="<?= sanitize($email ?? '') ?>"
                                   placeholder="seu@email.com">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="tipo_vinculo">Tipo de Vínculo</label>
                        <input type="text" id="tipo_vinculo" name="tipo_vinculo"
                               maxlength="200"
                               value="<?= sanitize($vinculo ?? '') ?>"
                               placeholder="Ex: Funcionário, Cliente, Aluno...">
                    </div>

                    <div class="form-group">
                        <label for="observacoes">Observações</label>
                        <textarea id="observacoes" name="observacoes" rows="3"
                                  maxlength="1000"
                                  placeholder="Informações adicionais (opcional)"><?= sanitize($obs ?? '') ?></textarea>
                    </div>

                    <!-- CAPTCHA -->
                    <div class="captcha-box">
                        <div class="captcha-header">
                            <span class="captcha-icon">🔒</span>
                            <span>Verificação de Segurança</span>
                        </div>
                        <div class="captcha-question">
                            <label for="captcha">Quanto é <strong><?= sanitize($captchaPergunta) ?></strong></label>
                            <input type="text" id="captcha" name="captcha" required
                                   inputmode="numeric" maxlength="4"
                                   placeholder="Sua resposta" autocomplete="off">
                        </div>
                    </div>

                    <!-- Consentimento LGPD -->
                    <div class="lgpd-consent-box">
                        <label class="checkbox-label">
                            <input type="checkbox" name="lgpd_consentimento" value="1"
                                   <?= isset($lgpdConsent) && $lgpdConsent ? 'checked' : '' ?>
                                   required>
                            <span>Li e concordo com a <a href="politica_privacidade.php" target="_blank">Política de Privacidade</a>
                            e autorizo o tratamento dos meus dados pessoais conforme a LGPD (Lei 13.709/2018).</span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        ✅ Cadastrar e Confirmar Meus Dados
                    </button>
                </form>

                <div style="text-align:center; margin-top:1.5rem;">
                    <a href="index.php" class="btn btn-secondary btn-sm">← Voltar</a>
                </div>
            <?php endif; ?>

            <div class="lgpd-notice" style="margin-top:1.5rem;">
                <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor"><path d="M10 2a8 8 0 100 16 8 8 0 000-16zm1 11H9v-2h2v2zm0-4H9V5h2v4z"/></svg>
                Seus dados são tratados conforme a <strong>LGPD</strong> (Lei 13.709/2018).
                <a href="politica_privacidade.php">Política de Privacidade</a>
            </div>
        </div>
    </div>

    <script>
    // Máscara CPF
    const cpfField = document.getElementById('cpf');
    if (cpfField && !cpfField.readOnly) {
        cpfField.addEventListener('input', function (e) {
            let v = e.target.value.replace(/\D/g, '');
            if (v.length > 11) v = v.slice(0, 11);
            if (v.length > 9) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
            else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
            else if (v.length > 3) v = v.replace(/(\d{3})(\d{1,3})/, '$1.$2');
            e.target.value = v;
        });
    }

    // Máscara telefone
    const telField = document.getElementById('telefone');
    if (telField) {
        telField.addEventListener('input', function (e) {
            let v = e.target.value.replace(/\D/g, '');
            if (v.length > 11) v = v.slice(0, 11);
            if (v.length > 10) v = v.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
            else if (v.length > 6) v = v.replace(/(\d{2})(\d{4,5})(\d{0,4})/, '($1) $2-$3');
            else if (v.length > 2) v = v.replace(/(\d{2})(\d{0,5})/, '($1) $2');
            e.target.value = v;
        });
    }
    </script>
<?php include __DIR__ . '/includes/theme.php'; ?>
</body>
</html>
