<?php
// =============================================================================
// document_generator.php - Automatic PDF Document Generator using FPDF
// =============================================================================

define('FPDF_FONTPATH', __DIR__ . '/font/');
require_once __DIR__ . '/fpdf.php';

class PDF_Certificate extends FPDF {
    function Header() {
        // Border frame
        $this->SetLineWidth(0.8);
        $this->SetDrawColor(30, 58, 138); // #1e3a8a
        $this->Rect(10, 10, 190, 277);
        $this->SetLineWidth(0.3);
        $this->Rect(12, 12, 186, 273);
    }

    protected function _loadfont($path) {
        if (!file_exists($path)) {
            $basename = basename($path, '.json');
            $name = ucfirst(str_replace(['b', 'i', 'bi'], '', $basename));
            if ($name === 'Helvetica' || $name === 'Arial') $name = 'Helvetica';
            else $name = 'Times';

            $cw = [];
            for($i=0;$i<=255;$i++) {
                $cw[$i] = 600;
            }
            return [
                'name' => $name,
                'type' => 'core',
                'up' => -100,
                'ut' => 50,
                'cw' => $cw,
                'enc' => 'cp1252',
                'subsetted' => false
            ];
        }
        return parent::_loadfont($path);
    }
}

function auto_generate_request_document($request_id, $conn, $pdo) {
    if ($request_id <= 0) return false;

    $req = null;

    try {
        if ($pdo) {
            $stmt = $pdo->prepare("SELECT r.*, res.full_name, res.birthday, res.age, res.sex, res.civil_status, res.street, res.barangay, res.city, res.province
                                   FROM requests r
                                   JOIN residents res ON res.resident_id = r.resident_id
                                   WHERE r.request_id = ?");
            $stmt->execute([$request_id]);
            $req = $stmt->fetch();
        } elseif ($conn) {
            $stmt = mysqli_prepare($conn, "SELECT r.*, res.full_name, res.birthday, res.age, res.sex, res.civil_status, res.street, res.barangay, res.city, res.province
                                           FROM requests r
                                           JOIN residents res ON res.resident_id = r.resident_id
                                           WHERE r.request_id = ?");
            mysqli_stmt_bind_param($stmt, "i", $request_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $req = mysqli_fetch_assoc($result);
        }
    } catch (Exception $e) {
        return false;
    }

    if (!$req) return false;

    $service_key  = $req["service"];
    $full_name    = strtoupper($req["full_name"]);
    $age          = (int)($req["age"] ?? 0);
    $civil_status = $req["civil_status"] ?? "Single";
    $street       = $req["street"] ?? "";
    $barangay     = $req["barangay"] ?? "BarangayGo";
    $city         = $req["city"] ?? "General Trias";
    $address      = ($req["street"] ? $req["street"] . ", " : "") . ($req["barangay"] ?: "BarangayGo") . ", " . ($req["city"] ?: "General Trias");
    $purpose      = strtoupper($req["purpose"] ?? "LEGAL PURPOSE");
    $current_day  = date("j");
    $current_month_year = date("F, Y");
    $current_year = date("Y");
    $control_no   = "BRG-" . $current_year . "-" . str_pad((string)$request_id, 5, "0", STR_PAD_LEFT);

    $pdf = new PDF_Certificate('P', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetAutoPageBreak(false);
    $pdf->SetY(18);
    $pdf->SetLeftMargin(20);
    $pdf->SetRightMargin(20);

    // Header info (Using Arial for clean, professional headers)
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 5, 'Republic of the Philippines', 0, 1, 'C');
    $pdf->Cell(0, 5, 'Province of Cavite / Laguna', 0, 1, 'C');
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->Cell(0, 5, 'Municipality of ' . strtoupper($city), 0, 1, 'C');
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->SetTextColor(30, 58, 138);
    $pdf->Cell(0, 6, 'OFFICE OF THE PUNONG BARANGAY', 0, 1, 'C');
    $pdf->SetTextColor(0, 0, 0);

    // Divider line
    $pdf->SetLineWidth(0.5);
    $pdf->SetDrawColor(30, 58, 138);
    $pdf->Line(20, 42, 190, 42);
    $pdf->Ln(10);

    // Title & Control No (Arial Bold for prominent document titles)
    $pdf->SetFont('Arial', 'B', 15);
    $pdf->SetTextColor(30, 58, 138);
    if ($service_key === "certificate_of_residency") {
        $pdf->Cell(0, 8, 'CERTIFICATE OF RESIDENCY', 0, 1, 'C');
    } elseif ($service_key === "certificate_of_indigency") {
        $pdf->Cell(0, 8, 'CERTIFICATE OF INDIGENCY', 0, 1, 'C');
    } elseif ($service_key === "business_clearance") {
        $pdf->Cell(0, 8, 'BARANGAY BUSINESS CLEARANCE', 0, 1, 'C');
    } else {
        $pdf->Cell(0, 8, 'BARANGAY CLEARANCE', 0, 1, 'C');
    }
    $pdf->SetTextColor(0, 0, 0);

    $pdf->SetX(20);
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(0, 6, 'Control No.: ' . $control_no, 0, 1, 'L');
    $pdf->Ln(4);

    // Salutation
    $pdf->SetX(20);
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->Cell(0, 6, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
    $pdf->Ln(2);

    // Body text (Using Times New Roman for formal, official legal text)
    $pdf->SetFont('Times', '', 12);
    $pdf->SetLeftMargin(20);
    $pdf->SetRightMargin(20);

    if ($service_key === "certificate_of_residency") {
        $years = (int)($req["years_of_residency"] ?? 1);
        $text1 = "THIS IS TO CERTIFY that " . $full_name . ", of legal age, " . $civil_status . ", Filipino citizen, born on " . ($req["birthday"] ?: "N/A") . ", is a BONAFIDE RESIDENT of " . $address . ".";
        $pdf->MultiCell(0, 7, $text1, 0, 'J');
        $pdf->Ln(4);
        $text2 = "THIS FURTHER CERTIFIES that based on the records of this Barangay and personal verification, the above-named person has been continuously residing at the aforementioned address for " . $years . " year(s) up to the present, and is known in this community to be a peaceful and law-abiding resident.";
        $pdf->MultiCell(0, 7, $text2, 0, 'J');
        $pdf->Ln(4);
        $text3 = "This certification is hereby issued upon the request of the above-named person for " . $purpose . " and for whatever legal purpose it may serve.";
        $pdf->MultiCell(0, 7, $text3, 0, 'J');
    } elseif ($service_key === "certificate_of_indigency") {
        $text1 = "THIS IS TO CERTIFY that " . $full_name . ", of legal age, " . $civil_status . ", Filipino citizen, is a bonafide resident of " . $address . ".";
        $pdf->MultiCell(0, 7, $text1, 0, 'J');
        $pdf->Ln(4);
        $text2 = "THIS FURTHER CERTIFIES that the above-named person belongs to an INDIGENT FAMILY in this Barangay whose total household income is barely sufficient to meet their basic daily needs and falls below the poverty threshold, and has no sufficient financial means to defray the expenses required for their intended purpose.";
        $pdf->MultiCell(0, 7, $text2, 0, 'J');
        $pdf->Ln(4);
        $text3 = "This certification is being issued upon the request of the above-named person to support his/her application/request for " . $purpose . " for himself/herself.";
        $pdf->MultiCell(0, 7, $text3, 0, 'J');
    } elseif ($service_key === "business_clearance") {
        $b_name = strtoupper($req["business_name"] ?? "N/A");
        $b_type = strtoupper($req["business_type"] ?? "N/A");
        $b_addr = strtoupper($req["business_address"] ?? $address);

        $text1 = "THIS IS TO CERTIFY that the business or trade activity described below is hereby granted clearance to operate within the territorial jurisdiction of this Barangay, subject to compliance with existing Barangay Ordinances, City/Municipal Laws, and National Regulations:";
        $pdf->MultiCell(0, 7, $text1, 0, 'J');
        $pdf->Ln(4);

        // Table details
        $pdf->SetFont('Times', 'B', 11);
        $pdf->Cell(65, 6, 'BUSINESS / TRADE NAME:', 0, 0);
        $pdf->SetFont('Times', '', 11);
        $pdf->Cell(0, 6, $b_name, 0, 1);

        $pdf->SetFont('Times', 'B', 11);
        $pdf->Cell(65, 6, 'NATURE / KIND OF BUSINESS:', 0, 0);
        $pdf->SetFont('Times', '', 11);
        $pdf->Cell(0, 6, $b_type, 0, 1);

        $pdf->SetFont('Times', 'B', 11);
        $pdf->Cell(65, 6, 'BUSINESS ADDRESS:', 0, 0);
        $pdf->SetFont('Times', '', 11);
        $pdf->Cell(0, 6, $b_addr, 0, 1);

        $pdf->SetFont('Times', 'B', 11);
        $pdf->Cell(65, 6, 'OWNER / PROPRIETOR / CORP.:', 0, 0);
        $pdf->SetFont('Times', '', 11);
        $pdf->Cell(0, 6, $full_name, 0, 1);
        $pdf->Ln(4);

        $pdf->SetFont('Times', '', 12);
        $text2 = "THIS FURTHER CERTIFIES that the said business establishment poses no hazard to public health, safety, peace and order, or sanitation in the community, and that this office interposes NO OBJECTION to the issuance of the corresponding Mayor's / Business Permit by the City/Municipal Business Permits and Licensing Office (BPLO).";
        $pdf->MultiCell(0, 7, $text2, 0, 'J');
    } else {
        $text1 = "THIS IS TO CERTIFY that " . $full_name . ", of legal age, " . $civil_status . ", Filipino citizen, born on " . ($req["birthday"] ?: "N/A") . ", is a bonafide resident of " . $address . ".";
        $pdf->MultiCell(0, 7, $text1, 0, 'J');
        $pdf->Ln(4);
        $text2 = "FURTHER CERTIFIES that based on the records of this office, the above-named person is known to be of good moral character, a law-abiding citizen, and has NO DEROGATORY RECORD or pending case filed against him/her in this Barangay as of the date of issuance.";
        $pdf->MultiCell(0, 7, $text2, 0, 'J');
        $pdf->Ln(4);
        $text3 = "This clearance is hereby issued upon the request of the above-named person for " . $purpose . " and for whatever legal purpose it may serve.";
        $pdf->MultiCell(0, 7, $text3, 0, 'J');
    }

    $pdf->Ln(4);
    $issued_text = "ISSUED this " . $current_day . " day of " . $current_month_year . " at the Office of the Punong Barangay, Barangay " . $barangay . ", " . $city . ", Philippines.";
    $pdf->MultiCell(0, 7, $issued_text, 0, 'J');

    // Left side additional details (Attested by, Cedula, O.R.) - Auto-filled with official details
    $sec_name  = !empty($req['secretary_name']) ? $req['secretary_name'] : 'BENEDICT JOHN S. FORTALAZA';
    $res_cert  = (!empty($req['res_cert_no']) && strpos($req['res_cert_no'], '_') === false) ? $req['res_cert_no'] : 'CTC-' . $current_year . '-001029';
    $issued_on = !empty($req['issued_on']) ? $req['issued_on'] : (!empty($req['created_at']) ? date("F j, Y", strtotime($req['created_at'])) : date("F j, Y"));
    $or_no_val = (!empty($req['or_no']) && strpos($req['or_no'], '_') === false) ? $req['or_no'] : 'OR-' . $current_year . '-' . str_pad((string)$request_id, 5, '0', STR_PAD_LEFT);

    if ($service_key === 'certificate_of_indigency') {
        $amt_val = 'FREE / EXEMPTED';
    } else {
        $amt_val = (isset($req['payment_amount']) && $req['payment_amount'] > 0) ? 'Php ' . number_format($req['payment_amount'], 2) : 'Php 50.00';
    }

    // Safe signature conversion to JPEG (avoids FPDF alpha channel / transparent PNG errors)
    $sig_jpg = __DIR__ . '/barangaygo/signature.jpg';
    $sig_png = __DIR__ . '/barangaygo/signature.png';
    if (!file_exists($sig_jpg) && file_exists($sig_png)) {
        $img = @imagecreatefrompng($sig_png);
        if ($img) {
            $w = imagesx($img);
            $h = imagesy($img);
            $bg = imagecreatetruecolor($w, $h);
            $white = imagecolorallocate($bg, 255, 255, 255);
            imagefilledrectangle($bg, 0, 0, $w, $h, $white);
            imagecopy($bg, $img, 0, 0, 0, 0, $w, $h);
            imagejpeg($bg, $sig_jpg, 90);
            imagedestroy($img);
            imagedestroy($bg);
        }
    }
    $final_sig = file_exists($sig_jpg) ? $sig_jpg : (file_exists($sig_png) ? $sig_png : '');

    // Secretary Signature (Left Side)
    $pdf->SetXY(20, 192);
    $pdf->SetFont('Arial', '', 9);
    $pdf->Cell(80, 5, 'Attested by: ' . $sec_name, 0, 1, 'L');
    $pdf->SetX(20);
    $pdf->Cell(80, 5, '              Barangay Secretary', 0, 1, 'L');
    $pdf->Ln(2);
    $pdf->SetX(20);
    $pdf->Cell(80, 5, 'Res. Cert. No.: ' . $res_cert, 0, 1, 'L');
    $pdf->SetX(20);
    $pdf->Cell(80, 5, 'Issued on: ' . $issued_on, 0, 1, 'L');
    $pdf->SetX(20);
    $pdf->Cell(80, 5, 'O.R. No.: ' . $or_no_val . '   Amt: ' . $amt_val, 0, 1, 'L');

    // Applicant signature line (bottom left)
    $pdf->SetXY(20, 228);
    $pdf->Cell(70, 5, '_______________________________', 0, 1, 'C');
    $pdf->SetX(20);
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(70, 4, "Applicant's Signature Over Printed Name", 0, 1, 'C');

    // Signature section (Right aligned - Punong Barangay)
    $pdf->SetXY(120, 192);
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(70, 5, 'APPROVED BY:', 0, 1, 'C');

    if ($final_sig && file_exists($final_sig)) {
        try {
            $pdf->Image($final_sig, 135, 202, 40);
        } catch (Exception $e) {}
    }

    $pdf->SetXY(120, 228);
    $pdf->Cell(70, 5, 'HON. PUNONG BARANGAY', 'T', 1, 'C');
    $pdf->SetFont('Times', '', 9);
    $pdf->SetX(120);
    $pdf->Cell(70, 4, 'Punong Barangay', 0, 1, 'C');

    // Footer notice & conditions
    $pdf->SetXY(20, 246);
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(0, 5, 'IMPORTANT NOTICE / CONDITIONS:', 0, 1, 'L');
    $pdf->SetFont('Times', '', 8.5);
    $pdf->Cell(0, 4, '- Valid for six (6) months from the date of issue.', 0, 1, 'L');
    $pdf->Cell(0, 4, '- Not valid without the official Barangay Dry Seal.', 0, 1, 'L');
    $pdf->Cell(0, 4, '- Any erasure or alteration invalidates this certificate.', 0, 1, 'L');

    // Bottom footnote
    $pdf->SetXY(20, 274);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(90, 4, 'System Generated via BarangayGo - Request ID #' . $request_id, 0, 0, 'L');
    $pdf->Cell(90, 4, 'Control No: ' . $control_no, 0, 1, 'R');

    $doc_dir = __DIR__ . "/uploads/documents/";
    if (!is_dir($doc_dir)) {
        mkdir($doc_dir, 0755, true);
    }

    $filename = "req" . $request_id . "_auto.pdf";
    $pdf->Output('F', $doc_dir . $filename);

    try {
        if ($pdo) {
            $pdo->prepare("UPDATE requests SET document_file = ? WHERE request_id = ?")->execute([$filename, $request_id]);
        } elseif ($conn) {
            $up = mysqli_prepare($conn, "UPDATE requests SET document_file = ? WHERE request_id = ?");
            mysqli_stmt_bind_param($up, "si", $filename, $request_id);
            mysqli_stmt_execute($up);
        }
        return true;
    } catch (Exception $e) {
        return false;
    }
}
