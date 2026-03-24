<?php
require('vendor/autoload.php');
require('firmas/fpdf/fpdf.php');

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

$qr = new QrCode('prueba exitosa');
$writer = new PngWriter();
$result = $writer->write($qr);
$result->saveToFile('test_qr.png');

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Prueba exitosa', 0, 1, 'C');
$pdf->Output('F', 'test.pdf');

echo "Todo funciona!\n";