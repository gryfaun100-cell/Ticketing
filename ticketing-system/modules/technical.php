<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

// Handle CRUD operations
$message = '';
$error = '';

// CREATE - Add new technical category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_technical'])) {
    $category_name = trim($_POST['category_name']);
    $description = trim($_POST['description']);
    $status = $_POST['status'] ?? 'active';
    
    if (empty($category_name)) {
        $error = "Category name is required";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO technical_categories (category_name, description, status) VALUES (?, ?, ?)");
            $stmt->execute([$category_name, $description, $status]);
            $message = "Technical category added successfully!";
        } catch (PDOException $e) {
            $error = "Error adding category: " . $e->getMessage();
        }
    }
}

// UPDATE - Edit technical category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_technical'])) {
    $id = $_POST['category_id'];
    $category_name = trim($_POST['category_name']);
    $description = trim($_POST['description']);
    $status = $_POST['status'] ?? 'active';
    
    if (empty($category_name)) {
        $error = "Category name is required";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE technical_categories SET category_name = ?, description = ?, status = ? WHERE id = ?");
            $stmt->execute([$category_name, $description, $status, $id]);
            $message = "Technical category updated successfully!";
        } catch (PDOException $e) {
            $error = "Error updating category: " . $e->getMessage();
        }
    }
}

// DELETE - Remove technical category
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    // Check if category is used in tickets
    $check = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE technical_id = ?");
    $check->execute([$id]);
    $count = $check->fetchColumn();
    
    if ($count > 0) {
        $error = "Cannot delete category because it is used in $count ticket(s)";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM technical_categories WHERE id = ?");
            $stmt->execute([$id]);
            $message = "Technical category deleted successfully!";
        } catch (PDOException $e) {
            $error = "Error deleting category: " . $e->getMessage();
        }
    }
}

// Get search parameter
$search = $_GET['search'] ?? '';

// Fetch technical categories
$query = "SELECT * FROM technical_categories WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (category_name LIKE ? OR description LIKE ?)";
    $searchTerm = "%$search%";
    $params = [$searchTerm, $searchTerm];
}

$query .= " ORDER BY category_name ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$categories = $stmt->fetchAll();

// Get category for editing
$edit_category = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM technical_categories WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_category = $stmt->fetch();
}

