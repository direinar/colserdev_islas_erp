<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Comprobante contable de conteo en Excel, con las columnas de la plantilla:
 * CUENTA, CONCEPTO, TERCERO, NIT, DÉBITO y CRÉDITO.
 */
class ComprobanteConteoExcelService
{
    private const FORMATO_PESOS = '#,##0;[Red]-#,##0';

    public function __construct(private ComprobanteConteoService $comprobantes) {}

    public function generar(string $desde, string $hasta): Spreadsheet
    {
        $periodo = $this->comprobantes->delPeriodo($desde, $hasta);

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Comprobante conteo');
        $hoja->setCellValue('A1', 'COMPROBANTE CONTABLE DE CONTEO');
        $hoja->setCellValue('A2', 'DESDE '.Carbon::parse($desde)->format('d/m/Y').' HASTA '.Carbon::parse($hasta)->format('d/m/Y'));
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $hoja->fromArray(['FECHA', 'CUENTA', 'CONCEPTO', 'TERCERO', 'NIT', 'DEBITO', 'CREDITO'], null, 'A4');
        $hoja->getStyle('A4:G4')->getFont()->setBold(true);
        $hoja->getStyle('A4:G4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEECE1');

        $fila = 4;
        foreach ($periodo['comprobantes'] as $comprobante) {
            foreach ($comprobante['lineas'] as $linea) {
                $fila++;
                // La fecha del conteo en cada línea; la cuenta y el NIT como texto, para no perder ceros ni formato.
                $hoja->setCellValue('A'.$fila, $comprobante['conteo']->fecha->format('d/m/Y'));
                $hoja->setCellValueExplicit('B'.$fila, (string) $linea['cuenta'], DataType::TYPE_STRING);
                $hoja->setCellValue('C'.$fila, $linea['concepto']);
                $hoja->setCellValue('D'.$fila, $linea['tercero']);
                $hoja->setCellValueExplicit('E'.$fila, (string) $linea['nit'], DataType::TYPE_STRING);
                $hoja->setCellValue('F'.$fila, $linea['debito'] ?: null);
                $hoja->setCellValue('G'.$fila, $linea['credito'] ?: null);
            }
        }

        $fila++;
        $hoja->setCellValue('C'.$fila, 'SUMAS IGUALES');
        $hoja->setCellValue('F'.$fila, $periodo['debito']);
        $hoja->setCellValue('G'.$fila, $periodo['credito']);
        $hoja->getStyle("A{$fila}:G{$fila}")->getFont()->setBold(true);
        $hoja->getStyle("F5:G{$fila}")->getNumberFormat()->setFormatCode(self::FORMATO_PESOS);
        $hoja->getStyle("A4:G{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        foreach (['A' => 12, 'B' => 14, 'C' => 52, 'D' => 32, 'E' => 14, 'F' => 16, 'G' => 16] as $columna => $ancho) {
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }

        return $libro;
    }
}
