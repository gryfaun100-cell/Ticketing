<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
requireLogin();

// Pagination settings
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$records_per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$offset = ($page - 1) * $records_per_page;

// Get statistics
$stats = [];
$stats['total_tickets'] = $pdo->query("SELECT COUNT(*) FROM tickets")->fetchColumn();
$stats['pending'] = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'pending'")->fetchColumn();
$stats['ongoing'] = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'ongoing'")->fetchColumn();
$stats['resolved'] = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'resolved'")->fetchColumn();

// Get total records for pagination
$total_records = $pdo->query("SELECT COUNT(*) FROM tickets")->fetchColumn();
$total_pages = ceil($total_records / $records_per_page);
$has_more = ($offset + $records_per_page) < $total_records;
$next_page = $has_more ? $page + 1 : 0;

// Get recent tickets with pagination
$recent_tickets = $pdo->prepare("
    SELECT t.*, c.company_name, u.full_name as assigned_to_name 
    FROM tickets t 
    LEFT JOIN clients c ON t.client_id = c.id 
    LEFT JOIN users u ON t.assigned_to = u.id 
    ORDER BY t.created_at DESC 
    LIMIT :offset, :records_per_page
");

$recent_tickets->bindValue(':offset', $offset, PDO::PARAM_INT);
$recent_tickets->bindValue(':records_per_page', $records_per_page, PDO::PARAM_INT);
$recent_tickets->execute();
$recent_tickets = $recent_tickets->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Ticketing System</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Table Container with Scroll */
        .table-container {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #e3e6f0;
            border-radius: 12px;
            position: relative;
            margin-bottom: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            transition: box-shadow 0.3s ease;
        }
        
        .table-container:hover {
            box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        }
        
        .table-container table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .table-container thead th {
            position: sticky;
            top: 0;
            background: linear-gradient(180deg, #f8f9fc 0%, #e9ecef 100%);
            z-index: 10;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 13px;
            letter-spacing: 0.5px;
            padding: 15px 12px;
        }
        
        .table-container thead th::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-color) 0%, #4e73df 50%, transparent 100%);
        }
        
        /* Custom Scrollbar Styling */
        .table-container::-webkit-scrollbar {
            width: 10px;
            height: 10px;
        }
        
        .table-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 5px;
        }
        
        .table-container::-webkit-scrollbar-thumb {
            background: linear-gradient(135deg, var(--primary-color) 0%, #4e73df 100%);
            border-radius: 5px;
            border: 2px solid #f1f1f1;
        }
        
        .table-container::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(135deg, #4e73df 0%, var(--primary-color) 100%);
        }
        
        /* Firefox scrollbar */
        .table-container {
            scrollbar-width: thin;
            scrollbar-color: var(--primary-color) #f1f1f1;
        }
        
        /* Table Row Enhancements */
        .table-container tbody tr {
            transition: all 0.3s ease;
            cursor: pointer;
            border-bottom: 1px solid #e3e6f0;
            animation: slideInRow 0.4s ease;
        }
        
        .table-container tbody tr:hover {
            background: linear-gradient(90deg, #f8f9fc 0%, #e9ecef 100%);
            transform: translateX(5px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .table-container tbody tr td {
            padding: 12px;
            font-size: 14px;
        }
        
        .table-container tbody tr td:first-child {
            font-weight: 600;
        }
        
        .table-container tbody tr td a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s;
            position: relative;
        }
        
        .table-container tbody tr td a:hover {
            color: #4e73df;
        }
        
        .table-container tbody tr td a:hover::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 100%;
            height: 2px;
            background: linear-gradient(90deg, var(--primary-color), #4e73df);
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from { transform: scaleX(0); }
            to { transform: scaleX(1); }
        }
        
        @keyframes slideInRow {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Loading Indicator */
        .table-loading {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(5px);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            border-radius: 12px;
            animation: fadeIn 0.3s ease;
        }
        
        .table-loading.show {
            display: flex;
        }
        
        .table-loading .spinner {
            width: 60px;
            height: 60px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid var(--primary-color);
            border-right: 5px solid #4e73df;
            border-radius: 50%;
            animation: spin 1s cubic-bezier(0.68, -0.55, 0.265, 1.55) infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        /* Pagination Styles */
        .pagination-container {
            margin-top: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .pagination-info {
            color: var(--secondary-color);
            font-size: 14px;
            font-weight: 500;
        }
        
        .pagination {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            padding: 0;
        }
        
        .pagination .page-item {
            list-style: none;
            display: inline-block;
        }
        
        .pagination .page-link {
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            height: 40px;
            padding: 0 12px;
            border: 2px solid #e3e6f0;
            border-radius: 8px;
            color: var(--primary-color);
            text-decoration: none;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 14px;
            background: white;
        }
        
        .pagination .page-link:hover {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .pagination .page-item.active .page-link {
            background: linear-gradient(135deg, var(--primary-color) 0%, #4e73df 100%);
            color: white;
            border-color: var(--primary-color);
            box-shadow: 0 4px 10px rgba(78, 115, 223, 0.3);
        }
        
        .pagination .page-item.disabled .page-link {
            color: #bdc3c7;
            border-color: #e3e6f0;
            background: #f8f9fc;
            pointer-events: none;
            opacity: 0.6;
        }
        
        /* Next Page Button */
        .next-page-container {
            margin-top: 25px;
            text-align: center;
            padding: 15px;
            background: linear-gradient(180deg, #ffffff 0%, #f8f9fc 100%);
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            border: 1px solid #e3e6f0;
        }
        
        .next-page-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 14px 30px;
            background: linear-gradient(135deg, var(--primary-color) 0%, #4e73df 100%);
            color: white;
            text-decoration: none;
            border-radius: 50px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 4px 15px rgba(78, 115, 223, 0.3);
            min-width: 250px;
            position: relative;
            overflow: hidden;
        }
        
        .next-page-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .next-page-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(78, 115, 223, 0.4);
            background: linear-gradient(135deg, #4e73df 0%, var(--primary-color) 100%);
        }
        
        .next-page-btn:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .next-page-btn i {
            font-size: 14px;
            animation: bounceArrow 2s infinite;
        }
        
        .next-page-btn i:first-child {
            animation-delay: 0s;
        }
        
        .next-page-btn i:last-child {
            animation-delay: 0.5s;
        }
        
        @keyframes bounceArrow {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-5px); }
            60% { transform: translateY(-3px); }
        }
        
        .end-message {
            margin-top: 15px;
            padding: 10px 20px;
            background: linear-gradient(135deg, #1cc88a 0%, #13855c 100%);
            color: white;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            font-size: 14px;
            box-shadow: 0 4px 10px rgba(28, 200, 138, 0.3);
            animation: fadeInUp 0.5s ease;
        }
        
        .end-message i {
            font-size: 16px;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Page Size Selector */
        .page-size-selector {
            display: inline-block;
            margin-left: 15px;
        }
        
        .page-size-selector select {
            padding: 8px 15px;
            border: 2px solid #e3e6f0;
            border-radius: 8px;
            font-size: 14px;
            color: var(--dark-color);
            cursor: pointer;
            background: white;
            font-weight: 500;
            transition: all 0.3s;
            outline: none;
        }
        
        .page-size-selector select:hover {
            border-color: var(--primary-color);
            box-shadow: 0 2px 6px rgba(78, 115, 223, 0.2);
        }
        
        .page-size-selector select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
        }
        
        /* Empty State Styling */
        .table-container tbody tr td[colspan] {
            text-align: center;
            padding: 60px 20px !important;
            color: #6c757d;
            font-size: 16px;
            background: linear-gradient(180deg, #ffffff 0%, #f8f9fc 100%);
        }
        
        .table-container tbody tr td[colspan] i {
            font-size: 64px;
            color: #dee2e6;
            margin-bottom: 15px;
            display: block;
            animation: float 3s ease-in-out infinite;
        }
        
        @keyframes float {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
            100% { transform: translateY(0px); }
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .table-container {
                max-height: 300px;
            }
            
            .pagination-container {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .pagination-info {
                width: 100%;
                text-align: center;
            }
            
            .pagination {
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
            }
            
            .page-size-selector {
                margin-left: 0;
            }
            
            .pagination .page-link {
                min-width: 35px;
                height: 35px;
                padding: 0 8px;
                font-size: 13px;
            }
            
            .next-page-btn {
                min-width: 200px;
                padding: 12px 20px;
                font-size: 14px;
            }
            
            .end-message {
                padding: 8px 16px;
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <?php include 'includes/menu.php'; ?>
        
        <div class="main-content">
            <div class="top-bar">
                <h1 class="page-title">Dashboard</h1>
                <div class="user-info">
                    <span>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-info">
                        <h3>Total Tickets</h3>
                        <span class="stat-number"><?php echo $stats['total_tickets']; ?></span>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-ticket-alt"></i>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-info">
                        <h3>Pending</h3>
                        <span class="stat-number"><?php echo $stats['pending']; ?></span>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #f6c23e 0%, #f4a100 100%);">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-info">
                        <h3>Ongoing</h3>
                        <span class="stat-number"><?php echo $stats['ongoing']; ?></span>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #36b9cc 0%, #258391 100%);">
                        <i class="fas fa-spinner"></i>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-info">
                        <h3>Resolved</h3>
                        <span class="stat-number"><?php echo $stats['resolved']; ?></span>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #1cc88a 0%, #13855c 100%);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2>Recent Tickets</h2>
                    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                        <!-- Page size selector -->
                        <div class="page-size-selector">
                            <select id="pageSize" onchange="changePageSize(this.value)">
                                <option value="5" <?php echo $records_per_page == 5 ? 'selected' : ''; ?>>5 per page</option>
                                <option value="10" <?php echo $records_per_page == 10 ? 'selected' : ''; ?>>10 per page</option>
                                <option value="20" <?php echo $records_per_page == 20 ? 'selected' : ''; ?>>20 per page</option>
                                <option value="50" <?php echo $records_per_page == 50 ? 'selected' : ''; ?>>50 per page</option>
                                <option value="100" <?php echo $records_per_page == 100 ? 'selected' : ''; ?>>100 per page</option>
                            </select>
                        </div>
                        <a href="modules/ticket_list.php" class="btn btn-primary">View All</a>
                    </div>
                </div>
                
                <!-- Scrollable Table Container -->
                <div class="table-container" id="ticketTableContainer">
                    <div class="table-loading" id="tableLoading">
                        <div class="spinner"></div>
                    </div>
                    
                    <div class="table-responsive">
                        <table id="ticketsTable">
                            <thead>
                                <tr>
                                    <th>Ticket #</th>
                                    <th>Client</th>
                                    <th>Subject</th>
                                    <th>Status</th>
                                    <th>Assigned To</th>
                                    <th>Created</th>
                                </tr>
                            </thead>
                            <tbody id="ticketsTableBody">
                                <?php if (empty($recent_tickets)): ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; padding: 40px;">
                                            <i class="fas fa-ticket-alt" style="font-size: 48px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                                            <p style="color: #666;">No tickets found</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_tickets as $ticket): ?>
                                    <tr>
                                        <td>
                                            <a href="modules/view_ticket.php?id=<?php echo $ticket['id']; ?>" style="color: var(--primary-color); text-decoration: none; font-weight: 600;">
                                                <?php echo htmlspecialchars($ticket['ticket_number']); ?>
                                            </a>
                                        </td>
                                        <td><?php echo htmlspecialchars($ticket['company_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                        <td>
                                            <span class="badge badge-<?php echo $ticket['status']; ?>">
                                                <?php echo ucfirst($ticket['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($ticket['assigned_to_name'] ?? 'Unassigned'); ?></td>
                                        <td>
                                            <?php echo date('Y-m-d', strtotime($ticket['created_at'])); ?>
                                            <br>
                                            <small style="color: #999;"><?php echo date('H:i', strtotime($ticket['created_at'])); ?></small>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Combined Pagination Section -->
                <div class="pagination-container">
                    <div class="pagination-info">
                        Showing <?php echo $offset + 1; ?> to 
                        <?php echo min($offset + $records_per_page, $total_records); ?> 
                        of <?php echo $total_records; ?> tickets
                    </div>
                    
                    <?php if ($total_pages > 1): ?>
                        <!-- Regular Pagination -->
                        <ul class="pagination">
                            <!-- First Page -->
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=1&per_page=<?php echo $records_per_page; ?>" aria-label="First">
                                    <i class="fas fa-angle-double-left"></i>
                                </a>
                            </li>
                            
                            <!-- Previous Page -->
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>&per_page=<?php echo $records_per_page; ?>" aria-label="Previous">
                                    <i class="fas fa-angle-left"></i>
                                </a>
                            </li>
                            
                            <!-- Page Numbers -->
                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);
                            
                            for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&per_page=<?php echo $records_per_page; ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                            <?php endfor; ?>
                            
                            <!-- Next Page -->
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>&per_page=<?php echo $records_per_page; ?>" aria-label="Next">
                                    <i class="fas fa-angle-right"></i>
                                </a>
                            </li>
                            
                            <!-- Last Page -->
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $total_pages; ?>&per_page=<?php echo $records_per_page; ?>" aria-label="Last">
                                    <i class="fas fa-angle-double-right"></i>
                                </a>
                            </li>
                        </ul>
                    <?php endif; ?>
                </div>
                
                <!-- Load More Button (Alternative Navigation) -->
                <?php if ($has_more): ?>
                <div class="next-page-container">
                    <a href="?page=<?php echo $next_page; ?>&per_page=<?php echo $records_per_page; ?>" class="next-page-btn" id="nextPageBtn">
                        <i class="fas fa-arrow-down"></i>
                        Load More Tickets
                        <i class="fas fa-arrow-down"></i>
                    </a>
                    <div class="records-info">
                        Load next <?php echo $records_per_page; ?> tickets
                    </div>
                </div>
                <?php elseif ($total_records > 0): ?>
                    <div class="next-page-container">
                        <div class="end-message">
                            <i class="fas fa-check-circle"></i> You've viewed all <?php echo $total_records; ?> tickets
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Table footer with scroll info -->
                <div style="margin-top: 10px; font-size: 12px; color: #999; text-align: right;">
                    <i class="fas fa-mouse"></i> Scroll to see more tickets
                    <span style="margin-left: 10px;">
                        <i class="fas fa-sort"></i> Click on ticket numbers to view details
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <script src="js/script.js"></script>
    <script>
        // Smooth scroll for table container
        document.addEventListener('DOMContentLoaded', function() {
            const tableContainer = document.getElementById('ticketTableContainer');
            if (tableContainer) {
                tableContainer.style.scrollBehavior = 'smooth';
            }
            
            // Auto-scroll to top when page changes
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('page') > 1) {
                setTimeout(() => {
                    tableContainer.scrollTop = 0;
                }, 100);
            }
            
            // Add loading animation to all pagination links
            const paginationLinks = document.querySelectorAll('.page-link, .next-page-btn');
            paginationLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    document.getElementById('tableLoading').classList.add('show');
                });
            });
        });
        
        // Change page size
        function changePageSize(size) {
            document.getElementById('tableLoading').classList.add('show');
            window.location.href = '?page=1&per_page=' + size;
        }
        
        // Keyboard navigation
        document.addEventListener('keydown', function(e) {
            if (e.altKey) {
                const currentPage = <?php echo $page; ?>;
                const totalPages = <?php echo $total_pages; ?>;
                const perPage = <?php echo $records_per_page; ?>;
                
                if (e.key === 'ArrowLeft' && currentPage > 1) {
                    window.location.href = '?page=' + (currentPage - 1) + '&per_page=' + perPage;
                } else if (e.key === 'ArrowRight' && currentPage < totalPages) {
                    window.location.href = '?page=' + (currentPage + 1) + '&per_page=' + perPage;
                } else if (e.key === 'Home') {
                    window.location.href = '?page=1&per_page=' + perPage;
                } else if (e.key === 'End') {
                    window.location.href = '?page=' + totalPages + '&per_page=' + perPage;
                }
            }
        });
        
        // Optional: Add infinite scroll
        let loading = false;
        const tableContainer = document.getElementById('ticketTableContainer');
        const hasMore = <?php echo $has_more ? 'true' : 'false'; ?>;
        let currentPage = <?php echo $page; ?>;
        
        tableContainer.addEventListener('scroll', function() {
            if (!loading && hasMore && 
                tableContainer.scrollTop + tableContainer.clientHeight >= tableContainer.scrollHeight - 100) {
                loading = true;
                const nextPage = currentPage + 1;
                const perPage = <?php echo $records_per_page; ?>;
                
                // Uncomment to enable infinite scroll
                /*
                document.getElementById('tableLoading').classList.add('show');
                
                fetch(`?page=${nextPage}&per_page=${perPage}&ajax=1`)
                    .then(response => response.text())
                    .then(html => {
                        const parser = new DOMParser();
                        const doc = parser.parseFromString(html, 'text/html');
                        const newRows = doc.querySelector('#ticketsTableBody').innerHTML;
                        
                        document.querySelector('#ticketsTableBody').innerHTML += newRows;
                        document.getElementById('tableLoading').classList.remove('show');
                        
                        currentPage = nextPage;
                        loading = false;
                    });
                */
            }
        });
    </script>
</body>
</html>