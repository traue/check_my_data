<?php
require_once __DIR__ . '/config.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Política de Privacidade - Verificação de Dados</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Política de Privacidade e Proteção de Dados</h1>
            <p class="subtitle">Em conformidade com a Lei Geral de Proteção de Dados (LGPD - Lei nº 13.709/2018)</p>

            <div class="policy-content">
                <h2>1. Dados Coletados</h2>
                <p>Este sistema coleta e armazena os seguintes dados pessoais para fins de verificação cadastral:</p>
                <ul>
                    <li><strong>Nome completo</strong> – identificação da pessoa</li>
                    <li><strong>CPF</strong> – identificação única (dado sensível)</li>
                    <li><strong>Telefone</strong> – contato</li>
                    <li><strong>E-mail</strong> – contato</li>
                    <li><strong>Tipo de vínculo</strong> – relação com o projeto</li>
                    <li><strong>Observações</strong> – informações complementares</li>
                </ul>

                <h2>2. Finalidade do Tratamento</h2>
                <p>Os dados são tratados exclusivamente para:</p>
                <ul>
                    <li>Verificação e confirmação de dados cadastrais</li>
                    <li>Gestão de vínculos com o projeto</li>
                    <li>Comunicação com os titulares dos dados</li>
                </ul>

                <h2>3. Base Legal</h2>
                <p>O tratamento dos dados é realizado com base no <strong>consentimento do titular</strong> (Art. 7º, I da LGPD),
                manifestado ao confirmar os dados no sistema.</p>

                <h2>4. Compartilhamento de Dados</h2>
                <p>Seus dados pessoais <strong>não são compartilhados</strong> com terceiros, exceto quando exigido por lei ou
                ordem judicial.</p>

                <h2>5. Segurança</h2>
                <p>Adotamos medidas técnicas e organizacionais para proteger seus dados:</p>
                <ul>
                    <li>Criptografia de senhas com bcrypt</li>
                    <li>Proteção contra CSRF (Cross-Site Request Forgery)</li>
                    <li>Limitação de taxa de requisições (rate limiting)</li>
                    <li>Headers de segurança HTTP</li>
                    <li>Sessões seguras com timeout automático</li>
                    <li>Log de auditoria de todos os acessos</li>
                    <li>Queries parametrizadas contra SQL Injection</li>
                </ul>

                <h2>6. Direitos do Titular</h2>
                <p>Conforme a LGPD, você tem direito a:</p>
                <ul>
                    <li>Confirmar a existência de tratamento dos seus dados</li>
                    <li>Acessar seus dados pessoais</li>
                    <li>Corrigir dados incompletos ou desatualizados</li>
                    <li>Solicitar a anonimização ou eliminação de dados</li>
                    <li>Revogar o consentimento a qualquer momento</li>
                </ul>
                <p>Para exercer seus direitos, entre em contato com o responsável pelo sistema.</p>

                <h2>7. Retenção de Dados</h2>
                <p>Os dados serão armazenados enquanto houver necessidade para as finalidades descritas
                ou enquanto houver obrigação legal de retenção.</p>

                <h2>8. Registro de Atividades</h2>
                <p>Todas as operações realizadas sobre dados pessoais (consulta, edição, exportação, exclusão)
                são registradas em log de auditoria, conforme exigência da LGPD.</p>
            </div>

            <div class="footer-link">
                <a href="index.php">← Voltar ao início</a>
            </div>
        </div>
    </div>
<?php include __DIR__ . '/includes/theme.php'; ?>
</body>
</html>
