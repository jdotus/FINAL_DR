<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'Final_DR');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get filter parameters
$search = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$type = $_GET['type'] ?? '';

// Build query with filters
$query = "SELECT * FROM historyv2 WHERE 1=1 ";
$params = [];
$types = "";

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

// Order by latest first
$query .= " ORDER BY created_at DESC";

// Prepare and execute
$stmt = $conn->prepare($query);

if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $activities = $result->fetch_all(MYSQLI_ASSOC);
} else {
    // Fallback
    $result = $conn->query($query);
    $activities = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

// Get the maximum ID for tracking new records
$max_id_query = "SELECT MAX(id) as max_id FROM historyv2";
$max_id_result = $conn->query($max_id_query);
$max_id_row = $max_id_result->fetch_assoc();
$latest_id = $max_id_row['max_id'] ?? 0;

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History Activity Log</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="HistoryStyle.css">
    <style>
        .highlight {
            background-color: #ffeb3b;
            color: #000;
            font-weight: bold;
            padding: 0 2px;
            border-radius: 2px;
            box-shadow: 0 0 0 1px rgba(255, 235, 59, 0.3);
        }

        .pagination-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            justify-content: center;
        }

        .pagination-btn {
            background: #f7fafc;
            border: 1px solid #e2e8f0;
            color: #4a5568;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            min-width: 36px;
            text-align: center;
        }

        .pagination-btn:hover:not(:disabled) {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .pagination-btn.active {
            background: #667eea;
            color: white;
            border-color: #667eea;
            font-weight: bold;
        }

        .pagination-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .pagination-info {
            text-align: center;
            color: #718096;
            font-size: 14px;
            margin-top: 10px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #a0aec0;
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #e2e8f0;
        }

        .empty-state h3 {
            margin: 10px 0;
            color: #4a5568;
        }

        .empty-state p {
            margin: 0;
            color: #718096;
        }

        .filter-input,
        .filter-date,
        .filter-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            font-size: 14px;
        }

        /* New record highlight animation */
        .new-record-highlight {
            animation: highlightPulse 3s ease-in-out;
        }

        @keyframes highlightPulse {
            0% {
                background-color: rgba(102, 126, 234, 0.3);
            }

            100% {
                background-color: transparent;
            }
        }

        /* Notification animations */
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes slideOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }

            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-history"></i> History Activity Log</h1>
            <p>Monitor all history table activities</p>
        </div>

        <!-- Simple Filters -->
        <div class="filters">
            <div class="filter-group">
                <label class="filter-label">Search</label>
                <input type="text" class="filter-input" id="searchInput"
                    placeholder="Search SI#, DR#, delivered to, particulars..."
                    autocomplete="off">
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div class="filter-group">
                    <label class="filter-label">Date From</label>
                    <input type="date" class="filter-date" id="dateFrom">
                </div>

                <div class="filter-group">
                    <label class="filter-label">Date To</label>
                    <input type="date" class="filter-date" id="dateTo">
                </div>
            </div>

            <div class="filter-group">
                <label class="filter-label">Type</label>
                <select class="filter-select" id="typeFilter">
                    <option value="">All Types</option>
                    <option value="usedmachine">Used Machine</option>
                    <option value="bnew">Brand New</option>
                    <option value="pulloutandreplacement">Pull Out and Replacement Machine</option>
                    <option value="replacementmachine">Replacement Machine</option>
                    <option value="pulloutmachine">Pull Out Machine</option>
                    <option value="drwithprice">DR with Price</option>
                </select>
            </div>
        </div>

        <!-- Table -->
        <div class="table-container">
            <table class="activity-table" id="activityTable">
                <thead>
                    <tr>
                        <th>SI Number</th>
                        <th>DR Number</th>
                        <th>Delivered To</th>
                        <th>SI Date</th>
                        <th>Type</th>
                        <th>Created At</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <?php foreach ($activities as $activity): ?>
                        <?php
                        // Format the date for display
                        $display_date = !empty($activity['si_date']) ? date('M d, Y', strtotime($activity['si_date'])) : '';
                        // Format for data attribute (YYYY-MM-DD)
                        $data_date = !empty($activity['si_date']) ? date('Y-m-d', strtotime($activity['si_date'])) : '';
                        ?>
                        <tr data-id="<?php echo $activity['id']; ?>"
                            data-searchable="<?php echo htmlspecialchars(strtolower($activity['si_number'] . ' ' . $activity['dr_number'] . ' ' . $activity['delivered_to'] . ' ' . $activity['particulars'] . ' ' . $activity['type'] . ' ' . $activity['status'])); ?>"
                            data-type="<?php echo htmlspecialchars($activity['type']); ?>"
                            data-date="<?php echo htmlspecialchars($data_date); ?>">
                            <td><strong class="si-number"><?php echo htmlspecialchars($activity['si_number']); ?></strong></td>
                            <td><strong class="dr-number"><?php echo htmlspecialchars($activity['dr_number']); ?></strong></td>
                            <td class="delivered-to"><?php echo htmlspecialchars($activity['delivered_to']); ?></td>
                            <td class="si-date"><?php echo htmlspecialchars($display_date); ?></td>
                            <td>
                                <span class="action-badge badge-view">
                                    <i class="fas fa-cogs"></i>
                                    <?php echo htmlspecialchars($activity['type']); ?>
                                </span>
                            </td>
                            <td class="time-cell">
                                <span class="date"><?php echo date('M d, Y', strtotime($activity['created_at'])); ?></span>
                                <span class="time"><?php echo date('H:i:s', strtotime($activity['created_at'])); ?></span>
                            </td>
                            <td>
                                <?php if (!empty($activity['status'])): ?>
                                    <?php if ($activity['status'] === 'updated'): ?>
                                        <span class="action-badge badge-view">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                            <strong><?php echo htmlspecialchars($activity['status']); ?></strong>
                                        </span>
                                    <?php else: ?>
                                        <span class="action-badge badge-view">
                                            <i class="fa-solid fa-file"></i>
                                            <strong><?php echo htmlspecialchars($activity['status']); ?></strong>
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn-view-details" onclick="viewDetails(<?php echo htmlspecialchars(json_encode($activity)); ?>)">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Pagination -->
            <div class="pagination" id="paginationContainer">
                <div class="pagination-info" id="paginationInfo">
                    Showing 0 of 0 records
                </div>
                <div class="pagination-controls" id="paginationControls">
                    <!-- Will be populated by JavaScript -->
                </div>
            </div>
        </div>
    </div>
    <script>
        // ============================================
