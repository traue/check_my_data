<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$pdo = dbConnect();

// Filtros
$acaoFiltro = trim($_GET['acao'] ?? '');
$dataFiltro = trim($_GET['data'] ?? '');
$page       = max(1, intval($_GET['page'] ?? 1));
$perPage    = 50;
$offset     = ($page - 1) * $perPage;

$where  = [];
$params = [];

if ($acaoFiltro) {
    $where[]  = "acao LIKE ?";
    $params[] = "%{$acaoFiltro}%";
}
if ($dataFiltro) {
    $where[]  = "DATE(criado_em) = ?";
    $params[] = $dataFiltro;
}

$countSql = "SELECT COUNT(*) FROM audit_log";
$sql      = "SELECT * FROM audit_log";
if ($where) {
    $w = " WHERE " . implode(' AND ', $where);
    $countSql .= $w;
    $sql      .= $w;
}
$sql .= " ORDER BY criado_em DESC LIMIT {$perPage} OFFSET {$offset}";

$totalStmt = $pdo->prepare($countSql);
$totalStmt->execute($params);
$totalRows = (int) $totalStmt->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Lista de ações distintas para filtro
$acoes = $pdo->query("SELECT DISTINCT acao FROM audit_log ORDER BY acao")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log de Auditoria - Admin</title>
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
                <a href="painel.php" class="navbar-link">Painel</a>
                <a href="exportar.php" class="navbar-link">Exportar</a>
                <a href="importar.php" class="navbar-link">Importar</a>
                <a href="usuarios.php" class="navbar-link">Usuários</a>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
    </nav>

    <div class="container admin-container">
        <div class="card">
            <h1>📋 Log de Auditoria</h1>
            <p class="subtitle">Registro de todas as operações sobre dados pessoais (LGPD)</p>

            <form method="GET" class="toolbar" style="margin-bottom: 1.5rem;">
                <div class="form-row" style="width:100%;">
                    <div class="form-group">
                        <label for="acao">Tipo de Ação</label>
                        <select id="acao" name="acao">
                            <option value="">Todas</option>
                            <?php foreach ($acoes as $a): ?>
                                <option value="<?= sanitize($a) ?>" <?= $acaoFiltro === $a ? 'selected' : '' ?>>
                                    <?= sanitize($a) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="data">Data</label>
                        <input type="date" id="data" name="data" value="<?= sanitize($dataFiltro) ?>">
                    </div>
                    <div class="form-group" style="align-self: flex-end;">
                        <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
                        <a href="audit_log.php" class="btn btn-secondary btn-sm">Limpar</a>
                    </div>
                </div>
            </form>

            <?php if (empty($logs)): ?>
                <div class="empty-state">
                    <p>Nenhum registro de auditoria encontrado.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Data/Hora</th>
                                <th>Tipo</th>
                                <th>Ação</th>
                                <th class="hide-mobile">Descrição</th>
                                <th class="hide-mobile">IP</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td class="nowrap"><?= date('d/m/Y H:i:s', strtotime($log['criado_em'])) ?></td>
                                    <td>
                                        <span class="badge badge-<?= $log['usuario_tipo'] === 'admin' ? 'info' : ($log['usuario_tipo'] === 'pessoa' ? 'success' : 'secondary') ?>">
                                            <?= sanitize($log['usuario_tipo']) ?>
                                        </span>
                                    </td>
                                    <td class="nowrap"><code><?= sanitize($log['acao']) ?></code></td>
                                    <td class="hide-mobile"><?= sanitize($log['descricao'] ?? '') ?></td>
                                    <td class="hide-mobile nowrap"><code><?= sanitize($log['ip'] ?? '') ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Paginação -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?acao=<?= urlencode($acaoFiltro) ?>&data=<?= urlencode($dataFiltro) ?>&page=<?= $page - 1 ?>"
                               class="btn btn-sm btn-secondary">← Anterior</a>
                        <?php endif; ?>
                        <span class="pagination-info">Página <?= $page ?> de <?= $totalPages ?> (<?= $totalRows ?> registros)</span>
                        <?php if ($page < $totalPages): ?>
                            <a href="?acao=<?= urlencode($acaoFiltro) ?>&data=<?= urlencode($dataFiltro) ?>&page=<?= $page + 1 ?>"
                               class="btn btn-sm btn-secondary">Próxima →</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