// Get usage statistics
$usage_stats = [];
foreach ($categories as $cat) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE technical_id = ?");
    $stmt->execute([$cat['id']]);
    $usage_stats[$cat['id']] = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Technical Categories - Ticketing System</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .module-header {
            background: linear-gradient(135deg, #4e73df 0%, #36b9cc 100%);
            color: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
        }
        
        .tech-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 25px;
        }
        
        .tech-form-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .tech-list-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow-x: auto;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        .action-btn {
            padding: 5px 10px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin: 0 2px;
            color: white;
        }
        
        .btn-edit { background: #ffc107; }
        .btn-delete { background: #dc3545; }
        .btn-view { background: #17a2b8; }
        .btn-usage { background: #4e73df; }
        
        .tech-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .tech-table th {
            background: #f8f9fc;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #4e73df;
            border-bottom: 2px solid #e3e6f0;
        }
        
        .tech-table td {
            padding: 12px;
            border-bottom: 1px solid #e3e6f0;
        }
        
        .tech-table tr:hover {
            background: #f8f9fc;
        }
        
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
        }
        
        .stat-card:nth-child(2) {
            background: linear-gradient(135deg, #1cc88a 0%, #13855c 100%);
        }
        
        .stat-card:nth-child(3) {
            background: linear-gradient(135deg, #36b9cc 0%, #258391 100%);
        }
        
        .stat-number {
            font-size: 32px;
            font-weight: 700;
        }
        
        .stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .search-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .form-row {
            margin-bottom: 15px;
        }
        
        .form-row label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #4e73df;
        }
        
        .form-control {
            width: 100%;
            padding: 10px;
            border: 1px solid #d1d3e2;
            border-radius: 5px;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #4e73df;
            box-shadow: 0 0 0 0.2rem rgba(78,115,223,0.25);
        }
        
        .btn-submit {
            background: #4e73df;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            width: 100%;
        }
        
        .btn-submit:hover {
            background: #2e59d9;
        }
        
        .btn-cancel {
            background: #858796;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            margin-top: 10px;
            width: 100%;
        }
        
        .required::after {
            content: " *";
            color: red;
        }
        
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .usage-badge {
            background: #4e73df;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .icon-preview {
            display: inline-block;
            width: 30px;
            height: 30px;
            background: #f8f9fc;
            border-radius: 5px;
            text-align: center;
            line-height: 30px;
            color: #4e73df;
            margin-right: 5px;
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <?php include __DIR__ . '/../includes/menu.php'; ?>
        
        <div class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-cogs"></i> Technical Categories
                </h1>
                <div class="user-info">
                    <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
            
            <!-- Module Header -->
            <div class="module-header">
                <h2><i class="fas fa-tags"></i> Manage Technical Categories</h2>
                <p>Define and organize technical classifications for ticket routing</p>
            </div>
            
            <!-- Statistics Cards -->
            <div class="stats-cards">
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($categories); ?></div>
                    <div class="stat-label">Total Categories</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">
                        <?php echo count(array_filter($categories, fn($c) => $c['status'] == 'active')); ?>
                    </div>
                    <div class="stat-label">Active</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">
                        <?php echo array_sum($usage_stats); ?>
                    </div>
                    <div class="stat-label">Total Usage</div>
                </div>
            </div>
            
            <!-- Alert Messages -->
            <?php if ($message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <!-- Main Grid -->
            <div class="tech-grid">
                <!-- Form Section -->
                <div class="tech-form-card">
                    <h3 style="color: #4e73df; margin-bottom: 20px;">
                        <i class="fas fa-<?php echo $edit_category ? 'edit' : 'plus'; ?>-circle"></i> 
                        <?php echo $edit_category ? 'Edit Category' : 'Add New Category'; ?>
                    </h3>
                    
                    <form method="POST" action="">
                        <?php if ($edit_category): ?>
                            <input type="hidden" name="category_id" value="<?php echo $edit_category['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <label class="required">Staff Name</label>
                            <input type="text" name="category_name" class="form-control" 
                                   value="<?php echo $edit_category['category_name'] ?? ''; ?>" 
                                   required maxlength="100" placeholder="e.g. Anthony Salon">
                            <small style="color: #6c757d;">Technical Staff Name</small>
                        </div>
                        
                        <div class="form-row">
                            <label>Description</label>
                            <textarea name="description" class="form-control" rows="4" 
                                      placeholder="Describe what this category covers..."><?php echo $edit_category['description'] ?? ''; ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <label>Status</label>
                            <select name="status" class="form-control">
                                <option value="active" <?php echo ($edit_category['status'] ?? '') == 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($edit_category['status'] ?? '') == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <!-- Icon Selection (optional) -->
                        <div class="form-row">
                            <label>Icon (optional)</label>
                            <select name="icon" class="form-control">
                                <option value="fas fa-cog">⚙️ Settings</option>
                                <option value="fas fa-desktop">💻 Desktop</option>
                                <option value="fas fa-server">🖥️ Server</option>
                                <option value="fas fa-network-wired">🌐 Network</option>
                                <option value="fas fa-database">🗄️ Database</option>
                                <option value="fas fa-code">📝 Code</option>
                                <option value="fas fa-mobile-alt">📱 Mobile</option>
                                <option value="fas fa-cloud">☁️ Cloud</option>
                            </select>
                        </div>
                        
                        <button type="submit" name="<?php echo $edit_category ? 'edit_technical' : 'add_technical'; ?>" 
                                class="btn-submit">
                            <i class="fas fa-<?php echo $edit_category ? 'save' : 'plus'; ?>"></i> 
                            <?php echo $edit_category ? 'Update Category' : 'Add Category'; ?>
                        </button>
                        
                        <?php if ($edit_category): ?>
                            <a href="technical.php" class="btn-cancel">
                                <i class="fas fa-times"></i> Cancel Edit
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
                
                <!-- List Section -->
                <div class="tech-list-card">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h3 style="color: #4e73df;">
                            <i class="fas fa-list"></i> Categories List
                        </h3>
                        
                        <!-- Search -->
                        <form method="GET" class="search-bar" style="margin-bottom: 0;">
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search categories..." 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   style="width: 200px;">
                            <button type="submit" class="btn" style="background: #4e73df; color: white;">
                                <i class="fas fa-search"></i>
                            </button>
                            <?php if ($search): ?>
                                <a href="technical.php" class="btn" style="background: #858796; color: white;">
                                    <i class="fas fa-times"></i>
                                </a>
                            <?php endif; ?>
                        </form>
                    </div>
                    
                    <table class="tech-table">
                        <thead>
                            <tr>
                                <th>Icon</th>
                                <th>Category Name</th>
                                <th>Description</th>
                                <th>Status</th>
                                <th>Usage</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($categories)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-tags fa-3x" style="color: #dee2e6;"></i>
                                        <p style="margin-top: 20px; color: #6c757d;">No categories found</p>
                                        <?php if ($search): ?>
                                            <p>Try a different search term or <a href="technical.php">clear filters</a></p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($categories as $category): ?>
                                    <tr>
                                        <td>
                                            <div class="icon-preview">
                                                <i class="fas fa-<?php echo $category['icon'] ?? 'cog'; ?>"></i>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($category['category_name']); ?></strong>
                                        </td>
                                        <td>
                                            <?php 
                                            $desc = $category['description'] ?? 'No description';
                                            echo htmlspecialchars(substr($desc, 0, 30)) . (strlen($desc) > 30 ? '...' : '');
                                            ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $category['status']; ?>">
                                                <?php echo ucfirst($category['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="usage-badge">
                                                <i class="fas fa-ticket-alt"></i> 
                                                <?php echo $usage_stats[$category['id']] ?? 0; ?> tickets
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($category['created_at'])); ?></td>
                                        <td>
                                            <a href="?edit=<?php echo $category['id']; ?><?php echo $search ? '&search='.urlencode($search) : ''; ?>" 
                                               class="action-btn btn-edit" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="?delete=<?php echo $category['id']; ?><?php echo $search ? '&search='.urlencode($search) : ''; ?>" 
                                               class="action-btn btn-delete" title="Delete"
                                               onclick="return confirm('Are you sure you want to delete this category?\nThis will affect <?php echo $usage_stats[$category['id']] ?? 0; ?> ticket(s).')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                            <button class="action-btn btn-usage" title="View Usage"
                                                    onclick="viewUsage(<?php echo $category['id']; ?>, '<?php echo htmlspecialchars($category['category_name']); ?>')">
                                                <i class="fas fa-chart-bar"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    
                    <!-- Quick Actions -->
                    <div style="margin-top: 20px; display: flex; gap: 10px; justify-content: space-between; align-items: center;">
                        <div>
                            <span class="usage-badge" style="background: #28a745;">
                                <i class="fas fa-check"></i> <?php echo count(array_filter($categories, fn($c) => $c['status'] == 'active')); ?> Active
                            </span>
                            <span class="usage-badge" style="background: #dc3545; margin-left: 5px;">
                                <i class="fas fa-times"></i> <?php echo count(array_filter($categories, fn($c) => $c['status'] == 'inactive')); ?> Inactive
                            </span>
                        </div>
                        <div>
                            <button onclick="exportCategories()" class="btn" style="background: #28a745; color: white;">
                                <i class="fas fa-download"></i> Export
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Usage Details Modal -->
    <div id="usageModal" class="modal" style="display: none;">
        <div class="modal-content" style="max-width: 600px;">
            <span class="close" onclick="closeUsageModal()">&times;</span>
            <h3 style="color: #4e73df; margin-bottom: 20px;">
                <i class="fas fa-chart-pie"></i> Category Usage Details
            </h3>
            <div id="usageDetails" style="line-height: 2;">
                <!-- Populated by JavaScript -->
            </div>
        </div>
    </div>
    
    <style>
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 30px;
            border-radius: 10px;
            position: relative;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .close {
            position: absolute;
            right: 20px;
            top: 10px;
            font-size: 28px;
            cursor: pointer;
            color: #6c757d;
        }
        
        .close:hover {
            color: #343a40;
        }
        
        .usage-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        
        .usage-table th {
            background: #f8f9fc;
            padding: 10px;
            text-align: left;
            border-bottom: 2px solid #e3e6f0;
        }
        
        .usage-table td {
            padding: 8px 10px;
            border-bottom: 1px solid #e9ecef;
        }
    </style>
    
    <script>
        function viewUsage(categoryId, categoryName) {
            // In a real application, you would fetch usage details via AJAX
            // For demo purposes, we'll show a message
            const modal = document.getElementById('usageModal');
            const content = document.getElementById('usageDetails');
            
            content.innerHTML = `
                <h4>Category: ${categoryName}</h4>
                <p>Loading usage details...</p>
                <div class="spinner" style="margin: 20px auto;"></div>
            `;
            
            modal.style.display = 'block';
            
            // Simulate loading
            setTimeout(() => {
                <?php
                // Prepare usage data for JavaScript
                $usage_data = [];
                foreach ($categories as $cat) {
                    if ($usage_stats[$cat['id']] > 0) {
                        $usage_data[$cat['id']] = [
                            'name' => $cat['category_name'],
                            'count' => $usage_stats[$cat['id']],
                            'recent' => 'Last 30 days'
                        ];
                    }
                }
                echo "const usageData = " . json_encode($usage_data) . ";";
                ?>
                
                const data = usageData[categoryId];
                if (data) {
                    content.innerHTML = `
                        <div style="background: #f8f9fc; padding: 15px; border-radius: 5px; margin-bottom: 15px;">
                            <h4>Category: ${data.name}</h4>
                            <p><strong>Total Usage:</strong> ${data.count} ticket(s)</p>
                            <p><strong>Last Used:</strong> ${data.recent}</p>
                        </div>
                        
                        <h5>Recent Tickets:</h5>
                        <table class="usage-table">
                            <thead>
                                <tr>
                                    <th>Ticket #</th>
                                    <th>Subject</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: #6c757d;">
                                        <i class="fas fa-info-circle"></i> 
                                        Detailed ticket list would be displayed here in production
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    `;
                } else {
                    content.innerHTML = `
                        <div style="text-align: center; padding: 30px;">
                            <i class="fas fa-chart-bar fa-3x" style="color: #dee2e6;"></i>
                            <p style="margin-top: 20px;">No usage data available for this category</p>
                        </div>
                    `;
                }
            }, 500);
        }
        
        function closeUsageModal() {
            document.getElementById('usageModal').style.display = 'none';
        }
        
        function exportCategories() {
            const table = document.querySelector('.tech-table');
            const rows = table.querySelectorAll('tr');
            const csv = [];
            
            rows.forEach(row => {
                const cells = row.querySelectorAll('td, th');
                if (cells.length > 0) {
                    const rowData = [];
                    cells.forEach(cell => {
                        // Skip icon and actions columns
                        if (cell.querySelector('.icon-preview') || cell.querySelector('.action-btn')) return;
                        rowData.push('"' + cell.innerText.replace(/"/g, '""') + '"');
                    });
                    if (rowData.length > 0) {
                        csv.push(rowData.join(','));
                    }
                }
            });
            
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'technical_categories_<?php echo date('Y-m-d'); ?>.csv';
            a.click();
            window.URL.revokeObjectURL(url);
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const usageModal = document.getElementById('usageModal');
            if (event.target == usageModal) {
                usageModal.style.display = 'none';
            }
        }
    </script>
</body>
</html>