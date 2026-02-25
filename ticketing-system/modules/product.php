<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

// Handle CRUD operations
$message = '';
$error = '';

// CREATE - Add new product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_product'])) {
    $product_name = trim($_POST['product_name']);
    $product_code = trim($_POST['product_code']);
    $description = trim($_POST['description']);
    $status = $_POST['status'] ?? 'active';
    
    // Validate
    if (empty($product_name) || empty($product_code)) {
        $error = "Product name and code are required";
    } else {
        try {
            // Check if product code already exists
            $check = $pdo->prepare("SELECT id FROM products WHERE product_code = ?");
            $check->execute([$product_code]);
            if ($check->fetch()) {
                $error = "Product code already exists";
            } else {
                $stmt = $pdo->prepare("INSERT INTO products (product_name, product_code, description, status) VALUES (?, ?, ?, ?)");
                $stmt->execute([$product_name, $product_code, $description, $status]);
                $message = "Product added successfully!";
            }
        } catch (PDOException $e) {
            $error = "Error adding product: " . $e->getMessage();
        }
    }
}

// UPDATE - Edit product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_product'])) {
    $id = $_POST['product_id'];
    $product_name = trim($_POST['product_name']);
    $product_code = trim($_POST['product_code']);
    $description = trim($_POST['description']);
    $status = $_POST['status'] ?? 'active';
    
    if (empty($product_name) || empty($product_code)) {
        $error = "Product name and code are required";
    } else {
        try {
            // Check if product code exists for other products
            $check = $pdo->prepare("SELECT id FROM products WHERE product_code = ? AND id != ?");
            $check->execute([$product_code, $id]);
            if ($check->fetch()) {
                $error = "Product code already exists for another product";
            } else {
                $stmt = $pdo->prepare("UPDATE products SET product_name = ?, product_code = ?, description = ?, status = ? WHERE id = ?");
                $stmt->execute([$product_name, $product_code, $description, $status, $id]);
                $message = "Product updated successfully!";
            }
        } catch (PDOException $e) {
            $error = "Error updating product: " . $e->getMessage();
        }
    }
}

// DELETE - Remove product
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    // Check if product is used in tickets
    $check = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE product_id = ?");
    $check->execute([$id]);
    $count = $check->fetchColumn();
    
    if ($count > 0) {
        $error = "Cannot delete product because it is used in $count ticket(s)";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);
            $message = "Product deleted successfully!";
        } catch (PDOException $e) {
            $error = "Error deleting product: " . $e->getMessage();
        }
    }
}

// Get search parameter
$search = $_GET['search'] ?? '';

// Fetch products
$query = "SELECT * FROM products WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (product_name LIKE ? OR product_code LIKE ? OR description LIKE ?)";
    $searchTerm = "%$search%";
    $params = [$searchTerm, $searchTerm, $searchTerm];
}

