<?php
/**
 * transactions.php
 * -----------------------------------------------------------
 * Resident Payment History / Transactions Page
 * Dito makikita at mahahanap ng residente ang lahat ng kanilang
 * payment transactions, halaga, eksaktong petsa at oras ng bayad,
 * payment status, at uploaded receipt screenshot.
 * -----------------------------------------------------------
 */
session_start();
include "db.php";

if (!isset($_SESSION["resident_id"])) {
    header("Location: login.php");
    exit();
}

$resident_id = (int)$_SESSION["resident_id"];

$services_map = [
    "barangay_clearance"       => "Barangay Clearance",
    "certificate_of_residency" => "Certificate of Residency",
    "certificate_of_indigency" => "Certificate of Indigency",
    "business_clearance"       => "Barangay Business Clearance",
];

$req_badge_map = [
    "Pending"    => "badge-pending",
    "In Process" => "badge-approved",
    "Paid"       => "badge-approved",
    "Approved"   => "badge-approved",
    "Ready"      => "badge-ready",
    "Released"   => "badge-released",
    "Rejected"   => "badge-rejected",
];

$search        = trim($_GET["search"] ?? "");
$filter_status = trim($_GET["payment_status"] ?? "");

$all_rows = [];
$error    = "";

try {
    if ($pdo) {
        $stmt = $pdo->prepare("SELECT request_id, service, purpose, status, payment_amount, payment_status, payment_receipt, payment_date, created_at
                               FROM requests
                               WHERE resident_id = ?
                               ORDER BY COALESCE(payment_date, created_at) DESC, request_id DESC");
        $stmt->execute([$resident_id]);
        $all_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($conn) {
        $stmt = mysqli_prepare($conn, "SELECT request_id, service, purpose, status, payment_amount, payment_status, payment_receipt, payment_date, created_at
                                       FROM requests
                                       WHERE resident_id = ?
                                       ORDER BY COALESCE(payment_date, created_at) DESC, request_id DESC");
        mysqli_stmt_bind_param($stmt, "i", $resident_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $all_rows[] = $row;
        }
    }
} catch (Exception $e) {
    $error = "Unable to load payment history: " . $e->getMessage();
}

// Summary counts mula sa lahat ng transactions ng residente
$total_tx       = count($all_rows);
$total_paid_amt = 0.0;
$count_paid     = 0;
$count_verify   = 0;

foreach ($all_rows as $item) {
    $amt = (float)($item["payment_amount"] ?? 0);
    $pst = $item["payment_status"] ?: ($amt <= 0 ? "Free" : "Unpaid");
    if ($pst === "Paid") {
        $count_paid++;
        $total_paid_amt += $amt;
    } elseif ($pst === "For Verification") {
        $count_verify++;
    }
}

// I-filter ang listahan ayon sa search at status filter
$transactions = [];
foreach ($all_rows as $item) {
    $amt      = (float)($item["payment_amount"] ?? 0);
    $pst      = $item["payment_status"] ?: ($amt <= 0 ? "Free" : "Unpaid");
    $svc_name = $services_map[$item["service"]] ?? ucwords(str_replace("_", " ", $item["service"]));
    $raw_dt   = !empty($item["payment_date"]) ? $item["payment_date"] : $item["created_at"];
    $date_str = $raw_dt ? date("M d, Y F j, Y", strtotime($raw_dt)) : "";

    if ($filter_status !== "" && strcasecmp($pst, $filter_status) !== 0) {
        continue;
    }

    if ($search !== "") {
        $haystack = "#" . $item["request_id"] . " " . $item["request_id"] . " " . $svc_name . " " . ($item["purpose"] ?? "") . " " . $pst . " " . $date_str;
        if (stripos($haystack, $search) === false) {
            continue;
        }
    }

    $transactions[] = $item;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment History &amp; Transactions - BarangayGo</title>
    <link rel="stylesheet" href="styles.css?v=1796827805">
    <style>
        .tx-wrap {
            width: 100%;
            max-width: 1180px;
            margin: 0 auto;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .tx-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        .tx-stat-card {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 16px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        }
        .tx-stat-card .num {
            display: block;
            font-size: 1.55rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.1;
            margin-bottom: 6px;
        }
        .tx-stat-card .lbl {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
        }
        .tx-filter {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }
        .tx-filter input[type="text"],
        .tx-filter select {
            height: 40px;
            padding: 0 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 0.85rem;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
            background: #ffffff;
            color: #0f172a;
        }
        .tx-filter input[type="text"] {
            flex: 1;
            min-width: 220px;
        }
        .tx-table-wrap {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .tx-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
            text-align: left;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .tx-table th {
            background: #f8fafc;
            padding: 13px 16px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            border-bottom: 2px solid #cbd5e1;
        }
        .tx-table td {
            padding: 13px 16px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        .tx-table tr:hover {
            background: #f8fafc;
        }
        .pay-pill {
            display: inline-block;
            padding: 3px 11px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .pay-paid   { background: #dcfce7; color: #166534; }
        .pay-verify { background: #fef3c7; color: #92400e; }
        .pay-unpaid { background: #fee2e2; color: #991b1b; }
        .pay-free   { background: #e0f2fe; color: #0369a1; }

        @media (max-width: 768px) {
            .tx-stats {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            .tx-filter {
                flex-direction: column;
            }
            .tx-filter input[type="text"],
            .tx-filter select,
            .tx-filter button,
            .tx-filter a {
                width: 100% !important;
                min-width: 0 !important;
                box-sizing: border-box;
                text-align: center;
            }
            .tx-table thead { display: none; }
            .tx-table, .tx-table tbody, .tx-table tr, .tx-table td {
                display: block;
                width: 100%;
                box-sizing: border-box;
            }
            .tx-table tr {
                padding: 14px;
                border-bottom: 2px solid #e2e8f0;
            }
            .tx-table td {
                padding: 4px 0;
                border-bottom: none;
            }
            .tx-table td::before {
                content: attr(data-label);
                display: block;
                font-size: 0.68rem;
                font-weight: 700;
                color: #64748b;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                margin-bottom: 2px;
            }
        }
    </style>
</head>
<body>

<div class="frame full" style="font-family: 'Verdana', Geneva, Tahoma, sans-serif;">
    <?php $active_nav = 'transactions'; include 'resident_nav.php'; ?>

    <main class="page-main top" style="justify-content: flex-start;">
        <div class="tx-wrap">
            <a href="services.php" class="back-link">&larr; Back to Services</a>

            <div style="margin-bottom: 20px;">
                <h1 style="margin: 0; font-size: 1.75rem; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-weight: 700; text-transform: uppercase; letter-spacing: 0.02em;">Payment History &amp; Transactions</h1>
                <p class="page-sub" style="margin: 4px 0 0;">Verify your document payments, payment dates, and uploaded GCash receipts.</p>
            </div>

            <?php if ($error !== ""): ?>
                <p class="message" role="alert" style="margin-bottom: 18px;"><?= htmlspecialchars($error, ENT_QUOTES); ?></p>
            <?php endif; ?>

            <!-- Summary Cards -->
            <div class="tx-stats">
                <div class="tx-stat-card">
                    <span class="num"><?= $total_tx; ?></span>
                    <span class="lbl">Total Transactions</span>
                </div>
                <div class="tx-stat-card">
                    <span class="num">&#8369;<?= number_format($total_paid_amt, 2); ?></span>
                    <span class="lbl">Total Verified Paid</span>
                </div>
                <div class="tx-stat-card">
                    <span class="num"><?= $count_paid; ?></span>
                    <span class="lbl">Paid / Confirmed</span>
                </div>
                <div class="tx-stat-card">
                    <span class="num"><?= $count_verify; ?></span>
                    <span class="lbl">For Verification</span>
                </div>
            </div>

            <!-- Search & Filter -->
            <form method="GET" action="transactions.php" class="tx-filter">
                <input type="text" name="search" placeholder="Search by Request #, document, purpose, or date..."
                       value="<?= htmlspecialchars($search, ENT_QUOTES); ?>">
                <select name="payment_status" onchange="this.form.submit()">
                    <option value="">All Payment Statuses</option>
                    <option value="Paid" <?= $filter_status === "Paid" ? "selected" : ""; ?>>Paid</option>
                    <option value="For Verification" <?= $filter_status === "For Verification" ? "selected" : ""; ?>>For Verification</option>
                    <option value="Unpaid" <?= $filter_status === "Unpaid" ? "selected" : ""; ?>>Unpaid</option>
                    <option value="Free" <?= $filter_status === "Free" ? "selected" : ""; ?>>Free</option>
                </select>
                <button type="submit" class="btn" style="height: 40px; padding: 0 18px; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.82rem; font-weight: 700;">Search</button>
                <?php if ($search !== "" || $filter_status !== ""): ?>
                    <a href="transactions.php" class="btn-new-request" style="text-decoration: none; height: 40px; line-height: 40px; padding: 0 16px; font-size: 0.82rem;">Reset</a>
                <?php endif; ?>
            </form>

            <!-- Transactions Table -->
            <div class="tx-table-wrap">
                <?php if (empty($transactions)): ?>
                    <div style="text-align: center; padding: 48px 20px; color: #64748b;">
                        <h3 style="margin: 0 0 6px; color: #0f172a; font-family: 'Verdana', Geneva, Tahoma, sans-serif;">No transactions found</h3>
                        <p style="margin: 0 0 16px; font-size: 0.86rem;">Your document payments and uploaded receipts will appear here once you submit a request.</p>
                        <a href="services.php" class="btn">Request a Document</a>
                    </div>
                <?php else: ?>
                    <table class="tx-table">
                        <thead>
                            <tr>
                                <th>Request ID</th>
                                <th>Document / Purpose</th>
                                <th>Amount</th>
                                <th>Date Paid</th>
                                <th>Payment Status</th>
                                <th>Request Status</th>
                                <th style="text-align: right;">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $tx): ?>
                                <?php
                                    $amt      = (float)($tx["payment_amount"] ?? 0);
                                    $pst      = $tx["payment_status"] ?: ($amt <= 0 ? "Free" : "Unpaid");
                                    $svc_name = $services_map[$tx["service"]] ?? ucwords(str_replace("_", " ", $tx["service"]));
                                    $raw_dt   = !empty($tx["payment_date"]) ? $tx["payment_date"] : $tx["created_at"];
                                    $date_lbl = $raw_dt ? date("M d, Y", strtotime($raw_dt)) : "N/A";
                                    $time_lbl = $raw_dt ? date("g:i A", strtotime($raw_dt)) : "";

                                    $pill_cls = "pay-unpaid";
                                    if ($pst === "Paid") $pill_cls = "pay-paid";
                                    elseif ($pst === "For Verification") $pill_cls = "pay-verify";
                                    elseif ($pst === "Free") $pill_cls = "pay-free";
                                ?>
                                <tr>
                                    <td data-label="Request ID" style="font-weight: 700; color: #0f172a;">
                                        #<?= (int)$tx["request_id"]; ?>
                                    </td>
                                    <td data-label="Document / Purpose">
                                        <strong style="color: #0f172a;"><?= htmlspecialchars($svc_name, ENT_QUOTES); ?></strong>
                                        <div style="font-size: 0.76rem; color: #64748b;"><?= htmlspecialchars($tx["purpose"] ?: "N/A", ENT_QUOTES); ?></div>
                                    </td>
                                    <td data-label="Amount" style="font-weight: 700; color: #0f172a;">
                                        <?= $amt > 0 ? "&#8369;" . number_format($amt, 2) : "FREE"; ?>
                                    </td>
                                    <td data-label="Date Paid" style="white-space: nowrap;">
                                        <div style="color: #0f172a; font-weight: 600;"><?= $date_lbl; ?></div>
                                        <?php if ($time_lbl !== ""): ?>
                                            <div style="font-size: 0.74rem; color: #64748b;"><?= $time_lbl; ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Payment Status">
                                        <span class="pay-pill <?= $pill_cls; ?>"><?= htmlspecialchars($pst, ENT_QUOTES); ?></span>
                                    </td>
                                    <td data-label="Request Status">
                                        <span class="badge <?= $req_badge_map[$tx["status"]] ?? "badge-pending"; ?>" style="font-size: 0.74rem; padding: 2px 10px;">
                                            <?= htmlspecialchars($tx["status"], ENT_QUOTES); ?>
                                        </span>
                                    </td>
                                    <td data-label="Receipt" style="text-align: right;">
                                        <?php if (!empty($tx["payment_receipt"]) && file_exists(__DIR__ . "/uploads/" . $tx["payment_receipt"])): ?>
                                            <a href="uploads/<?= htmlspecialchars($tx["payment_receipt"], ENT_QUOTES); ?>"
                                               target="_blank"
                                               title="Click to enlarge receipt"
                                               style="display: inline-flex; flex-direction: column; align-items: center; gap: 4px; text-decoration: none;">
                                                <img src="uploads/<?= htmlspecialchars($tx["payment_receipt"], ENT_QUOTES); ?>"
                                                     alt="Payment Receipt"
                                                     style="width: 64px; height: 64px; object-fit: cover; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                                                <span style="font-size: 0.7rem; color: var(--focus, #7c3aed); font-weight: 700;">View Full</span>
                                            </a>
                                        <?php elseif (in_array($tx["status"], ["Approved", "Ready", "In Process", "Paid"], true) && $amt > 0 && $pst !== "Paid"): ?>
                                            <a href="my_requests.php"
                                               class="btn btn-ok"
                                               style="padding: 6px 12px; font-size: 0.75rem; font-weight: 700; text-decoration: none;">
                                                Pay Now (QR)
                                            </a>
                                        <?php elseif ($tx["status"] === "Pending" && $amt > 0): ?>
                                            <span style="color: #64748b; font-size: 0.76rem;">Awaiting Approval</span>
                                        <?php else: ?>
                                            <span style="color: #94a3b8; font-size: 0.8rem;">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

</body>
</html>
