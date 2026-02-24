<?php
// get_invoices.php
require_once 'config.php'; // Move your database connection here

header('Content-Type: application/json');

// Get the latest timestamp from client (optional)
$last_check = isset($_GET['last_check']) ? $_GET['last_check'] : 0;

// Get all invoices from main table ordered by most recent
$sql = "SELECT * FROM main ORDER BY created_at DESC, id DESC";
$result = $conn->query($sql);

$invoices = [];
$latest_timestamp = 0;

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // Track the latest timestamp
        $row_timestamp = strtotime($row['created_at']);
        if ($row_timestamp > $latest_timestamp) {
            $latest_timestamp = $row_timestamp;
        }
        
        $invoices[] = [
            'id' => $row['id'],
            'si_number' => $row['si_number'],
            'dr_number' => $row['dr_number'],
            'delivered_to' => $row['delivered_to'],
            'tin' => $row['tin'],
            'address' => $row['address'],
            'terms' => $row['terms'],
            'particulars' => $row['particulars'],
            'si_date' => date('M d, Y', strtotime($row['si_date'])),
            'type' => $row['type'],
            'created_at' => $row['created_at']
        ];
    }
}

// Get total count
$total_invoices = $result->num_rows;

// Get today's count
$today = date('Y-m-d');
$stmt_today = $conn->prepare("SELECT COUNT(*) as count FROM main WHERE DATE(created_at) = ?");
$stmt_today->bind_param("s", $today);
$stmt_today->execute();
$result_today = $stmt_today->get_result();
$today_count = $result_today->fetch_assoc()['count'];
$stmt_today->close();

// Get bnew machines count
$stmt_bnew = $conn->prepare("SELECT COUNT(*) as count FROM bnew_machine");
$stmt_bnew->execute();
$result_bnew = $stmt_bnew->get_result();
$bnew_count = $result_bnew->fetch_assoc()['count'];
$stmt_bnew->close();

echo json_encode([
    'success' => true,
    'invoices' => $invoices,
    'total_invoices' => $total_invoices,
    'today_count' => $today_count,
    'bnew_count' => $bnew_count,
    'latest_timestamp' => $latest_timestamp
]);

$conn->close();
?>