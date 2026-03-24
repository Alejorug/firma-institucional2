<?php
/**
 * generar.php
 * Recibe datos por POST, genera QR con phpqrcode y PDF con FPDF
 * Compatible con XAMPP (PHP 7.x / 8.x)
 */

// ── Solo acepta POST ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// ── Librerías (ajusta las rutas si cambiaste la estructura) ───────────────────
require_once __DIR__ . '/libs/fpdf/fpdf.php';
require_once __DIR__ . '/libs/phpqrcode/qrlib.php';

// ── Sanitizar ─────────────────────────────────────────────────────────────────
function clean($v) {
    return htmlspecialchars(strip_tags(trim($v ?? '')));
}

// ── Validar campos obligatorios ───────────────────────────────────────────────
$requeridos = ['titulo', 'numero_doc', 'fecha', 'nombre', 'cedula', 'cargo', 'institucion'];
foreach ($requeridos as $c) {
    if (empty($_POST[$c])) {
        header('Location: index.php?error=El+campo+' . urlencode($c) . '+es+requerido');
        exit;
    }
}

// ── Datos ─────────────────────────────────────────────────────────────────────
$titulo       = clean($_POST['titulo']);
$numero_doc   = clean($_POST['numero_doc']);
$fecha        = clean($_POST['fecha']);
$contenido    = clean($_POST['contenido']);
$nombre       = clean($_POST['nombre']);
$cedula       = clean($_POST['cedula']);
$cargo        = clean($_POST['cargo']);
$departamento = clean($_POST['departamento']);
$institucion  = clean($_POST['institucion']);
$email        = clean($_POST['email']);
$telefono     = clean($_POST['telefono']);
$generado_en  = date('Y-m-d H:i:s');

// Hash de verificación (huella única del documento)
$hash = strtoupper(substr(md5($nombre . $cedula . $numero_doc . $fecha), 0, 16));

// ── Fecha larga en español ────────────────────────────────────────────────────
$meses = ['','enero','febrero','marzo','abril','mayo','junio',
          'julio','agosto','septiembre','octubre','noviembre','diciembre'];
$fd = DateTime::createFromFormat('Y-m-d', $fecha);
$fecha_larga = $fd
    ? $fd->format('d') . ' de ' . $meses[(int)$fd->format('m')] . ' de ' . $fd->format('Y')
    : $fecha;

// ── Contenido del QR (firma digital del coordinador) ─────────────────────────
$lineas_qr = [
    "FIRMA DIGITAL",
    "Documento : $numero_doc",
    "Titulo    : $titulo",
    "Fecha     : $fecha_larga",
    "---COORDINADOR---",
    "Nombre    : $nombre",
    "Cedula    : $cedula",
    "Cargo     : $cargo",
];
if ($departamento) $lineas_qr[] = "Area      : $departamento";
$lineas_qr[] = "Institucion: $institucion";
if ($email)    $lineas_qr[] = "Email     : $email";
if ($telefono) $lineas_qr[] = "Telefono  : $telefono";
$lineas_qr[] = "Hash      : $hash";
$lineas_qr[] = "Emitido   : $generado_en";

$qr_texto = implode("\n", $lineas_qr);

// ── Generar imagen QR ─────────────────────────────────────────────────────────
$qr_dir = __DIR__ . '/qr_temp/';
if (!is_dir($qr_dir)) mkdir($qr_dir, 0755, true);

$qr_file = $qr_dir . 'qr_' . $hash . '.png';
QRcode::png($qr_texto, $qr_file, QR_ECLEVEL_M, 6, 2);

