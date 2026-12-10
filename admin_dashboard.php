<?php
session_start();
include "db.php";

// Admin lang ang puwede dito
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit();
}

// Mga serbisyo: key sa database => pangalan => page ng listahan
$services = [
    "barangay_clearance"       => "Barangay Clearance",
    "certificate_of_residency" => "Certificate of Residency",
    "certificate_of_indigency" => "Certificate of Indigency",
    "business_clearance"       => "Barangay Business Clearance",
];

// Bilang ng Pending bawat serbisyo
$pending = [];
$total_residents = 0;
try {
    if ($pdo) {
        $total_residents = (int)$pdo->query("SELECT COUNT(*) FROM residents")->fetchColumn();
        $stmt = $pdo->query("SELECT service, COUNT(*) AS total FROM requests WHERE status = 'Pending' GROUP BY service");
        while ($row = $stmt->fetch()) {
            $pending[$row["service"]] = (int)$row["total"];
        }
    } elseif ($conn) {
        $tr = mysqli_query($conn, "SELECT COUNT(*) FROM residents");
        if ($tr) $total_residents = (int)mysqli_fetch_row($tr)[0];
        $result = mysqli_query($conn, "SELECT service, COUNT(*) AS total FROM requests WHERE status = 'Pending' GROUP BY service");
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $pending[$row["service"]] = (int)$row["total"];
            }
        }
    }
} catch (Exception $e) {
    // Ignore error
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link rel="stylesheet" href="styles.css?v=1796827805">
</head>
<body>

<div class="frame full">
    <?php $active_admin_nav = 'dashboard'; include 'admin_nav.php'; ?>

    <main class="page-main">
        <div class="dashboard">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
                <div>
                    <h1 style="margin: 0; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-weight: 700; text-transform: uppercase; letter-spacing: 0.02em;">Dashboard</h1>
                    <p class="page-sub" style="margin: 4px 0 0;">Select a service to view requests or manage registered residents.</p>
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="admin_payment.php" class="btn" style="background: var(--accent, #7c3aed); border-color: var(--accent, #7c3aed); color: #fff; text-decoration: none; padding: 10px 18px; font-weight: 700; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.02em;">
                        💳 Payment QR
                    </a>
                    <a href="admin_residents.php" id="manageResidentsLink" class="btn" style="background: #1e293b; border-color: #1e293b; color: #fff; text-decoration: none; padding: 10px 18px; font-weight: 700; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.02em;">
                        👥 Manage Residents (<span id="totalResidentsCount"><?= $total_residents; ?></span>)
                    </a>
                </div>
            </div>

            <div class="dashboard-grid">
                <?php foreach ($services as $key => $name): ?>
                    <a href="admin_requests.php?service=<?= urlencode($key); ?>" class="stat-card" data-service="<?= htmlspecialchars($key, ENT_QUOTES); ?>">
                        <h3><?= htmlspecialchars($name, ENT_QUOTES); ?></h3>
                        <span class="count" style="color: #0f172a; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-weight: 700;"><?= $pending[$key] ?? 0; ?></span>
                        <span class="label">Pending</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</div>

<script>
// Awtomatikong i-update ang dashboard stats tuwing may mag-submit ng request nang walang refresh
(function () {
    setInterval(function () {
        if (document.hidden) return;
        fetch('admin_dashboard_poll.php', { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) return;
                // Update total residents
                var resSpan = document.getElementById('totalResidentsCount');
                if (resSpan && typeof data.total_residents === 'number') {
                    resSpan.textContent = data.total_residents;
                }
                // Update pending counts per service
                if (data.pending) {
                    for (var sKey in data.pending) {
                        var card = document.querySelector('.stat-card[data-service="' + sKey + '"]');
                        if (card) {
                            var countSpan = card.querySelector('.count');
                            if (countSpan) {
                                countSpan.textContent = data.pending[sKey];
                            }
                        }
                    }
                }
            })
            .catch(function () {});
    }, 3000);
})();
</script>

</body>
</html>