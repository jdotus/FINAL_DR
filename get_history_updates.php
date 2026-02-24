<?php
// get_history_updates.php
header('Content-Type: application/json');

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'Final_DR');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'error' => 'Connection failed']));
}

// Get the last check timestamp and last ID
$last_check = isset($_GET['last_check']) ? intval($_GET['last_check']) : 0;
$last_id = isset($_GET['last_id']) ? intval($_GET['last_id']) : 0;

// Get filter parameters for maintaining context
$search = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$type = $_GET['type'] ?? '';

// Query to get new records
$query = "SELECT * FROM historyv2 WHERE (created_at > FROM_UNIXTIME(?) OR id > ?) ";
$params = [$last_check, $last_id];
$types = "ii";

// Apply the same filters to ensure consistency
if (!empty($search)) {
    $query .= " AND (si_number LIKE ? OR dr_number LIKE ? OR delivered_to LIKE ? OR particulars LIKE ?)";
    $search_param = "%" . $search . "%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $types .= "ssss";
}

if (!empty($date_from)) {
    $query .= " AND si_date >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if (!empty($date_to)) {
    $query .= " AND si_date <= ?";
    $params[] = $date_to;
    $types .= "s";
}

if (!empty($type)) {
    $query .= " AND type = ?";
    $params[] = $type;
    $types .= "s";
}

$query .= " ORDER BY created_at DESC";

// Get new records
$stmt = $conn->prepare($query);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $newRecords = $result->fetch_all(MYSQLI_ASSOC);
} else {
    $newRecords = [];
}

// Get the latest timestamp for next check
$latest_query = "SELECT MAX(UNIX_TIMESTAMP(created_at)) as latest_ts, MAX(id) as max_id FROM historyv2";
$latest_result = $conn->query($latest_query);
$latest_data = $latest_result->fetch_assoc();

echo json_encode([
    'success' => true,
    'new_records' => $newRecords,
    'latest_timestamp' => intval($latest_data['latest_ts'] ?? time()),
    'latest_id' => intval($latest_data['max_id'] ?? 0),
    'count' => count($newRecords)
]);

$conn->close();
?>