<?php
require_once __DIR__ . '/../config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: exportar.php');
    exit;
}

// Validar CSRF (não consumir token no preview)
$isPreview = isset($_POST['preview']);
if (!$isPreview) {
    if (!csrfValidate()) {
        setFlash('danger', 'Requisição inválida.');
        header('Location: exportar.php');
        exit;
    }
} else {
    // No preview, apenas verificar se token existe
    $token = $_POST[CSRF_TOKEN_NAME] ?? '';
    if (empty($token) || !hash_equals($_SESSION[CSRF_TOKEN_NAME] ?? '', $token)) {
        http_response_code(403);
        echo '<p class="text-muted">Sessão expirada. Recarregue a página.</p>';
        exit;
    }
}

$pdo = dbConnect();

// Recolher filtros
$filtroStatus  = $_POST['filtro_status'] ?? 'todos';
$filtroBusca   = trim($_POST['filtro_busca'] ?? '');
$filtroVinculo = trim($_POST['filtro_vinculo'] ?? '');
$filtroDataDe  = $_POST['filtro_data_de'] ?? '';
$filtroDataAte = $_POST['filtro_data_ate'] ?? '';
$formato       = $_POST['formato'] ?? 'csv';

// Recolher campos selecionados
$camposPermitidos = array_keys(getExportableFields());
$camposSelecionados = $_POST['campos'] ?? [];
$camposSelecionados = array_intersect($camposSelecionados, $camposPermitidos);

if (empty($camposSelecionados)) {
    if ($isPreview) {
        echo '<p class="text-muted">Selecione pelo menos um campo.</p>';
        exit;
    }
    setFlash('danger', 'Selecione pelo menos um campo para exportar.');
    header('Location: exportar.php');
    exit;
}

// Construir query
$where  = [];
$params = [];

if ($filtroStatus === 'confirmados') {
    $where[] = "confirmado = 1";
} elseif ($filtroStatus === 'pendentes') {
    $where[] = "confirmado = 0";
}

if ($filtroBusca) {
    $where[]  = "(nome_completo LIKE ? OR cpf LIKE ? OR email LIKE ?)";
    $params[] = "%{$filtroBusca}%";
    $params[] = "%{$filtroBusca}%";
    $params[] = "%{$filtroBusca}%";
}

if ($filtroVinculo) {
    $where[]  = "tipo_vinculo LIKE ?";
    $params[] = "%{$filtroVinculo}%";
}

if ($filtroDataDe) {
    $where[]  = "criado_em >= ?";
    $params[] = $filtroDataDe . ' 00:00:00';
}

if ($filtroDataAte) {
    $where[]  = "criado_em <= ?";
    $params[] = $filtroDataAte . ' 23:59:59';
}

$sql = "SELECT * FROM pessoas";
if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY nome_completo ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dados = $stmt->fetchAll();

// Mapear labels
$labelsMap = getExportableFields();

// Formatar valor para exportação
function formatExportValue(string $campo, $valor): string
{
    if ($valor === null || $valor === '') return '';
    if ($campo === 'confirmado') return $valor ? 'Confirmado' : 'Pendente';
    if (in_array($campo, ['confirmado_em', 'criado_em', 'atualizado_em']) && $valor) {
        return date('d/m/Y H:i', strtotime($valor));
    }
    return $valor;
}

// ============================================
// MODO PREVIEW
// ============================================
if ($isPreview) {
    $previewData = array_slice($dados, 0, 10);
    if (empty($previewData)) {
        echo '<p class="text-muted">Nenhum registro encontrado com os filtros selecionados.</p>';
        exit;
    }

    echo '<p class="help-text">Mostrando até 10 registros de <strong>' . count($dados) . '</strong> encontrados.</p>';
    echo '<table class="table table-sm">';
    echo '<thead><tr>';
    foreach ($camposSelecionados as $c) {
        echo '<th>' . sanitize($labelsMap[$c]) . '</th>';
    }
    echo '</tr></thead><tbody>';

    foreach ($previewData as $row) {
        echo '<tr>';
        foreach ($camposSelecionados as $c) {
            echo '<td>' . sanitize(formatExportValue($c, $row[$c] ?? '')) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    exit;
}

// ============================================
// MODO EXPORTAÇÃO (CSV)
// ============================================

// Registrar no log de auditoria (LGPD)
$filtrosDesc = json_encode([
    'status'  => $filtroStatus,
    'busca'   => $filtroBusca,
    'vinculo' => $filtroVinculo,
    'data_de' => $filtroDataDe,
    'data_ate' => $filtroDataAte,
], JSON_UNESCAPED_UNICODE);

$camposDesc = implode(', ', array_map(fn($c) => $labelsMap[$c], $camposSelecionados));

// Salvar no export_log
$logStmt = $pdo->prepare("
    INSERT INTO export_log (admin_id, filtros_usados, campos_exportados, total_registros, formato, ip)
    VALUES (?, ?, ?, ?, ?, ?)
");
$logStmt->execute([
    $_SESSION['admin_id'],
    $filtrosDesc,
    $camposDesc,
    count($dados),
    $formato,
    getClientIP()
]);

auditLog('admin', $_SESSION['admin_id'], 'exportacao_dados',
    "Exportou " . count($dados) . " registros. Campos: {$camposDesc}. Filtros: {$filtrosDesc}",
    'pessoas: ' . implode(', ', array_column($dados, 'id'))
);

// Gerar CSV
$separador = ($formato === 'csv_semicolon') ? ';' : ',';
$nomeArquivo = 'dados_pessoas_' . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');

// BOM para UTF-8 no Excel
fwrite($output, "\xEF\xBB\xBF");

// Header
$headerRow = array_map(fn($c) => $labelsMap[$c], $camposSelecionados);
fputcsv($output, $headerRow, $separador);

// Dados
foreach ($dados as $row) {
    $line = [];
    foreach ($camposSelecionados as $c) {
        $line[] = formatExportValue($c, $row[$c] ?? '');
    }
    fputcsv($output, $line, $separador);
}

fclose($output);
exit;
