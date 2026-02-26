// MAIN JS - COMPLETE FIXED VERSION WITH WORKING MODALS AND REAL-TIME UPDATES
let currentPage = 1;
const recordsPerPage = 10;
let allInvoices = [];
let filteredInvoices = [];

// Real-time update variables
let lastCheckTimestamp = Math.floor(Date.now() / 1000);
const pollingInterval = 5000; // Fixed 5 seconds
let retryCount = 0;
const maxRetries = 3;

// DOM Elements (will be initialized in DOMContentLoaded)
let invoicesTableBody;
let searchInput;
let totalRowsElement;

// ============================================
// MODAL FUNCTIONS - MUST BE IN GLOBAL SCOPE
// ============================================

// Edit invoice function
function editInvoice(id) {
    console.log('Edit invoice clicked with ID:', id);
    window.location.href = '?edit=' + id;
}

// View invoice function
function viewInvoice(id) {
    console.log('View invoice clicked with ID:', id);
    window.location.href = '?view=' + id;
}

// Close modal function
function closeModal(modalId) {
    console.log('Closing modal:', modalId);
    
    if (modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('show');
            modal.style.display = 'none';
        }
    } else {
        const modals = document.querySelectorAll('.modal');
        modals.forEach(modal => {
            modal.classList.remove('show');
            modal.style.display = 'none';
        });
    }
    
    document.body.classList.remove('modal-open');
    document.body.style.overflow = '';
    
    cleanURL();
}

// Clean URL function
function cleanURL() {
    const currentURL = new URL(window.location);
    const hasEditParam = currentURL.searchParams.has('edit');
    const hasViewParam = currentURL.searchParams.has('view');
    
    if (hasEditParam || hasViewParam) {
        currentURL.searchParams.delete('edit');
        currentURL.searchParams.delete('view');
        window.history.replaceState({}, '', currentURL.toString());
        console.log('URL cleaned:', window.location.href);
    }
}

// Show modal function
function showModal(modalId) {
    console.log('showModal called for:', modalId);
    
    setTimeout(() => {
        const modal = document.getElementById(modalId);
        if (modal) {
            console.log('Modal element found:', modalId);
            
            modal.classList.add('show');
            modal.style.display = 'flex';
            modal.style.opacity = '1';
            modal.style.visibility = 'visible';
            
            document.body.classList.add('modal-open');
            document.body.style.overflow = 'hidden';
            
            console.log(modalId + ' shown successfully');
            
            updateURLForModal(modalId);
        } else {
            console.error(modalId + ' element NOT FOUND in DOM');
        }
    }, 50);
}

// Update URL for modal state
function updateURLForModal(modalId) {
    const currentURL = new URL(window.location);
    const modal = document.getElementById(modalId);
    
    if (modalId === 'editInvoiceModal') {
        const editId = modal?.querySelector('input[name="id"]')?.value;
        if (editId) {
            currentURL.searchParams.set('edit', editId);
            currentURL.searchParams.delete('view');
            window.history.replaceState({}, '', currentURL.toString());
        }
    } else if (modalId === 'viewInvoiceModal') {
        const urlParams = new URLSearchParams(window.location.search);
        const viewId = urlParams.get('view');
        
        if (viewId) {
            currentURL.searchParams.set('view', viewId);
            currentURL.searchParams.delete('edit');
            window.history.replaceState({}, '', currentURL.toString());
        } else {
            const editLink = modal?.querySelector('a[href*="?edit="]');
            if (editLink) {
                const href = editLink.getAttribute('href');
                const match = href.match(/edit=(\d+)/);
                if (match && match[1]) {
                    currentURL.searchParams.set('view', match[1]);
                    currentURL.searchParams.delete('edit');
                    window.history.replaceState({}, '', currentURL.toString());
                }
            }
        }
    }
}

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
        checkForUpdates();
    }, pollingInterval);
}

