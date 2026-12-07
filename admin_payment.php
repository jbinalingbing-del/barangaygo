<?php
/**
 * admin_payment.php
 * -----------------------------------------------------------
 * Admin Payment QR & Document Fees Settings
 * Dito pwedeng mag-upload/magpalit ng QR Code image at mag-set
 * ng bayad (fee) bawat dokumento.
 * -----------------------------------------------------------
 */
session_start();
include "db.php";
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/payment_helper.php";

// Admin access check
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit();
}

$message = "";
$error   = "";

$settings = get_payment_settings($pdo ?? null, $conn ?? null);

// Quick payment verify / unmark action mula sa Payment History table
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["tx_req_id"], $_POST["tx_action"])) {
    $tx_id  = (int)$_POST["tx_req_id"];
    $tx_act = $_POST["tx_action"];
    if ($tx_id > 0 && in_array($tx_act, ["Paid", "Unpaid"], true)) {
        try {
            if ($pdo) {
                if ($tx_act === "Paid") {
                    $pdo->prepare("UPDATE requests SET payment_status = 'Paid', payment_date = COALESCE(payment_date, NOW()) WHERE request_id = ?")
                        ->execute([$tx_id]);
                } else {
                    $pdo->prepare("UPDATE requests SET payment_status = 'Unpaid' WHERE request_id = ?")
                        ->execute([$tx_id]);
                }
            } elseif ($conn) {
                if ($tx_act === "Paid") {
                    $sp = mysqli_prepare($conn, "UPDATE requests SET payment_status = 'Paid', payment_date = COALESCE(payment_date, NOW()) WHERE request_id = ?");
                } else {
                    $sp = mysqli_prepare($conn, "UPDATE requests SET payment_status = 'Unpaid' WHERE request_id = ?");
                }
                mysqli_stmt_bind_param($sp, "i", $tx_id);
                mysqli_stmt_execute($sp);
            }
            $message = "Payment status for Request #$tx_id updated to '$tx_act'.";
        } catch (Exception $e) {
            $error = "DB Error: " . $e->getMessage();
        }
    }
}

