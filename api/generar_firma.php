<?php
require(__DIR__ . '/../vendor/autoload.php');
require(__DIR__ . '/../fpdf/fpdf.php');

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

// ─── CABECERAS ─────────────────────────────────────────────────
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// ─── 1. DETECTAR MÉTODO Y OBTENER DATOS ────────────────────────
function obtenerDatos(): array
{
    $metodo = $_SERVER['REQUEST_METHOD'];

    if ($metodo === 'POST') {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (str_contains($contentType, 'application/json')) {
            $body = file_get_contents('php://input');
            $data = json_decode($body, true);
        } else {
            $data = $_POST;
        }

    } elseif ($metodo === 'GET') {
        $data = $_GET;

    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Método no permitido. Use GET o POST.']);
        exit;
    }

    return $data ?? [];
}

// ─── 2. VALIDAR CAMPOS REQUERIDOS ──────────────────────────────
function validarDatos(array $data): array
{
    $requeridos = ['cedula', 'nombre', 'cargo', 'institucion'];
    $errores    = [];

    foreach ($requeridos as $campo) {
        if (empty($data[$campo])) {
            $errores[] = "El campo '$campo' es requerido.";
        }
    }

    if (!empty($data['cedula']) && !ctype_digit($data['cedula'])) {
        $errores[] = "La cédula debe contener solo números.";
    }

    return $errores;
}

// ─── 3. CREAR RUTA DE CARPETAS ─────────────────────────────────
function crearRutaFirma(string $cedula): string
{
    $ruta = implode(DIRECTORY_SEPARATOR, [
        dirname(__DIR__),
        'firmas',
        $cedula,
        'archivo',
    ]);

    if (!is_dir($ruta)) {
        mkdir($ruta, 0755, true);
    }

    return $ruta;
}

// ─── 4. GENERAR Y GUARDAR QR ───────────────────────────────────
function generarQR(array $firma): string
{
    $ruta    = crearRutaFirma($firma['cedula']);
    $archivo = $ruta . DIRECTORY_SEPARATOR . 'firma_qr.png';

    if (file_exists($archivo)) {
        return $archivo;
    }

    $qrCode = new \Endroid\QrCode\QrCode(
        data: json_encode($firma),
        size: 300,
        margin: 10
    );

    $writer = new \Endroid\QrCode\Writer\PngWriter();
    $result = $writer->write($qrCode);
    $result->saveToFile($archivo);

    return $archivo;
}

// ─── 5. GENERAR PDF ────────────────────────────────────────────
function generarPDF(array $firma, string $qrPath): string
{
    $pdf = new FPDF();
    $pdf->AddPage();

    // Título
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(0, 10, 'CERTIFICADO INSTITUCIONAL', 0, 1, 'C');
    $pdf->Ln(10);

    // Datos
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(0, 8, 'Se certifica que:', 0, 1);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 8, strtoupper($firma['nombre']), 0, 1);
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(0, 8, 'C.I.: '       . $firma['cedula'],       0, 1);
    $pdf->Cell(0, 8, 'Cargo: '      . $firma['cargo'],        0, 1);
    $pdf->Cell(0, 8, 'Institución: '. $firma['institucion'],  0, 1);
    $pdf->Cell(0, 8, 'Emitido: '    . $firma['fecha_emision'],0, 1);
    $pdf->Cell(0, 8, 'Expira: '     . $firma['expira'],       0, 1);
    $pdf->Cell(0, 8, 'Código: '     . $firma['cod_doc'],      0, 1);

    // ─── QR como firma en esquina inferior derecha ───
    $pageW  = $pdf->GetPageWidth();
    $qrSize = 35;
    $margen = 10;
    $x = $pageW - $qrSize - $margen;
    $y = 230;

    $pdf->SetDrawColor(180, 180, 180);
    $pdf->Rect($x - 2, $y - 6, $qrSize + 4, $qrSize + 14);
    $pdf->Image($qrPath, $x, $y, $qrSize, $qrSize, 'PNG');

    $pdf->SetFont('Arial', '', 6);
    $pdf->SetXY($x - 2, $y + $qrSize + 1);
    $pdf->Cell($qrSize + 4, 3, $firma['institucion'], 0, 1, 'C');
    $pdf->SetXY($x - 2, $y + $qrSize + 4);
    $pdf->Cell($qrSize + 4, 3, 'Cod: ' . $firma['cod_doc'], 0, 1, 'C');

    // Guardar PDF en la misma carpeta
    $rutaPDF = crearRutaFirma($firma['cedula'])
             . DIRECTORY_SEPARATOR
             . 'certificado.pdf';

    $pdf->Output('F', $rutaPDF);

    return $rutaPDF;
}

// ════════════════════════════════════════════════════════════════
//  FLUJO PRINCIPAL
// ════════════════════════════════════════════════════════════════
try {
    $data = obtenerDatos();

    $errores = validarDatos($data);
    if (!empty($errores)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'errores' => $errores]);
        exit;
    }

    $firma = [
        'cedula'        => $data['cedula'],
        'nombre'        => $data['nombre'],
        'cargo'         => $data['cargo'],
        'institucion'   => $data['institucion'],
        'fecha_emision' => date('Y-m-d'),
        'expira'        => date('Y-m-d', strtotime('+1 year')),
        'cod_doc'       => 'DOC-' . $data['cedula'] . '-' . date('Ymd'),
    ];

    $firma['hash'] = hash('sha256', implode('|', [
        $firma['cedula'],
        $firma['nombre'],
        $firma['cod_doc'],
    ]));

    $firma['verificar_en'] = 'https://tuinstitucion.gob.ec/verificar/' . $firma['cod_doc'];

    $qrPath  = generarQR($firma);
    $pdfPath = generarPDF($firma, $qrPath);

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'mensaje' => 'Firma generada correctamente.',
        'cedula'  => $firma['cedula'],
        'cod_doc' => $firma['cod_doc'],
        'rutas'   => [
            'qr'  => str_replace(dirname(__DIR__), '', $qrPath),
            'pdf' => str_replace(dirname(__DIR__), '', $pdfPath),
        ],
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ]);
}
?>