// Check for new/updated invoices
function checkForUpdates() {
    fetch(`get_invoices.php?last_check=${lastCheckTimestamp}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                retryCount = 0;
                
                if (data.latest_timestamp > lastCheckTimestamp) {
                    console.log('New data detected! Refreshing table...');
                    refreshInvoicesTable(data);
                    lastCheckTimestamp = data.latest_timestamp;
                    
                    // Optional: Show subtle notification
                    showUpdateNotification();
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

// Refresh the invoices table with new data
function refreshInvoicesTable(data) {
    if (!invoicesTableBody) return;
    
    // Store current search term
    const currentSearch = searchInput?.value.toLowerCase().trim() || '';
    
    // Clear existing table
    invoicesTableBody.innerHTML = '';
    
    // Rebuild table with new data
    data.invoices.forEach(invoice => {
        const row = createInvoiceRow(invoice);
        invoicesTableBody.appendChild(row);
    });
    
    // Re-initialize table data
    initializeTable();
    
    // Re-apply search if active
    if (currentSearch) {
        searchInput.value = currentSearch;
        searchInvoices();
    }
    
    // Update statistics
    updateStatistics(data);
    
    console.log('Table refreshed with new data');
}

// Create a new table row for an invoice
function createInvoiceRow(invoice) {
    const row = document.createElement('tr');
    row.setAttribute('data-id', invoice.id);
    
    row.innerHTML = `
        <td>${escapeHtml(invoice.si_number)}</td>
        <td>${escapeHtml(invoice.dr_number)}</td>
        <td class="text-truncate">${escapeHtml(invoice.delivered_to)}</td>
        <td>${escapeHtml(invoice.tin)}</td>
        <td class="text-truncate">${escapeHtml(invoice.address)}</td>
        <td>${escapeHtml(invoice.terms)}</td>
        <td class="text-truncate">${escapeHtml(invoice.particulars)}</td>
        <td>${escapeHtml(invoice.si_date)}</td>
        <td>${escapeHtml(invoice.type)}</td>
        <td class="action-cell">
            <div class="action-buttons">
                <button class="btn-action btn-view"
                    onclick="viewInvoice(${invoice.id})"
                    data-id="${invoice.id}">
                    <i class="fas fa-eye"></i>View
                </button>
                <button class="btn-action btn-edit"
                    onclick="editInvoice(${invoice.id})"
                    data-id="${invoice.id}">
                    <i class="fas fa-edit"></i>Edit
                </button>
                <button class="btn-action btn-print"
                    onclick="window.open('print.php?id=${invoice.id}', '_blank')">
                    <i class="fas fa-print"></i>Print
                </button>
            </div>
        </td>
    `;
    
    return row;
}

// Helper function to escape HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Update statistics on the page
function updateStatistics(data) {
    const totalRowsElement = document.getElementById('totalRows');
    if (totalRowsElement) {
        totalRowsElement.textContent = data.total_invoices;
    }
}

// Show subtle notification when new data arrives
function showUpdateNotification() {
    // Create temporary notification
    const notification = document.createElement('div');
    notification.className = 'update-notification';
    notification.innerHTML = `
        <i class="fas fa-sync-alt"></i>
        <span>Table updated</span>
    `;
    document.body.appendChild(notification);
    
    // Remove after 2 seconds
    setTimeout(() => {
        notification.classList.add('fade-out');
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 500);
    }, 2000);
}

// ============================================
// TABLE FUNCTIONS
// ============================================

function initializeTable() {
    const rows = invoicesTableBody.querySelectorAll('tr');
    
    allInvoices = Array.from(rows).map((row, index) => {
        const cells = row.querySelectorAll('td');
        
        if (cells.length === 0 || cells.length < 10) return null;
        
        const viewButton = row.querySelector('.btn-view');
        const invoiceId = viewButton?.dataset?.id || null;
        
        if (!invoiceId) return null;
        
        const cellTexts = Array.from(cells).slice(0, 9).map(cell => cell.textContent.trim());
        
        return {
            id: invoiceId,
            index: index,
            si_number: cellTexts[0],
            dr_number: cellTexts[1],
            delivered_to: cellTexts[2],
            tin: cellTexts[3],
            address: cellTexts[4],
            terms: cellTexts[5],
            particulars: cellTexts[6],
            si_date: cellTexts[7],
            type: cellTexts[8],
            rowElement: row,
            searchableText: cellTexts.join(' ').toLowerCase(),
            actionContainer: row.querySelector('.action-buttons')
        };
    }).filter(invoice => invoice !== null && invoice.id !== null);
    
    filteredInvoices = [...allInvoices];
    
    displayPage(currentPage);
    updatePaginationInfo();
}

function searchInvoices() {
    const searchTerm = searchInput.value.toLowerCase().trim();
    
    if (searchTerm === '') {
        filteredInvoices = [...allInvoices];
    } else {
        filteredInvoices = allInvoices.filter(invoice => 
            invoice.searchableText.includes(searchTerm)
        );
    }
    
    currentPage = 1;
    displayPage(currentPage);
    updatePaginationInfo();
}

function displayPage(page) {
    currentPage = page;
    
    const startIndex = (page - 1) * recordsPerPage;
    const endIndex = startIndex + recordsPerPage;
    const pageInvoices = filteredInvoices.slice(startIndex, endIndex);
    
    allInvoices.forEach(invoice => {
        invoice.rowElement.style.display = 'none';
    });
    
    pageInvoices.forEach(invoice => {
        invoice.rowElement.style.display = '';
        
        if (invoice.actionContainer) {
            invoice.actionContainer.style.cssText = 'display: flex !important; visibility: visible !important; opacity: 1 !important; gap: 8px; align-items: center; justify-content: center; min-width: 200px;';
            
            const buttons = invoice.actionContainer.querySelectorAll('.btn-action');
            buttons.forEach(btn => {
                btn.style.cssText = 'display: inline-flex !important; visibility: visible !important; opacity: 1 !important; align-items: center; justify-content: center; padding: 8px 12px; height: 34px; min-width: 70px; white-space: nowrap;';
            });
        }
    });
    
    updatePaginationInfo();
    updatePaginationControls();
    highlightSearchTerm();
}

function updatePaginationInfo() {
    const totalInvoices = filteredInvoices.length;
    totalRowsElement.textContent = totalInvoices;
    
    const existingEmptyRow = document.getElementById('emptyStateRow');
    
    if (totalInvoices === 0 && !existingEmptyRow) {
        const emptyRow = document.createElement('tr');
        emptyRow.id = 'emptyStateRow';
        emptyRow.innerHTML = `
            <td colspan="9" style="text-align: center; padding: 40px;">
                <div class="empty-state">
                    <i class="fas fa-file-alt"></i>
                    <h3>No invoices found</h3>
                    <p>No invoices match your search criteria</p>
                </div>
            </td>
        `;
        invoicesTableBody.appendChild(emptyRow);
    } else if (totalInvoices > 0 && existingEmptyRow) {
        existingEmptyRow.remove();
    }
}

function setupPagination() {
    const existingPagination = document.querySelector('.pagination-controls');
    if (existingPagination) {
        existingPagination.remove();
    }
    
    const paginationDiv = document.querySelector('.pagination');
    const controlsDiv = document.createElement('div');
    controlsDiv.className = 'pagination-controls';
    controlsDiv.innerHTML = `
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
    paginationDiv.appendChild(controlsDiv);
    
    attachPaginationListeners();
    updatePaginationControls();
}

function attachPaginationListeners() {
    const firstPageBtn = document.getElementById('firstPage');
    const prevPageBtn = document.getElementById('prevPage');
    const nextPageBtn = document.getElementById('nextPage');
    const lastPageBtn = document.getElementById('lastPage');
    
    if (firstPageBtn) firstPageBtn.addEventListener('click', () => goToPage(1));
    if (prevPageBtn) prevPageBtn.addEventListener('click', prevPage);
    if (nextPageBtn) nextPageBtn.addEventListener('click', nextPage);
    if (lastPageBtn) lastPageBtn.addEventListener('click', goToLastPage);
}

function updatePaginationControls() {
    const totalPages = Math.ceil(filteredInvoices.length / recordsPerPage);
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
            const ellipsis = document.createElement('span');
            ellipsis.textContent = '...';
            ellipsis.style.padding = '0 8px';
            ellipsis.style.color = '#666';
            pageNumbersDiv.appendChild(ellipsis);
        }
        
        let startPage = Math.max(2, currentPage - 1);
        let endPage = Math.min(totalPages - 1, currentPage + 1);
        
        for (let i = startPage; i <= endPage; i++) {
            if (i > 1 && i < totalPages) {
                pageNumbersDiv.appendChild(createPageButton(i));
            }
        }
        
        if (currentPage < totalPages - 2) {
            const ellipsis = document.createElement('span');
            ellipsis.textContent = '...';
            ellipsis.style.padding = '0 8px';
            ellipsis.style.color = '#666';
            pageNumbersDiv.appendChild(ellipsis);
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

function updatePaginationButtonStates(totalPages) {
    const firstPageBtn = document.getElementById('firstPage');
    const prevPageBtn = document.getElementById('prevPage');
    const nextPageBtn = document.getElementById('nextPage');
    const lastPageBtn = document.getElementById('lastPage');
    
    if (firstPageBtn) {
        firstPageBtn.disabled = currentPage === 1;
        firstPageBtn.style.opacity = currentPage === 1 ? '0.5' : '1';
        firstPageBtn.style.cursor = currentPage === 1 ? 'not-allowed' : 'pointer';
    }
    
    if (prevPageBtn) {
        prevPageBtn.disabled = currentPage === 1;
        prevPageBtn.style.opacity = currentPage === 1 ? '0.5' : '1';
        prevPageBtn.style.cursor = currentPage === 1 ? 'not-allowed' : 'pointer';
    }
    
    if (nextPageBtn) {
        nextPageBtn.disabled = currentPage === totalPages || totalPages === 0;
        nextPageBtn.style.opacity = (currentPage === totalPages || totalPages === 0) ? '0.5' : '1';
        nextPageBtn.style.cursor = (currentPage === totalPages || totalPages === 0) ? 'not-allowed' : 'pointer';
    }
    
    if (lastPageBtn) {
        lastPageBtn.disabled = currentPage === totalPages || totalPages === 0;
        lastPageBtn.style.opacity = (currentPage === totalPages || totalPages === 0) ? '0.5' : '1';
        lastPageBtn.style.cursor = (currentPage === totalPages || totalPages === 0) ? 'not-allowed' : 'pointer';
    }
}

function goToPage(page) {
    const totalPages = Math.ceil(filteredInvoices.length / recordsPerPage);
    if (page >= 1 && page <= totalPages && page !== currentPage) {
        displayPage(page);
    }
}

function prevPage() {
    if (currentPage > 1) {
        goToPage(currentPage - 1);
    }
}

function nextPage() {
    const totalPages = Math.ceil(filteredInvoices.length / recordsPerPage);
    if (currentPage < totalPages) {
        goToPage(currentPage + 1);
    }
}

function goToLastPage() {
    const totalPages = Math.ceil(filteredInvoices.length / recordsPerPage);
    goToPage(totalPages);
}

function highlightSearchTerm() {
    const searchTerm = searchInput.value.toLowerCase().trim();
    
    if (searchTerm === '') {
        allInvoices.forEach(invoice => {
            if (invoice.rowElement.style.display !== 'none') {
                const cells = invoice.rowElement.querySelectorAll('td');
                cells.forEach(cell => {
                    if (!cell.classList.contains('action-cell') && cell.innerHTML !== cell.textContent) {
                        cell.innerHTML = cell.textContent;
                    }
                });
            }
        });
        return;
    }
    
    const regex = new RegExp(`(${escapeRegExp(searchTerm)})`, 'gi');
    
    filteredInvoices.forEach(invoice => {
        const cells = invoice.rowElement.querySelectorAll('td');
        cells.forEach(cell => {
            if (cell.classList.contains('action-cell')) return;
            
            const originalText = cell.textContent;
            if (originalText.toLowerCase().includes(searchTerm)) {
                cell.innerHTML = originalText.replace(regex, '<span class="highlight">$1</span>');
            } else if (cell.innerHTML !== originalText) {
                cell.innerHTML = originalText;
            }
        });
    });
}

function escapeRegExp(string) {
    return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function setupModalEventListeners() {
    console.log('Setting up modal event listeners');
    
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal') && !e.target.classList.contains('modal-content')) {
            const modalId = e.target.id;
            closeModal(modalId);
        }
    });
    
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal-close')) {
            e.preventDefault();
            e.stopPropagation();
            const modal = e.target.closest('.modal');
            if (modal) {
                closeModal(modal.id);
            }
        }
    });
    
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeModal();
        }
    });
}

