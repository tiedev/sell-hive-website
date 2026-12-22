<?php

/**
 * Minimal Excel file (xlsx, Office Open XML) with one sheet: header row in bold (frozen, with filter), then the rows.
 * Without libraries and PHP extensions, the ZIP container is written uncompressed.
 */
class XlsxWriter
{
    /** cell styles (index of cellXfs in styles.xml) */
    public const STYLE_TEXT = 0;
    public const STYLE_HEADER = 1;
    /** amount in euro with two decimals, e.g. 1.234,50 € (separators as set in Excel) */
    public const STYLE_EURO = 2;
    public const STYLE_INTEGER = 3;

    /**
     * @param string $sheetName name of the sheet (characters not allowed by Excel are removed, max. 31 characters)
     * @param array<array{title: string, width: float, style?: int}> $columns header, width in characters and style
     *     of the numbers in the column (default STYLE_TEXT)
     * @param array<array<string|int|float|null>> $rows cells per column: text (string, never a formula), number (int,
     *     float) or empty (null)
     * @return string the xlsx file
     */
    public static function build(string $sheetName, array $columns, array $rows): string
    {
        $sheetName = mb_substr(trim(preg_replace('#[\[\]:*?/\\\\\']#', '', $sheetName)), 0, 31) ?: 'Tabelle1';
        $lastCell = self::column(count($columns) - 1) . (count($rows) + 1);
        return self::zip([
            '[Content_Types].xml' => self::contentTypes(),
            '_rels/.rels' => self::rootRelations(),
            'xl/workbook.xml' => self::workbook($sheetName, $lastCell),
            'xl/_rels/workbook.xml.rels' => self::workbookRelations(),
            'xl/styles.xml' => self::styles(),
            'xl/worksheets/sheet1.xml' => self::sheet($columns, $rows, $lastCell),
        ]);
    }

    /** column name: 0 -> A, 25 -> Z, 26 -> AA */
    public static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26) . $name;
        }
        return $name;
    }

    /** text for XML: escaped, without the control characters XML does not allow */
    public static function escape(string $text): string
    {
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sheet(array $columns, array $rows, string $lastCell): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            // header row stays visible when scrolling
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
            . '</sheetView></sheetViews>'
            . '<cols>';
        foreach ($columns as $i => $column) {
            $xml .= sprintf('<col min="%d" max="%d" width="%s" customWidth="1"/>', $i + 1, $i + 1, $column['width']);
        }
        $xml .= '</cols><sheetData>';
        $xml .= self::row(1, array_column($columns, 'title'), array_fill(0, count($columns), self::STYLE_HEADER));
        $styles = array_map(fn($column) => $column['style'] ?? self::STYLE_TEXT, $columns);
        foreach (array_values($rows) as $i => $row) {
            $xml .= self::row($i + 2, $row, $styles);
        }
        return $xml . '</sheetData><autoFilter ref="A1:' . $lastCell . '"/></worksheet>';
    }

    private static function row(int $number, array $cells, array $styles): string
    {
        $xml = '<row r="' . $number . '">';
        foreach (array_values($cells) as $i => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $ref = self::column($i) . $number;
            $style = $styles[$i] ?? self::STYLE_TEXT;
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . self::number($value) . '</v></c>';
            } else {
                // text as inline string: Excel never reads it as formula
                $textStyle = $style === self::STYLE_HEADER ? self::STYLE_HEADER : self::STYLE_TEXT;
                $xml .= '<c r="' . $ref . '" s="' . $textStyle . '" t="inlineStr"><is><t xml:space="preserve">'
                    . self::escape((string)$value) . '</t></is></c>';
            }
        }
        return $xml . '</row>';
    }

    /** number with a point as decimal separator, independent of the locale */
    private static function number(int|float $value): string
    {
        return is_int($value) ? (string)$value : rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelations(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(string $sheetName, string $lastCell): string
    {
        $range = "'" . str_replace("'", "''", $sheetName) . "'!\$A\$1:" . preg_replace('/^([A-Z]+)(\d+)$/', '\$$1\$$2', $lastCell);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::escape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'
            . self::escape($range) . '</definedName></definedNames>'
            . '</workbook>';
    }

    private static function workbookRelations(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    /** the styles of the STYLE_* constants, in this order */
    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00\ &quot;€&quot;"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /**
     * ZIP archive with the files stored uncompressed (method 0), so that no PHP extension is needed
     *
     * @param array<string, string> $files name (ASCII) => content
     */
    public static function zip(array $files): string
    {
        $now = getdate();
        $time = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
        $date = ((max($now['year'], 1980) - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];
        $data = '';
        $directory = '';
        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $size = strlen($content);
            $offset = strlen($data);
            // version 2.0, no flags, stored
            $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $time, $date, $crc, $size, $size, strlen($name), 0)
                . $name . $content;
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $time, $date, $crc, $size, $size,
                    strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        }
        return $data . $directory
            . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($directory), strlen($data), 0);
    }
}
