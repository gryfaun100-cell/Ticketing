<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

// Fetch data for dropdowns (except client which will be searchable)
$products = $pdo->query("SELECT id, product_name FROM products WHERE status = 'active' ORDER BY product_name")->fetchAll();
$concerns = $pdo->query("SELECT id, concern_name FROM concern_types WHERE status = 'active' ORDER BY concern_name")->fetchAll();
$technical = $pdo->query("SELECT id, category_name FROM technical_categories WHERE status = 'active' ORDER BY category_name")->fetchAll();
$support_staff = $pdo->query("SELECT id, full_name FROM users WHERE role IN ('admin', 'support') AND status = 'active' ORDER BY full_name")->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate client input
        $client_id = null;
        if (!empty($_POST['client_search'])) {
            // Check if client exists, if not create new client
            $client_name = trim($_POST['client_search']);
            
            // Try to find existing client by company name
            $stmt = $pdo->prepare("SELECT id FROM clients WHERE company_name LIKE ? LIMIT 1");
            $stmt->execute(["%$client_name%"]);
            $existing_client = $stmt->fetch();
            
            if ($existing_client) {
                $client_id = $existing_client['id'];
            } else {
                // Create new client
                $client_code = 'CLI' . date('Ymd') . rand(100, 999);
                $stmt = $pdo->prepare("INSERT INTO clients (client_code, company_name, contact_person, email, phone, address) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $client_code,
                    $client_name,
                    $_POST['contact_person'] ?? '',
                    $_POST['email'] ?? '',
                    $_POST['phone'] ?? '',
                    $_POST['address'] ?? ''
                ]);
                $client_id = $pdo->lastInsertId();
            }
        }
        
        if (!$client_id) {
            throw new Exception("Please select or enter a client");
        }
        
        $ticket_number = generateTicketNumber($pdo);
        
        $stmt = $pdo->prepare("
            INSERT INTO tickets (ticket_number, client_id, product_id, concern_id, technical_id, 
                               assigned_to, priority, status, subject, description, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $ticket_number,
            $client_id,
            $_POST['product_id'],
            $_POST['concern_id'],
            $_POST['technical_id'],
            $_POST['assigned_to'] ?: null,
            $_POST['priority'],
            $_POST['status'],
            $_POST['subject'],
            $_POST['description'],
            $_SESSION['user_id']
        ]);
        
        $ticket_id = $pdo->lastInsertId();
        
        // Add initial remark if provided
        if (!empty($_POST['initial_remark'])) {
            $remark_stmt = $pdo->prepare("INSERT INTO ticket_remarks (ticket_id, user_id, remark) VALUES (?, ?, ?)");
            $remark_stmt->execute([$ticket_id, $_SESSION['user_id'], $_POST['initial_remark']]);
        }
        
        $_SESSION['success_message'] = "Ticket created successfully! Ticket Number: " . $ticket_number;
        header('Location: ticket_list.php');
        exit();
        
    } catch (Exception $e) {
        $error = "Error creating ticket: " . $e->getMessage();
    }
}

