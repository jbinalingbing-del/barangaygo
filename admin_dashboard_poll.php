<?php
// =============================================================================
// admin_dashboard_poll.php - AJAX endpoint for live dashboard stats update
// =============================================================================
session_start();
include "db.php";
header('Content-Type: application/json');

if (!isset($_SESSION["admin_id"])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$services = [
    "barangay_clearance",
    "certificate_of_residency",
    "certificate_of_indigency",
    "business_clearance",
];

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
} catch (Exception $e) {}

$response = [
    'total_residents' => $total_residents,
    'pending' => []
];

foreach ($services as $key) {
    $response['pending'][$key] = $pending[$key] ?? 0;
}

echo json_encode($response);
