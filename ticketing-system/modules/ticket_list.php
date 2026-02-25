<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

// Handle delete request
if (isset($_GET['delete']) && hasRole('admin')) {
    try {
        // First delete related remarks
        $pdo->prepare("DELETE FROM ticket_remarks WHERE ticket_id = ?")->execute([$_GET['delete']]);
        // Then delete ticket
        $pdo->prepare("DELETE FROM tickets WHERE id = ?")->execute([$_GET['delete']]);
        $_SESSION['message'] = "Ticket deleted successfully!";
        $_SESSION['message_type'] = 'success';
    } catch (Exception $e) {
        $_SESSION['message'] = "Error deleting ticket: " . $e->getMessage();
        $_SESSION['message_type'] = 'error';
    }
    header('Location: ticket_list.php');
    exit();
}

// Handle status update via AJAX
if (isset($_POST['ajax_status_update'])) {
    $ticket_id = $_POST['ticket_id'];
    $new_status = $_POST['status'];
    
    $stmt = $pdo->prepare("UPDATE tickets SET status = ? WHERE id = ?");
    $stmt->execute([$new_status, $ticket_id]);
    
    // Add remark for status change
    $remark = "Status changed to " . str_replace('_', ' ', $new_status);
    $pdo->prepare("INSERT INTO ticket_remarks (ticket_id, user_id, remark) VALUES (?, ?, ?)")
        ->execute([$ticket_id, $_SESSION['user_id'], $remark]);
    
    echo json_encode(['success' => true]);
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Search and filter
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$priority = $_GET['priority'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build query
$query = "SELECT 
    t.*,
    c.company_name,
    c.contact_person,
    c.email as client_email,
    c.phone as client_phone,
    p.product_name,
    ct.concern_name,
    tc.category_name as technical_name,
    u.full_name as assigned_to_name,
    creator.full_name as created_by_name,
    (SELECT COUNT(*) FROM ticket_remarks WHERE ticket_id = t.id) as remark_count,
    (SELECT remark FROM ticket_remarks WHERE ticket_id = t.id ORDER BY created_at DESC LIMIT 1) as latest_remark
FROM tickets t
LEFT JOIN clients c ON t.client_id = c.id
LEFT JOIN products p ON t.product_id = p.id
LEFT JOIN concern_types ct ON t.concern_id = ct.id
LEFT JOIN technical_categories tc ON t.technical_id = tc.id
LEFT JOIN users u ON t.assigned_to = u.id
LEFT JOIN users creator ON t.created_by = creator.id
WHERE 1=1";

$countQuery = "SELECT COUNT(*) FROM tickets t WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (t.ticket_number LIKE ? OR t.subject LIKE ? OR c.company_name LIKE ? OR c.contact_person LIKE ?)";
    $countQuery .= " AND (t.ticket_number LIKE ? OR t.subject LIKE ? OR c.company_name LIKE ? OR c.contact_person LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
}

if (!empty($status)) {
    $query .= " AND t.status = ?";
    $countQuery .= " AND t.status = ?";
    $params[] = $status;
}

if (!empty($priority)) {
    $query .= " AND t.priority = ?";
    $countQuery .= " AND t.priority = ?";
    $params[] = $priority;
}

if (!empty($date_from)) {
    $query .= " AND DATE(t.created_at) >= ?";
    $countQuery .= " AND DATE(t.created_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND DATE(t.created_at) <= ?";
    $countQuery .= " AND DATE(t.created_at) <= ?";
    $params[] = $date_to;
}

$query .= " ORDER BY t.created_at DESC LIMIT $offset, $limit";

// Get tickets
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

// Get total count for pagination
$totalStmt = $pdo->prepare($countQuery);
$totalStmt->execute(array_slice($params, 0, count($params) - ($date_to ? 2 : 0)));
$totalTickets = $totalStmt->fetchColumn();
$totalPages = ceil($totalTickets / $limit);

// Get all statuses for filter
$statuses = $pdo->query("SELECT DISTINCT status FROM tickets ORDER BY status")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket List - Ticketing System</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .ticket-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .ticket-table th {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            padding: 12px;
            font-size: 13px;
            position: sticky;
            top: 0;
        }
        
        .ticket-table td {
            padding: 12px;
            border-bottom: 1px solid #e3e6f0;
        }
        
        .ticket-table tr:hover {
            background: #f8f9fc;
        }
        
        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-ongoing { background: #cce5ff; color: #004085; }
        .badge-resolved { background: #d4edda; color: #155724; }
        .badge-closed { background: #e2e3e5; color: #383d41; }
        .badge-on_hold { background: #f8d7da; color: #721c24; }
        .badge-in_progress { background: #cce5ff; color: #004085; }
        
        .priority-badge {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
        }
        
        .priority-low { background: #d4edda; color: #155724; }
        .priority-medium { background: #fff3cd; color: #856404; }
        .priority-high { background: #f8d7da; color: #721c24; }
        .priority-critical { background: #dc3545; color: white; }
        
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        
        .action-btn {
            padding: 6px 10px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            color: white;
            font-size: 12px;
            transition: all 0.3s;
        }
        
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        
        .btn-view { background: #17a2b8; }
        .btn-edit { background: #ffc107; }
        .btn-delete { background: #dc3545; }
        .btn-remarks { background: #4e73df; }
        
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
        }
        
        .quick-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .stat-number {
            font-size: 24px;
            font-weight: 700;
            color: #4e73df;
        }
        
        .stat-label {
            font-size: 12px;
            color: #6c757d;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            overflow-y: auto;
        }
        
        .modal-content {
            background: white;
            margin: 30px auto;
            padding: 30px;
            border-radius: 10px;
            width: 90%;
            max-width: 800px;
            position: relative;
        }
        
        .close {
            position: absolute;
            right: 20px;
            top: 10px;
            font-size: 28px;
            cursor: pointer;
            color: #6c757d;
        }
        
        .ticket-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 20px;
        }
        
        .detail-group {
            margin-bottom: 15px;
        }
        
        .detail-label {
            font-weight: 600;
            color: #4e73df;
            font-size: 13px;
            display: block;
            margin-bottom: 3px;
        }
        
        .detail-value {
            padding: 8px;
            background: #f8f9fc;
            border-radius: 5px;
        }
        
        .remarks-timeline {
            max-height: 300px;
            overflow-y: auto;
            padding: 10px;
        }
        
        .remark-item {
            padding: 10px;
            border-left: 3px solid #4e73df;
            background: #f8f9fc;
            margin-bottom: 10px;
        }
        
        .remark-meta {
            font-size: 11px;
            color: #6c757d;
            margin-bottom: 5px;
        }
        
        .pagination {
            display: flex;
            gap: 5px;
            justify-content: center;
            margin-top: 20px;
        }
        
        .page-link {
            padding: 8px 12px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            color: #4e73df;
            text-decoration: none;
        }
        
        .page-link.active {
            background: #4e73df;
            color: white;
            border-color: #4e73df;
        }
        
        @media (max-width: 768px) {
            .ticket-table {
                font-size: 12px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .ticket-detail-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <?php include __DIR__ . '/../includes/menu.php'; ?>
        
        <div class="main-content">
            <div class="top-bar">
                <h1 class="page-title"><i class="fas fa-list"></i> Ticket List</h1>
                <div class="user-info">
                    <span>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
            
            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?php echo $_SESSION['message_type'] ?? 'success'; ?>">
                    <?php 
                    echo $_SESSION['message'];
                    unset($_SESSION['message']);
                    unset($_SESSION['message_type']);
                    ?>
                </div>
            <?php endif; ?>
            
            <!-- Quick Stats -->
            <div class="quick-stats">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $totalTickets; ?></div>
                    <div class="stat-label">Total Tickets</div>
                </div>
                <?php
                $pendingCount = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('pending', 'ongoing')")->fetchColumn();
                $resolvedCount = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'resolved'")->fetchColumn();
                $highPriority = $pdo->query("SELECT COUNT(*) FROM tickets WHERE priority IN ('high', 'critical') AND status != 'closed'")->fetchColumn();
                ?>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $pendingCount; ?></div>
                    <div class="stat-label">Active Tickets</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $resolvedCount; ?></div>
                    <div class="stat-label">Resolved</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $highPriority; ?></div>
                    <div class="stat-label">High Priority</div>
                </div>
            </div>
            
            <!-- Filter Section -->
            <div class="filter-section">
                <input type="text" id="searchInput" class="form-control" placeholder="Search tickets..." value="<?php echo htmlspecialchars($search); ?>">
                
                <select id="statusFilter" class="form-control">
                    <option value="">All Status</option>
                    <option value="pending" <?php echo $status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="ongoing" <?php echo $status == 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                    <option value="in_progress" <?php echo $status == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                    <option value="on_hold" <?php echo $status == 'on_hold' ? 'selected' : ''; ?>>On Hold</option>
                    <option value="resolved" <?php echo $status == 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                    <option value="closed" <?php echo $status == 'closed' ? 'selected' : ''; ?>>Closed</option>
                </select>
                
                <select id="priorityFilter" class="form-control">
                    <option value="">All Priority</option>
                    <option value="low" <?php echo $priority == 'low' ? 'selected' : ''; ?>>Low</option>
                    <option value="medium" <?php echo $priority == 'medium' ? 'selected' : ''; ?>>Medium</option>
                    <option value="high" <?php echo $priority == 'high' ? 'selected' : ''; ?>>High</option>
                    <option value="critical" <?php echo $priority == 'critical' ? 'selected' : ''; ?>>Critical</option>
                </select>
                
                <input type="date" id="dateFrom" class="form-control" value="<?php echo $date_from; ?>" placeholder="From">
                <input type="date" id="dateTo" class="form-control" value="<?php echo $date_to; ?>" placeholder="To">
                
                <button onclick="applyFilters()" class="btn btn-primary">Apply Filters</button>
                <button onclick="clearFilters()" class="btn btn-secondary">Clear</button>
                <a href="data_entry.php" class="btn btn-success">+ New Ticket</a>
            </div>
            
            <!-- Tickets Table -->
            <div class="card">
                <div class="card-header">
                    <h3>Tickets (<?php echo count($tickets); ?>)</h3>
                    <div>
                        <button onclick="exportToCSV()" class="btn btn-sm btn-success">
                            <i class="fas fa-file-csv"></i> Export
                        </button>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="ticket-table">
                        <thead>
                            <tr>
                                <th>Ticket #</th>
                                <th>Client</th>
                                <th>Subject</th>
                                <th>Product</th>
                                <th>Concern</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Assigned To</th>
                                <th>Created</th>
                                <th>Remarks</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($tickets)): ?>
                                <tr>
                                    <td colspan="11" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-ticket-alt fa-3x" style="color: #dee2e6;"></i>
                                        <p style="margin-top: 20px;">No tickets found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($tickets as $ticket): ?>
                                <tr id="ticket-<?php echo $ticket['id']; ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($ticket['ticket_number']); ?></strong>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($ticket['company_name']); ?>
                                        <br><small><?php echo htmlspecialchars($ticket['contact_person']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['product_name']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['concern_name']); ?></td>
                                    <td>
                                        <span class="priority-badge priority-<?php echo $ticket['priority']; ?>">
                                            <?php echo ucfirst($ticket['priority']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php echo str_replace('_', '-', $ticket['status']); ?>">
                                            <?php echo str_replace('_', ' ', ucfirst($ticket['status'])); ?>
                                        </span>
                                        <?php if ($ticket['status'] == 'on_hold'): ?>
                                            <br><small title="Hold reason">⏸️ Hold</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($ticket['assigned_to_name'] ?? 'Unassigned'); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($ticket['created_at'])); ?></td>
                                    <td>
                                        <span class="badge" style="background: #4e73df; color: white;">
                                            <?php echo $ticket['remark_count']; ?> remarks
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button onclick="viewTicket(<?php echo $ticket['id']; ?>)" 
                                                    class="action-btn btn-view" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="editTicket(<?php echo $ticket['id']; ?>)" 
                                                    class="action-btn btn-edit" title="Edit Ticket">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button onclick="viewRemarks(<?php echo $ticket['id']; ?>)" 
                                                    class="action-btn btn-remarks" title="View Remarks">
                                                <i class="fas fa-comments"></i>
                                            </button>
                                            <?php if (hasRole('admin')): ?>
                                                <button onclick="deleteTicket(<?php echo $ticket['id']; ?>)" 
                                                        class="action-btn btn-delete" title="Delete Ticket">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo $status; ?>&priority=<?php echo $priority; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" 
                           class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- View Ticket Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeViewModal()">&times;</span>
            <h2><i class="fas fa-ticket-alt"></i> Ticket Details</h2>
            <div id="ticketDetails" class="ticket-detail-grid">
                <!-- Populated by JavaScript -->
            </div>
        </div>
    </div>
    
    <!-- Edit Ticket Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content" style="max-width: 600px;">
            <span class="close" onclick="closeEditModal()">&times;</span>
            <h2><i class="fas fa-edit"></i> Edit Ticket</h2>
            <iframe id="editFrame" style="width: 100%; height: 500px; border: none;"></iframe>
        </div>
    </div>
    
    <!-- Remarks Modal -->
    <div id="remarksModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeRemarksModal()">&times;</span>
            <h2><i class="fas fa-comments"></i> Ticket Remarks</h2>
            <div id="remarksList" class="remarks-timeline">
                <!-- Populated by JavaScript -->
            </div>
            <div style="margin-top: 20px;">
                <textarea id="newRemark" class="form-control" rows="2" placeholder="Add a remark..."></textarea>
                <button onclick="addRemark()" class="btn btn-primary" style="margin-top: 10px;">
                    <i class="fas fa-plus"></i> Add Remark
                </button>
            </div>
        </div>
    </div>
    
    <script>
        // Apply filters
        function applyFilters() {
            let search = document.getElementById('searchInput').value;
            let status = document.getElementById('statusFilter').value;
            let priority = document.getElementById('priorityFilter').value;
            let dateFrom = document.getElementById('dateFrom').value;
            let dateTo = document.getElementById('dateTo').value;
            
            let params = new URLSearchParams({
                search: search,
                status: status,
                priority: priority,
                date_from: dateFrom,
                date_to: dateTo,
                page: 1
            });
            
            window.location.href = 'ticket_list.php?' + params.toString();
        }
        
        // Clear filters
        function clearFilters() {
            window.location.href = 'ticket_list.php';
        }
        
        // View ticket details
        function viewTicket(id) {
            // Fetch ticket details via AJAX
            fetch('get_ticket.php?id=' + id)
                .then(response => response.json())
                .then(data => {
                    let html = `
                        <div class="detail-group">
                            <span class="detail-label">Ticket Number</span>
                            <div class="detail-value">${data.ticket_number}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Client</span>
                            <div class="detail-value">${data.company_name}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Contact Person</span>
                            <div class="detail-value">${data.contact_person || 'N/A'}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Email</span>
                            <div class="detail-value">${data.client_email || 'N/A'}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Phone</span>
                            <div class="detail-value">${data.client_phone || 'N/A'}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Subject</span>
                            <div class="detail-value">${data.subject}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Product</span>
                            <div class="detail-value">${data.product_name}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Concern</span>
                            <div class="detail-value">${data.concern_name}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Technical Category</span>
                            <div class="detail-value">${data.technical_name}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Priority</span>
                            <div class="detail-value">${data.priority}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Status</span>
                            <div class="detail-value">${data.status}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Assigned To</span>
                            <div class="detail-value">${data.assigned_to_name || 'Unassigned'}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Created By</span>
                            <div class="detail-value">${data.created_by_name}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Created At</span>
                            <div class="detail-value">${data.created_at}</div>
                        </div>
                        <div class="detail-group">
                            <span class="detail-label">Description</span>
                            <div class="detail-value">${data.description || 'No description'}</div>
                        </div>
                    `;
                    
                    document.getElementById('ticketDetails').innerHTML = html;
                    document.getElementById('viewModal').style.display = 'block';
                });
        }
        
        // Close view modal
        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }
        
        // Edit ticket
        function editTicket(id) {
            // Open edit page in iframe modal
            document.getElementById('editFrame').src = 'edit_ticket.php?id=' + id;
            document.getElementById('editModal').style.display = 'block';
        }
        
        // Close edit modal
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
            // Refresh page to show updates
            location.reload();
        }
        
        // View remarks
        function viewRemarks(id) {
            // Store current ticket ID
            window.currentTicketId = id;
            
            // Fetch remarks
            fetch('get_remarks.php?ticket_id=' + id)
                .then(response => response.json())
                .then(data => {
                    let html = '';
                    data.forEach(remark => {
                        html += `
                            <div class="remark-item">
                                <div class="remark-meta">
                                    <strong>${remark.user_name}</strong> - ${remark.created_at}
                                </div>
                                <div>${remark.remark}</div>
                            </div>
                        `;
                    });
                    
                    if (data.length === 0) {
                        html = '<p style="text-align: center; color: #6c757d;">No remarks yet</p>';
                    }
                    
                    document.getElementById('remarksList').innerHTML = html;
                    document.getElementById('remarksModal').style.display = 'block';
                });
        }
        
        // Close remarks modal
        function closeRemarksModal() {
            document.getElementById('remarksModal').style.display = 'none';
        }
        
        // Add remark
        function addRemark() {
            const remark = document.getElementById('newRemark').value.trim();
            const ticketId = window.currentTicketId;
            
            if (!remark) {
                alert('Please enter a remark');
                return;
            }
            
            fetch('add_remark.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    ticket_id: ticketId,
                    remark: remark
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('newRemark').value = '';
                    viewRemarks(ticketId); // Refresh remarks
                }
            });
        }
        
        // Delete ticket
        function deleteTicket(id) {
            if (confirm('Are you sure you want to delete this ticket?\nThis action cannot be undone.')) {
                window.location.href = 'ticket_list.php?delete=' + id;
            }
        }
        
        // Export to CSV
        function exportToCSV() {
            let rows = [];
            document.querySelectorAll('.ticket-table tbody tr').forEach(row => {
                let rowData = [];
                row.querySelectorAll('td').forEach((cell, index) => {
                    // Skip actions column (last column)
                    if (index < 10) {
                        rowData.push('"' + cell.innerText.replace(/"/g, '""') + '"');
                    }
                });
                if (rowData.length > 0) {
                    rows.push(rowData.join(','));
                }
            });
            
            let headers = [
                '"Ticket #"',
                '"Client"',
                '"Subject"',
                '"Product"',
                '"Concern"',
                '"Priority"',
                '"Status"',
                '"Assigned To"',
                '"Created"',
                '"Remarks"'
            ].join(',');
            
            let csv = headers + '\n' + rows.join('\n');
            let blob = new Blob([csv], { type: 'text/csv' });
            let url = window.URL.createObjectURL(blob);
            let a = document.createElement('a');
            a.href = url;
            a.download = 'tickets_<?php echo date('Y-m-d'); ?>.csv';
            a.click();
            window.URL.revokeObjectURL(url);
        }
        
        // Update status via AJAX
        function updateStatus(ticketId, newStatus) {
            fetch('ticket_list.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax_status_update=1&ticket_id=' + ticketId + '&status=' + newStatus
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update status badge
                    location.reload(); // Simple solution
                }
            });
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
                if (event.target.id === 'editModal') {
                    location.reload();
                }
            }
        }
    </script>
</body>
</html>