// MAIN JS - CLIENT-SIDE SEARCH, FILTERING & REAL-TIME UPDATES
// ============================================
let currentPage = 1;
const recordsPerPage = 10;
let allActivities = [];
let filteredActivities = [];
let searchTimeout;

// Real-time update variables
let lastCheckTimestamp = Math.floor(Date.now() / 1000);
let lastId = <?php echo $latest_id; ?>;
let isPollingActive = true;
let retryCount = 0;
const maxRetries = 3;
const pollingInterval = 5000; // 5 seconds

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('History Activity Log - Initializing with real-time updates...');

    // Get all table rows
    const rows = document.querySelectorAll('#tableBody tr');
    console.log(`Found ${rows.length} rows`);

    // Initialize the table data
    allActivities = Array.from(rows).map((row, index) => {
        const cells = row.querySelectorAll('td');

        // Get the date from data attribute
        const dateStr = row.getAttribute('data-date');
        const type = row.getAttribute('data-type');
        const searchable = row.getAttribute('data-searchable');

        return {
            element: row,
            searchableText: searchable || '',
            type: type || '',
            date: dateStr || '',
            id: row.getAttribute('data-id') || ''
        };
    });

    filteredActivities = [...allActivities];

    // Setup event listeners
    const searchInput = document.getElementById('searchInput');
    const dateFrom = document.getElementById('dateFrom');
    const dateTo = document.getElementById('dateTo');
    const typeFilter = document.getElementById('typeFilter');

    // Search with debouncing
    searchInput.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            filterTable();
        }, 300);
    });

    // Date filters - use 'input' event for immediate response
    dateFrom.addEventListener('input', filterTable);
    dateTo.addEventListener('input', filterTable);
    typeFilter.addEventListener('change', filterTable);

    // Display first page
    displayPage(currentPage);
    updatePaginationInfo();
    setupPagination();

    // START REAL-TIME UPDATES (every 5 seconds)
    startRealTimeUpdates();

    console.log('Initialization complete - Auto-refreshing every 5 seconds');
});

// ============================================
// REAL-TIME UPDATE FUNCTIONS
// ============================================

// Start polling for updates
function startRealTimeUpdates() {
    console.log('Starting real-time updates (every 5 seconds)...');
    
    // Initial fetch
    checkForUpdates();
    
    // Set up interval for polling
    setInterval(() => {
        if (isPollingActive) {
            checkForUpdates();
        }
    }, pollingInterval);
}

