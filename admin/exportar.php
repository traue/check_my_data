<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

$campos = getExportableFields();
$flash  = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exportar Planilha - Admin</title>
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
                <a href="importar.php" class="navbar-link">Importar</a>
                <a href="usuarios.php" class="navbar-link">Usuários</a>
                <a href="audit_log.php" class="navbar-link">Auditoria</a>
                <a href="logout.php" class="btn btn-sm btn-outline">Sair</a>
            </div>
        </div>
    </nav>

    <div class="container admin-container">
        <div class="card">
            <h1>📊 Exportar Planilha Personalizada</h1>
            <p class="subtitle">Selecione os filtros e campos desejados para gerar sua planilha.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] ?>"><?= sanitize($flash['message']) ?></div>
            <?php endif; ?>

            <div class="alert alert-info">
                <strong>🔒 LGPD:</strong> Toda exportação de dados pessoais é registrada no log de auditoria,
                incluindo os filtros utilizados, campos exportados e quantidade de registros.
            </div>

            <form method="POST" action="exportar_processar.php" id="exportForm">
                <?= csrfField() ?>

                <!-- Seção: Filtros -->
                <fieldset class="export-section">
                    <legend>Filtros de Dados</legend>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="filtro_status">Status</label>
                            <select id="filtro_status" name="filtro_status">
                                <option value="todos">Todos</option>
                                <option value="confirmados">Somente Confirmados</option>
                                <option value="pendentes">Somente Pendentes</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="filtro_vinculo">Tipo de Vínculo</label>
                            <input type="text" id="filtro_vinculo" name="filtro_vinculo"
                                   placeholder="Filtrar por vínculo (opcional)">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="filtro_busca">Busca por Nome/CPF/E-mail</label>
                            <input type="text" id="filtro_busca" name="filtro_busca"
                                   placeholder="Termo de busca (opcional)">
                        </div>
                        <div class="form-group">
                            <label for="formato">Formato de Exportação</label>
                            <select id="formato" name="formato">
                                <option value="csv" selected>CSV (Excel / Planilhas)</option>
                                <option value="csv_semicolon">CSV com ponto-e-vírgula (PT-BR)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="filtro_data_de">Cadastrado a partir de</label>
                            <input type="date" id="filtro_data_de" name="filtro_data_de">
                        </div>
                        <div class="form-group">
                            <label for="filtro_data_ate">Cadastrado até</label>
                            <input type="date" id="filtro_data_ate" name="filtro_data_ate">
                        </div>
                    </div>
                </fieldset>

                <!-- Seção: Campos -->
                <fieldset class="export-section">
                    <legend>Campos da Planilha</legend>
                    <p class="help-text" style="margin-bottom: 1rem;">Selecione quais colunas deseja incluir na exportação.</p>

                    <div class="checkbox-grid">
                        <?php foreach ($campos as $key => $label): ?>
                            <label class="checkbox-card">
                                <input type="checkbox" name="campos[]" value="<?= $key ?>"
                                    <?= in_array($key, ['nome_completo', 'cpf', 'tipo_vinculo', 'confirmado']) ? 'checked' : '' ?>>
                                <span class="checkbox-card-content">
                                    <span class="checkbox-card-check">✔</span>
                                    <span class="checkbox-card-label"><?= sanitize($label) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="export-quick-actions">
                        <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAll(true)">Selecionar Todos</button>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAll(false)">Desmarcar Todos</button>
                    </div>
                </fieldset>

                <!-- Preview -->
                <div id="previewArea" class="export-preview" style="display:none;">
                    <h3>Pré-visualização</h3>
                    <div id="previewContent" class="table-responsive"></div>
                </div>

                <div class="actions export-actions">
                    <button type="button" class="btn btn-info" onclick="previewExport()">
                        👁 Pré-visualizar
                    </button>
                    <button type="submit" class="btn btn-primary" onclick="return validateExport()">
                        📥 Exportar Planilha
                    </button>
                    <a href="painel.php" class="btn btn-secondary">Voltar</a>
                </div>
            </form>
        </div>
    </div>

    <script>
    function toggleAll(state) {
        document.querySelectorAll('input[name="campos[]"]').forEach(function(cb) {
            cb.checked = state;
        });
    }

    function validateExport() {
        var checked = document.querySelectorAll('input[name="campos[]"]:checked');
        if (checked.length === 0) {
            alert('Selecione pelo menos um campo para exportar.');
            return false;
        }
        return true;
    }

    function previewExport() {
        var checked = document.querySelectorAll('input[name="campos[]"]:checked');
        if (checked.length === 0) {
            alert('Selecione pelo menos um campo.');
            return;
        }

        var form = document.getElementById('exportForm');
        var formData = new FormData(form);
        formData.append('preview', '1');

        fetch('exportar_processar.php', {
            method: 'POST',
            body: formData
        })
        .then(function(r) { return r.text(); })
        .then(function(html) {
            document.getElementById('previewContent').innerHTML = html;
            document.getElementById('previewArea').style.display = 'block';
            document.getElementById('previewArea').scrollIntoView({behavior: 'smooth'});
        })
        .catch(function() {
            alert('Erro ao gerar pré-visualização.');
        });
    }
    </script>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
