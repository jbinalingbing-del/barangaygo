<?php
/**
 * admin_resident_view.php
 * -----------------------------------------------------------
 * Admin Resident Profile View Page
 * Ipakita ang buong profile ng isang resident kasama ang
 * kanilang litrato (profile picture), personal information,
 * contact details, address, at request history.
 * -----------------------------------------------------------
 */
session_start();
include "db.php";

// Admin access check
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit();
}

// Kunin ang resident_id mula sa URL
$resident_id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
if ($resident_id <= 0) {
    header("Location: admin_residents.php");
    exit();
}

// Kunin ang buong data ng resident
$resident = null;
$requests = [];
$error = "";

try {
    if ($pdo) {
        // Resident data
        $stmt = $pdo->prepare("SELECT * FROM residents WHERE resident_id = ?");
        $stmt->execute([$resident_id]);
        $resident = $stmt->fetch();

        // Request history ng residenteng ito
        if ($resident) {
            $r_stmt = $pdo->prepare("SELECT request_id, service, purpose, status, remarks, created_at, document_file 
                                     FROM requests WHERE resident_id = ? ORDER BY created_at DESC");
            $r_stmt->execute([$resident_id]);
            $requests = $r_stmt->fetchAll();
        }
    } elseif ($conn) {
        // Resident data
        $stmt = mysqli_prepare($conn, "SELECT * FROM residents WHERE resident_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $resident_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $resident = mysqli_fetch_assoc($res);

        // Request history
        if ($resident) {
            $r_stmt = mysqli_prepare($conn, "SELECT request_id, service, purpose, status, remarks, created_at, document_file 
                                             FROM requests WHERE resident_id = ? ORDER BY created_at DESC");
            mysqli_stmt_bind_param($r_stmt, "i", $resident_id);
            mysqli_stmt_execute($r_stmt);
            $r_res = mysqli_stmt_get_result($r_stmt);
            while ($row = mysqli_fetch_assoc($r_res)) {
                $requests[] = $row;
            }
        }
    }
} catch (Exception $e) {
    $error = "DB Error: " . $e->getMessage();
}

// Kung walang nahanap na resident
if (!$resident) {
    header("Location: admin_residents.php?error=" . urlencode("Resident not found."));
    exit();
}

// Service name mapping
$services_map = [
    "barangay_clearance"       => "Barangay Clearance",
    "certificate_of_residency" => "Certificate of Residency",
    "certificate_of_indigency" => "Certificate of Indigency",
    "business_clearance"       => "Barangay Business Clearance",
];

// Badge classes
$badge_map = [
    "Pending"  => "badge-pending",
    "Approved" => "badge-approved",
    "Ready"    => "badge-ready",
    "Released" => "badge-released",
    "Rejected" => "badge-rejected",
];

// Initials para sa fallback avatar
$initials = strtoupper(
    substr($resident["first_name"] ?: "R", 0, 1) .
    substr($resident["last_name"] ?: "", 0, 1)
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Resident #<?= $resident["resident_id"]; ?> - Admin</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        /* ===== Admin Resident View Page Styles ===== */
        .rv-container {
            width: 100%;
            max-width: 1100px;
            margin: 0 auto;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }

        /* Profile Header: Photo + Name + Basic Info */
        .rv-profile-header {
            display: flex;
            gap: 32px;
            align-items: flex-start;
            padding: 28px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }
        .rv-photo-wrap {
            flex-shrink: 0;
            text-align: center;
        }
        .rv-photo {
            width: 160px;
            height: 160px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--accent, #7c3aed);
            box-shadow: 0 4px 16px rgba(124, 58, 237, 0.18);
        }
        .rv-photo-fallback {
            width: 160px;
            height: 160px;
            border-radius: 50%;
            background: #e2e8f0;
            border: 4px solid var(--accent, #7c3aed);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            font-weight: 700;
            color: #475569;
        }
        .rv-badge {
            display: inline-block;
            margin-top: 10px;
            padding: 4px 16px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--accent, #7c3aed);
            border: 2px solid var(--accent, #7c3aed);
            border-radius: 20px;
            background: rgba(124, 58, 237, 0.06);
        }
        .rv-info h1 {
            font-size: 1.75rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 4px;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .rv-info .rv-id {
            font-size: 0.82rem;
            color: #64748b;
            margin-bottom: 14px;
        }
        .rv-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px 24px;
        }
        .rv-info-item {
            font-size: 0.84rem;
        }
        .rv-info-item .rv-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .rv-info-item .rv-value {
            color: #0f172a;
            font-weight: 500;
            margin-top: 2px;
        }

        /* Detail Panels */
        .rv-panel {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 22px 28px;
            margin-bottom: 20px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }
        .rv-panel h2 {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--focus, #7c3aed);
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin: 0 0 14px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e2e8f0;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .rv-detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px 24px;
        }
        .rv-detail-grid.full {
            grid-template-columns: 1fr;
        }
        .rv-detail-item {
            font-size: 0.84rem;
        }
        .rv-detail-item .rv-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 2px;
        }
        .rv-detail-item .rv-value {
            color: #0f172a;
            font-weight: 500;
        }

        /* Request History Table */
        .rv-history-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
            text-align: left;
            font-family: 'Verdana', Geneva, Tahoma, sans-serif;
        }
        .rv-history-table th {
            background: #f8fafc;
            padding: 12px 14px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            border-bottom: 2px solid #cbd5e1;
        }
        .rv-history-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        .rv-history-table tr:hover {
            background: #f8fafc;
        }

        /* Action buttons bar */
        .rv-actions {
            display: flex;
            gap: 10px;
            margin-bottom: 24px;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .rv-profile-header {
                flex-direction: column;
                align-items: center;
                text-align: center;
                padding: 24px 18px;
                gap: 18px;
            }
            .rv-photo, .rv-photo-fallback {
                width: 130px;
                height: 130px;
            }
            .rv-info-grid,
            .rv-detail-grid {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            .rv-info h1 {
                font-size: 1.4rem;
            }
            .rv-actions {
                flex-direction: column;
            }
            .rv-actions .btn {
                width: 100%;
                justify-content: center;
            }
            /* History table card mode */
            .rv-history-table thead { display: none; }
            .rv-history-table, .rv-history-table tbody, .rv-history-table tr, .rv-history-table td {
                display: block;
                width: 100%;
                box-sizing: border-box;
            }
            .rv-history-table tr {
                padding: 14px;
                border-bottom: 2px solid #e2e8f0;
            }
            .rv-history-table td {
                padding: 4px 0;
                border-bottom: none;
            }
            .rv-history-table td::before {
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
    <nav class="frame-nav">
        <a href="admin_dashboard.php" class="brand">BarangayGo</a>
        <div class="nav-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="admin_residents.php" class="active">Residents</a>
            <a href="admin_history.php">All Requests</a>
            <a href="admin_payment.php">Payment QR</a>
            <a href="admin_logout.php">Logout</a>
        </div>
    </nav>

    <main class="page-main top" style="justify-content: flex-start;">
        <div class="rv-container">
            <a href="admin_residents.php" class="back-link">&larr; Back to Residents</a>

            <?php if ($error !== ""): ?>
                <p class="message" role="alert" style="margin-bottom: 16px;"><?= htmlspecialchars($error, ENT_QUOTES); ?></p>
            <?php endif; ?>

            <!-- ========== PROFILE HEADER: Larawan + Pangalan + Basic Info ========== -->
            <div class="rv-profile-header">
                <!-- Resident Profile Photo -->
                <div class="rv-photo-wrap">
                    <?php if (!empty($resident["profile_pic"]) && file_exists(__DIR__ . "/uploads/" . $resident["profile_pic"])): ?>
                        <a href="uploads/<?= htmlspecialchars($resident["profile_pic"], ENT_QUOTES); ?>" target="_blank" title="Click para makita ang full size photo">
                            <img src="uploads/<?= htmlspecialchars($resident["profile_pic"], ENT_QUOTES); ?>" 
                                 alt="<?= htmlspecialchars($resident["full_name"], ENT_QUOTES); ?>" 
                                 class="rv-photo" style="cursor: pointer;">
                        </a>
                    <?php else: ?>
                        <div class="rv-photo-fallback"><?= $initials; ?></div>
                    <?php endif; ?>
                    <div><span class="rv-badge">Resident</span></div>
                    <div style="font-size: 0.78rem; color: #64748b; margin-top: 4px;">
                        ID: #<?= str_pad($resident["resident_id"], 5, "0", STR_PAD_LEFT); ?>
                    </div>
                </div>

                <!-- Resident Name + Quick Info -->
                <div class="rv-info" style="flex: 1;">
                    <h1><?= htmlspecialchars($resident["full_name"], ENT_QUOTES); ?></h1>
                    <div class="rv-id">
                        Registered: <?= date("F j, Y", strtotime($resident["created_at"])); ?>
                    </div>

                    <div class="rv-info-grid">
                        <div class="rv-info-item">
                            <div class="rv-label">Email</div>
                            <div class="rv-value"><?= htmlspecialchars($resident["email"], ENT_QUOTES); ?></div>
                        </div>
                        <div class="rv-info-item">
                            <div class="rv-label">Mobile</div>
                            <div class="rv-value"><?= htmlspecialchars($resident["mobile"] ?: "N/A", ENT_QUOTES); ?></div>
                        </div>
                        <div class="rv-info-item">
                            <div class="rv-label">Gender</div>
                            <div class="rv-value"><?= htmlspecialchars($resident["sex"] ?: "N/A", ENT_QUOTES); ?></div>
                        </div>
                        <div class="rv-info-item">
                            <div class="rv-label">Civil Status</div>
                            <div class="rv-value"><?= htmlspecialchars($resident["civil_status"] ?: "N/A", ENT_QUOTES); ?></div>
                        </div>
                        <div class="rv-info-item">
                            <div class="rv-label">Birthday</div>
                            <div class="rv-value">
                                <?php
                                    $bday = $resident["birthday"] ?? "";
                                    if ($bday && strtotime($bday)) {
                                        echo date("F j, Y", strtotime($bday));
                                    } else {
                                        echo "N/A";
                                    }
                                ?>
                            </div>
                        </div>
                        <div class="rv-info-item">
                            <div class="rv-label">Age</div>
                            <div class="rv-value"><?= (int)$resident["age"]; ?> years old</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="rv-actions">
                <a href="admin_resident_edit.php?id=<?= $resident['resident_id']; ?>" 
                   class="btn" 
                   style="padding: 10px 20px; font-size: 0.82rem; text-decoration: none; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                    ✏️ Edit Resident
                </a>
                <a href="admin_history.php?search=<?= urlencode($resident['email']); ?>" 
                   class="btn" 
                   style="padding: 10px 20px; font-size: 0.82rem; text-decoration: none; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-weight: 700; background: #1e293b; border-color: #1e293b; display: inline-flex; align-items: center; gap: 6px;">
                    📄 View All Requests
                </a>
            </div>

            <!-- ========== PERSONAL INFORMATION PANEL ========== -->
            <div class="rv-panel">
                <h2>👤 Personal Information</h2>
                <div class="rv-detail-grid">
                    <div class="rv-detail-item">
                        <div class="rv-label">Title / Salutation</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["salutation"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">First Name</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["first_name"], ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Middle Name</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["middle_name"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Last Name</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["last_name"], ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Gender</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["sex"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Civil Status</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["civil_status"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Birthday</div>
                        <div class="rv-value">
                            <?php
                                if ($bday && strtotime($bday)) {
                                    echo date("F j, Y", strtotime($bday));
                                } else {
                                    echo "N/A";
                                }
                            ?>
                        </div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Age</div>
                        <div class="rv-value"><?= (int)$resident["age"]; ?> years old</div>
                    </div>
                </div>
            </div>

            <!-- ========== CONTACT DETAILS PANEL ========== -->
            <div class="rv-panel">
                <h2>📞 Contact & Account Details</h2>
                <div class="rv-detail-grid">
                    <div class="rv-detail-item">
                        <div class="rv-label">Phone / Mobile Number</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["mobile"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Email Address</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["email"], ENT_QUOTES); ?></div>
                    </div>
                </div>
            </div>

            <!-- ========== RESIDENTIAL ADDRESS PANEL ========== -->
            <div class="rv-panel">
                <h2>🏠 Residential Address</h2>
                <div class="rv-detail-grid">
                    <div class="rv-detail-item" style="grid-column: 1 / -1;">
                        <div class="rv-label">Street / House No. / Purok</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["street"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Barangay</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["barangay"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">City / Municipality</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["city"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Province</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["province"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                    <div class="rv-detail-item">
                        <div class="rv-label">Region</div>
                        <div class="rv-value"><?= htmlspecialchars($resident["region"] ?: "N/A", ENT_QUOTES); ?></div>
                    </div>
                </div>
            </div>

            <!-- ========== REQUEST HISTORY ========== -->
            <div class="rv-panel">
                <h2>📜 Request History (<?= count($requests); ?> total)</h2>

                <?php if (empty($requests)): ?>
                    <p style="color: #64748b; font-size: 0.88rem; margin: 0;">No requests found for this resident.</p>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table class="rv-history-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Service</th>
                                    <th>Purpose</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $r): ?>
                                    <?php $r_svc = $services_map[$r["service"]] ?? ucwords(str_replace("_", " ", $r["service"])); ?>
                                    <tr>
                                        <td data-label="Request ID" style="font-weight: 700; color: #0f172a;">
                                            #<?= $r["request_id"]; ?>
                                        </td>
                                        <td data-label="Service"><?= htmlspecialchars($r_svc, ENT_QUOTES); ?></td>
                                        <td data-label="Purpose" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                            title="<?= htmlspecialchars($r['purpose'] ?? '', ENT_QUOTES); ?>">
                                            <?= htmlspecialchars($r["purpose"] ?: "N/A", ENT_QUOTES); ?>
                                        </td>
                                        <td data-label="Date" style="white-space: nowrap; color: #64748b;">
                                            <?= date("M d, Y", strtotime($r["created_at"])); ?>
                                        </td>
                                        <td data-label="Status">
                                            <span class="badge <?= $badge_map[$r['status']] ?? 'badge-pending'; ?>" style="font-size: 0.75rem; padding: 2px 10px;">
                                                <?= htmlspecialchars($r["status"], ENT_QUOTES); ?>
                                            </span>
                                        </td>
                                        <td data-label="Action">
                                            <a href="admin_view.php?id=<?= $r['request_id']; ?>" 
                                               class="btn" 
                                               style="padding: 4px 12px; font-size: 0.78rem; text-decoration: none; font-family: 'Verdana', Geneva, Tahoma, sans-serif;">
                                                View
                                            </a>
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

</body>
</html>