// Check for new/updated records
function checkForUpdates() {
    // Get current filter values to maintain context
    const searchInput = document.getElementById('searchInput');
    const dateFrom = document.getElementById('dateFrom');
    const dateTo = document.getElementById('dateTo');
    const typeFilter = document.getElementById('typeFilter');
    
    const url = `get_history_updates.php?last_check=${lastCheckTimestamp}&last_id=${lastId}` +
                `&search=${encodeURIComponent(searchInput.value)}` +
                `&date_from=${encodeURIComponent(dateFrom.value)}` +
                `&date_to=${encodeURIComponent(dateTo.value)}` +
                `&type=${encodeURIComponent(typeFilter.value)}`;

    fetch(url)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                retryCount = 0;
                
                // Update timestamps
                if (data.latest_timestamp > lastCheckTimestamp) {
                    lastCheckTimestamp = data.latest_timestamp;
                }
                if (data.latest_id > lastId) {
                    lastId = data.latest_id;
                }
                
                // Process new records if any
                if (data.count > 0) {
                    console.log(`New data detected! Found ${data.count} new record(s)`);
                    processNewRecords(data.new_records);
                }
            }
        })
        .catch(error => {
            console.error('Error checking for updates:', error);
            
            retryCount++;
            if (retryCount >= maxRetries) {
                console.log('Max retries reached, will continue trying...');
            }
        });
}

// Process new records
function processNewRecords(newRecords) {
    // Store current search term and filters
    const searchInput = document.getElementById('searchInput');
    const searchTerm = searchInput.value.toLowerCase().trim();
    
    // Add new records to the beginning of the table
    newRecords.forEach(record => {
        addRecordToTable(record);
    });
    
    // Re-filter to ensure new records match current filters
    filterTable();
    
    // Show notification
    showUpdateNotification(newRecords.length);
    
    console.log(`Added ${newRecords.length} new record(s) to table`);
}

