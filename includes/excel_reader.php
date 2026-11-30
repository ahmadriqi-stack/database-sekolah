<?php
/**
 * Simple Excel .xlsx Reader (tanpa library eksternal)
 * Membaca file .xlsx dengan membuka ZIP dan parse XML
 */

class SimpleExcelReader {
    private $sharedStrings = [];
    private $sheets = [];

    /**
     * Baca file .xlsx atau .xls (XML Spreadsheet 2003)
     * @return array Array 2D dari data spreadsheet
     */
    public function read($filePath) {
        if (!file_exists($filePath)) {
            throw new Exception("File tidak ditemukan: $filePath");
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if ($ext === 'xls') {
            return $this->readXls($filePath);
        }

        // Default: .xlsx
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new Exception("Gagal membuka file Excel: $filePath");
        }

        // Baca shared strings
        $this->readSharedStrings($zip);

        // Baca sheet pertama
        $data = $this->readSheet($zip, 1);

        $zip->close();
        return $data;
    }

    /**
     * Baca file .xls (bisa binary BIFF atau XML Spreadsheet 2003)
     */
    private function readXls($filePath) {
        // Cek apakah XML Spreadsheet 2003
        $handle = fopen($filePath, 'r');
        $header = fread($handle, 100);
        fclose($handle);

        if (strpos($header, '<?xml') !== false || strpos($header, '<Workbook') !== false) {
            return $this->readXlsXml($filePath);
        }

        // Binary BIFF format - coba pakai simple parsing
        return $this->readXlsBinary();
    }

    /**
     * Baca XML Spreadsheet 2003 (.xls format XML)
     */
    private function readXlsXml($filePath) {
        $xmlString = file_get_contents($filePath);
        $xml = simplexml_load_string($xmlString);
        if (!$xml) return [];

        $data = [];
        $ns = $xml->getNamespaces(true);

        // Namespace untuk XML Spreadsheet 2003
        $ssNs = isset($ns['ss']) ? $ns['ss'] : 'urn:schemas-microsoft-com:office:spreadsheet';
        $oNs = isset($ns['o']) ? $ns['o'] : 'urn:schemas-microsoft-com:office:office';
        $xNs = isset($ns['x']) ? $ns['x'] : 'urn:schemas-microsoft-com:office:excel';

        // Register namespaces
        $xml->registerXPathNamespace('ss', $ssNs);
        $xml->registerXPathNamespace('o', $oNs);
        $xml->registerXPathNamespace('x', $xNs);

        // Cari semua Worksheet
        $worksheets = $xml->children($ssNs)->Worksheet;
        if (!$worksheets) return [];

        // Ambil worksheet pertama
        $ws = $worksheets[0];
        $rows = $ws->children($ssNs)->Row;

        if (!$rows) return [];

        foreach ($rows as $row) {
            $rowData = [];
            $cells = $row->children($ssNs)->Cell;

            if (!$cells) continue;

            // Handle Index attribute (untuk cell yang di-skip)
            $lastIndex = 0;
            foreach ($cells as $cell) {
                $indexAttr = $cell->attributes()->{$ssNs . 'Index'};
                $index = $indexAttr !== null ? intval((string)$indexAttr) - 1 : $lastIndex;

                // Isi cell kosong yang di-skip
                while (count($rowData) < $index) {
                    $rowData[] = '';
                }

                // Baca isi cell
                $cellValue = (string)$cell->Data;

                // Semua tipe data diambil sebagai string (Number, String, DateTime, dll)
                $rowData[$index] = $cellValue;

                $lastIndex = $index + 1;
            }

            $data[] = $rowData;
        }

        return $data;
    }

    /**
     * Baca binary BIFF format (.xls)
     * Fallback: gunakan file.get_contents + simple parsing
     */
    private function readXlsBinary() {
        // Binary BIFF belum didukung — throw agar user tahu
        throw new Exception(
            "File .xls binary (BIFF) belum didukung. " .
            "Silakan konversi ke format .xlsx terlebih dahulu."
        );
    }

    private function readSharedStrings($zip) {
        $this->sharedStrings = [];

        $xmlString = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlString === false) return;

        $xml = simplexml_load_string($xmlString);
        if (!$xml) return;

        $ns = $xml->getNamespaces(true);
        $siElements = isset($ns['']) ? $xml->children($ns[''])->si : $xml->si;

        if (!$siElements) return;

