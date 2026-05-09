<?php
// Use sibling relative paths. This works safely from both /admin/ and /email/ directories!
$base_url = '../admin/';
$email_base_url = '../email/';

// NOTE: We do NOT include db.php here. 
// The parent page (admin_dashboard.php, etc.) MUST be connected.

// Ensure variables are set to avoid undefined warnings
$current_page = isset($active_page) ? $active_page : '';

// Get Admin Name from Session (set in admin_login.php)
$admin_name = isset($_SESSION['username']) ? $_SESSION['username'] : 'Administrator';

// Helper function to check active state for main links
if (!function_exists('isActive')) {
    function isActive($page_slug, $current_page_slug) {
        return $page_slug === $current_page_slug ? 'active' : '';
    }
}
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
    
    :root {
        --sb-primary: #3b82f6; 
        --sb-primary-light: #eff6ff;
        --sb-bg: #ffffff; 
        --sb-surface: #f8fafc;
        --sb-text: #334155; 
        --sb-text-light: #94a3b8;
        --sb-border: #f1f5f9;
        --sb-hover: #f1f5f9;
        --sb-shadow: 0 10px 40px -10px rgba(0,0,0,0.08);
        --sb-width: 280px; 
        --sb-width-collapsed: 92px;
        --sb-transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    html.dark {
        --sb-primary: #3b82f6; 
        --sb-primary-light: rgba(59, 130, 246, 0.15);
        --sb-bg: #0f172a; 
        --sb-surface: #1e293b;
        --sb-text: #e2e8f0; 
        --sb-text-light: #64748b;
        --sb-border: #1e293b;
        --sb-hover: #1e293b;
        --sb-shadow: 0 10px 40px -10px rgba(0,0,0,0.5);
    }

    .admin-sidebar { 
        width: var(--sb-width); 
        height: 100vh; 
        position: fixed; 
        top: 0; left: 0; 
        background: var(--sb-bg); 
        border-right: 1px solid var(--sb-border); 
        display: flex; 
        flex-direction: column; 
        z-index: 1050; 
        font-family: 'Plus Jakarta Sans', sans-serif; 
        transition: var(--sb-transition); 
        box-shadow: var(--sb-shadow); 
    }

    /* Brand Header */
    .sidebar-brand { 
        padding: 1.5rem; 
        border-bottom: 1px solid var(--sb-border); 
        display: flex; 
        justify-content: center; 
        align-items: center;
        background: var(--sb-bg);
    }
    .sidebar-logo { height: 40px; transition: var(--sb-transition); }
    .sidebar-logo:hover { transform: scale(1.05); }

    /* Profile Section */
    .sidebar-profile { 
        padding: 1.5rem; 
        display: flex; 
        align-items: center; 
        gap: 1rem; 
        background: linear-gradient(to bottom, var(--sb-bg), var(--sb-surface));
        border-bottom: 1px solid var(--sb-border);
    }
    .user-avatar { 
        width: 48px; height: 48px; 
        background: linear-gradient(135deg, #3b82f6, #8b5cf6); 
        color: #ffffff; 
        border-radius: 14px; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        font-size: 1.25rem; 
        font-weight: 700; 
        box-shadow: 0 4px 15px rgba(59, 130, 246, 0.3);
    }
    .user-info { display: flex; flex-direction: column; }
    .user-name { font-weight: 700; color: var(--sb-text); font-size: 1rem; letter-spacing: -0.01em; }
    .user-role { font-size: 0.75rem; color: var(--sb-primary); font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 0.1rem; }

    /* Scrollable Navigation */
    .sidebar-content { 
        flex: 1; overflow-y: auto; 
        padding: 1.5rem 1rem; 
        scrollbar-width: thin; 
        scrollbar-color: var(--sb-border) transparent; 
    }
    .sidebar-content::-webkit-scrollbar { width: 4px; }
    .sidebar-content::-webkit-scrollbar-track { background: transparent; }
    .sidebar-content::-webkit-scrollbar-thumb { background-color: var(--sb-border); border-radius: 4px; }

    .nav-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.25rem; }
    
    .nav-label { 
        font-size: 0.65rem; 
        font-weight: 800; 
        text-transform: uppercase; 
        letter-spacing: 0.1em; 
        color: var(--sb-text-light); 
        margin: 1.5rem 0 0.5rem 0.75rem; 
    }
    .nav-label:first-child { margin-top: 0; }

    /* Nav Links - Floating Pill Design */
    .nav-link { 
        display: flex; 
        align-items: center; 
        padding: 0.75rem 1rem; 
        color: var(--sb-text); 
        text-decoration: none; 
        font-weight: 600; 
        font-size: 0.9rem; 
        border-radius: 12px; 
        transition: var(--sb-transition); 
        position: relative;
    }
    .nav-icon { 
        width: 24px; 
        font-size: 1.1rem; 
        color: var(--sb-text-light); 
        margin-right: 0.75rem;
        transition: var(--sb-transition); 
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .nav-link:hover { 
        background: var(--sb-hover); 
        color: var(--sb-primary); 
        transform: translateX(4px);
    }
    .nav-link:hover .nav-icon { color: var(--sb-primary); transform: scale(1.1); }
    
    .nav-link.active { 
        background: var(--sb-primary-light); 
        color: var(--sb-primary); 
    }
    .nav-link.active .nav-icon { color: var(--sb-primary); }
    
    /* Submenus */
    .has-submenu { position: relative; }
    .submenu-toggle { justify-content: space-between; }
    .submenu-icon { font-size: 0.75rem; transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); color: var(--sb-text-light); }
    .submenu-toggle[aria-expanded="true"] .submenu-icon { transform: rotate(180deg); }
    
    .submenu { 
        max-height: 0; 
        overflow: hidden; 
        transition: max-height 0.4s cubic-bezier(0.4, 0, 0.2, 1); 
        background: var(--sb-surface);
        border-radius: 12px;
        margin-top: 0.25rem;
    }
    .submenu.open { max-height: 400px; } /* Arbitrary large height for animation */
    
    .submenu .nav-link { 
        padding: 0.6rem 1rem 0.6rem 3rem; 
        font-size: 0.85rem; 
        border-radius: 8px;
        margin: 0.15rem 0.5rem;
    }
    .submenu .nav-link::before {
        content: '';
        position: absolute;
        left: 1.5rem;
        top: 50%;
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background: var(--sb-text-light);
        transform: translateY(-50%);
        transition: var(--sb-transition);
    }
    .submenu .nav-link:hover::before, .submenu .nav-link.active::before { background: var(--sb-primary); transform: translateY(-50%) scale(1.5); }
    
    /* Footer & Logout */
    .sidebar-footer { 
        padding: 1.25rem; 
        border-top: 1px solid var(--sb-border); 
        display: flex; 
        align-items: center; 
        justify-content: space-between; 
        background: var(--sb-bg);
    }
    .logout-link { 
        display: flex; align-items: center; gap: 0.5rem; 
        color: var(--sb-text-light); 
        font-weight: 600; font-size: 0.85rem; 
        padding: 0.6rem 1rem; 
        border-radius: 8px; 
        transition: var(--sb-transition); 
        text-decoration: none;
    }
    .logout-link:hover { color: #ef4444; background: rgba(239, 68, 68, 0.1); }
    
    .theme-toggle-btn { 
        width: 36px; height: 36px; 
        display: flex; align-items: center; justify-content: center; 
        border-radius: 10px; 
        color: var(--sb-text-light); 
        background: var(--sb-surface); 
        border: 1px solid var(--sb-border); 
        cursor: pointer; 
        transition: var(--sb-transition); 
    }
    .theme-toggle-btn:hover { color: var(--sb-primary); border-color: var(--sb-primary); transform: rotate(15deg); }
    html.dark .theme-toggle-btn .fa-moon { display: none; }
    html:not(.dark) .theme-toggle-btn .fa-sun { display: none; }

    /* Logout Modal */
    .logout-modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(8px); z-index: 2000; display: flex; align-items: center; justify-content: center; opacity: 0; visibility: hidden; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
    .logout-modal-overlay.show { opacity: 1; visibility: visible; }
    .logout-modal { background: var(--sb-surface); border-radius: 20px; padding: 2.5rem; width: 90%; max-width: 420px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); text-align: center; transform: scale(0.95) translateY(10px); opacity: 0; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); border: 1px solid var(--sb-border); }
    .logout-modal-overlay.show .logout-modal { transform: scale(1) translateY(0); opacity: 1; }
    .logout-modal h2 { color: var(--sb-text); margin-bottom: 0.75rem; font-size: 1.5rem; font-weight: 700; letter-spacing: -0.02em; }
    .logout-modal p { color: var(--sb-text-light); margin-bottom: 2rem; font-size: 0.95rem; line-height: 1.5; }
    .logout-modal-actions { display: flex; gap: 1rem; }
    .modal-button { flex: 1; padding: 0.875rem; border-radius: 12px; font-weight: 600; font-size: 0.95rem; border: none; cursor: pointer; transition: all 0.2s ease; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; }
    .modal-button.cancel-btn { background: var(--sb-bg); color: var(--sb-text); border: 1px solid var(--sb-border); }
    .modal-button.cancel-btn:hover { background: var(--sb-hover); }
    .modal-button.confirm-btn { background: #ef4444; color: #ffffff; box-shadow: 0 4px 14px rgba(239, 68, 68, 0.3); }
    .modal-button.confirm-btn:hover { background: #dc2626; transform: translateY(-2px); box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4); }

    /* Responsive */
    @media (max-width: 1024px) { 
        .admin-sidebar { width: var(--sb-width-collapsed); } 
        .user-info, .nav-link span, .nav-label, .logout-link span, .submenu-icon { display: none; opacity: 0; } 
        .nav-link { justify-content: center; padding: 1rem; } 
        .nav-icon { margin: 0; font-size: 1.25rem; } 
        .submenu .nav-link::before { display: none; }
        .submenu .nav-link { padding: 1rem; justify-content: center; }
        .sidebar-footer { flex-direction: column; gap: 1rem; }
    }
    @media (max-width: 767px) { 
        .admin-sidebar { width: var(--sb-width); transform: translateX(-100%); } 
        .admin-sidebar.show { transform: translateX(0); } 
        .user-info, .nav-link span, .nav-label, .logout-link span, .submenu-icon { display: block; opacity: 1; } 
        .nav-link { justify-content: flex-start; padding: 0.75rem 1rem; } 
        .nav-icon { margin-right: 0.75rem; font-size: 1.1rem; } 
        .sidebar-footer { flex-direction: row; }
    }
</style>

<aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
        <img src="logo.png" alt="GadgetGo" class="sidebar-logo">
    </div>

    <div class="sidebar-profile">
        <div class="user-avatar">
            <?php echo htmlspecialchars(strtoupper(substr($admin_name, 0, 1))); ?>
        </div>
        <div class="user-info">
            <span class="user-name"><?php echo htmlspecialchars($admin_name); ?></span>
            <span class="user-role">System Admin</span>
        </div>
    </div>

    <div class="sidebar-content">
        <ul class="nav-list">
            <li class="nav-label">General</li>
            <li><a href="<?php echo $base_url; ?>admin_dashboard.php" class="nav-link <?php echo isActive('dashboard', $current_page); ?>"><i class="fas fa-grid-2 nav-icon"></i><span>Dashboard</span></a></li>

            <li class="nav-label">Inventory</li>
            <li><a href="<?php echo $base_url; ?>md.php" class="nav-link <?php echo isActive('devices', $current_page); ?>"><i class="fas fa-mobile-screen nav-icon"></i><span>Devices (MD)</span></a></li>

            <li class="nav-label">Device Details</li>
            <li><a href="<?php echo $base_url; ?>general.php" class="nav-link <?php echo isActive('general', $current_page); ?>"><i class="fas fa-circle-info nav-icon"></i><span>General Info</span></a></li>
            <li><a href="<?php echo $base_url; ?>key_specs.php" class="nav-link <?php echo isActive('key_specs', $current_page); ?>"><i class="fas fa-list-check nav-icon"></i><span>Key Specs</span></a></li>
            <li><a href="<?php echo $base_url; ?>design.php" class="nav-link <?php echo isActive('design', $current_page); ?>"><i class="fas fa-pen-ruler nav-icon"></i><span>Design</span></a></li>
            <li><a href="<?php echo $base_url; ?>display.php" class="nav-link <?php echo isActive('display', $current_page); ?>"><i class="fas fa-desktop nav-icon"></i><span>Display</span></a></li>
            <li><a href="<?php echo $base_url; ?>performance.php" class="nav-link <?php echo isActive('performance', $current_page); ?>"><i class="fas fa-gauge-high nav-icon"></i><span>Performance</span></a></li>
            <li><a href="<?php echo $base_url; ?>storage.php" class="nav-link <?php echo isActive('storage', $current_page); ?>"><i class="fas fa-hard-drive nav-icon"></i><span>Storage</span></a></li>
            <li><a href="<?php echo $base_url; ?>camera.php" class="nav-link <?php echo isActive('camera', $current_page); ?>"><i class="fas fa-camera nav-icon"></i><span>Camera</span></a></li>
            <li><a href="<?php echo $base_url; ?>battery.php" class="nav-link <?php echo isActive('battery', $current_page); ?>"><i class="fas fa-battery-three-quarters nav-icon"></i><span>Battery</span></a></li>
            <li><a href="<?php echo $base_url; ?>multimedia.php" class="nav-link <?php echo isActive('multimedia', $current_page); ?>"><i class="fas fa-photo-film nav-icon"></i><span>Multimedia</span></a></li>
            <li><a href="<?php echo $base_url; ?>network_connectivity.php" class="nav-link <?php echo isActive('network_connectivity', $current_page); ?>"><i class="fas fa-wifi nav-icon"></i><span>Network</span></a></li>
            <li><a href="<?php echo $base_url; ?>sensors.php" class="nav-link <?php echo isActive('sensors', $current_page); ?>"><i class="fas fa-fingerprint nav-icon"></i><span>Sensors</span></a></li>
            <li><a href="<?php echo $base_url; ?>images.php" class="nav-link <?php echo isActive('images', $current_page); ?>"><i class="fas fa-images nav-icon"></i><span>Images</span></a></li>

            <li class="nav-label">Shop Operations</li>
            
            <li class="has-submenu">
                <?php 
                    $sell_ops = ['admin_sell_dashboard', 'admin_sell_requests', 'admin_sell_finance', 'admin_prices', 'employees', 'admin_sell_devices'];
                    $is_sell_active = in_array($current_page, $sell_ops); 
                ?>
                <a href="#" class="nav-link submenu-toggle <?php echo $is_sell_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_sell_active ? 'true' : 'false'; ?>" onclick="const parent=this.parentElement; const ul=parent.querySelector('.submenu'); const isExpanded=this.getAttribute('aria-expanded')==='true'; this.setAttribute('aria-expanded', !isExpanded); ul.classList.toggle('open'); return false;">
                    <div style="display:flex; align-items:center;">
                        <i class="fas fa-hand-holding-dollar nav-icon"></i><span>Sell Operations</span>
                    </div>
                    <i class="fas fa-chevron-down submenu-icon"></i>
                </a>
                <ul class="nav-list submenu <?php echo $is_sell_active ? 'open' : ''; ?>">
                    <li><a href="<?php echo $base_url; ?>admin_sell_dashboard.php" class="nav-link <?php echo isActive('admin_sell_dashboard', $current_page); ?>">Dashboard</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_sell_requests.php" class="nav-link <?php echo isActive('admin_sell_requests', $current_page); ?>">Requests</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_sell_devices.php" class="nav-link <?php echo isActive('admin_sell_devices', $current_page); ?>">Devices Info</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_sell_finance.php" class="nav-link <?php echo isActive('admin_sell_finance', $current_page); ?>">Finance</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_emp.php" class="nav-link <?php echo isActive('employees', $current_page); ?>">Field Agents</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_prices.php" class="nav-link <?php echo isActive('admin_prices', $current_page); ?>">Pricing</a></li>
                </ul>
            </li>

            <li class="nav-label">Shop Data</li>
            <li><a href="<?php echo $base_url; ?>admin_orders.php" class="nav-link <?php echo isActive('admin_orders', $current_page); ?>"><i class="fas fa-box-open nav-icon"></i><span>Orders</span></a></li>
            <li><a href="<?php echo $base_url; ?>admin_discounts.php" class="nav-link <?php echo isActive('admin_discounts', $current_page); ?>"><i class="fas fa-tags nav-icon"></i><span>Discounts</span></a></li>
            <li><a href="<?php echo $base_url; ?>insert_sell_info.php" class="nav-link <?php echo isActive('insert_sell_info', $current_page); ?>"><i class="fas fa-file-invoice-dollar nav-icon"></i><span>Sell Info</span></a></li>
            <li><a href="<?php echo $base_url; ?>update_scores.php" class="nav-link <?php echo isActive('update_scores', $current_page); ?>"><i class="fas fa-star nav-icon"></i><span>Scores</span></a></li>

            <li class="nav-label">Marketing</li>
            <li>
                <a href="<?php echo $email_base_url; ?>index.php" class="nav-link <?php echo isActive('email_marketing', $current_page); ?>">
                    <i class="fas fa-envelope-open-text nav-icon"></i>
                    <span>Email Management</span>
                </a>
            </li>
            
            <li class="nav-label">User Management</li>
            <li><a href="<?php echo $base_url; ?>admin_users.php" class="nav-link <?php echo isActive('users', $current_page); ?>"><i class="fas fa-users-gear nav-icon"></i><span>Customers</span></a></li>
            
        </ul>
    </div>

    <div class="sidebar-footer">
        <a href="#" class="logout-link" id="logoutButton">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
        <button class="theme-toggle-btn" id="themeToggle" title="Toggle theme">
            <i class="fas fa-moon theme-icon"></i>
            <i class="fas fa-sun theme-icon"></i>
        </button>
    </div>
</aside>

<div class="logout-modal-overlay" id="logoutModalOverlay">
    <div class="logout-modal">
        <h2>Confirm Logout</h2>
        <p>Are you sure you want to log out of the admin panel?</p>
        <div class="logout-modal-actions">
            <button class="modal-button cancel-btn" id="cancelLogout">Cancel</button>
            <a href="<?php echo $base_url; ?>logout.php" class="modal-button confirm-btn" id="confirmLogout">Yes, Logout</a>
        </div>
    </div>
</div>

<script>
    if (typeof sidebarScriptsInitialized === 'undefined') {
        var sidebarScriptsInitialized = true;
        document.addEventListener('DOMContentLoaded', () => {
            const themeToggle = document.getElementById('themeToggle');
            const htmlEl = document.documentElement;
            const savedTheme = localStorage.getItem('theme');
            if (savedTheme) { htmlEl.classList.toggle('dark', savedTheme === 'dark'); } else if (window.matchMedia('(prefers-color-scheme: dark)').matches) { htmlEl.classList.add('dark'); }
            themeToggle.addEventListener('click', () => { htmlEl.classList.toggle('dark'); localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light'); });
            
            const logoutBtn = document.getElementById('logoutButton');
            const modalOverlay = document.getElementById('logoutModalOverlay');
            const cancelBtn = document.getElementById('cancelLogout');
            if (logoutBtn && modalOverlay && cancelBtn) {
                logoutBtn.addEventListener('click', (e) => { e.preventDefault(); modalOverlay.classList.add('show'); });
                cancelBtn.addEventListener('click', () => { modalOverlay.classList.remove('show'); });
                modalOverlay.addEventListener('click', (e) => { if (e.target === modalOverlay) modalOverlay.classList.remove('show'); });
            }

            const mobileSidebarBtn = document.getElementById('mobileSidebarBtn');
            const adminSidebar = document.getElementById('adminSidebar');
            if (mobileSidebarBtn && adminSidebar) {
                mobileSidebarBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    adminSidebar.classList.toggle('show');
                });
                
                // Close sidebar when clicking outside of it on mobile
                document.addEventListener('click', (e) => {
                    if (window.innerWidth <= 767 && adminSidebar.classList.contains('show') && !adminSidebar.contains(e.target) && !mobileSidebarBtn.contains(e.target)) {
                        adminSidebar.classList.remove('show');
                    }
                });
            }
        });
    }
</script>