$query .= " ORDER BY product_name ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get product for editing
$edit_product = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_product = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management - Ticketing System</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .module-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 25px;
        }
        
        .product-form-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .product-list-card {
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
        
        .product-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .product-table th {
            background: #f8f9fc;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #4e73df;
            border-bottom: 2px solid #e3e6f0;
        }
        
        .product-table td {
            padding: 12px;
            border-bottom: 1px solid #e3e6f0;
        }
        
        .product-table tr:hover {
            background: #f8f9fc;
        }
        
        .search-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: inline-block;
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
            transition: border-color 0.3s;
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
    </style>
</head>
<body>
    <div class="dashboard">
        <?php include __DIR__ . '/../includes/menu.php'; ?>
        
        <div class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-box"></i> Product Management
                </h1>
                <div class="user-info">
                    <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
            
            <!-- Module Header -->
            <div class="module-header">
                <h2><i class="fas fa-cubes"></i> Manage Products</h2>
                <p>Add, edit, and manage your product catalog for ticketing</p>
            </div>
            
            <!-- Statistics -->
           < <div class="stats-card">
                <i class="fas fa-boxes"></i> Total Products: <?php echo count($products); ?> | 
                Active: <?php echo count(array_filter($products, fn($p) => $p['status'] == 'active')); ?> | 
                Inactive: <?php echo count(array_filter($products, fn($p) => $p['status'] == 'inactive')); ?>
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
            <div class="product-grid">
                <!-- Product Form (Left Side) -->
                <div class="product-form-card">
                    <h3 style="color: #4e73df; margin-bottom: 20px;">
                        <i class="fas fa-<?php echo $edit_product ? 'edit' : 'plus'; ?>-circle"></i> 
                        <?php echo $edit_product ? 'Edit Product' : 'Add New Product'; ?>
                    </h3>
                    
                    <form method="POST" action="">
                        <?php if ($edit_product): ?>
                            <input type="hidden" name="product_id" value="<?php echo $edit_product['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <label class="required">Product Code</label>
                            <input type="text" name="product_code" class="form-control" 
                                   value="<?php echo $edit_product['product_code'] ?? ''; ?>" 
                                   required maxlength="20" placeholder="e.g., PRD001">
                            <small style="color: #6c757d;">Unique identifier for the product</small>
                        </div>
                        
                        <div class="form-row">
                            <label class="required">Product Name</label>
                            <input type="text" name="product_name" class="form-control" 
                                   value="<?php echo $edit_product['product_name'] ?? ''; ?>" 
                                   required maxlength="100" placeholder="Enter product name">
                        </div>
                        
                        <div class="form-row">
                            <label>Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Product description..."><?php echo $edit_product['description'] ?? ''; ?></textarea>
                        </div>
                        
                       
                        
                        <button type="submit" name="<?php echo $edit_product ? 'edit_product' : 'add_product'; ?>" 
                                class="btn-submit">
                            <i class="fas fa-<?php echo $edit_product ? 'save' : 'plus'; ?>"></i> 
                            <?php echo $edit_product ? 'Update Product' : 'Add Product'; ?>
                        </button>
                        
                        <?php if ($edit_product): ?>
                            <a href="product.php" class="btn-cancel" style="width: 100%;">
                                <i class="fas fa-times"></i> Cancel Edit
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
                
                <!-- Product List (Right Side) -->
                <div class="product-list-card">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h3 style="color: #4e73df;">
                            <i class="fas fa-list"></i> Products List
                        </h3>
                        
                        <!-- Search Bar -->
                        <form method="GET" class="search-bar" style="margin-bottom: 0;">
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search products..." 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   style="width: 250px;">
                            <button type="submit" class="btn" style="background: #4e73df; color: white;">
                                <i class="fas fa-search"></i>
                            </button>
                            <?php if ($search): ?>
                                <a href="product.php" class="btn" style="background: #858796; color: white;">
                                    <i class="fas fa-times"></i>
                                </a>
                            <?php endif; ?>
                        </form>
                    </div>
                    
                    <table class="product-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Product Name</th>
                                <th>Description</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-box-open fa-3x" style="color: #dee2e6;"></i>
                                        <p style="margin-top: 20px; color: #6c757d;">No products found</p>
                                        <?php if ($search): ?>
                                            <p>Try a different search term or <a href="product.php">clear filters</a></p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($product['product_code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($product['product_name']); ?></td>
                                        <td>
                                            <?php 
                                            $desc = $product['description'] ?? 'No description';
                                            echo htmlspecialchars(substr($desc, 0, 30)) . (strlen($desc) > 30 ? '...' : '');
                                            ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $product['status']; ?>">
                                                <?php echo ucfirst($product['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($product['created_at'])); ?></td>
                                        <td>
                                            <a href="?edit=<?php echo $product['id']; ?><?php echo $search ? '&search='.urlencode($search) : ''; ?>" 
                                               class="action-btn btn-edit" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="?delete=<?php echo $product['id']; ?><?php echo $search ? '&search='.urlencode($search) : ''; ?>" 
                                               class="action-btn btn-delete" title="Delete"
                                               onclick="return confirm('Are you sure you want to delete this product?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                            <button class="action-btn btn-view" title="View Details"
                                                    onclick="viewProduct(<?php echo $product['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    
                    <!-- Export Options -->
                    <div style="margin-top: 20px; display: flex; gap: 10px; justify-content: flex-end;">
                        <button onclick="exportToCSV()" class="btn" style="background: #28a745; color: white;">
                            <i class="fas fa-file-csv"></i> Export CSV
                        </button>
                        <button onclick="window.print()" class="btn" style="background: #17a2b8; color: white;">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- View Product Modal -->
    <div id="viewModal" class="modal" style="display: none;">
        <div class="modal-content" style="max-width: 500px;">
            <span class="close" onclick="closeViewModal()">&times;</span>
            <h3 style="color: #4e73df; margin-bottom: 20px;">
                <i class="fas fa-box"></i> Product Details
            </h3>
            <div id="productDetails" style="line-height: 2;">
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
        
        .detail-row {
            margin-bottom: 15px;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 10px;
        }
        
        .detail-label {
            font-weight: 600;
            color: #4e73df;
            display: inline-block;
            width: 120px;
        }
    </style>
    
    <script>
        function viewProduct(id) {
            // In a real application, you would fetch product details via AJAX
            // For now, we'll use the data from PHP
            <?php 
            // Create a JavaScript object with product data
            $product_data = [];
            foreach ($products as $p) {
                $product_data[$p['id']] = [
                    'code' => $p['product_code'],
                    'name' => $p['product_name'],
                    'description' => $p['description'] ?? 'No description',
                    'status' => $p['status'],
                    'created' => date('M d, Y h:i A', strtotime($p['created_at']))
                ];
            }
            echo "const products = " . json_encode($product_data) . ";";
            ?>
            
            const product = products[id];
            if (product) {
                const details = `
                    <div class="detail-row"><span class="detail-label">Code:</span> ${product.code}</div>
                    <div class="detail-row"><span class="detail-label">Name:</span> ${product.name}</div>
                    <div class="detail-row"><span class="detail-label">Description:</span> ${product.description}</div>
                    <div class="detail-row"><span class="detail-label">Status:</span> <span class="status-badge status-${product.status}">${product.status}</span></div>
                    <div class="detail-row"><span class="detail-label">Created:</span> ${product.created}</div>
                `;
                document.getElementById('productDetails').innerHTML = details;
                document.getElementById('viewModal').style.display = 'block';
            }
        }
        
        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }
        
        function exportToCSV() {
            const table = document.querySelector('.product-table');
            const rows = table.querySelectorAll('tr');
            const csv = [];
            
            rows.forEach(row => {
                const cells = row.querySelectorAll('td, th');
                if (cells.length > 0) {
                    const rowData = [];
                    cells.forEach(cell => {
                        // Skip the actions column for CSV
                        if (cell.querySelector('.action-btn')) return;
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
            a.download = 'products_<?php echo date('Y-m-d'); ?>.csv';
            a.click();
            window.URL.revokeObjectURL(url);
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('viewModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>