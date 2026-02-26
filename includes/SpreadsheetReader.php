<?php
/**
 * SpreadsheetReader — Leitor CSV/XLSX puro (sem Composer)
 *
 * XLSX é um ZIP com XMLs dentro. Este leitor:
 * 1. Descompacta o .xlsx
 * 2. Lê xl/sharedStrings.xml (textos compartilhados)
 * 3. Lê xl/worksheets/sheet1.xml (dados da primeira planilha)
 */

class SpreadsheetReader
{
    /** @var string[] Erros encontrados */
    private array $errors = [];

    /** @var array Dados lidos (array de arrays associativos) */
    private array $data = [];

    /** @var string[] Cabeçalhos encontrados */
    private array $headers = [];

    /**
     * Lê um arquivo CSV ou XLSX e retorna os dados.
     *
     * @param string $filePath  Caminho do arquivo
     * @param string $extension Extensão (csv ou xlsx)
     * @return bool Sucesso
     */
    public function read(string $filePath, string $extension): bool
    {
        if (!file_exists($filePath)) {
            $this->errors[] = 'Arquivo não encontrado.';
            return false;
        }

        if ($extension === 'csv') {
            return $this->readCSV($filePath);
        } elseif ($extension === 'xlsx') {
            return $this->readXLSX($filePath);
        }

        $this->errors[] = "Formato não suportado: {$extension}";
        return false;
    }

    public function getHeaders(): array { return $this->headers; }
    public function getData(): array    { return $this->data; }
    public function getErrors(): array  { return $this->errors; }
    public function getRowCount(): int  { return count($this->data); }

