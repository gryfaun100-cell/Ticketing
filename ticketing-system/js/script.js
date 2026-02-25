// Form validation
function validateForm(formId) {
    const form = document.getElementById(formId);
    const inputs = form.querySelectorAll('input[required], select[required], textarea[required]');
    
    for (let input of inputs) {
        if (!input.value.trim()) {
            alert('Please fill in all required fields');
            input.focus();
            return false;
        }
    }
    return true;
}

// Auto-hide alerts after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    });
});

// Modal functionality
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'block';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
}

// Search functionality for tables
function searchTable(inputId, tableId) {
    const input = document.getElementById(inputId);
    const filter = input.value.toUpperCase();
    const table = document.getElementById(tableId);
    const rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        const cells = rows[i].getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length; j++) {
            const cell = cells[j];
            if (cell) {
                const textValue = cell.textContent || cell.innerText;
                if (textValue.toUpperCase().indexOf(filter) > -1) {
                    found = true;
                    break;
                }
            }
        }
        
        rows[i].style.display = found ? '' : 'none';
    }
}

// AJAX function for dynamic content loading
function loadContent(url, targetId) {
    fetch(url)
        .then(response => response.text())
        .then(data => {
            document.getElementById(targetId).innerHTML = data;
        })
        .catch(error => console.error('Error:', error));
}

// Export table to CSV
function exportToCSV(tableId, filename) {
    const table = document.getElementById(tableId);
    const rows = table.querySelectorAll('tr');
    const csv = [];
    
    for (let row of rows) {
        const cells = row.querySelectorAll('td, th');
        const rowData = [];
        for (let cell of cells) {
            rowData.push('"' + cell.innerText.replace(/"/g, '""') + '"');
        }
        csv.push(rowData.join(','));
    }
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename + '.csv';
    a.click();
    window.URL.revokeObjectURL(url);
}

// Print table
function printTable(tableId) {
    const printContent = document.getElementById(tableId).outerHTML;
    const originalContent = document.body.innerHTML;
    document.body.innerHTML = printContent;
    window.print();
    document.body.innerHTML = originalContent;
}

// Live preview for ticket creation
function previewTicket() {
    const preview = document.getElementById('previewContent');
    const form = document.getElementById('ticketForm');
    const formData = new FormData(form);
    
    let previewHTML = '<h3>Ticket Preview</h3>';
    for (let [key, value] of formData.entries()) {
        if (value) {
            previewHTML += `<p><strong>${key}:</strong> ${value}</p>`;
        }
    }
    
    preview.innerHTML = previewHTML;
}

// Character counter for textareas
function updateCharCount(textareaId, countId, maxLength) {
    const textarea = document.getElementById(textareaId);
    const count = document.getElementById(countId);
    const remaining = maxLength - textarea.value.length;
    
    count.textContent = remaining + ' characters remaining';
    
    if (remaining < 0) {
        count.style.color = 'red';
    } else if (remaining < 50) {
        count.style.color = 'orange';
    } else {
        count.style.color = 'green';
    }
}

// Confirmation dialog for delete actions
function confirmDelete(message, deleteUrl) {
    if (confirm(message || 'Are you sure you want to delete this item?')) {
        window.location.href = deleteUrl;
    }
}

// Toggle sidebar on mobile
function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    
    sidebar.classList.toggle('active');
    mainContent.classList.toggle('sidebar-open');
}

// Auto-refresh ticket list (every 30 seconds)
let autoRefreshInterval;

function startAutoRefresh() {
    if (window.location.pathname.includes('ticket_list.php')) {
        autoRefreshInterval = setInterval(() => {
            location.reload();
        }, 30000);
    }
}

function stopAutoRefresh() {
    clearInterval(autoRefreshInterval);
}

// Initialize auto-refresh
document.addEventListener('DOMContentLoaded', startAutoRefresh);