// Get client suggestions for autocomplete
$clients = $pdo->query("SELECT id, company_name, contact_person, email, phone FROM clients WHERE status = 'active' ORDER BY company_name LIMIT 100")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Entry - Ticketing System</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .searchable-container {
            position: relative;
            width: 100%;
        }
        
        .searchable-input {
            width: 100%;
            padding: 10px;
            border: 1px solid #d1d3e2;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .searchable-input:focus {
            outline: none;
            border-color: #4e73df;
            box-shadow: 0 0 0 0.2rem rgba(78,115,223,0.25);
        }
        
        .suggestions-box {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            max-height: 200px;
            overflow-y: auto;
            background: white;
            border: 1px solid #d1d3e2;
            border-radius: 0 0 5px 5px;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .suggestion-item {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #f8f9fc;
        }
        
        .suggestion-item:hover {
            background: #f8f9fc;
        }
        
        .suggestion-item.selected {
            background: #4e73df;
            color: white;
        }
        
        .suggestion-item small {
            display: block;
            color: #6c757d;
            font-size: 11px;
        }
        
        .suggestion-item:hover small {
            color: inherit;
        }
        
        .new-client-indicator {
            color: #28a745;
            font-size: 11px;
            margin-top: 2px;
        }
        
        .client-details-fields {
            margin-top: 15px;
            padding: 15px;
            background: #f8f9fc;
            border-radius: 5px;
            display: none;
        }
        
        .client-details-fields.show {
            display: block;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .btn-add-client {
            background: #28a745;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
            margin-top: 5px;
        }
        
        .selected-client-info {
            background: #e8f4fd;
            padding: 10px;
            border-radius: 5px;
            margin-top: 10px;
            font-size: 13px;
        }
        
        .clear-client {
            color: #dc3545;
            cursor: pointer;
            float: right;
            font-size: 12px;
        }
        
        .ticket-preview {
            background: #f8f9fc;
            padding: 20px;
            border-radius: 10px;
            margin-top: 30px;
            border: 2px dashed #4e73df;
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <?php include __DIR__ . '/../includes/menu.php'; ?>
        
        <div class="main-content">
            <div class="top-bar">
                <h1 class="page-title"><i class="fas fa-plus-circle"></i> Create New Ticket</h1>
                <div class="user-info">
                    <span>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-header">
                    <h2>Ticket Information</h2>
                </div>
                
                <form method="POST" action="" id="ticketForm" onsubmit="return validateForm()">
                    <!-- Searchable Client Field -->
                    <div class="form-group">
                        <label for="client_search" class="required">Client / Company</label>
                        <div class="searchable-container">
                            <input type="text" 
                                   id="client_search" 
                                   name="client_search" 
                                   class="searchable-input" 
                                   placeholder="Type to search for existing client or enter new client name..."
                                   autocomplete="off"
                                   required>
                            <div id="suggestions" class="suggestions-box"></div>
                        </div>
                        <small>Start typing to search existing clients. If not found, enter new client name and fill details below.</small>
                        
                        <!-- Selected Client Info -->
                        <div id="selectedClientInfo" class="selected-client-info" style="display: none;">
                            <span id="selectedClientName"></span>
                            <span class="clear-client" onclick="clearClientSelection()">✖ Clear</span>
                        </div>
                    </div>
                    
                    <!-- New Client Details (shown when adding new client) -->
                    <div id="newClientFields" class="client-details-fields">
                        <h4 style="margin-bottom: 15px; color: #28a745;">
                            <i class="fas fa-plus-circle"></i> New Client Details
                        </h4>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Contact Person</label>
                                <input type="text" id="contact_person" name="contact_person" class="form-control" placeholder="Full name">
                            </div>
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" id="email" name="email" class="form-control" placeholder="email@example.com">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Phone</label>
                                <input type="text" id="phone" name="phone" class="form-control" placeholder="Contact number">
                            </div>
                            <div class="form-group">
                                <label>Address</label>
                                <input type="text" id="address" name="address" class="form-control" placeholder="Address">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="product_id" class="required">Product</label>
                            <select id="product_id" name="product_id" class="form-control" required>
                                <option value="">Select Product</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo $product['id']; ?>">
                                        <?php echo htmlspecialchars($product['product_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="concern_id" class="required">Concern Type</label>
                            <select id="concern_id" name="concern_id" class="form-control" required>
                                <option value="">Select Concern</option>
                                <?php foreach ($concerns as $concern): ?>
                                    <option value="<?php echo $concern['id']; ?>">
                                        <?php echo htmlspecialchars($concern['concern_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="technical_id" class="required">Technical Category</label>
                            <select id="technical_id" name="technical_id" class="form-control" required>
                                <option value="">Select Category</option>
                                <?php foreach ($technical as $tech): ?>
                                    <option value="<?php echo $tech['id']; ?>">
                                        <?php echo htmlspecialchars($tech['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="assigned_to">Assign To</label>
                            <select id="assigned_to" name="assigned_to" class="form-control">
                                <option value="">Unassigned</option>
                                <?php foreach ($support_staff as $staff): ?>
                                    <option value="<?php echo $staff['id']; ?>">
                                        <?php echo htmlspecialchars($staff['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="priority" class="required">Priority</label>
                            <select id="priority" name="priority" class="form-control" required>
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="status" class="required">Status</label>
                            <select id="status" name="status" class="form-control" required>
                                <option value="pending">Pending</option>
                                <option value="ongoing">Ongoing</option>
                                <option value="resolved">Resolved</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="subject" class="required">Subject</label>
                        <input type="text" id="subject" name="subject" class="form-control" required maxlength="200" placeholder="Brief summary of the issue">
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" class="form-control" rows="4" placeholder="Detailed description of the issue..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="initial_remark">Initial Remark</label>
                        <textarea id="initial_remark" name="initial_remark" class="form-control" rows="2" placeholder="Any initial notes or comments..."></textarea>
                    </div>
                    
                    <!-- Live Preview -->
                    <div class="ticket-preview" id="livePreview">
                        <h4><i class="fas fa-eye"></i> Live Preview</h4>
                        <div id="previewContent" style="margin-top: 10px; color: #6c757d;">
                            Fill in the form to see preview
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-top: 20px;">
                        <button type="submit" class="btn btn-primary" style="padding: 12px 30px;">
                            <i class="fas fa-save"></i> Create Ticket
                        </button>
                        <button type="reset" class="btn btn-secondary" onclick="resetForm()">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                        <a href="ticket_list.php" class="btn btn-info" style="float: right;">
                            <i class="fas fa-list"></i> View All Tickets
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        // Client data from PHP
        const clients = <?php echo json_encode($clients); ?>;
        
        // DOM Elements
        const searchInput = document.getElementById('client_search');
        const suggestionsBox = document.getElementById('suggestions');
        const newClientFields = document.getElementById('newClientFields');
        const selectedClientInfo = document.getElementById('selectedClientInfo');
        const selectedClientName = document.getElementById('selectedClientName');
        
        let selectedClient = null;
        let typingTimer;
        
        // Search input handler
        searchInput.addEventListener('input', function() {
            clearTimeout(typingTimer);
            typingTimer = setTimeout(() => {
                const searchTerm = this.value.toLowerCase();
                
                if (searchTerm.length < 1) {
                    suggestionsBox.style.display = 'none';
                    return;
                }
                
                // Filter clients
                const matches = clients.filter(client => 
                    client.company_name.toLowerCase().includes(searchTerm) ||
                    (client.contact_person && client.contact_person.toLowerCase().includes(searchTerm))
                ).slice(0, 10);
                
                // Show suggestions
                if (matches.length > 0) {
                    let html = '';
                    matches.forEach(client => {
                        html += `
                            <div class="suggestion-item" onclick="selectClient(${client.id}, '${client.company_name.replace(/'/g, "\\'")}')">
                                <strong>${client.company_name}</strong>
                                <small>${client.contact_person || 'No contact'} | ${client.email || 'No email'}</small>
                            </div>
                        `;
                    });
                    
                    // Add option to create new
                    if (!matches.some(m => m.company_name.toLowerCase() === searchTerm.toLowerCase())) {
                        html += `
                            <div class="suggestion-item" onclick="showNewClientFields('${this.value.replace(/'/g, "\\'")}')">
                                <strong><i class="fas fa-plus-circle" style="color: #28a745;"></i> Create new client: "${this.value}"</strong>
                                <small class="new-client-indicator">Click to add new client</small>
                            </div>
                        `;
                    }
                    
                    suggestionsBox.innerHTML = html;
                    suggestionsBox.style.display = 'block';
                } else {
                    // No matches, show option to create new
                    suggestionsBox.innerHTML = `
                        <div class="suggestion-item" onclick="showNewClientFields('${this.value.replace(/'/g, "\\'")}')">
                            <strong><i class="fas fa-plus-circle" style="color: #28a745;"></i> Create new client: "${this.value}"</strong>
                            <small class="new-client-indicator">No existing clients found. Click to add new.</small>
                        </div>
                    `;
                    suggestionsBox.style.display = 'block';
                }
            }, 300);
        });
        
        // Select existing client
        function selectClient(id, name) {
            selectedClient = { id, name };
            searchInput.value = name;
            searchInput.setAttribute('data-client-id', id);
            searchInput.setAttribute('data-client-name', name);
            
            // Hide suggestions
            suggestionsBox.style.display = 'none';
            
            // Hide new client fields
            newClientFields.classList.remove('show');
            
            // Show selected client info
            selectedClientName.textContent = `Selected Client: ${name}`;
            selectedClientInfo.style.display = 'block';
            
            // Clear new client fields
            document.getElementById('contact_person').value = '';
            document.getElementById('email').value = '';
            document.getElementById('phone').value = '';
            document.getElementById('address').value = '';
            
            updatePreview();
        }
        
        // Show fields for new client
        function showNewClientFields(clientName) {
            searchInput.value = clientName;
            searchInput.setAttribute('data-client-id', 'new');
            searchInput.setAttribute('data-client-name', clientName);
            
            // Hide suggestions
            suggestionsBox.style.display = 'none';
            
            // Hide selected client info
            selectedClientInfo.style.display = 'none';
            
            // Show new client fields
            newClientFields.classList.add('show');
            
            // Focus on first field
            document.getElementById('contact_person').focus();
            
            updatePreview();
        }
        
        // Clear client selection
        function clearClientSelection() {
            searchInput.value = '';
            searchInput.removeAttribute('data-client-id');
            searchInput.removeAttribute('data-client-name');
            selectedClientInfo.style.display = 'none';
            newClientFields.classList.remove('show');
            suggestionsBox.style.display = 'none';
            updatePreview();
        }
        
        // Close suggestions when clicking outside
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !suggestionsBox.contains(e.target)) {
                suggestionsBox.style.display = 'none';
            }
        });
        
        // Live preview update
        function updatePreview() {
            const subject = document.getElementById('subject').value || '[No Subject]';
            const client = searchInput.value || '[No Client]';
            const product = document.getElementById('product_id').selectedOptions[0]?.text || '[No Product]';
            const concern = document.getElementById('concern_id').selectedOptions[0]?.text || '[No Concern]';
            const priority = document.getElementById('priority').selectedOptions[0]?.text || 'Medium';
            const status = document.getElementById('status').selectedOptions[0]?.text || 'Pending';
            
            let priorityColor = '#28a745';
            if (priority === 'High') priorityColor = '#fd7e14';
            if (priority === 'Critical') priorityColor = '#dc3545';
            
            let previewHTML = `
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px;">
                    <div><strong>Client:</strong> ${client}</div>
                    <div><strong>Product:</strong> ${product}</div>
                    <div><strong>Concern:</strong> ${concern}</div>
                    <div><strong>Priority:</strong> <span style="color: ${priorityColor};">${priority}</span></div>
                    <div><strong>Status:</strong> ${status}</div>
                    <div><strong>Subject:</strong> ${subject}</div>
                </div>
            `;
            
            document.getElementById('previewContent').innerHTML = previewHTML;
        }
        
        // Add input listeners for preview
        ['subject', 'client_search', 'product_id', 'concern_id', 'technical_id', 'priority', 'status'].forEach(id => {
            const element = document.getElementById(id);
            if (element) {
                element.addEventListener('input', updatePreview);
                element.addEventListener('change', updatePreview);
            }
        });
        
        // Form validation
        function validateForm() {
            const clientValue = searchInput.value.trim();
            
            if (!clientValue) {
                alert('Please enter or select a client');
                searchInput.focus();
                return false;
            }
            
            // If it's a new client, validate contact fields
            if (searchInput.getAttribute('data-client-id') === 'new') {
                const contactPerson = document.getElementById('contact_person').value.trim();
                const email = document.getElementById('email').value.trim();
                
                if (!contactPerson) {
                    alert('Please enter contact person for new client');
                    document.getElementById('contact_person').focus();
                    return false;
                }
                
                if (email && !isValidEmail(email)) {
                    alert('Please enter a valid email address');
                    document.getElementById('email').focus();
                    return false;
                }
            }
            
            return true;
        }
        
        function isValidEmail(email) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
        }
        
        function resetForm() {
            if (confirm('Reset all form fields?')) {
                document.getElementById('ticketForm').reset();
                clearClientSelection();
                updatePreview();
            }
        }
    </script>
</body>
</html>