function checkAndShowModalsFromURL() {
    console.log('Checking URL for modal parameters...');
    const urlParams = new URLSearchParams(window.location.search);
    const viewId = urlParams.get('view');
    const editId = urlParams.get('edit');
    
    const viewModal = document.getElementById('viewInvoiceModal');
    const editModal = document.getElementById('editInvoiceModal');
    
    if (viewId && viewModal) {
        console.log('Showing view modal...');
        showModal('viewInvoiceModal');
    } else if (viewId && !viewModal) {
        cleanURL();
    }
    
    if (editId && editModal) {
        console.log('Showing edit modal...');
        showModal('editInvoiceModal');
    } else if (editId && !editModal) {
        cleanURL();
    }
}

function formatPrice(input) {
    let value = input.value.replace(/[^0-9]/g, '');
    if (value === '') {
        input.value = '';
        return;
    }
    input.value = value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

function setupButtonVisibility() {
    allInvoices.forEach(invoice => {
        if (invoice.actionContainer) {
            invoice.actionContainer.style.cssText = 'display: flex !important; visibility: visible !important; opacity: 1 !important; gap: 8px; align-items: center; justify-content: center; min-width: 200px;';
            
            const buttons = invoice.actionContainer.querySelectorAll('.btn-action');
            buttons.forEach(btn => {
                btn.style.cssText = 'display: inline-flex !important; visibility: visible !important; opacity: 1 !important; align-items: center; justify-content: center; padding: 8px 12px; height: 34px; min-width: 70px; white-space: nowrap;';
            });
        }
    });
    
    document.querySelectorAll('.btn-action').forEach(button => {
        button.style.cssText = 'display: inline-flex !important; visibility: visible !important; opacity: 1;';
    });
}

// Add CSS styles for notifications
function addStyles() {
    const style = document.createElement('style');
    style.textContent = `
        .update-notification {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #10b981;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            gap: 10px;
            z-index: 9999;
            animation: slideUp 0.3s ease;
            font-size: 14px;
        }
        
        @keyframes slideUp {
            from {
                transform: translateY(100%);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .update-notification.fade-out {
            animation: fadeOut 0.3s ease forwards;
        }
        
        @keyframes fadeOut {
            to {
                opacity: 0;
                transform: translateY(20px);
            }
        }
        
        .pagination-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            margin-top: 15px;
        }
        
        .pagination-btn {
            padding: 8px 12px;
            border: 1px solid #ddd;
            background: white;
            cursor: pointer;
            border-radius: 4px;
            transition: all 0.3s ease;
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
        }
        
        .pagination-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .highlight {
            background-color: #ffeb3b;
            padding: 2px;
            border-radius: 2px;
            font-weight: bold;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #666;
        }
        
        .empty-state i {
            font-size: 48px;
            color: #ddd;
            margin-bottom: 15px;
        }
    `;
    document.head.appendChild(style);
}

// ============================================
// MAIN INITIALIZATION
// ============================================

document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM Content Loaded - Initializing with real-time updates...');
    
    // Initialize DOM elements
    invoicesTableBody = document.getElementById('invoicesTableBody');
    searchInput = document.getElementById('searchInput');
    totalRowsElement = document.getElementById('totalRows');
    
    // Add styles
    addStyles();
    
    // Check if required elements exist
    if (!invoicesTableBody || !searchInput || !totalRowsElement) {
        console.error('Required DOM elements not found');
        return;
    }
    
    initializeTable();
    setupPagination();
    setupModalEventListeners();
    setupButtonVisibility();
    
    // Check URL parameters and show modals on page load
    setTimeout(function() {
        checkAndShowModalsFromURL();
    }, 200);
    
    // Add search functionality
    searchInput.addEventListener('input', function() {
        searchInvoices();
    });
    
    // Handle browser back/forward buttons
    window.addEventListener('popstate', function() {
        setTimeout(checkAndShowModalsFromURL, 100);
    });
    
    // START REAL-TIME UPDATES (every 5 seconds)
    startRealTimeUpdates();
    
    console.log('Initialization complete - Auto-refreshing every 5 seconds');
    
});

// Success Modal Functions
function showSuccessModal(message) {
    const modal = document.getElementById('successModal');
    const messageEl = document.getElementById('successMessage');
    
    if (message) {
        messageEl.textContent = message;
    }
    
    modal.classList.add('show');
    
    // Auto close after 2 seconds
    setTimeout(() => {
        closeSuccessModal();
    }, 2000);
}

function closeSuccessModal() {
    const modal = document.getElementById('successModal');
    modal.classList.remove('show');
}

// Modified update function in your PHP code - Change this part: