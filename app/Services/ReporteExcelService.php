<?php

namespace App\Services;

use Carbon\Carbon;
use Phar;
use PharData;
use RuntimeException;
use XMLWriter;

class ReporteExcelService
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function generar(array $reporte, Carbon $desde, Carbon $hasta): string
    {
        $resumen = [
            ['Concepto', 'Valor'],
            ['Reporte', $reporte['titulo']],
            ['Desde', $desde->toDateString()],
            ['Hasta', $hasta->toDateString()],
            ['Filas de detalle', count($reporte['filas'])],
        ];
        foreach (($reporte['criterios'] ?? []) as $etiqueta => $valor) {
            $resumen[] = [$etiqueta, $valor];
        }
        foreach (($reporte['resumen'] ?? []) as $etiqueta => $valor) {
            $resumen[] = [$etiqueta, $valor];
        }
        if (isset($reporte['nota'])) {
            $resumen[] = ['Nota', $reporte['nota']];
        }

        $temporal = tempnam(sys_get_temp_dir(), 'df-xlsx-');
        if ($temporal === false) {
            throw new RuntimeException('No se pudo reservar un archivo temporal para Excel.');
        }
        $ruta = $temporal.'.zip';
        try {
            $zip = new PharData($ruta, 0, null, Phar::ZIP);
            foreach ($this->componentes() as $nombre => $contenido) {
                $zip->addFromString($nombre, $contenido);
            }
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->hoja($resumen, false));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->hoja([$reporte['columnas'], ...$reporte['filas']], true));
            unset($zip);

            $contenido = file_get_contents($ruta);
            if ($contenido === false) {
                throw new RuntimeException('No se pudo leer el archivo Excel generado.');
            }

            return $contenido;
        } finally {
            unset($zip);
            if (is_file($ruta)) {
                unlink($ruta);
            }
            unlink($temporal);
        }
    }

    private function hoja(array $filas, bool $detalle): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'worksheet', self::NS);
        $xml->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        $xml->startElement('cols');
        $xml->startElement('col');
        $xml->writeAttribute('min', '1');
        $xml->writeAttribute('max', (string) count($filas[0]));
        $xml->writeAttribute('width', $detalle ? '24' : '52');
        $xml->writeAttribute('customWidth', '1');
        $xml->endElement();
        $xml->endElement();
        $xml->startElement('sheetData');
        foreach ($filas as $indice => $fila) {
            $xml->startElement('row');
            foreach ($fila as $valor) {
                $xml->startElement('c');
                if ($indice === 0) {
                    $xml->writeAttribute('s', '1');
                }
                if (is_int($valor) || is_float($valor)) {
                    $xml->writeElement('v', (string) $valor);
                } else {
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->startElement('t');
                    $xml->writeAttribute('xml:space', 'preserve');
                    $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', (string) $valor);
                    $xml->text(preg_replace('/_(?=x[0-9A-Fa-f]{4}_)/', '_x005F_', $texto ?? '') ?? '');
                    $xml->endElement();
                    $xml->endElement();
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function componentes(): array
    {
        return [
            '[Content_Types].xml' => <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                  <Default Extension="xml" ContentType="application/xml"/>
                  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                  <Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
                </Types>
                XML,
            '_rels/.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                </Relationships>
                XML,
            'xl/workbook.xml' => <<<'XML'
                <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                  <sheets><sheet name="Resumen" sheetId="1" r:id="rId1"/><sheet name="Detalle" sheetId="2" r:id="rId2"/></sheets>
                </workbook>
                XML,
            'xl/_rels/workbook.xml.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>
                  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
                </Relationships>
                XML,
            'xl/styles.xml' => <<<'XML'
                <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                  <fonts count="2"><font><name val="Calibri"/><sz val="11"/></font><font><b/><color rgb="FFFFFFFF"/><name val="Calibri"/><sz val="11"/></font></fonts>
                  <fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill></fills>
                  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
                  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                  <cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>
                  <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
                </styleSheet>
                XML,
        ];
    }
}
