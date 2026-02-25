<?php
$current_page = basename($_SERVER['PHP_SELF']);

// Get the base URL dynamically
$base_url = '/Ticketing/ticketing-system/'; // Change this to match your folder name

// Or use this to auto-detect (uncomment if you prefer)
// $base_url = str_replace($_SERVER['DOCUMENT_ROOT'], '', dirname($_SERVER['SCRIPT_FILENAME']));
// $base_url = str_replace('\\', '/', $base_url) . '/';
?>
<div class="sidebar">
    <div class="sidebar-header">
        <h3><i class="fas fa-ticket-alt"></i> Ticketing System</h3>
        <p>Version 1.0</p>
    </div>
    
    <ul class="sidebar-menu">
        <li>
            <a href="<?php echo $base_url; ?>dashboard.php" class="<?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
        </li>
        <li>
            <a href="<?php echo $base_url; ?>modules/data_entry.php" class="<?php echo $current_page == 'data_entry.php' ? 'active' : ''; ?>">
                <i class="fas fa-plus-circle"></i> Data Entry
            </a>
        </li>
        <li>
            <a href="<?php echo $base_url; ?>modules/ticket_list.php" class="<?php echo $current_page == 'ticket_list.php' ? 'active' : ''; ?>">
                <i class="fas fa-list"></i> Ticket List
            </a>
        </li>
        <li>
            <a href="<?php echo $base_url; ?>modules/product.php" class="<?php echo $current_page == 'product.php' ? 'active' : ''; ?>">
                <i class="fas fa-box"></i> Product
            </a>
        </li>
        <li>
            <a href="<?php echo $base_url; ?>modules/technical.php" class="<?php echo $current_page == 'technical.php' ? 'active' : ''; ?>">
                <i class="fas fa-cogs"></i> Technical
            </a>
        </li>
    </ul>
    
    <div style="position: absolute; bottom: 20px; left: 20px; color: rgba(255,255,255,0.5);">
        <small>&copy; 2024 Ticketing System</small>
    </div>
</div>