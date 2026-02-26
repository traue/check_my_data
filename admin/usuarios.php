<?php
/**
 * CHECK MY DATA — Gerenciar Usuários Administrativos
 * Listar, pesquisar admins
 */
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo   = dbConnect();
$flash = getFlash();

// Buscar todos os admins
$stmt    = $pdo->query("SELECT id, usuario, tentativas_login, bloqueado_ate, criado_em FROM admins ORDER BY criado_em ASC");
$admins  = $stmt->fetchAll();
$total   = count($admins);

// Não permitir excluir a si mesmo (lógica no template)
$meuId = $_SESSION['admin_id'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Usuários — Painel Admin</title>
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
                <a href="exportar.php" class="navbar-link">Exportar</a>
                <a href="importar.php" class="navbar-link">Importar</a>
                <a href="usuarios.php" class="navbar-link active">Usuários</a>
                <a href="audit_log.php" class="navbar-link">Auditoria</a>
                <a href="alterar_senha.php" class="navbar-link">Senha</a>
                <span class="navbar-user">Olá, <?= sanitize($_SESSION['admin_usuario']) ?></span>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
        <button class="navbar-toggle" onclick="document.querySelector('.navbar-mobile').classList.toggle('open')">☰</button>
        <div class="navbar-mobile">
            <a href="painel.php">📋 Painel</a>
            <a href="exportar.php">📊 Exportar Planilha</a>
            <a href="importar.php">📥 Importar Planilha</a>
            <a href="usuarios.php">👥 Usuários Admin</a>
            <a href="audit_log.php">📋 Log de Auditoria</a>
            <a href="alterar_senha.php">🔑 Alterar Senha</a>
            <a href="logout.php">🚪 Sair</a>
        </div>
    </nav>

    <div class="container admin-container">

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?>"><?= sanitize($flash['message']) ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header-flex">
                <div>
                    <h1>👥 Usuários Administrativos</h1>
                    <p class="subtitle"><?= $total ?> usuário(s) cadastrado(s)</p>
                </div>
                <a href="usuario_adicionar.php" class="btn btn-primary">+ Novo Usuário</a>
            </div>

            <?php if (empty($admins)): ?>
                <div class="empty-state">
                    <p>Nenhum usuário encontrado.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Usuário</th>
                                <th class="hide-mobile">Criado em</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($admins as $a): ?>
                                <?php
                                    $bloqueado = $a['bloqueado_ate'] && strtotime($a['bloqueado_ate']) > time();
                                    $isMe      = ($a['id'] == $meuId);
                                ?>
                                <tr>
                                    <td data-label="ID"><?= (int)$a['id'] ?></td>
                                    <td data-label="Usuário">
                                        <strong><?= sanitize($a['usuario']) ?></strong>
                                        <?php if ($isMe): ?>
                                            <span class="badge badge-info">você</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Criado em" class="hide-mobile">
                                        <?= date('d/m/Y H:i', strtotime($a['criado_em'])) ?>
                                    </td>
                                    <td data-label="Status">
                                        <?php if ($bloqueado): ?>
                                            <span class="badge badge-danger">🔒 Bloqueado</span>
                                            <small>até <?= date('H:i', strtotime($a['bloqueado_ate'])) ?></small>
                                        <?php elseif ($a['tentativas_login'] > 0): ?>
                                            <span class="badge badge-warning"><?= (int)$a['tentativas_login'] ?> tentativa(s)</span>
                                        <?php else: ?>
                                            <span class="badge badge-success">✅ OK</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Ações">
                                        <div class="actions-inline">
                                            <a href="usuario_editar.php?id=<?= (int)$a['id'] ?>" class="btn btn-sm btn-primary" title="Editar">✏️</a>
                                            <?php if (!$isMe): ?>
                                                <a href="usuario_excluir.php?id=<?= (int)$a['id'] ?>&<?= CSRF_TOKEN_NAME ?>=<?= csrfToken() ?>"
                                                   class="btn btn-sm btn-danger"
                                                   title="Excluir"
                                                   onclick="return confirm('Excluir o usuário \'<?= sanitize($a['usuario']) ?>\'? Esta ação não pode ser desfeita.')">🗑️</a>
                                            <?php else: ?>
                                                <span class="btn btn-sm btn-secondary" style="opacity:0.4;cursor:not-allowed" title="Não é possível excluir a si mesmo">🗑️</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="text-center" style="margin-top:1.5rem;">
            <a href="painel.php" class="btn btn-secondary btn-sm">← Voltar ao Painel</a>
        </div>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
