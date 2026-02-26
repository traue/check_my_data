<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo = dbConnect();

// Filtros
$busca  = trim($_GET['busca'] ?? '');
$filtro = $_GET['filtro'] ?? 'todos';

$where  = [];
$params = [];

if ($busca) {
    $where[]  = "(nome_completo LIKE ? OR cpf LIKE ? OR email LIKE ?)";
    $params[] = "%{$busca}%";
    $params[] = "%{$busca}%";
    $params[] = "%{$busca}%";
}

if ($filtro === 'confirmados') {
    $where[] = "confirmado = 1";
} elseif ($filtro === 'pendentes') {
    $where[] = "confirmado = 0";
}

$sql = "SELECT * FROM pessoas";
if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY confirmado ASC, nome_completo ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pessoas = $stmt->fetchAll();

// Estatísticas
$total       = (int) $pdo->query("SELECT COUNT(*) FROM pessoas")->fetchColumn();
$confirmados = (int) $pdo->query("SELECT COUNT(*) FROM pessoas WHERE confirmado = 1")->fetchColumn();
$pendentes   = $total - $confirmados;

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Administrativo</title>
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
                <a href="usuarios.php" class="navbar-link">Usuários</a>
                <a href="audit_log.php" class="navbar-link">Auditoria</a>
                <a href="alterar_senha.php" class="navbar-link">Senha</a>
                <span class="navbar-user">Olá, <?= sanitize($_SESSION['admin_usuario']) ?></span>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
        <!-- Menu mobile -->
        <button class="navbar-toggle" onclick="document.querySelector('.navbar-mobile').classList.toggle('open')">☰</button>
        <div class="navbar-mobile">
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

        <!-- Estatísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= $total ?></div>
                <div class="stat-label">Total de Cadastros</div>
            </div>
            <div class="stat-card stat-success">
                <div class="stat-number"><?= $confirmados ?></div>
                <div class="stat-label">Confirmados</div>
            </div>
            <div class="stat-card stat-warning">
                <div class="stat-number"><?= $pendentes ?></div>
                <div class="stat-label">Pendentes</div>
            </div>
        </div>

        <!-- Toolbar -->
        <div class="toolbar">
            <form method="GET" class="search-form">
                <input type="hidden" name="filtro" value="<?= sanitize($filtro) ?>">
                <input type="text" name="busca" placeholder="Buscar por nome, CPF ou e-mail..."
                    value="<?= sanitize($busca) ?>">
                <button type="submit" class="btn btn-primary btn-sm">Buscar</button>
                <?php if ($busca): ?>
                    <a href="painel.php?filtro=<?= sanitize($filtro) ?>" class="btn btn-secondary btn-sm">Limpar</a>
                <?php endif; ?>
            </form>
            <div class="toolbar-actions">
                <div class="filter-buttons">
                    <a href="painel.php?busca=<?= urlencode($busca) ?>&filtro=todos"
                       class="btn btn-sm <?= $filtro === 'todos' ? 'btn-primary' : 'btn-secondary' ?>">Todos</a>
                    <a href="painel.php?busca=<?= urlencode($busca) ?>&filtro=pendentes"
                       class="btn btn-sm <?= $filtro === 'pendentes' ? 'btn-warning' : 'btn-secondary' ?>">Pendentes</a>
                    <a href="painel.php?busca=<?= urlencode($busca) ?>&filtro=confirmados"
                       class="btn btn-sm <?= $filtro === 'confirmados' ? 'btn-success' : 'btn-secondary' ?>">Confirmados</a>
                </div>
                <a href="adicionar.php" class="btn btn-primary btn-sm">+ Nova Pessoa</a>
                <a href="importar.php" class="btn btn-success btn-sm">📥 Importar</a>
                <a href="exportar.php" class="btn btn-info btn-sm">📊 Exportar</a>
            </div>
        </div>

        <!-- Tabela -->
        <?php if (empty($pessoas)): ?>
            <div class="empty-state">
                <p>Nenhuma pessoa encontrada.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>CPF</th>
                            <th class="hide-mobile">Telefone</th>
                            <th class="hide-mobile">E-mail</th>
                            <th class="hide-mobile">Vínculo</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pessoas as $p): ?>
                            <tr class="<?= $p['confirmado'] ? 'row-confirmed' : '' ?>">
                                <td data-label="Nome"><?= sanitize($p['nome_completo']) ?></td>
                                <td data-label="CPF" class="nowrap"><?= sanitize(cpfMask($p['cpf'])) ?></td>
                                <td data-label="Telefone" class="nowrap hide-mobile"><?= $p['telefone'] ? sanitize($p['telefone']) : '-' ?></td>
                                <td data-label="E-mail" class="hide-mobile"><?= $p['email'] ? sanitize($p['email']) : '-' ?></td>
                                <td data-label="Vínculo" class="hide-mobile"><?= $p['tipo_vinculo'] ? sanitize($p['tipo_vinculo']) : '-' ?></td>
                                <td data-label="Status">
                                    <?php if ($p['confirmado']): ?>
                                        <span class="badge badge-success">Confirmado</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Pendente</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Ações" class="nowrap">
                                    <a href="editar_pessoa.php?id=<?= $p['id'] ?>" class="btn btn-xs btn-warning" title="Editar">✏</a>
                                    <a href="excluir.php?id=<?= $p['id'] ?>&csrf=<?= urlencode(csrfToken()) ?>" class="btn btn-xs btn-danger"
                                       onclick="return confirm('Tem certeza que deseja excluir <?= sanitize(addslashes($p['nome_completo'])) ?>?')"
                                       title="Excluir">✕</a>
                                    <?php if ($p['confirmado']): ?>
                                        <a href="destravar.php?id=<?= $p['id'] ?>&csrf=<?= urlencode(csrfToken()) ?>" class="btn btn-xs btn-secondary"
                                           onclick="return confirm('Destravar dados de <?= sanitize(addslashes($p['nome_completo'])) ?>?')"
                                           title="Destravar">🔓</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="table-footer">
                <small class="text-muted">Exibindo <?= count($pessoas) ?> registro(s)</small>
            </div>
        <?php endif; ?>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