        $index = 0;
        foreach ($siElements as $si) {
            $text = '';
            if (isset($si->t)) {
                // Plain text
                $text = (string) $si->t;
            } elseif (isset($si->r)) {
                // Rich text with runs
                foreach ($si->r as $run) {
                    if (isset($run->t)) {
                        $text .= (string) $run->t;
                    }
                }
            }
            $this->sharedStrings[$index] = $text;
            $index++;
        }
    }

    private function readSheet($zip, $sheetNumber = 1) {
        $data = [];

        // Coba beberapa path untuk sheet
        $sheetPaths = [
            "xl/worksheets/sheet{$sheetNumber}.xml",
            "xl/worksheets/sheet1.xml",
        ];

        $xmlString = false;
        foreach ($sheetPaths as $path) {
            $xmlString = $zip->getFromName($path);
            if ($xmlString !== false) break;
        }

        if ($xmlString === false) return $data;

        $xml = simplexml_load_string($xmlString);
        if (!$xml) return $data;

        $rows = $xml->sheetData->row;
        if (!$rows) return $data;

        foreach ($rows as $row) {
            $rowData = [];
            $cols = $row->c;

            if (!$cols) continue;

            // Determine max column
            $maxCol = 0;
            foreach ($cols as $col) {
                $ref = (string) $col['r'];
                $colLetter = preg_replace('/[0-9]/', '', $ref);
                $colIndex = $this->columnToIndex($colLetter);
                if ($colIndex > $maxCol) $maxCol = $colIndex;
            }

            // Initialize row
            for ($i = 0; $i <= $maxCol; $i++) {
                $rowData[$i] = '';
            }

            // Fill in values
            foreach ($cols as $col) {
                $ref = (string) $col['r'];
                $colLetter = preg_replace('/[0-9]/', '', $ref);
                $colIndex = $this->columnToIndex($colLetter);
                $type = (string) $col['t'];
                $value = (string) $col->v;

                if ($type === 's' && isset($this->sharedStrings[(int)$value])) {
                    // Shared string reference
                    $rowData[$colIndex] = $this->sharedStrings[(int)$value];
                } elseif ($type === 'b') {
                    // Boolean
                    $rowData[$colIndex] = $value === '1' ? 'TRUE' : 'FALSE';
                } elseif ($type === 'inlineStr' && isset($col->is->t)) {
                    // Inline string
                    $rowData[$colIndex] = (string) $col->is->t;
                } else {
                    // Number
                    $rowData[$colIndex] = $value;
                }
            }

            $data[] = $rowData;
        }

        return $data;
    }

    private function columnToIndex($column) {
        $index = 0;
        $column = strtoupper($column);
        $len = strlen($column);

        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($column[$i]) - 64);
        }

        return $index - 1; // 0-based
    }
}

/**
 * Simple Excel .xlsx Writer (tanpa library eksternal)
 * Membuat file .xlsx dengan membuat ZIP dan XML
 */
class SimpleExcelWriter {
    private $headers = [];
    private $rows = [];
    private $colWidths = [];
    private $rawRows = [];

    public function setHeaders(array $headers) {
        $this->headers = $headers;
        return $this;
    }

    public function addRow(array $row) {
        $this->rows[] = $row;
        return $this;
    }

    public function setRawData(array $rows) {
        $this->rawRows = $rows;
        return $this;
    }

    public function setColWidths(array $widths) {
        $this->colWidths = $widths;
        return $this;
    }

