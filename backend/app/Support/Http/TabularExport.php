<?php

namespace App\Support\Http;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Exports tabulaires (§4.13) : CSV (séparateur « ; », UTF-8 avec BOM pour Excel) ou XLSX selon le paramètre
 * `format`. Le classeur XLSX est écrit directement (Office Open XML minimal) avec l'extension zip de PHP :
 * une feuille, ligne d'en-tête en gras et figée, nombres en cellules numériques, textes en chaînes en ligne.
 */
final class TabularExport
{
    /**
     * Toute autre valeur de `format` que « xlsx » produit un CSV.
     *
     * @param  list<string>  $header
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    public static function download(Request $request, string $basename, array $header, iterable $rows, string $sheet = 'Export'): Response
    {
        $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'csv';

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($header, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $header, ';');
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v) => $v === null ? '' : (string) $v, $row), ';');
                }
                fclose($out);
            }, $basename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $path = self::xlsx($header, $rows, $sheet);

        return response()->download($path, $basename.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Date et heure locales pour une cellule (« 08/12/2026 14:05 »), vide si absente. */
    public static function dateTime(?CarbonInterface $at): ?string
    {
        return $at?->copy()->timezone((string) config('app.timezone'))->format('d/m/Y H:i');
    }

    /** Date locale pour une cellule (« 08/12/2026 »), vide si absente. */
    public static function date(?CarbonInterface $at): ?string
    {
        return $at?->copy()->timezone((string) config('app.timezone'))->format('d/m/Y');
    }

    /**
     * Écrit le classeur dans un fichier temporaire et renvoie son chemin.
     *
     * @param  list<string>  $header
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    public static function xlsx(array $header, iterable $rows, string $sheet = 'Export'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        $widths = [];
        foreach ($header as $i => $h) {
            $widths[$i] = mb_strlen($h);
        }
        $xmlRows = [self::row(1, $header, bold: true, widths: $widths)];
        $n = 1;
        foreach ($rows as $row) {
            $xmlRows[] = self::row(++$n, array_values($row), bold: false, widths: $widths);
        }
        $cols = '';
        foreach ($widths as $i => $w) {
            $cols .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $i + 1, $i + 1, min(60, max(8, $w + 2)));
        }
        $lastCell = self::column(max(0, count($header) - 1)).$n;

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::escape(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $sheet), 0, 31)).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'</styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="A1:'.$lastCell.'"/>'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>'.$cols.'</cols>'
            .'<sheetData>'.implode('', $xmlRows).'</sheetData>'
            .'<autoFilter ref="A1:'.$lastCell.'"/>'
            .'</worksheet>');
        $zip->close();

        return $path;
    }

    /**
     * @param  array<int, scalar|null>  $values
     * @param  array<int, int>  $widths  largeur maximale vue par colonne, mise à jour au passage
     */
    private static function row(int $n, array $values, bool $bold, array &$widths): string
    {
        $cells = '';
        foreach ($values as $i => $v) {
            $ref = self::column($i).$n;
            $style = $bold ? ' s="1"' : '';
            if ($v === null || $v === '') {
                continue;
            }
            if (is_int($v) || is_float($v)) {
                $cells .= '<c r="'.$ref.'"'.$style.'><v>'.$v.'</v></c>';
                $len = strlen((string) $v);
            } else {
                $text = is_bool($v) ? ($v ? 'Oui' : 'Non') : (string) $v;
                // Caractères de contrôle interdits en XML (hors tabulation et retours à la ligne)
                $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
                $cells .= '<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.self::escape($text).'</t></is></c>';
                $len = mb_strlen($text);
            }
            $widths[$i] = max($widths[$i] ?? 0, $len);
        }

        return '<row r="'.$n.'">'.$cells.'</row>';
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    private static function column(int $index): string
    {
        $name = '';
        for ($i = $index; $i >= 0; $i = intdiv($i, 26) - 1) {
            $name = chr(65 + $i % 26).$name;
        }

        return $name;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