// Save Payment QR & Fees (POST)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_settings"])) {
    $payment_method = trim($_POST["payment_method"] ?? "GCash / Maya / QR Ph");
    $account_name   = trim($_POST["account_name"]   ?? "");
    $account_number = trim($_POST["account_number"] ?? "");
    $instructions   = trim($_POST["instructions"]   ?? "");

    $fee_clearance  = max(0.0, round((float)($_POST["fee_barangay_clearance"] ?? 0), 2));
    $fee_residency  = max(0.0, round((float)($_POST["fee_certificate_of_residency"] ?? 0), 2));
    $fee_indigency  = max(0.0, round((float)($_POST["fee_certificate_of_indigency"] ?? 0), 2));
    $fee_business   = max(0.0, round((float)($_POST["fee_business_clearance"] ?? 0), 2));

    $new_qr = $settings["qr_image"] ?? "";

    // Option to remove current QR image
    if (!empty($_POST["remove_qr"])) {
        if ($new_qr !== "" && file_exists(__DIR__ . "/uploads/" . $new_qr)) {
            @unlink(__DIR__ . "/uploads/" . $new_qr);
        }
        $new_qr = "";
    }

    // Upload new QR code image if provided
    if (isset($_FILES["qr_image"]) && $_FILES["qr_image"]["error"] !== UPLOAD_ERR_NO_FILE) {
        [$ok, $uploaded] = save_upload("qr_image", "Payment QR Code", false);
        if ($ok && $uploaded !== "") {
            if ($new_qr !== "" && $new_qr !== $uploaded && file_exists(__DIR__ . "/uploads/" . $new_qr)) {
                @unlink(__DIR__ . "/uploads/" . $new_qr);
            }
            $new_qr = $uploaded;
        } elseif (!$ok) {
            $error = $uploaded;
        }
    }

    if ($error === "") {
        try {
            if ($pdo) {
                $stmt = $pdo->prepare("UPDATE payment_settings SET
                    qr_image = ?, payment_method = ?, account_name = ?, account_number = ?, instructions = ?,
                    fee_barangay_clearance = ?, fee_certificate_of_residency = ?,
                    fee_certificate_of_indigency = ?, fee_business_clearance = ?
                    WHERE id = 1");
                $stmt->execute([
                    $new_qr, $payment_method, $account_name, $account_number, $instructions,
                    $fee_clearance, $fee_residency, $fee_indigency, $fee_business
                ]);
            } elseif ($conn) {
                $stmt = mysqli_prepare($conn, "UPDATE payment_settings SET
                    qr_image = ?, payment_method = ?, account_name = ?, account_number = ?, instructions = ?,
                    fee_barangay_clearance = ?, fee_certificate_of_residency = ?,
                    fee_certificate_of_indigency = ?, fee_business_clearance = ?
                    WHERE id = 1");
                mysqli_stmt_bind_param($stmt, "sssssdddd",
                    $new_qr, $payment_method, $account_name, $account_number, $instructions,
                    $fee_clearance, $fee_residency, $fee_indigency, $fee_business
                );
                mysqli_stmt_execute($stmt);
            }
            $message = "Payment QR and document fees saved successfully!";
            $settings = get_payment_settings($pdo ?? null, $conn ?? null);
        } catch (Exception $e) {
            $error = "DB Error: " . $e->getMessage();
        }
    }
}

$qr_url        = get_qr_image_url($settings);
$has_qr        = ($qr_url !== "");
$has_custom_qr = (!empty($settings["qr_image"]) && file_exists(__DIR__ . "/uploads/" . $settings["qr_image"]));

// Payment History query para ma-check ng Admin kung nagbayad at kailan
$tx_search = trim($_GET["tx_search"] ?? "");
$tx_filter = trim($_GET["tx_status"] ?? "");
$services_map = [
    "barangay_clearance"       => "Barangay Clearance",
    "certificate_of_residency" => "Certificate of Residency",
    "certificate_of_indigency" => "Certificate of Indigency",
    "business_clearance"       => "Barangay Business Clearance",
];
$all_tx = [];
try {
    $tx_sql = "SELECT r.request_id, r.service, r.payment_amount, r.payment_status, r.payment_receipt, r.payment_date, r.created_at,
                      res.resident_id, res.full_name, res.email
               FROM requests r
               JOIN residents res ON res.resident_id = r.resident_id
               ORDER BY COALESCE(r.payment_date, r.created_at) DESC, r.request_id DESC";
    if ($pdo) {
        $all_tx = $pdo->query($tx_sql)->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($conn) {
        $tr = @mysqli_query($conn, $tx_sql);
        if ($tr) {
            while ($row = mysqli_fetch_assoc($tr)) {
                $all_tx[] = $row;
            }
        }
    }
} catch (Exception $e) {}

$tx_rows = [];
$total_verified_income = 0.0;
foreach ($all_tx as $row) {
    $amt = (float)($row["payment_amount"] ?? 0);
    $pst = $row["payment_status"] ?: ($amt <= 0 ? "Free" : "Unpaid");
    if ($pst === "Paid") {
        $total_verified_income += $amt;
    }
    if ($tx_filter !== "" && strcasecmp($pst, $tx_filter) !== 0) {
        continue;
    }
    if ($tx_search !== "") {
        $svc_n = $services_map[$row["service"]] ?? $row["service"];
        $dt_s  = !empty($row["payment_date"]) ? date("M d, Y F j, Y", strtotime($row["payment_date"])) : date("M d, Y F j, Y", strtotime($row["created_at"]));
        $hay   = "#" . $row["request_id"] . " " . $row["request_id"] . " " . $row["full_name"] . " " . $row["email"] . " " . $svc_n . " " . $dt_s;
        if (stripos($hay, $tx_search) === false) {
            continue;
        }
    }
    $tx_rows[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment QR Settings - BarangayGo Admin</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .pay-container {
            width: 100%;
            max-width: 1040px;
            margin: 0 auto;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .pay-grid {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 22px;
            align-items: start;
        }
        .pay-panel {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }
        .pay-panel h2 {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--focus, #7c3aed);
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin: 0 0 16px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e2e8f0;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .qr-preview-box {
            border: 2px dashed #cbd5e1;
            border-radius: 10px;
            padding: 18px;
            text-align: center;
            background: #f8fafc;
            margin-bottom: 16px;
        }
        .qr-preview-box img {
            width: 220px;
            max-width: 100%;
            height: auto;
            border-radius: 8px;
            background: #ffffff;
            padding: 6px;
            border: 1px solid #e2e8f0;
        }
        .pay-field {
            margin-bottom: 14px;
        }
        .pay-field label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 5px;
        }
        .pay-field input[type="text"],
        .pay-field input[type="number"],
        .pay-field textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 0.88rem;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
            box-sizing: border-box;
        }
        .pay-field textarea {
            min-height: 82px;
            resize: vertical;
        }
        .fee-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }
        @media (max-width: 820px) {
            .pay-grid {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 560px) {
            .fee-grid {
                grid-template-columns: 1fr;
            }
            .pay-panel {
                padding: 18px;
            }
        }
        .adm-tx-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.83rem;
            text-align: left;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .adm-tx-table th {
            background: #f8fafc;
            padding: 11px 12px;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            border-bottom: 2px solid #cbd5e1;
        }
        .adm-tx-table td {
            padding: 11px 12px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        .adm-tx-table tr:hover { background: #f8fafc; }
        @media (max-width: 768px) {
            .adm-tx-table thead { display: none; }
            .adm-tx-table, .adm-tx-table tbody, .adm-tx-table tr, .adm-tx-table td {
                display: block;
                width: 100%;
                box-sizing: border-box;
            }
            .adm-tx-table tr { padding: 12px; border-bottom: 2px solid #e2e8f0; }
            .adm-tx-table td { padding: 4px 0; border-bottom: none; }
            .adm-tx-table td::before {
                content: attr(data-label);
                display: block;
                font-size: 0.68rem;
                font-weight: 700;
                color: #64748b;
                text-transform: uppercase;
                margin-bottom: 2px;
            }
        }
    </style>
</head>
<body>

<div class="frame full" style="font-family: 'Verdana', Geneva, Tahoma, sans-serif;">
    <nav class="frame-nav">
        <a href="admin_dashboard.php" class="brand">BarangayGo</a>
        <div class="nav-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="admin_residents.php">Residents</a>
            <a href="admin_history.php">All Requests</a>
            <a href="admin_payment.php" class="active">Payment QR</a>
            <a href="admin_logout.php">Logout</a>
        </div>
    </nav>

    <main class="page-main top" style="justify-content: flex-start;">
        <div class="pay-container">
            <a href="admin_dashboard.php" class="back-link">&larr; Back to Dashboard</a>

            <div style="margin-bottom: 20px;">
                <h1 style="margin: 0; font-size: 1.75rem; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-weight: 700; text-transform: uppercase; letter-spacing: 0.02em;">Payment QR &amp; Document Fees</h1>
                <p class="page-sub" style="margin: 4px 0 0;">Upload your barangay QR code and set the processing fee for each document.</p>
            </div>

            <?php if ($message !== ""): ?>
                <div class="success" role="alert" style="margin-bottom: 18px;"><?= htmlspecialchars($message, ENT_QUOTES); ?></div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="message" role="alert" style="margin-bottom: 18px;"><?= htmlspecialchars($error, ENT_QUOTES); ?></div>
            <?php endif; ?>

            <form method="POST" action="admin_payment.php" enctype="multipart/form-data">
                <input type="hidden" name="save_settings" value="1">
                <div class="pay-grid">

                    <!-- Left: QR Code Image Upload & Preview -->
                    <div class="pay-panel">
                        <h2>QR Code Image</h2>

                        <div class="qr-preview-box">
                            <?php if ($has_qr): ?>
                                <img src="<?= htmlspecialchars($qr_url, ENT_QUOTES); ?>" alt="Current Payment QR" id="qrPreviewImg">
                                <?php if (!$has_custom_qr): ?>
                                    <div style="font-size: 0.72rem; color: #64748b; margin-top: 8px;">Default GCash QR active</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <img src="" alt="QR Preview" id="qrPreviewImg" style="display: none;">
                                <div id="qrEmptyState" style="padding: 28px 10px; color: #64748b; font-size: 0.84rem;">
                                    No QR code uploaded yet.
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="pay-field">
                            <label for="qr_image">Upload / Replace QR Code</label>
                            <input type="file" id="qr_image" name="qr_image" accept="image/jpeg,image/png,image/webp" style="width: 100%; font-family: 'Verdana', Geneva, Tahoma, sans-serif;">
                            <p class="hint" style="margin-top: 4px;">JPG, PNG, or WebP · up to 5 MB.</p>
                        </div>

                        <?php if ($has_custom_qr): ?>
                            <label style="display: flex; align-items: center; gap: 8px; font-size: 0.8rem; color: #b91c1c; cursor: pointer; margin-top: 8px;">
                                <input type="checkbox" name="remove_qr" value="1">
                                Revert to default GCash QR image
                            </label>
                        <?php endif; ?>
                    </div>

                    <!-- Right: Account Details & Document Fees -->
                    <div class="pay-panel">
                        <h2>Account Details &amp; Fees</h2>

                        <div class="pay-field">
                            <label for="payment_method">Payment Channel / Method</label>
                            <input type="text" id="payment_method" name="payment_method"
                                   placeholder="e.g., GCash / Maya / QR Ph"
                                   value="<?= htmlspecialchars($settings["payment_method"], ENT_QUOTES); ?>">
                        </div>

                        <div class="fee-grid">
                            <div class="pay-field">
                                <label for="account_name">Account Name</label>
                                <input type="text" id="account_name" name="account_name"
                                       placeholder="e.g., Barangay Treasurer"
                                       value="<?= htmlspecialchars($settings["account_name"], ENT_QUOTES); ?>">
                            </div>
                            <div class="pay-field">
                                <label for="account_number">Account / Mobile Number (Optional)</label>
                                <input type="text" id="account_number" name="account_number"
                                       placeholder="e.g., 09XXXXXXXXX"
                                       value="<?= htmlspecialchars($settings["account_number"], ENT_QUOTES); ?>">
                            </div>
                        </div>

                        <div class="pay-field">
                            <label for="instructions">Payment Instructions (Shown below QR)</label>
                            <textarea id="instructions" name="instructions"
                                      placeholder="Instructions for residents when scanning the QR code..."><?= htmlspecialchars($settings["instructions"], ENT_QUOTES); ?></textarea>
                        </div>

                        <h2 style="margin-top: 22px;">Document Fees (PHP &#8369;)</h2>
                        <p style="font-size: 0.78rem; color: #64748b; margin: -8px 0 14px;">Set to <strong>0</strong> if the certificate is free (QR code will be hidden for free documents).</p>

                        <div class="fee-grid">
                            <div class="pay-field">
                                <label for="fee_barangay_clearance">Barangay Clearance (&#8369;)</label>
                                <input type="number" step="0.01" min="0" id="fee_barangay_clearance" name="fee_barangay_clearance"
                                       value="<?= htmlspecialchars(number_format((float)$settings["fee_barangay_clearance"], 2, '.', ''), ENT_QUOTES); ?>" required>
                            </div>
                            <div class="pay-field">
                                <label for="fee_certificate_of_residency">Certificate of Residency (&#8369;)</label>
                                <input type="number" step="0.01" min="0" id="fee_certificate_of_residency" name="fee_certificate_of_residency"
                                       value="<?= htmlspecialchars(number_format((float)$settings["fee_certificate_of_residency"], 2, '.', ''), ENT_QUOTES); ?>" required>
                            </div>
                            <div class="pay-field">
                                <label for="fee_certificate_of_indigency">Certificate of Indigency (&#8369;)</label>
                                <input type="number" step="0.01" min="0" id="fee_certificate_of_indigency" name="fee_certificate_of_indigency"
                                       value="<?= htmlspecialchars(number_format((float)$settings["fee_certificate_of_indigency"], 2, '.', ''), ENT_QUOTES); ?>" required>
                            </div>
                            <div class="pay-field">
                                <label for="fee_business_clearance">Barangay Business Clearance (&#8369;)</label>
                                <input type="number" step="0.01" min="0" id="fee_business_clearance" name="fee_business_clearance"
                                       value="<?= htmlspecialchars(number_format((float)$settings["fee_business_clearance"], 2, '.', ''), ENT_QUOTES); ?>" required>
                            </div>
                        </div>

                        <div style="margin-top: 18px; display: flex; justify-content: flex-end;">
                            <button type="submit" class="btn btn-ok" style="min-width: 180px; height: 42px; font-weight: 700; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.85rem;">
                                Save Settings
                            </button>
                        </div>
                    </div>

                </div>
            </form>

            <!-- ========== ADMIN PAYMENT HISTORY & VERIFICATION ========== -->
            <div class="pay-panel" style="margin-top: 24px;" id="payment-history">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #e2e8f0;">
                    <div>
                        <h2 style="margin: 0; border: none; padding: 0;">Payment History &amp; Verification</h2>
                        <div style="font-size: 0.78rem; color: #64748b; margin-top: 3px;">
                            Search residents to check payment status, receipt screenshot, and exact payment date.
                        </div>
                    </div>
                    <div style="background: #dcfce7; color: #166534; padding: 6px 14px; border-radius: 999px; font-size: 0.8rem; font-weight: 700;">
                        Total Verified Paid: &#8369;<?= number_format($total_verified_income, 2); ?>
                    </div>
                </div>

                <form method="GET" action="admin_payment.php#payment-history" style="display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
                    <input type="text" name="tx_search" placeholder="Search resident name, email, Request #, or date..."
                           value="<?= htmlspecialchars($tx_search, ENT_QUOTES); ?>"
                           style="flex: 1; min-width: 210px; height: 38px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.84rem;">
                    <select name="tx_status" onchange="this.form.submit()"
                            style="height: 38px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.84rem; background: #fff;">
                        <option value="">All Statuses</option>
                        <option value="For Verification" <?= $tx_filter === "For Verification" ? "selected" : ""; ?>>For Verification</option>
                        <option value="Paid" <?= $tx_filter === "Paid" ? "selected" : ""; ?>>Paid</option>
                        <option value="Unpaid" <?= $tx_filter === "Unpaid" ? "selected" : ""; ?>>Unpaid</option>
                        <option value="Free" <?= $tx_filter === "Free" ? "selected" : ""; ?>>Free</option>
                    </select>
                    <button type="submit" class="btn" style="height: 38px; padding: 0 16px; font-size: 0.8rem; font-weight: 700;">Search</button>
                    <?php if ($tx_search !== "" || $tx_filter !== ""): ?>
                        <a href="admin_payment.php#payment-history" class="btn-new-request" style="text-decoration: none; height: 38px; line-height: 38px; padding: 0 14px; font-size: 0.8rem;">Reset</a>
                    <?php endif; ?>
                </form>

                <?php if (empty($tx_rows)): ?>
                    <p style="text-align: center; color: #64748b; padding: 24px 10px; margin: 0; font-size: 0.86rem;">No payment transactions found.</p>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table class="adm-tx-table">
                            <thead>
                                <tr>
                                    <th>Req #</th>
                                    <th>Resident</th>
                                    <th>Document</th>
                                    <th>Amount</th>
                                    <th>Date Paid</th>
                                    <th>Status</th>
                                    <th>Receipt</th>
                                    <th style="text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tx_rows as $tr): ?>
                                    <?php
                                        $amt   = (float)($tr["payment_amount"] ?? 0);
                                        $pst   = $tr["payment_status"] ?: ($amt <= 0 ? "Free" : "Unpaid");
                                        $svc_n = $services_map[$tr["service"]] ?? ucwords(str_replace("_", " ", $tr["service"]));
                                        $raw_d = !empty($tr["payment_date"]) ? $tr["payment_date"] : $tr["created_at"];
                                        $d_lbl = $raw_d ? date("M d, Y", strtotime($raw_d)) : "N/A";
                                        $t_lbl = $raw_d ? date("g:i A", strtotime($raw_d)) : "";
                                        $p_css = "background:#fee2e2; color:#991b1b;";
                                        if ($pst === "Paid") $p_css = "background:#dcfce7; color:#166534;";
                                        elseif ($pst === "For Verification") $p_css = "background:#fef3c7; color:#92400e;";
                                        elseif ($pst === "Free") $p_css = "background:#e0f2fe; color:#0369a1;";
                                    ?>
                                    <tr>
                                        <td data-label="Req #" style="font-weight: 700; color: #0f172a;">#<?= (int)$tr["request_id"]; ?></td>
                                        <td data-label="Resident">
                                            <strong style="color: #0f172a;"><?= htmlspecialchars($tr["full_name"], ENT_QUOTES); ?></strong>
                                            <div style="font-size: 0.74rem; color: #64748b;"><?= htmlspecialchars($tr["email"], ENT_QUOTES); ?></div>
                                        </td>
                                        <td data-label="Document"><?= htmlspecialchars($svc_n, ENT_QUOTES); ?></td>
                                        <td data-label="Amount" style="font-weight: 700;"><?= $amt > 0 ? "&#8369;" . number_format($amt, 2) : "FREE"; ?></td>
                                        <td data-label="Date Paid" style="white-space: nowrap;">
                                            <div><?= $d_lbl; ?></div>
                                            <?php if ($t_lbl !== ""): ?>
                                                <div style="font-size: 0.72rem; color: #64748b;"><?= $t_lbl; ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Status">
                                            <span style="display:inline-block; padding:2px 9px; border-radius:999px; font-size:0.72rem; font-weight:700; white-space:nowrap; <?= $p_css; ?>">
                                                <?= htmlspecialchars($pst, ENT_QUOTES); ?>
                                            </span>
                                        </td>
                                        <td data-label="Receipt">
                                            <?php if (!empty($tr["payment_receipt"]) && file_exists(__DIR__ . "/uploads/" . $tr["payment_receipt"])): ?>
                                                <a href="uploads/<?= htmlspecialchars($tr["payment_receipt"], ENT_QUOTES); ?>" target="_blank" title="Click to view full receipt" style="display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                                                    <img src="uploads/<?= htmlspecialchars($tr["payment_receipt"], ENT_QUOTES); ?>" alt="Receipt" style="width: 44px; height: 44px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1;">
                                                    <span style="font-size: 0.74rem; font-weight: 700;">View</span>
                                                </a>
                                            <?php else: ?>
                                                <span style="color: #94a3b8;">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Action" style="text-align: right; white-space: nowrap;">
                                            <div style="display: inline-flex; gap: 6px; align-items: center;">
                                                <?php if ($amt > 0): ?>
                                                    <form method="POST" action="admin_payment.php#payment-history" style="margin: 0; display: inline;">
                                                        <input type="hidden" name="tx_req_id" value="<?= (int)$tr["request_id"]; ?>">
                                                        <?php if ($pst !== "Paid"): ?>
                                                            <button type="submit" name="tx_action" value="Paid" class="btn btn-ok" style="height: 28px; padding: 0 10px; font-size: 0.72rem; font-weight: 700;">Mark Paid</button>
                                                        <?php else: ?>
                                                            <button type="submit" name="tx_action" value="Unpaid" class="btn" style="height: 28px; padding: 0 10px; font-size: 0.72rem; background: #64748b; border-color: #64748b;">Unpaid</button>
                                                        <?php endif; ?>
                                                    </form>
                                                <?php endif; ?>
                                                <a href="admin_view.php?id=<?= (int)$tr["request_id"]; ?>" class="btn" style="height: 28px; padding: 0 10px; font-size: 0.72rem; text-decoration: none;">Details</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<script>
// Live preview ng piniling QR image bago i-save
var qrInput = document.getElementById('qr_image');
var qrImg   = document.getElementById('qrPreviewImg');
var qrEmpty = document.getElementById('qrEmptyState');

if (qrInput) {
    qrInput.addEventListener('change', function () {
        if (this.files && this.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) {
                qrImg.src = e.target.result;
                qrImg.style.display = 'inline-block';
                if (qrEmpty) qrEmpty.style.display = 'none';
            };
            reader.readAsDataURL(this.files[0]);
        }
    });
}
</script>

</body>
</html>