    public function save($filePath) {
        $tmpDir = sys_get_temp_dir() . '/xlsx_' . uniqid();
        if (!is_dir($tmpDir)) mkdir($tmpDir, 0755, true);

        // Buat [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
    <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';
        file_put_contents($tmpDir . '/[Content_Types].xml', $contentTypes);

        // Buat _rels/.rels
        @mkdir($tmpDir . '/_rels', 0755, true);
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';
        file_put_contents($tmpDir . '/_rels/.rels', $rels);

        // Buat xl/_rels/workbook.xml.rels
        @mkdir($tmpDir . '/xl/_rels', 0755, true);
        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
    <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';
        file_put_contents($tmpDir . '/xl/_rels/workbook.xml.rels', $workbookRels);

        // Buat xl/workbook.xml
        @mkdir($tmpDir . '/xl', 0755, true);
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheets>
        <sheet name="Sheet1" sheetId="1" r:id="rId1"/>
    </sheets>
</workbook>';
        file_put_contents($tmpDir . '/xl/workbook.xml', $workbook);

        // Buat shared strings
        $allRows = !empty($this->rawRows) ? $this->rawRows : $this->rows;
        $rowStrings = array_map(function($row) {
            return array_map('strval', $row);
        }, !empty($allRows) ? $allRows : [[]]);
        $allStrings = array_merge($this->headers, ...$rowStrings);
        $allStrings = array_unique($allStrings);
        $allStrings = array_values($allStrings);

        $stringMap = array_flip($allStrings);

        $sharedStrings = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($allStrings) . '" uniqueCount="' . count($allStrings) . '">';
        foreach ($allStrings as $s) {
            $escaped = htmlspecialchars($s, ENT_XML1, 'UTF-8');
            $sharedStrings .= '<si><t>' . $escaped . '</t></si>';
        }
        $sharedStrings .= '</sst>';
        file_put_contents($tmpDir . '/xl/sharedStrings.xml', $sharedStrings);

        // Buat styles.xml (header bold)
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <fonts count="2">
        <font><sz val="11"/><name val="Calibri"/></font>
        <font><b/><sz val="11"/><name val="Calibri"/></font>
    </fonts>
    <fills count="3">
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FF4472C4"/></patternFill></fill>
    </fills>
    <borders count="2">
        <border><left/><right/><top/><bottom/><diagonal/></border>
        <border>
            <left style="thin"><color indexed="64"/></left>
            <right style="thin"><color indexed="64"/></right>
            <top style="thin"><color indexed="64"/></top>
            <bottom style="thin"><color indexed="64"/></bottom>
            <diagonal/>
        </border>
    </borders>
    <cellStyleXfs count="1">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
    </cellStyleXfs>
    <cellXfs count="3">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
        <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
            <alignment horizontal="center" vertical="center"/>
        </xf>
        <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>
    </cellXfs>
</styleSheet>';
        file_put_contents($tmpDir . '/xl/styles.xml', $styles);

        // Buat sheet1.xml
        $useRaw = !empty($this->rawRows);
        if ($useRaw) {
            $colCounts = array_map('count', $this->rawRows);
            $colCounts[] = count($this->headers);
            $numCols = max($colCounts);
        } else {
            $numCols = count($this->headers);
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheetData>';

        if ($useRaw) {
            // Raw mode: tulis semua baris langsung (termasuk header sekolah)
            foreach ($this->rawRows as $ri => $row) {
                $rowNum = $ri + 1;
                $sheet .= '<row r="' . $rowNum . '">';
                for ($c = 0; $c < $numCols; $c++) {
                    $colLetter = self::indexToColumn($c);
                    $val = strval($row[$c] ?? '');
                    if ($val === '') continue;
                    if (isset($stringMap[$val])) {
                        $sheet .= '<c r="' . $colLetter . $rowNum . '" t="s"><v>' . $stringMap[$val] . '</v></c>';
                    } else {
                        $sheet .= '<c r="' . $colLetter . $rowNum . '"><v>' . htmlspecialchars($val) . '</v></c>';
                    }
                }
                $sheet .= '</row>';
            }
        } else {
            // Normal mode: header + data rows
            $sheet .= '<row r="1">';
            for ($c = 0; $c < $numCols; $c++) {
                $colLetter = self::indexToColumn($c);
                $stringIndex = $stringMap[$this->headers[$c]];
                $sheet .= '<c r="' . $colLetter . '1" t="s" s="1"><v>' . $stringIndex . '</v></c>';
            }
            $sheet .= '</row>';

            foreach ($this->rows as $ri => $row) {
                $rowNum = $ri + 2;
                $sheet .= '<row r="' . $rowNum . '">';
                for ($c = 0; $c < $numCols; $c++) {
                    $colLetter = self::indexToColumn($c);
                    $val = strval($row[$c] ?? '');
                    if (isset($stringMap[$val])) {
                        $sheet .= '<c r="' . $colLetter . $rowNum . '" t="s" s="2"><v>' . $stringMap[$val] . '</v></c>';
                    } else {
                        $sheet .= '<c r="' . $colLetter . $rowNum . '" s="2"><v>' . htmlspecialchars($val) . '</v></c>';
                    }
                }
                $sheet .= '</row>';
            }
        }

        $sheet .= '</sheetData>';

        // Add column widths if set
        if (!empty($this->colWidths)) {
            $sheet .= '<cols>';
            foreach ($this->colWidths as $ci => $width) {
                $min = $ci + 1;
                $sheet .= '<col min="' . $min . '" max="' . $min . '" width="' . $width . '" customWidth="1"/>';
            }
            $sheet .= '</cols>';
        }

        $sheet .= '</worksheet>';

        @mkdir($tmpDir . '/xl/worksheets', 0755, true);
        file_put_contents($tmpDir . '/xl/worksheets/sheet1.xml', $sheet);

        // Buat ZIP
        $zip = new ZipArchive();
        if ($zip->open($filePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception("Gagal membuat file Excel");
        }

        self::addDirToZip($zip, $tmpDir, $tmpDir);
        $zip->close();

        // Cleanup
        self::removeDir($tmpDir);

        return true;
    }

    private static function indexToColumn($index) {
        $column = '';
        $index++;
        while ($index > 0) {
            $index--;
            $column = chr(65 + ($index % 26)) . $column;
            $index = intdiv($index, 26);
        }
        return $column;
    }

    private static function addDirToZip($zip, $dir, $baseDir) {
        $files = scandir($dir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            $fullPath = $dir . '/' . $file;
            $zipPath = substr($fullPath, strlen($baseDir) + 1);
            if (is_dir($fullPath)) {
                $zip->addEmptyDir($zipPath);
                self::addDirToZip($zip, $fullPath, $baseDir);
            } else {
                $zip->addFile($fullPath, $zipPath);
            }
        }
    }

    private static function removeDir($dir) {
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? self::removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}