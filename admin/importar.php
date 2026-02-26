<?php
/**
 * CHECK MY DATA — Importar Planilha (Upload + Análise + Preview)
 *
 * Fluxo:
 * 1. Admin sobe arquivo CSV/XLSX
 * 2. Sistema analisa e mostra relatório prévia
 * 3. Admin confirma para efetivar a importação
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/SpreadsheetReader.php';
requireAdmin();

$pdo   = dbConnect();
$flash = getFlash();

// ============================================
// Processar upload e análise
// ============================================
$analise   = null;
$erroUpload = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {

    if (!csrfValidate()) {
        setFlash('error', 'Token CSRF inválido. Tente novamente.');
        header('Location: importar.php');
        exit;
    }

    $acao = $_POST['acao'];

    // -------- PASSO 1: Upload e análise --------
    if ($acao === 'analisar') {

        if (!isset($_FILES['planilha']) || $_FILES['planilha']['error'] !== UPLOAD_ERR_OK) {
            $erroUpload = 'Erro no upload do arquivo. ';
            if (isset($_FILES['planilha'])) {
                switch ($_FILES['planilha']['error']) {
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $erroUpload .= 'Arquivo muito grande (máx: 10MB).';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $erroUpload .= 'Nenhum arquivo selecionado.';
                        break;
                    default:
                        $erroUpload .= 'Código: ' . $_FILES['planilha']['error'];
                }
            }
        } else {
            $file     = $_FILES['planilha'];
            $tmpPath  = $file['tmp_name'];
            $origName = $file['name'];
            $fileSize = $file['size'];

            // Validar tamanho (10MB)
            if ($fileSize > 10 * 1024 * 1024) {
                $erroUpload = 'Arquivo muito grande. Máximo permitido: 10MB.';
            } else {
                // Validar extensão
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if (!in_array($ext, ['csv', 'xlsx'])) {
                    $erroUpload = 'Formato não suportado. Envie arquivos .csv ou .xlsx';
                } else {
                    // Mover para temp seguro
                    $safeName = 'import_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    $destPath = __DIR__ . '/../uploads/' . $safeName;

                    if (!move_uploaded_file($tmpPath, $destPath)) {
                        $erroUpload = 'Falha ao salvar o arquivo. Verifique permissões da pasta uploads/.';
                    } else {
                        // Ler planilha
                        $reader = new SpreadsheetReader();
                        $success = $reader->read($destPath, $ext);

                        if (!$success) {
                            $erroUpload = 'Erro ao ler arquivo: ' . implode(' | ', $reader->getErrors());
                            @unlink($destPath);
                        } else {
                            // Mapear colunas da planilha → campos do banco
                            $analise = analisarDados($reader, $pdo);
                            $analise['arquivo']      = $safeName;
                            $analise['arquivo_orig']  = $origName;
                            $analise['total_linhas']  = $reader->getRowCount();
                            $analise['cabecalhos']    = $reader->getHeaders();

                            // Salvar dados analisados na sessão para step 2
                            $_SESSION['import_data']  = $analise;

                            auditLog('admin', $_SESSION['admin_id'], 'importar_analisar',
                                "Arquivo: {$origName} | Linhas: {$analise['total_linhas']}");
                        }
                    }
                }
            }
        }
    }

    // -------- PASSO 2: Confirmar importação --------
    if ($acao === 'confirmar') {
        if (empty($_SESSION['import_data'])) {
            setFlash('error', 'Dados de importação não encontrados. Envie o arquivo novamente.');
            header('Location: importar.php');
            exit;
        }

        $importData = $_SESSION['import_data'];
        $filePath   = __DIR__ . '/../uploads/' . $importData['arquivo'];

        if (!file_exists($filePath)) {
            setFlash('error', 'Arquivo temporário não encontrado. Envie novamente.');
            unset($_SESSION['import_data']);
            header('Location: importar.php');
            exit;
        }

        // Importar apenas registros válidos (não duplicados, com dados obrigatórios)
        $inseridos = 0;
        $ignorados = 0;
        $erros     = 0;

        $stmtInsert = $pdo->prepare("
            INSERT INTO pessoas (nome_completo, cpf, telefone, email, tipo_vinculo, observacoes)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        foreach ($importData['registros'] as $reg) {
            if ($reg['status'] !== 'ok') {
                $ignorados++;
                continue;
            }

            try {
                $stmtInsert->execute([
                    $reg['nome_completo'],
                    $reg['cpf'],
                    $reg['telefone'],
                    $reg['email'],
                    $reg['tipo_vinculo'],
                    $reg['observacoes'],
                ]);
                $inseridos++;
            } catch (PDOException $e) {
                // Pode dar duplicate key se alguém inseriu entre análise e confirmação
                $erros++;
                error_log("Import error line {$reg['linha']}: " . $e->getMessage());
            }
        }

        // Limpar
        @unlink($filePath);
        unset($_SESSION['import_data']);

        auditLog('admin', $_SESSION['admin_id'], 'importar_confirmar',
            "Arquivo: {$importData['arquivo_orig']} | Inseridos: {$inseridos} | Ignorados: {$ignorados} | Erros: {$erros}");

        setFlash('success',
            "Importação concluída! {$inseridos} registro(s) importado(s)" .
            ($ignorados ? ", {$ignorados} ignorado(s)" : '') .
            ($erros ? ", {$erros} erro(s)" : '') . '.');

        header('Location: painel.php');
        exit;
    }

    // -------- Cancelar importação --------
    if ($acao === 'cancelar') {
        if (!empty($_SESSION['import_data']['arquivo'])) {
            @unlink(__DIR__ . '/../uploads/' . $_SESSION['import_data']['arquivo']);
        }
        unset($_SESSION['import_data']);
        setFlash('info', 'Importação cancelada.');
        header('Location: importar.php');
        exit;
    }
}

// Se voltou sem POST mas tem dados na sessão (ex: refresh), recuperar análise
if (!$analise && !empty($_SESSION['import_data'])) {
    $analise = $_SESSION['import_data'];
}

// ============================================
// Função de análise dos dados
// ============================================
function analisarDados(SpreadsheetReader $reader, PDO $pdo): array
{
    $headers = $reader->getHeaders();
    $data    = $reader->getData();

    // Mapeamento flexível: aceita variações nos nomes das colunas
    $mapaColuna = [
        'nome_completo' => ['nome_completo', 'nome completo', 'nome', 'name', 'full_name', 'fullname'],
        'cpf'           => ['cpf', 'cpf/cnpj', 'documento', 'doc'],
        'telefone'      => ['telefone', 'tel', 'phone', 'celular', 'fone', 'whatsapp'],
        'email'         => ['email', 'e-mail', 'e_mail', 'mail', 'correio'],
        'tipo_vinculo'  => ['tipo_vinculo', 'tipo de vínculo', 'tipo vinculo', 'vínculo', 'vinculo', 'tipo', 'vínculo/relação', 'categoria'],
        'observacoes'   => ['observacoes', 'observações', 'obs', 'observacao', 'observação', 'notas', 'nota', 'comentario', 'comentários'],
    ];

    // Resolver mapeamento
    $colunaMap = []; // campo_banco => nome_coluna_planilha
    foreach ($mapaColuna as $campoDB => $aliases) {
        foreach ($aliases as $alias) {
            foreach ($headers as $h) {
                if (mb_strtolower(trim($h)) === $alias) {
                    $colunaMap[$campoDB] = $h;
                    break 2;
                }
            }
        }
    }

    // Buscar CPFs já existentes no banco
    $cpfsExistentes = [];
    $stmt = $pdo->query("SELECT cpf FROM pessoas");
    while ($row = $stmt->fetch()) {
        $cpfLimpo = preg_replace('/\D/', '', $row['cpf']);
        $cpfsExistentes[$cpfLimpo] = true;
    }

    // Rastrear CPFs dentro da própria planilha (para detectar duplicatas internas)
    $cpfsPlanilha = [];

    $registros     = [];
    $contValidos   = 0;
    $contDuplicado = 0;
    $contIncompleto = 0;
    $contCpfInvalido = 0;
    $contDupInterno  = 0;

    foreach ($data as $row) {
        $linha = $row['_linha'];

        // Extrair campos com o mapeamento
        $nome      = trim($row[$colunaMap['nome_completo'] ?? ''] ?? '');
        $cpfRaw    = trim($row[$colunaMap['cpf'] ?? ''] ?? '');
        $telefone  = trim($row[$colunaMap['telefone'] ?? ''] ?? '');
        $email     = trim($row[$colunaMap['email'] ?? ''] ?? '');
        $vinculo   = trim($row[$colunaMap['tipo_vinculo'] ?? ''] ?? '');
        $obs       = trim($row[$colunaMap['observacoes'] ?? ''] ?? '');

        // Limpar CPF
        $cpfLimpo = preg_replace('/\D/', '', $cpfRaw);

        // Formatar CPF para armazenamento
        $cpfFormatado = '';
        if (strlen($cpfLimpo) === 11) {
            $cpfFormatado = substr($cpfLimpo, 0, 3) . '.' . substr($cpfLimpo, 3, 3) . '.'
                          . substr($cpfLimpo, 6, 3) . '-' . substr($cpfLimpo, 9, 2);
        }

        // Determinar status
        $status  = 'ok';
        $motivo  = '';

        if (empty($nome) || empty($cpfLimpo)) {
            $status = 'incompleto';
            $motivo = 'Nome ou CPF ausente';
            $contIncompleto++;
        } elseif (strlen($cpfLimpo) !== 11 || !validarCPF($cpfLimpo)) {
            $status = 'cpf_invalido';
            $motivo = 'CPF inválido';
            $contCpfInvalido++;
        } elseif (isset($cpfsExistentes[$cpfLimpo])) {
            $status = 'duplicado_banco';
            $motivo = 'CPF já existe no sistema';
            $contDuplicado++;
        } elseif (isset($cpfsPlanilha[$cpfLimpo])) {
            $status = 'duplicado_interno';
            $motivo = 'CPF duplicado na planilha (linha ' . $cpfsPlanilha[$cpfLimpo] . ')';
            $contDupInterno++;
        } else {
            $contValidos++;
            $cpfsPlanilha[$cpfLimpo] = $linha;
        }

        $registros[] = [
            'linha'         => $linha,
            'nome_completo' => $nome,
            'cpf'           => $cpfFormatado ?: $cpfRaw,
            'cpf_limpo'     => $cpfLimpo,
            'telefone'      => $telefone,
            'email'         => $email,
            'tipo_vinculo'  => $vinculo,
            'observacoes'   => $obs,
            'status'        => $status,
            'motivo'        => $motivo,
        ];
    }

    return [
        'colunas_mapeadas'   => $colunaMap,
        'colunas_nao_usadas' => array_diff($headers, array_values($colunaMap)),
        'registros'          => $registros,
        'cont_validos'       => $contValidos,
        'cont_duplicados'    => $contDuplicado,
        'cont_incompletos'   => $contIncompleto,
        'cont_cpf_invalido'  => $contCpfInvalido,
        'cont_dup_interno'   => $contDupInterno,
    ];
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Importar Planilha — Painel Admin</title>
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
                <a href="importar.php" class="navbar-link active">Importar</a>
                <a href="usuarios.php" class="navbar-link">Usuários</a>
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

        <?php if ($erroUpload): ?>
            <div class="alert alert-error"><?= sanitize($erroUpload) ?></div>
        <?php endif; ?>

        <h2>📥 Importar Planilha</h2>

        <?php if (!$analise): ?>
        <!-- ========== PASSO 1: UPLOAD ========== -->
        <div class="import-section">
            <div class="import-instructions">
                <h3>Instruções</h3>
                <ul>
                    <li>Formatos aceitos: <strong>.csv</strong> e <strong>.xlsx</strong> (até 10MB)</li>
                    <li>A primeira linha deve conter os <strong>cabeçalhos</strong> (nomes das colunas)</li>
                    <li>Colunas reconhecidas automaticamente:
                        <div class="import-columns-grid">
                            <span class="import-col-chip">nome / nome_completo</span>
                            <span class="import-col-chip">cpf</span>
                            <span class="import-col-chip">telefone / celular</span>
                            <span class="import-col-chip">email / e-mail</span>
                            <span class="import-col-chip">tipo_vinculo / vínculo</span>
                            <span class="import-col-chip">observacoes / obs</span>
                        </div>
                    </li>
                    <li><strong>Nome</strong> e <strong>CPF</strong> são obrigatórios</li>
                    <li>CPFs duplicados (já existentes ou repetidos na planilha) serão ignorados</li>
                    <li>Você poderá revisar tudo antes de confirmar a importação</li>
                </ul>
            </div>

            <form method="POST" enctype="multipart/form-data" class="import-upload-form">
                <?= csrfField() ?>
                <input type="hidden" name="acao" value="analisar">
                <input type="hidden" name="MAX_FILE_SIZE" value="10485760">

                <div class="import-dropzone" id="dropzone">
                    <div class="import-dropzone-icon">📄</div>
                    <p class="import-dropzone-text">Arraste o arquivo aqui ou clique para selecionar</p>
                    <p class="import-dropzone-hint">.csv ou .xlsx — máx. 10MB</p>
                    <input type="file" name="planilha" id="fileInput" accept=".csv,.xlsx"
                           required style="display:none">
                    <span id="fileName" class="import-filename"></span>
                </div>

                <button type="submit" class="btn btn-primary btn-lg import-submit-btn" id="btnAnalisar" disabled>
                    🔍 Analisar Planilha
                </button>
            </form>
        </div>

        <?php else: ?>
        <!-- ========== PASSO 2: ANÁLISE / PREVIEW ========== -->
        <div class="import-section">
            <div class="import-report">
                <h3>📊 Relatório da Análise</h3>
                <p class="import-report-file">
                    Arquivo: <strong><?= sanitize($analise['arquivo_orig']) ?></strong>
                    — <?= $analise['total_linhas'] ?> linha(s) de dados
                </p>

                <!-- Resumo em cards -->
                <div class="import-stats-grid">
                    <div class="import-stat-card import-stat-ok">
                        <div class="import-stat-number"><?= $analise['cont_validos'] ?></div>
                        <div class="import-stat-label">Prontos p/ importar</div>
                    </div>
                    <div class="import-stat-card import-stat-dup">
                        <div class="import-stat-number"><?= $analise['cont_duplicados'] ?></div>
                        <div class="import-stat-label">Já existem no sistema</div>
                    </div>
                    <div class="import-stat-card import-stat-warn">
                        <div class="import-stat-number"><?= $analise['cont_cpf_invalido'] ?></div>
                        <div class="import-stat-label">CPF inválido</div>
                    </div>
                    <div class="import-stat-card import-stat-err">
                        <div class="import-stat-number"><?= $analise['cont_incompletos'] + $analise['cont_dup_interno'] ?></div>
                        <div class="import-stat-label">Incompletos / Dup. internos</div>
                    </div>
                </div>

                <!-- Mapeamento de colunas detectado -->
                <div class="import-mapping">
                    <h4>🔗 Mapeamento de Colunas Detectado</h4>
                    <?php if (!empty($analise['colunas_mapeadas'])): ?>
                        <div class="import-mapping-grid">
                            <?php foreach ($analise['colunas_mapeadas'] as $campo => $coluna): ?>
                                <div class="import-mapping-item">
                                    <span class="import-mapping-col"><?= sanitize($coluna) ?></span>
                                    <span class="import-mapping-arrow">→</span>
                                    <span class="import-mapping-campo"><?= sanitize($campo) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($analise['colunas_nao_usadas'])): ?>
                        <?php $naoUsadas = array_filter($analise['colunas_nao_usadas'], fn($c) => $c !== ''); ?>
                        <?php if (!empty($naoUsadas)): ?>
                            <p class="import-mapping-unused">
                                Colunas ignoradas: <?= sanitize(implode(', ', $naoUsadas)) ?>
                            </p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Preview tabela -->
                <div class="import-preview-section">
                    <h4>📋 Prévia dos Dados</h4>
                    <div class="import-filter-tabs">
                        <button type="button" class="btn btn-sm btn-primary import-tab active" data-filter="all">
                            Todos (<?= count($analise['registros']) ?>)
                        </button>
                        <button type="button" class="btn btn-sm btn-success import-tab" data-filter="ok">
                            Válidos (<?= $analise['cont_validos'] ?>)
                        </button>
                        <?php if ($analise['cont_duplicados'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-info import-tab" data-filter="duplicado_banco">
                            Duplicados (<?= $analise['cont_duplicados'] ?>)
                        </button>
                        <?php endif; ?>
                        <?php if ($analise['cont_cpf_invalido'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-warning import-tab" data-filter="cpf_invalido">
                            CPF Inválido (<?= $analise['cont_cpf_invalido'] ?>)
                        </button>
                        <?php endif; ?>
                        <?php if ($analise['cont_incompletos'] + $analise['cont_dup_interno'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-danger import-tab" data-filter="errors">
                            Erros (<?= $analise['cont_incompletos'] + $analise['cont_dup_interno'] ?>)
                        </button>
                        <?php endif; ?>
                    </div>

                    <div class="table-responsive import-preview-table">
                        <table class="table" id="previewTable">
                            <thead>
                                <tr>
                                    <th>Linha</th>
                                    <th>Nome</th>
                                    <th>CPF</th>
                                    <th class="hide-mobile">Telefone</th>
                                    <th class="hide-mobile">E-mail</th>
                                    <th class="hide-mobile">Vínculo</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($analise['registros'] as $reg): ?>
                                    <?php
                                        $statusClass = match($reg['status']) {
                                            'ok'              => 'import-row-ok',
                                            'duplicado_banco' => 'import-row-dup',
                                            'cpf_invalido'    => 'import-row-warn',
                                            default           => 'import-row-err',
                                        };
                                        $statusLabel = match($reg['status']) {
                                            'ok'              => '✅ OK',
                                            'duplicado_banco' => '🔄 Já existe',
                                            'duplicado_interno' => '🔄 Dup. planilha',
                                            'cpf_invalido'    => '⚠️ CPF inválido',
                                            'incompleto'      => '❌ Incompleto',
                                            default           => '❓',
                                        };
                                        $dataFilter = in_array($reg['status'], ['incompleto', 'duplicado_interno'])
                                            ? 'errors' : $reg['status'];
                                    ?>
                                    <tr class="<?= $statusClass ?>" data-status="<?= sanitize($dataFilter) ?>">
                                        <td data-label="Linha"><?= (int)$reg['linha'] ?></td>
                                        <td data-label="Nome"><?= sanitize($reg['nome_completo'] ?: '—') ?></td>
                                        <td data-label="CPF"><?= sanitize($reg['cpf'] ?: '—') ?></td>
                                        <td data-label="Telefone" class="hide-mobile"><?= sanitize($reg['telefone'] ?: '—') ?></td>
                                        <td data-label="E-mail" class="hide-mobile"><?= sanitize($reg['email'] ?: '—') ?></td>
                                        <td data-label="Vínculo" class="hide-mobile"><?= sanitize($reg['tipo_vinculo'] ?: '—') ?></td>
                                        <td data-label="Status">
                                            <span class="import-status-badge <?= $statusClass ?>"><?= $statusLabel ?></span>
                                            <?php if ($reg['motivo']): ?>
                                                <small class="import-status-motivo"><?= sanitize($reg['motivo']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (count($analise['registros']) > 50): ?>
                        <p class="import-note">Exibindo todos os <?= count($analise['registros']) ?> registros. Use os filtros acima para navegar.</p>
                    <?php endif; ?>
                </div>

                <!-- Botões de ação -->
                <div class="import-actions">
                    <?php if ($analise['cont_validos'] > 0): ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Confirma a importação de <?= $analise['cont_validos'] ?> registro(s)?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="confirmar">
                            <button type="submit" class="btn btn-success btn-lg">
                                ✅ Confirmar Importação (<?= $analise['cont_validos'] ?> registro<?= $analise['cont_validos'] > 1 ? 's' : '' ?>)
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-warning">
                            Nenhum registro válido para importação. Corrija a planilha e tente novamente.
                        </div>
                    <?php endif; ?>

                    <form method="POST" style="display:inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="acao" value="cancelar">
                        <button type="submit" class="btn btn-secondary btn-lg">
                            ✖ Cancelar
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="text-center" style="margin-top:2rem;">
            <a href="painel.php" class="btn btn-secondary btn-sm">← Voltar ao Painel</a>
        </div>
    </div>

    <script>
    // ========================================
    // Drag & Drop + File input
    // ========================================
    (function() {
        const dropzone  = document.getElementById('dropzone');
        const fileInput = document.getElementById('fileInput');
        const fileName  = document.getElementById('fileName');
        const btnSubmit = document.getElementById('btnAnalisar');

        if (!dropzone) return;

        dropzone.addEventListener('click', () => fileInput.click());

        dropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropzone.classList.add('dragover');
        });

        dropzone.addEventListener('dragleave', () => {
            dropzone.classList.remove('dragover');
        });

        dropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.classList.remove('dragover');
            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                updateFileName();
            }
        });

        fileInput.addEventListener('change', updateFileName);

        function updateFileName() {
            if (fileInput.files.length) {
                const file = fileInput.files[0];
                const ext = file.name.split('.').pop().toLowerCase();
                if (!['csv', 'xlsx'].includes(ext)) {
                    fileName.textContent = '❌ Formato não suportado: .' + ext;
                    fileName.style.color = 'var(--danger)';
                    btnSubmit.disabled = true;
                    return;
                }
                if (file.size > 10 * 1024 * 1024) {
                    fileName.textContent = '❌ Arquivo muito grande (' + (file.size / 1024 / 1024).toFixed(1) + 'MB)';
                    fileName.style.color = 'var(--danger)';
                    btnSubmit.disabled = true;
                    return;
                }
                fileName.textContent = '📎 ' + file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
                fileName.style.color = 'var(--success)';
                btnSubmit.disabled = false;
            }
        }
    })();

    // ========================================
    // Filter tabs para preview
    // ========================================
    (function() {
        const tabs = document.querySelectorAll('.import-tab');
        const rows = document.querySelectorAll('#previewTable tbody tr');

        if (!tabs.length) return;

        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t => t.classList.remove('active'));
                tab.classList.add('active');

                const filter = tab.dataset.filter;

                rows.forEach(row => {
                    if (filter === 'all') {
                        row.style.display = '';
                    } else {
                        row.style.display = (row.dataset.status === filter) ? '' : 'none';
                    }
                });
            });
        });
    })();
    </script>
<?php include __DIR__ . '/../includes/theme.php'; ?>
</body>
</html>