    // ========================================
    // CSV Reader
    // ========================================
    private function readCSV(string $filePath): bool
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            $this->errors[] = 'Não foi possível abrir o arquivo CSV.';
            return false;
        }

        // Detectar BOM UTF-8
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // Detectar separador (vírgula ou ponto-e-vírgula)
        $firstLine = fgets($handle);
        rewind($handle);
        if ($bom === "\xEF\xBB\xBF") fread($handle, 3); // pular BOM

        $separator = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

        // Ler cabeçalho
        $headerRow = fgetcsv($handle, 0, $separator);
        if (!$headerRow) {
            $this->errors[] = 'Arquivo CSV vazio ou sem cabeçalho.';
            fclose($handle);
            return false;
        }

        // Limpar cabeçalhos
        $this->headers = array_map(function ($h) {
            return trim(mb_strtolower(
                preg_replace('/[\x00-\x1F\x7F]/u', '', $h)
            ));
        }, $headerRow);

        // Ler dados
        $lineNum = 1;
        while (($row = fgetcsv($handle, 0, $separator)) !== false) {
            $lineNum++;
            // Pular linhas vazias
            if (count($row) === 1 && trim($row[0]) === '') continue;

            // Garantir mesmo número de colunas
            while (count($row) < count($this->headers)) {
                $row[] = '';
            }
            $row = array_slice($row, 0, count($this->headers));

            $assoc = [];
            foreach ($this->headers as $i => $header) {
                $assoc[$header] = isset($row[$i]) ? trim($row[$i]) : '';
            }
            $assoc['_linha'] = $lineNum;
            $this->data[] = $assoc;
        }

        fclose($handle);

        if (empty($this->data)) {
            $this->errors[] = 'O arquivo não contém dados além do cabeçalho.';
            return false;
        }

        return true;
    }

    // ========================================
    // XLSX Reader (puro, sem bibliotecas)
    // ========================================
    private function readXLSX(string $filePath): bool
    {
        if (!class_exists('ZipArchive')) {
            $this->errors[] = 'A extensão ZipArchive do PHP é necessária para ler arquivos XLSX.';
            return false;
        }

        $zip = new ZipArchive();
        $res = $zip->open($filePath);
        if ($res !== true) {
            $this->errors[] = 'Não foi possível abrir o arquivo XLSX (erro: ' . $res . ').';
            return false;
        }

        // 1. Ler sharedStrings (textos compartilhados)
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml) {
            $ssDom = new DOMDocument();
            $ssDom->loadXML($ssXml);
            $siElements = $ssDom->getElementsByTagNameNS(
                'http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'si'
            );
            foreach ($siElements as $si) {
                $text = '';
                // Pode ter <t> direto ou <r><t>
                $tElements = $si->getElementsByTagNameNS(
                    'http://schemas.openxmlformats.org/spreadsheetml/2006/main', 't'
                );
                foreach ($tElements as $t) {
                    $text .= $t->textContent;
                }
                $sharedStrings[] = $text;
            }
        }

        // 2. Ler styles para detectar formatos de data
        $dateFormats = [];
        $stylesXml = $zip->getFromName('xl/styles.xml');
        if ($stylesXml) {
            $dateFormats = $this->parseDateFormats($stylesXml);
        }

        // 3. Ler worksheet (sheet1)
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (!$sheetXml) {
            // Tentar encontrar via workbook
            $sheetXml = $this->findFirstSheet($zip);
        }

        $zip->close();

        if (!$sheetXml) {
            $this->errors[] = 'Não foi possível encontrar a planilha dentro do XLSX.';
            return false;
        }

        // Parse sheet XML
        $sheetDom = new DOMDocument();
        $sheetDom->loadXML($sheetXml);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rows = $sheetDom->getElementsByTagNameNS($ns, 'row');

        $allRows = [];
        foreach ($rows as $row) {
            $rowData = [];
            $cells = $row->getElementsByTagNameNS($ns, 'c');
            foreach ($cells as $cell) {
                $colRef = $cell->getAttribute('r');
                $colIndex = $this->columnToIndex($colRef);
                $type = $cell->getAttribute('t');
                $style = $cell->getAttribute('s');

                $vNode = $cell->getElementsByTagNameNS($ns, 'v')->item(0);
                $value = $vNode ? $vNode->textContent : '';

                // Resolver tipo
                if ($type === 's' && isset($sharedStrings[(int)$value])) {
                    $value = $sharedStrings[(int)$value];
                } elseif ($type === 'inlineStr') {
                    $isNode = $cell->getElementsByTagNameNS($ns, 'is')->item(0);
                    if ($isNode) {
                        $tNode = $isNode->getElementsByTagNameNS($ns, 't')->item(0);
                        $value = $tNode ? $tNode->textContent : '';
                    }
                } elseif ($type === '' || $type === 'n') {
                    // Verificar se é data
                    if ($style && isset($dateFormats[(int)$style]) && is_numeric($value)) {
                        $value = $this->excelDateToString((float)$value);
                    }
                }

                $rowData[$colIndex] = $value;
            }
            if (!empty($rowData)) {
                // Preencher lacunas
                $maxCol = max(array_keys($rowData));
                for ($i = 0; $i <= $maxCol; $i++) {
                    if (!isset($rowData[$i])) $rowData[$i] = '';
                }
                ksort($rowData);
                $allRows[] = array_values($rowData);
            }
        }

        if (count($allRows) < 2) {
            $this->errors[] = 'O arquivo XLSX não contém dados suficientes (necessário cabeçalho + dados).';
            return false;
        }

        // Primeira linha = cabeçalhos
        $this->headers = array_map(function ($h) {
            return trim(mb_strtolower(
                preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$h)
            ));
        }, $allRows[0]);

        // Demais linhas = dados
        for ($i = 1; $i < count($allRows); $i++) {
            $row = $allRows[$i];
            // Pular linhas totalmente vazias
            if (count(array_filter($row, fn($v) => $v !== '')) === 0) continue;

            while (count($row) < count($this->headers)) $row[] = '';
            $row = array_slice($row, 0, count($this->headers));

            $assoc = [];
            foreach ($this->headers as $j => $header) {
                $assoc[$header] = isset($row[$j]) ? trim((string)$row[$j]) : '';
            }
            $assoc['_linha'] = $i + 1;
            $this->data[] = $assoc;
        }

        if (empty($this->data)) {
            $this->errors[] = 'O arquivo não contém dados além do cabeçalho.';
            return false;
        }

        return true;
    }

    /**
     * Converte referência de coluna (ex: "B3") em índice numérico (0-based).
     */
    private function columnToIndex(string $cellRef): int
    {
        $letters = preg_replace('/[0-9]/', '', $cellRef);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord(strtoupper($letters[$i])) - 64);
        }
        return $index - 1;
    }

    /**
     * Converte número serial Excel em data string.
     */
    private function excelDateToString(float $serial): string
    {
        if ($serial < 1) return '';
        // Excel usa 1/1/1900 como dia 1, com bug do ano bissexto 1900
        $unixTimestamp = ($serial - 25569) * 86400;
        return date('d/m/Y', (int)$unixTimestamp);
    }

    /**
     * Parse estilos para detectar formatos de data.
     */
    private function parseDateFormats(string $xml): array
    {
        $dateFormats = [];
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

        // IDs de formatos de data built-in do Excel
        $builtinDateIds = [14,15,16,17,18,19,20,21,22,27,28,29,30,31,32,33,34,
                           35,36,45,46,47,50,51,52,53,54,55,56,57,58];

        // Formatos customizados
        $customFormats = [];
        $numFmts = $dom->getElementsByTagNameNS($ns, 'numFmt');
        foreach ($numFmts as $fmt) {
            $id = (int)$fmt->getAttribute('numFmtId');
            $code = $fmt->getAttribute('formatCode');
            // Detectar se parece ser formato de data
            if (preg_match('/[dDmMyYhHsS]/', $code) && !preg_match('/[#0]/', $code)) {
                $customFormats[$id] = true;
            }
        }

        // cellXfs → mapeia style index → numFmtId
        $cellXfs = $dom->getElementsByTagNameNS($ns, 'cellXfs');
        if ($cellXfs->length > 0) {
            $xfElements = $cellXfs->item(0)->getElementsByTagNameNS($ns, 'xf');
            $styleIdx = 0;
            foreach ($xfElements as $xf) {
                $numFmtId = (int)$xf->getAttribute('numFmtId');
                if (in_array($numFmtId, $builtinDateIds) || isset($customFormats[$numFmtId])) {
                    $dateFormats[$styleIdx] = true;
                }
                $styleIdx++;
            }
        }

        return $dateFormats;
    }

    /**
     * Tenta encontrar a primeira planilha no XLSX.
     */
    private function findFirstSheet(ZipArchive $zip): ?string
    {
        // Tentar variações comuns
        $paths = [
            'xl/worksheets/sheet1.xml',
            'xl/worksheets/Sheet1.xml',
        ];

        // Listar arquivos no zip
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#xl/worksheets/sheet\d+\.xml#i', $name)) {
                $content = $zip->getFromIndex($i);
                if ($content !== false) return $content;
            }
        }

        return null;
    }
}