// Add a single record to the table
function addRecordToTable(record) {
    const tableBody = document.getElementById('tableBody');
    const existingEmptyRow = document.getElementById('emptyStateRow');

    // Remove empty state row if present
    if (existingEmptyRow) {
        existingEmptyRow.remove();
    }

    // Format dates
    const display_date = record.si_date ?
        new Date(record.si_date).toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        }) : '';
    const data_date = record.si_date ? record.si_date.split(' ')[0] : '';

    // Create searchable text
    const searchableText = (
        (record.si_number || '') + ' ' +
        (record.dr_number || '') + ' ' +
        (record.delivered_to || '') + ' ' +
        (record.particulars || '') + ' ' +
        (record.type || '') + ' ' +
        (record.status || '')
    ).toLowerCase();

    // Create a unique ID for this button
    const buttonId = `view-btn-${record.id}-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;

    // Format created_at date
    const createdDate = record.created_at ? new Date(record.created_at) : new Date();
    const createdDateStr = createdDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    const createdTimeStr = createdDate.toLocaleTimeString('en-US', { hour12: false });

    // Build status badge
    let statusBadge = '';
    if (record.status) {
        const statusIcon = record.status.toLowerCase() === 'updated' ? 'fa-pen-to-square' : 'fa-file';
        statusBadge = `
            <span class="action-badge badge-view">
                <i class="fa-solid ${statusIcon}"></i>
                <strong>${escapeHtml(record.status)}</strong>
            </span>
        `;
    }

    // Create the button HTML with a unique ID
    const buttonHtml = `
        <button class="btn-view-details" id="${buttonId}" data-record='${JSON.stringify(record).replace(/'/g, "&apos;")}'>
            <i class="fas fa-eye"></i> View
        </button>
    `;

    // Create new row
    const newRow = document.createElement('tr');
    newRow.className = 'new-record-highlight';
    newRow.setAttribute('data-id', record.id);
    newRow.setAttribute('data-searchable', searchableText);
    newRow.setAttribute('data-type', record.type || '');
    newRow.setAttribute('data-date', data_date);

    newRow.innerHTML = `
        <td><strong class="si-number">${escapeHtml(record.si_number || '')}</strong></td>
        <td><strong class="dr-number">${escapeHtml(record.dr_number || '')}</strong></td>
        <td class="delivered-to">${escapeHtml(record.delivered_to || '')}</td>
        <td class="si-date">${escapeHtml(display_date)}</td>
        <td>
            <span class="action-badge badge-view">
                <i class="fas fa-cogs"></i>
                ${escapeHtml(record.type || '')}
            </span>
        </td>
        <td class="time-cell">
            <span class="date">${escapeHtml(createdDateStr)}</span>
            <span class="time">${escapeHtml(createdTimeStr)}</span>
        </td>
        <td>${statusBadge}</td>
        <td>${buttonHtml}</td>
    `;

    // Insert at the top of the table
    if (tableBody.firstChild) {
        tableBody.insertBefore(newRow, tableBody.firstChild);
    } else {
        tableBody.appendChild(newRow);
    }

    // Attach event listener to the button
    const newButton = document.getElementById(buttonId);
    if (newButton) {
        newButton.addEventListener('click', function(e) {
            e.preventDefault();
            const recordData = this.getAttribute('data-record');
            try {
                // Replace HTML entities back to original characters
                const cleanData = recordData.replace(/&apos;/g, "'").replace(/&quot;/g, '"');
                const parsedRecord = JSON.parse(cleanData);
                viewDetails(parsedRecord);
            } catch (e) {
                console.error('Error parsing record data:', e);
                // Fallback: try to get the original record object
                viewDetails(record);
            }
        });
    }

    // Add to allActivities array
    const activity = {
        element: newRow,
        searchableText: searchableText,
        type: record.type || '',
        date: data_date,
        id: record.id.toString()
    };

    // Add to beginning of allActivities
    allActivities.unshift(activity);

    // Remove animation class after 3 seconds
    setTimeout(() => {
        newRow.classList.remove('new-record-highlight');
    }, 3000);
}

// Show notification when new records arrive
function showUpdateNotification(count) {
    // Create notification element if it doesn't exist
    let notification = document.getElementById('updateNotification');
    
    if (!notification) {
        notification = document.createElement('div');
        notification.id = 'updateNotification';
        notification.className = 'update-notification';
        document.body.appendChild(notification);
    }
    
    // Update notification content
    notification.innerHTML = `
        <i class="fas fa-sync-alt"></i>
        <span>${count} new record(s) added</span>
    `;
    
    // Show notification
    notification.classList.add('show');
    
    // Hide after 3 seconds
    setTimeout(() => {
        notification.classList.remove('show');
        notification.classList.add('fade-out');
        setTimeout(() => {
            notification.classList.remove('fade-out');
            if (notification.parentNode) {
                notification.remove();
            }
        }, 500);
    }, 3000);
}

// ============================================
// FILTERING AND PAGINATION FUNCTIONS
// ============================================

function filterTable() {
    console.log('filterTable called');

    const searchInput = document.getElementById('searchInput');
    const dateFrom = document.getElementById('dateFrom');
    const dateTo = document.getElementById('dateTo');
    const typeFilter = document.getElementById('typeFilter');

    const searchTerm = searchInput.value.toLowerCase().trim();
    const typeValue = typeFilter.value;
    const dateFromValue = dateFrom.value;
    const dateToValue = dateTo.value;

    // Clear all highlights before applying new filter
    removeAllHighlights();

    filteredActivities = allActivities.filter(activity => {
        // Search filter
        if (searchTerm && !activity.searchableText.includes(searchTerm)) {
            return false;
        }

        // Type filter
        if (typeValue && activity.type !== typeValue) {
            return false;
        }

        // Date range filter
        if (activity.date) {
            if (dateFromValue && activity.date < dateFromValue) {
                return false;
            }
            if (dateToValue && activity.date > dateToValue) {
                return false;
            }
        }

        return true;
    });

    console.log(`Filtered ${filteredActivities.length} of ${allActivities.length} activities`);

    currentPage = 1;
    displayPage(currentPage);
    updatePaginationInfo();
    updatePaginationControls();

    // Apply highlights if search term exists
    if (searchTerm) {
        highlightSearchTerm(searchTerm);
    }
}

function removeAllHighlights() {
    allActivities.forEach(activity => {
        if (activity.element) {
            const cells = activity.element.querySelectorAll('td');
            cells.forEach(cell => {
                const highlightSpans = cell.querySelectorAll('.highlight');
                highlightSpans.forEach(span => {
                    const textNode = document.createTextNode(span.textContent);
                    span.parentNode.replaceChild(textNode, span);
                });
                cell.normalize();
            });
        }
    });
}

function highlightSearchTerm(searchTerm) {
    if (!searchTerm) return;

    const regex = new RegExp(`(${escapeRegExp(searchTerm)})`, 'gi');

    filteredActivities.forEach(activity => {
        if (activity.element) {
            const cells = activity.element.querySelectorAll('td');
            cells.forEach((cell, index) => {
                if (index === cells.length - 1) return;

                const textContent = cell.textContent;
                const highlighted = textContent.replace(regex, '<span class="highlight">$1</span>');

                if (highlighted !== textContent) {
                    cell.innerHTML = highlighted;
                }
            });
        }
    });
}

function displayPage(page) {
    currentPage = page;

    const startIndex = (page - 1) * recordsPerPage;
    const endIndex = startIndex + recordsPerPage;
    const pageActivities = filteredActivities.slice(startIndex, endIndex);

    // Hide all rows first
    allActivities.forEach(activity => {
        if (activity.element) {
            activity.element.style.display = 'none';
        }
    });

    // Show only rows on current page
    pageActivities.forEach(activity => {
        if (activity.element) {
            activity.element.style.display = '';
        }
    });

    // Show/hide empty state
    const existingEmptyRow = document.getElementById('emptyStateRow');
    if (filteredActivities.length === 0 && !existingEmptyRow) {
        const emptyRow = document.createElement('tr');
        emptyRow.id = 'emptyStateRow';
        emptyRow.innerHTML = `
            <td colspan="8" style="text-align: center; padding: 40px;">
                <div class="empty-state">
                    <i class="fas fa-database"></i>
                    <h3>No records found</h3>
                    <p>Try changing your search criteria</p>
                </div>
            </td>
        `;
        document.getElementById('tableBody').appendChild(emptyRow);
    } else if (filteredActivities.length > 0 && existingEmptyRow) {
        existingEmptyRow.remove();
    }
}

function updatePaginationInfo() {
    const totalActivities = filteredActivities.length;
    const start = totalActivities === 0 ? 0 : Math.min((currentPage - 1) * recordsPerPage + 1, totalActivities);
    const end = Math.min(currentPage * recordsPerPage, totalActivities);

    const paginationInfo = document.getElementById('paginationInfo');
    if (paginationInfo) {
        paginationInfo.textContent = totalActivities === 0 ?
            'Showing 0 records' :
            `Showing ${start} to ${end} of ${totalActivities} records`;
    }

    const paginationContainer = document.getElementById('paginationContainer');
    if (paginationContainer) {
        paginationContainer.style.display = totalActivities === 0 ? 'none' : 'block';
    }
}

function setupPagination() {
    const paginationControls = document.getElementById('paginationControls');
    if (!paginationControls) return;

    paginationControls.innerHTML = `
        <button class="pagination-btn" id="firstPage" title="First Page">
            <i class="fas fa-angle-double-left"></i>
        </button>
        <button class="pagination-btn" id="prevPage" title="Previous Page">
            <i class="fas fa-angle-left"></i>
        </button>
        <div id="pageNumbers"></div>
        <button class="pagination-btn" id="nextPage" title="Next Page">
            <i class="fas fa-angle-right"></i>
        </button>
        <button class="pagination-btn" id="lastPage" title="Last Page">
            <i class="fas fa-angle-double-right"></i>
        </button>
    `;

    attachPaginationListeners();
    updatePaginationControls();
}

function attachPaginationListeners() {
    document.getElementById('firstPage')?.addEventListener('click', () => goToPage(1));
    document.getElementById('prevPage')?.addEventListener('click', prevPage);
    document.getElementById('nextPage')?.addEventListener('click', nextPage);
    document.getElementById('lastPage')?.addEventListener('click', goToLastPage);
}

function updatePaginationControls() {
    const totalPages = Math.ceil(filteredActivities.length / recordsPerPage);
    const pageNumbersDiv = document.getElementById('pageNumbers');

    if (!pageNumbersDiv) return;

    pageNumbersDiv.innerHTML = '';

    if (totalPages <= 7) {
        for (let i = 1; i <= totalPages; i++) {
            pageNumbersDiv.appendChild(createPageButton(i));
        }
    } else {
        pageNumbersDiv.appendChild(createPageButton(1));

        if (currentPage > 3) {
            pageNumbersDiv.appendChild(createEllipsis());
        }

        let startPage = Math.max(2, currentPage - 1);
        let endPage = Math.min(totalPages - 1, currentPage + 1);

        for (let i = startPage; i <= endPage; i++) {
            if (i > 1 && i < totalPages) {
                pageNumbersDiv.appendChild(createPageButton(i));
            }
        }

        if (currentPage < totalPages - 2) {
            pageNumbersDiv.appendChild(createEllipsis());
        }

        if (totalPages > 1) {
            pageNumbersDiv.appendChild(createPageButton(totalPages));
        }
    }

    updatePaginationButtonStates(totalPages);
}

function createPageButton(pageNumber) {
    const pageBtn = document.createElement('button');
    pageBtn.className = `pagination-btn ${pageNumber === currentPage ? 'active' : ''}`;
    pageBtn.textContent = pageNumber;
    pageBtn.title = `Go to page ${pageNumber}`;
    pageBtn.addEventListener('click', () => goToPage(pageNumber));
    return pageBtn;
}

function createEllipsis() {
    const ellipsis = document.createElement('span');
    ellipsis.textContent = '...';
    ellipsis.style.padding = '0 8px';
    ellipsis.style.color = '#666';
    ellipsis.style.alignSelf = 'center';
    return ellipsis;
}

function updatePaginationButtonStates(totalPages) {
    const firstPageBtn = document.getElementById('firstPage');
    const prevPageBtn = document.getElementById('prevPage');
    const nextPageBtn = document.getElementById('nextPage');
    const lastPageBtn = document.getElementById('lastPage');

    [firstPageBtn, prevPageBtn].forEach(btn => {
        if (btn) {
            btn.disabled = currentPage === 1;
            btn.style.opacity = currentPage === 1 ? '0.5' : '1';
            btn.style.cursor = currentPage === 1 ? 'not-allowed' : 'pointer';
        }
    });

    [nextPageBtn, lastPageBtn].forEach(btn => {
        if (btn) {
            btn.disabled = currentPage === totalPages || totalPages === 0;
            btn.style.opacity = (currentPage === totalPages || totalPages === 0) ? '0.5' : '1';
            btn.style.cursor = (currentPage === totalPages || totalPages === 0) ? 'not-allowed' : 'pointer';
        }
    });
}

function goToPage(page) {
    const totalPages = Math.ceil(filteredActivities.length / recordsPerPage);
    if (page >= 1 && page <= totalPages && page !== currentPage) {
        displayPage(page);
        updatePaginationInfo();
        updatePaginationControls();
    }
}

function prevPage() {
    if (currentPage > 1) {
        goToPage(currentPage - 1);
    }
}

function nextPage() {
    const totalPages = Math.ceil(filteredActivities.length / recordsPerPage);
    if (currentPage < totalPages) {
        goToPage(currentPage + 1);
    }
}

function goToLastPage() {
    const totalPages = Math.ceil(filteredActivities.length / recordsPerPage);
    goToPage(totalPages);
}

function escapeRegExp(string) {
    return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function escapeHtml(text) {
    if (text === undefined || text === null) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// ============================================
// VIEW DETAILS FUNCTION
// ============================================

function viewDetails(activity) {
    let details = `ID: ${activity.id}\n`;
    
    if (activity.type === 'bnew') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const serials = listify(activity.serial_no);
        const models = listify(activity.machine_model);
        const units = listify(activity.unit_type);

        const maxLength = Math.max(serials.length, models.length, units.length);

        details += `Machine Details: \n\n`;
        for (let i = 0; i < maxLength; i++) {
            if (models[i]) details += `Model: ${models[i]}\n`;
            if (units[i]) details += `Units: ${units[i]}\n`;
            if (serials[i]) details += `Serial: ${serials[i]}\n\n`;
        }
    } else if (activity.type === 'usedmachine') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const models = listify(activity.machine_model);
        const serials = listify(activity.serial_no);
        const mrStarts = listify(activity.mr_start);
        const colorImps = listify(activity.color_impression);
        const blackImps = listify(activity.black_impression);
        const colorLargeImps = listify(activity.color_large_impression);

        if (models.length || mrStarts.length || colorImps.length || blackImps.length || colorLargeImps.length) {
            details += `Machine Details:\n`;
            const maxItems = Math.max(
                models.length, serials.length, mrStarts.length,
                colorImps.length, blackImps.length, colorLargeImps.length
            );

            for (let i = 0; i < maxItems; i++) {
                if (models[i]) details += `${models[i]}`;
                details += `\nSerial: ${serials[i] || '0'}`;
                details += `\nMR Start: ${mrStarts[i] || '0'}`;
                details += `\nColor: ${colorImps[i] || '0'}`;
                details += `\nBlack: ${blackImps[i] || '0'}`;
                details += `\nColor Large: ${colorLargeImps[i] || '0'}\n\n`;
            }
        }
    } else if (activity.type === 'replacementmachine') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const models = listify(activity.machine_model);
        const serials = listify(activity.serial_no);
        const mrStarts = listify(activity.mr_start);
        const colorImps = listify(activity.color_impression);
        const blackImps = listify(activity.black_impression);
        const colorLargeImps = listify(activity.color_large_impression);

        if (models.length || mrStarts.length || colorImps.length || blackImps.length || colorLargeImps.length) {
            details += `Machine Details:\n`;
            const maxItems = Math.max(
                models.length, serials.length, mrStarts.length,
                colorImps.length, blackImps.length, colorLargeImps.length
            );

            for (let i = 0; i < maxItems; i++) {
                if (models[i]) {
                    details += `---------------\n`;
                    details += `${models[i]}\n`;
                    if (serials[i]) details += `Serial: ${serials[i]}\n`;
                    details += `MR Start: ${mrStarts[i] || '0'}\n`;
                    details += `Color: ${colorImps[i] || '0'}\n`;
                    details += `Black: ${blackImps[i] || '0'}\n`;
                    details += `Color Large: ${colorLargeImps[i] || '0'}\n\n`;
                } else {
                    if (models[i]) details += `${models[i]}\n`;
                    if (serials[i]) details += `Serial: ${serials[i]}\n`;
                    details += `MR Start: ${mrStarts[i] || '0'}\n`;
                    details += `Color: ${colorImps[i] || '0'}\n`;
                    details += `Black: ${blackImps[i] || '0'}\n`;
                    details += `Color Large: ${colorLargeImps[i] || '0'}\n\n`;
                }
            }
        }
    } else if (activity.type === 'pulloutmachine') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const models = listify(activity.machine_model);
        const serials = listify(activity.serial_no);
        const mrEnds = listify(activity.mr_end);
        const colorImps = listify(activity.color_impression);
        const blackImps = listify(activity.black_impression);
        const colorLargeImps = listify(activity.color_large_impression);

        if (models.length || mrEnds.length || colorImps.length || blackImps.length || colorLargeImps.length) {
            details += `Machine Details:\n`;
            const maxItems = Math.max(
                models.length, serials.length, mrEnds.length,
                colorImps.length, blackImps.length, colorLargeImps.length
            );

            for (let i = 0; i < maxItems; i++) {
                if (models[i]) {
                    details += `---------------\n`;
                    details += `${models[i]}\n`;
                    if (serials[i]) details += `Serial: ${serials[i]}\n`;
                    details += `MR End: ${mrEnds[i] || '0'}\n`;
                    details += `Color: ${colorImps[i] || '0'}\n`;
                    details += `Black: ${blackImps[i] || '0'}\n`;
                    details += `Color Large: ${colorLargeImps[i] || '0'}\n\n`;
                } else {
                    if (models[i]) details += `${models[i]}\n`;
                    if (serials[i]) details += `Serial: ${serials[i]}\n`;
                    details += `MR End: ${mrEnds[i] || '0'}\n`;
                    details += `Color: ${colorImps[i] || '0'}\n`;
                    details += `Black: ${blackImps[i] || '0'}\n`;
                    details += `Color Large: ${colorLargeImps[i] || '0'}\n\n`;
                }
            }
        }
    } else if (activity.type === 'drwithprice') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        details += `Item Details:\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const quantities = listify(activity.quantity);
        const prices = listify(activity.price);
        const totals = listify(activity.total);
        const descriptions = listify(activity.item_description);
        const machineModel = listify(activity.machine_model);

        const maxItems = Math.max(quantities.length, prices.length, totals.length, descriptions.length, machineModel.length);
        let totalAmount = 0;

        for (let i = 0; i < maxItems; i++) {
            if (machineModel[i]) details += `Machine Model: ${machineModel[i]}\n`;
            if (descriptions[i]) details += `Description: ${descriptions[i]}\n`;
            if (quantities[i]) details += `Quantity: ${quantities[i]}\n`;
            if (prices[i]) details += `Price: ${prices[i]}\n`;
            if (totals[i]) {
                details += `Total: ${totals[i]}\n\n`;
                totalAmount += parseFloat(totals[i]) || 0;
            }
        }

        details += `\nGrand Total: ${totalAmount.toFixed(2)}\n`;

    } else if (activity.type === 'drinvoice') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        details += `Item Details:\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const quantities = listify(activity.quantity);
        const itemdescriptions = listify(activity.item_description);
        const machineModels = listify(activity.machine_model);
        const under_pos = listify(activity.under_po_no);
        const under_invoice = listify(activity.under_invoice_no);
        const notes = listify(activity.note);
        const deliveries = listify(activity.delivery_type);

        const maxItems = Math.max(
            quantities.length, itemdescriptions.length, machineModels.length,
            under_pos.length, under_invoice.length, notes.length, deliveries.length
        );

        for (let i = 0; i < maxItems; i++) {
            if (machineModels[i]) details += `Machine Model: ${machineModels[i]}\n`;
            if (under_pos[i]) details += `Under PO No: ${under_pos[i]}\n`;
            if (under_invoice[i]) details += `Under Invoice No: ${under_invoice[i]}\n`;
            if (itemdescriptions[i]) details += `Description: ${itemdescriptions[i]}\n`;
            if (quantities[i]) details += `Quantity: ${quantities[i]}\n`;
            if (deliveries[i]) details += `Delivered Type: ${deliveries[i]}\n`;
            if (notes[i]) details += `Notes: ${notes[i]}\n\n`;
        }

    } else if (activity.type === 'useddr') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        details += `Item Details:\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);

        const quantities = listify(activity.quantity);
        const itemdescriptions = listify(activity.item_description);

        const maxItems = Math.max(quantities.length, itemdescriptions.length);

        details += `Machine Model: ${activity.machine_model}\n`;
        details += `Serial No: ${activity.serial_no}\n`;
        details += `MR Start: ${activity.mr_start}\n`;
        details += `PR No: ${activity.pr_number}\n`;
        details += `Technician: ${activity.technician_name}\n\n`;

        for (let i = 0; i < maxItems; i++) {
            if (quantities[i]) details += `Quantity: ${quantities[i]}\n`;
            if (itemdescriptions[i]) details += `Description: ${itemdescriptions[i]}\n`;
        }

    } else if (activity.type === 'pulloutandreplacement') {
        details += `SI Number: ${activity.si_number}\n`;
        details += `DR Number: ${activity.dr_number}\n`;
        details += `Delivered To: ${activity.delivered_to}\n`;
        details += `TIN: ${activity.tin}\n`;
        details += `Address: ${activity.address}\n`;
        details += `Terms: ${activity.terms}\n`;
        details += `SI Date: ${activity.si_date}\n`;
        details += `Type: ${activity.type}\n`;
        if (activity.status) details += `Status: ${activity.status}\n`;
        details += `Created At: ${activity.created_at}\n`;
        details += `Particulars: ${activity.particulars}\n\n`;

        details += `Item Details:\n\n`;

        const listify = (str) => (str || '').split(',').map(s => s.trim()).filter(Boolean);
        const machineModels = listify(activity.machine_model);
        const serials = listify(activity.serial_no);
        const unitTypes = listify(activity.unit_type);
        const mrStarts = listify(activity.mr_start);
        const mrEnds = listify(activity.mr_end);
        const colorImps = listify(activity.color_impression);
        const blackImps = listify(activity.black_impression);
        const colorLargeImps = listify(activity.color_large_impression);

        let replaceStart = 0;
        let pulloutStart = mrStarts.length > 1 ? 2 : 1;

        details += `Replacement Machine Details: \n\n`;
        for (let i = replaceStart; i < mrStarts.length; i++) {
            if (machineModels[i]) details += `Machine Model: ${machineModels[i]}\n`;
            if (serials[i]) details += `Serial No: ${serials[i]}\n`;
            if (unitTypes[i]) details += `Unit Type: ${unitTypes[i]}\n`;
            if (mrStarts[i]) details += `MR Start: ${mrStarts[i]}\n`;
            if (colorImps[i]) details += `Color Impression: ${colorImps[i]}\n`;
            if (blackImps[i]) details += `Black Impression: ${blackImps[i]}\n`;
            if (colorLargeImps[i]) details += `Color Large Impression: ${colorLargeImps[i]}\n\n`;
        }

        details += `Pull-out Machine Details: \n\n`;
        for (let j = pulloutStart; j <= mrEnds.length + 2; j++) {
            if (machineModels[j]) details += `Machine Model: ${machineModels[j]}\n`;
            if (serials[j]) details += `Serial No: ${serials[j]}\n`;
            if (mrEnds[j]) details += `MR End: ${mrEnds[j]}\n`;
            if (colorImps[j]) details += `Color Impression: ${colorImps[j]}\n`;
            if (blackImps[j]) details += `Black Impression: ${blackImps[j]}\n`;
            if (colorLargeImps[j]) details += `Color Large Impression: ${colorLargeImps[j]}\n\n`;
        }
    }

    const modal = document.createElement('div');
    modal.style.position = 'fixed';
    modal.style.top = '0';
    modal.style.left = '0';
    modal.style.right = '0';
    modal.style.bottom = '0';
    modal.style.background = 'rgba(0,0,0,0.5)';
    modal.style.display = 'flex';
    modal.style.justifyContent = 'center';
    modal.style.alignItems = 'center';
    modal.style.zIndex = '1000';

    modal.innerHTML = `
        <div style="background: white; padding: 20px; border-radius: 8px; max-width: 500px; max-height: 80vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <h3 style="margin: 0;">Record Details</h3>
                <button onclick="this.parentElement.parentElement.parentElement.remove()" 
                        style="background: none; border: none; font-size: 20px; cursor: pointer;">×</button>
            </div>
            <div style="white-space: pre-wrap; font-family: monospace; font-size: 14px;">${escapeHtml(details)}</div>
            <div style="margin-top: 15px; text-align: center;">
                <button onclick="this.parentElement.parentElement.parentElement.remove()" 
                        style="background: #667eea; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">
                    Close
                </button>
            </div>
        </div>
    `;
    document.body.appendChild(modal);
}

// Add notification styles
const style = document.createElement('style');
style.textContent = `
    .update-notification {
        position: fixed;
        bottom: 20px;
        right: 20px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 12px 24px;
        border-radius: 50px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        display: flex;
        align-items: center;
        gap: 10px;
        z-index: 9999;
        transform: translateX(400px);
        transition: transform 0.3s ease;
        font-weight: 500;
    }
    
    .update-notification.show {
        transform: translateX(0);
    }
    
    .update-notification.fade-out {
        opacity: 0;
        transition: opacity 0.3s ease;
    }
    
    .update-notification i {
        font-size: 18px;
    }
    
    .new-record-highlight {
        animation: highlightPulse 3s ease-in-out;
    }
    
    @keyframes highlightPulse {
        0% {
            background-color: rgba(102, 126, 234, 0.3);
        }
        100% {
            background-color: transparent;
        }
    }
`;
document.head.appendChild(style);
    </script>
</body>

</html>