if (!file_exists($qr_file)) {
    header('Location: index.php?error=No+se+pudo+generar+el+QR');
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// CLASE PDF PERSONALIZADA
// ─────────────────────────────────────────────────────────────────────────────
class MiPDF extends FPDF
{
    public $inst   = '';
    public $titulo = '';

    // Función para convertir UTF-8 a Latin-1 (FPDF no soporta UTF-8 nativo)
    public function utf8($texto) {
        return mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
    }

    public function Header()
    {
        // Franja azul superior
        $this->SetFillColor(26, 58, 95);
        $this->Rect(0, 0, 210, 30, 'F');

        // Línea dorada
        $this->SetFillColor(212, 175, 55);
        $this->Rect(0, 30, 210, 1.5, 'F');

        // Institución
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(160, 190, 225);
        $this->SetXY(12, 7);
        $this->Cell(0, 5, $this->utf8(strtoupper($this->inst)), 0, 1, 'L');

        // Título del documento
        $this->SetFont('Arial', 'B', 13);
        $this->SetTextColor(255, 255, 255);
        $this->SetXY(12, 14);
        $this->Cell(0, 8, $this->utf8(strtoupper($this->titulo)), 0, 1, 'L');

        $this->SetTextColor(0, 0, 0);
        $this->Ln(10);
    }

    public function Footer()
    {
        $this->SetY(-16);
        $this->SetFillColor(245, 247, 250);
        $this->Rect(0, $this->GetY(), 210, 16, 'F');
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(130, 130, 150);
        $this->Cell(0, 10,
            $this->utf8('Página ' . $this->PageNo() . ' — Documento generado electrónicamente'),
            0, 0, 'C');
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// GENERAR PDF
// ─────────────────────────────────────────────────────────────────────────────
$pdf = new MiPDF('P', 'mm', 'A4');
$pdf->inst   = $institucion;
$pdf->titulo = $titulo;
$pdf->SetMargins(18, 45, 18);
$pdf->SetAutoPageBreak(true, 25);
$pdf->AddPage();

$u = [$pdf, 'utf8']; // shortcut

// ── Bloque: Información del documento ─────────────────────────────────────────
$pdf->SetFillColor(235, 242, 255);
$pdf->SetDrawColor(180, 200, 235);
// Cajita info documento
$pdf->SetFillColor(235, 242, 255);
$pdf->Rect(18, $pdf->GetY(), 174, 22, 'FD');
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(30, 58, 95);
$pdf->SetX(22);
$pdf->Cell(50, 7, $u('N° Documento:'), 0, 0, 'L');
$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(60, 60, 60);
$pdf->Cell(0, 7, $u($numero_doc), 0, 1, 'L');

$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(30, 58, 95);
$pdf->SetX(22);
$pdf->Cell(50, 7, $u('Fecha:'), 0, 0, 'L');
$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(60, 60, 60);
$pdf->Cell(0, 7, $u($fecha_larga), 0, 1, 'L');

$pdf->Ln(6);

// ── Cuerpo del documento ──────────────────────────────────────────────────────
if (!empty($contenido)) {
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetTextColor(26, 58, 95);
    $pdf->Cell(0, 8, $u('DESCRIPCIÓN DEL DOCUMENTO'), 0, 1, 'L');

    $pdf->SetDrawColor(180, 200, 235);
    $pdf->SetFillColor(250, 252, 255);
    $y1 = $pdf->GetY();
    $pdf->SetFont('Arial', '', 10);
    $pdf->SetTextColor(50, 50, 50);
    $pdf->MultiCell(174, 7, $u($contenido), 1, 'J', true);
    $pdf->Ln(8);
}

// ── Sección de firma ──────────────────────────────────────────────────────────
$y_firma = $pdf->GetY();

// Título sección firma
$pdf->SetFont('Arial', 'B', 10);
$pdf->SetTextColor(26, 58, 95);
$pdf->Cell(0, 8, $u('FIRMA DIGITAL DEL COORDINADOR'), 0, 1, 'L');

// Línea separadora
$pdf->SetDrawColor(212, 175, 55);
$pdf->SetLineWidth(0.8);
$pdf->Line(18, $pdf->GetY(), 192, $pdf->GetY());
$pdf->SetLineWidth(0.2);
$pdf->SetDrawColor(0, 0, 0);
$pdf->Ln(5);

$y_bloque = $pdf->GetY();

// Columna izquierda: datos del coordinador
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(30, 58, 95);

$campos = [
    'Nombre'      => $nombre,
    'Cédula / CI' => $cedula,
    'Cargo'       => $cargo,
];
if ($departamento) $campos['Departamento'] = $departamento;
$campos['Institución'] = $institucion;
if ($email)    $campos['Email']    = $email;
if ($telefono) $campos['Teléfono'] = $telefono;

foreach ($campos as $label => $valor) {
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->SetTextColor(30, 58, 95);
    $pdf->SetX(18);
    $pdf->Cell(38, 7, $u($label . ':'), 0, 0, 'L');
    $pdf->SetFont('Arial', '', 9);
    $pdf->SetTextColor(50, 50, 50);
    $pdf->Cell(90, 7, $u($valor), 0, 1, 'L');
}

// Hash de verificación
$pdf->Ln(2);
$pdf->SetFillColor(240, 245, 255);
$pdf->Rect(18, $pdf->GetY(), 128, 10, 'F');
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetTextColor(26, 58, 95);
$pdf->SetX(20);
$pdf->Cell(30, 10, $u('Hash firma:'), 0, 0, 'L');
$pdf->SetFont('Courier', '', 8);
$pdf->SetTextColor(80, 80, 180);
$pdf->Cell(0, 10, $hash, 0, 1, 'L');

// ── Imagen QR (columna derecha) ───────────────────────────────────────────────
$qr_x = 150;
$qr_y = $y_bloque - 2;
$qr_w = 42;

$pdf->Image($qr_file, $qr_x, $qr_y, $qr_w);

// Borde QR
$pdf->SetDrawColor(200, 200, 220);
$pdf->Rect($qr_x - 1, $qr_y - 1, $qr_w + 2, $qr_w + 2);

// Texto bajo el QR
$pdf->SetFont('Arial', 'I', 7);
$pdf->SetTextColor(120, 120, 140);
$pdf->SetXY($qr_x - 1, $qr_y + $qr_w + 2);
$pdf->Cell($qr_w + 2, 5, $u('Escanea para verificar'), 0, 1, 'C');

// ── Línea de firma manuscrita ─────────────────────────────────────────────────
$y_final = max($pdf->GetY(), $qr_y + $qr_w + 10) + 12;
$pdf->SetY($y_final);
$pdf->SetDrawColor(100, 100, 100);
$pdf->SetLineWidth(0.4);
$pdf->Line(18, $pdf->GetY(), 120, $pdf->GetY());
$pdf->Ln(2);
$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(80, 80, 80);
$pdf->SetX(18);
$pdf->Cell(102, 5, $u($nombre . ' — ' . $cargo), 0, 1, 'C');
$pdf->SetX(18);
$pdf->SetFont('Arial', 'I', 8);
$pdf->SetTextColor(130, 130, 130);
$pdf->Cell(102, 5, $u($institucion), 0, 1, 'C');

// ── Pie del bloque: fecha de emisión ─────────────────────────────────────────
$pdf->Ln(6);
$pdf->SetFont('Arial', 'I', 8);
$pdf->SetTextColor(150, 150, 150);
$pdf->Cell(0, 5, $u('Generado electrónicamente el ' . $generado_en), 0, 1, 'R');

// ─────────────────────────────────────────────────────────────────────────────
// SALIDA DEL PDF
// ─────────────────────────────────────────────────────────────────────────────
$pdf_dir = __DIR__ . '/pdf_output/';
if (!is_dir($pdf_dir)) mkdir($pdf_dir, 0755, true);

$nombre_pdf = 'doc_' . $hash . '.pdf';
$pdf_path   = $pdf_dir . $nombre_pdf;

// Guardar en disco
$pdf->Output('F', $pdf_path);

// Limpiar QR temporal
@unlink($qr_file);

// Enviar al navegador para descarga inmediata
if (file_exists($pdf_path)) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombre_pdf . '"');
    header('Content-Length: ' . filesize($pdf_path));
    readfile($pdf_path);
    exit;
} else {
    header('Location: index.php?error=No+se+pudo+crear+el+PDF');
    exit;
}