<?php
// Use sibling relative paths. This works safely from both /admin/ and /email/ directories!
$base_url = '../admin/';
$email_base_url = '../email/';

// Ensure variables are set to avoid undefined warnings
$current_page = isset($active_page) ? $active_page : '';

// Get Admin Name from Session
$admin_name = isset($_SESSION['username']) ? $_SESSION['username'] : (isset($_SESSION['admin_name']) ? $_SESSION['admin_name'] : 'Administrator');

// Helper function to check active state for main links
if (!function_exists('isActive')) {
    function isActive($page_slug, $current_page_slug) {
        return $page_slug === $current_page_slug ? 'active' : '';
    }
}
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
    
    :root {
        --sb-primary: #0071e3; /* Classic Apple Vibrant Blue */
        --sb-primary-gradient: linear-gradient(135deg, #007aff, #5856d6);
        --sb-primary-light: rgba(0, 113, 227, 0.08);
        --sb-bg: rgba(255, 255, 255, 0.75); /* More translucent for better glass effect */
        --sb-surface: rgba(255, 255, 255, 0.6);
        --sb-text: #1d1d1f; 
        --sb-text-light: #86868b;
        --sb-border: rgba(0, 0, 0, 0.08); /* Slightly stronger border for definition */
        --sb-hover: rgba(0, 0, 0, 0.04);
        --sb-shadow: 0 10px 40px rgba(0,0,0,0.08);
        --sb-width: 280px; 
        --sb-width-collapsed: 92px;
        --sb-transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
        --sb-blur: blur(24px) saturate(200%);
    }

    html.dark {
        --sb-primary: #2997ff; 
        --sb-primary-gradient: linear-gradient(135deg, #2997ff, #5e5ce6);
        --sb-primary-light: rgba(41, 151, 255, 0.15);
        --sb-bg: rgba(29, 29, 31, 0.75); 
        --sb-surface: rgba(44, 44, 46, 0.6);
        --sb-text: #f5f5f7; 
        --sb-text-light: #86868b;
        --sb-border: rgba(255, 255, 255, 0.1);
        --sb-hover: rgba(255, 255, 255, 0.08);
        --sb-shadow: 0 10px 40px rgba(0,0,0,0.3);
    }

    .admin-sidebar { 
        width: var(--sb-width); 
        height: 100vh; 
        position: fixed; 
        top: 0; left: 0; 
        background: var(--sb-bg); 
        -webkit-backdrop-filter: var(--sb-blur);
        backdrop-filter: var(--sb-blur);
        border-right: 1px solid var(--sb-border); 
        display: flex; 
        flex-direction: column; 
        z-index: 1050; 
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; 
        transition: var(--sb-transition); 
        box-shadow: var(--sb-shadow); 
    }

    /* Brand Header */
    .sidebar-brand { 
        padding: 2rem 1.5rem 1.5rem 1.5rem; 
        display: flex; 
        justify-content: center; 
        align-items: center;
    }
    .sidebar-logo { max-height: 40px; max-width: 100%; transition: var(--sb-transition); filter: drop-shadow(0 4px 12px rgba(0,0,0,0.15)); }
    .sidebar-logo:hover { transform: scale(1.05); filter: drop-shadow(0 8px 24px rgba(0,113,227,0.3)); }

    /* Profile Section */
    .sidebar-profile { 
        padding: 0 1.5rem 1.5rem 1.5rem; 
        display: flex; 
        align-items: center; 
        gap: 1rem; 
        border-bottom: 1px solid var(--sb-border);
    }
    .user-avatar { 
        width: 44px; height: 44px; 
        background: linear-gradient(135deg, #0066cc, #5856d6); 
        color: #ffffff; 
        border-radius: 50%; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        font-size: 1.1rem; 
        font-weight: 600; 
        box-shadow: 0 4px 12px rgba(0, 102, 204, 0.2);
    }
    .user-info { display: flex; flex-direction: column; }
    .user-name { font-weight: 600; color: var(--sb-text); font-size: 0.95rem; letter-spacing: -0.01em; }
    .user-role { font-size: 0.75rem; color: var(--sb-text-light); font-weight: 500; }

    /* Scrollable Navigation */
    .sidebar-content { 
        flex: 1; overflow-y: auto; 
        padding: 1rem; 
        scrollbar-width: none; /* Hide scrollbar for clean look */
    }
    .sidebar-content::-webkit-scrollbar { display: none; }

    .nav-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.2rem; }
    
    .nav-label { 
        font-size: 0.65rem; 
        font-weight: 700; 
        text-transform: uppercase; 
        letter-spacing: 0.08em; 
        color: var(--sb-text-light); 
        margin: 1.5rem 0 0.5rem 0.5rem; 
    }
    .nav-label:first-child { margin-top: 0; }

    /* Nav Links */
    .nav-link { 
        display: flex; 
        align-items: center; 
        padding: 0.6rem 0.75rem; 
        color: var(--sb-text); 
        text-decoration: none; 
        font-weight: 500; 
        font-size: 0.9rem; 
        border-radius: 12px; 
        transition: var(--sb-transition); 
    }
    .nav-icon { 
        width: 32px; height: 32px;
        font-size: 1.1rem; 
        color: var(--sb-primary); /* Vibrant icons */
        background: var(--sb-primary-light);
        border-radius: 8px;
        margin-right: 0.75rem;
        transition: var(--sb-transition); 
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .nav-link:hover { background: var(--sb-hover); transform: translateX(4px); }
    .nav-link:hover .nav-icon { background: var(--sb-primary); color: #ffffff; box-shadow: 0 4px 12px rgba(0,113,227,0.3); }
    
    .nav-link.active { 
        background: var(--sb-primary-gradient); 
        color: #ffffff; 
        box-shadow: 0 8px 24px rgba(0, 113, 227, 0.4);
        transform: scale(1.02);
    }
    .nav-link.active .nav-icon { background: transparent; color: #ffffff; }
    
    /* Submenus */
    .has-submenu { position: relative; }
    .submenu-toggle { justify-content: space-between; }
    .submenu-icon { font-size: 0.75rem; transition: transform 0.3s ease; color: var(--sb-text-light); }
    .submenu-toggle[aria-expanded="true"] .submenu-icon { transform: rotate(180deg); }
    
    .submenu { 
        max-height: 0; 
        overflow: hidden; 
        transition: max-height 0.4s cubic-bezier(0.16, 1, 0.3, 1); 
        background: transparent;
        margin-top: 0.1rem;
        padding-left: 2rem;
    }
    .submenu.open { max-height: 500px; } 
    
    .submenu .nav-link { 
        padding: 0.5rem 0.75rem; 
        font-size: 0.85rem; 
        color: var(--sb-text-light);
    }
    .submenu .nav-link:hover { color: var(--sb-text); background: transparent; }
    .submenu .nav-link.active { color: var(--sb-primary); font-weight: 600; background: transparent; box-shadow: none; }
    
    /* Footer & Logout */
    .sidebar-footer { 
        padding: 1.25rem; 
        border-top: 1px solid var(--sb-border); 
        display: flex; 
        align-items: center; 
        justify-content: space-between; 
    }
    .logout-link { 
        display: flex; align-items: center; gap: 0.5rem; 
        color: var(--sb-text-light); 
        font-weight: 500; font-size: 0.85rem; 
        padding: 0.5rem 0.75rem; 
        border-radius: 8px; 
        transition: var(--sb-transition); 
        text-decoration: none;
    }
    .logout-link:hover { color: #ff3b30; background: rgba(255, 59, 48, 0.1); }
    
    .theme-toggle-btn { 
        width: 32px; height: 32px; 
        display: flex; align-items: center; justify-content: center; 
        border-radius: 50%; 
        color: var(--sb-text-light); 
        background: var(--sb-hover); 
        border: none; 
        cursor: pointer; 
        transition: var(--sb-transition); 
    }
    .theme-toggle-btn:hover { color: var(--sb-text); background: var(--sb-border); }
    html.dark .theme-toggle-btn .fa-moon { display: none; }
    html:not(.dark) .theme-toggle-btn .fa-sun { display: none; }

    /* Logout Modal */
    .logout-modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.4); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); z-index: 2000; display: flex; align-items: center; justify-content: center; opacity: 0; visibility: hidden; transition: all 0.3s ease; }
    .logout-modal-overlay.show { opacity: 1; visibility: visible; }
    .logout-modal { background: var(--sb-bg); border-radius: 24px; padding: 2rem; width: 90%; max-width: 340px; box-shadow: 0 20px 40px rgba(0,0,0,0.2); text-align: center; transform: scale(0.95); opacity: 0; transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1); border: 1px solid var(--sb-border); }
    .logout-modal-overlay.show .logout-modal { transform: scale(1); opacity: 1; }
    .logout-modal h2 { color: var(--sb-text); margin-bottom: 0.5rem; font-size: 1.25rem; font-weight: 600; }
    .logout-modal p { color: var(--sb-text-light); margin-bottom: 1.5rem; font-size: 0.9rem; line-height: 1.4; }
    .logout-modal-actions { display: flex; flex-direction: column; gap: 0.5rem; }
    .modal-button { width: 100%; padding: 0.8rem; border-radius: 12px; font-weight: 500; font-size: 0.95rem; border: none; cursor: pointer; transition: all 0.2s ease; text-decoration: none; }
    .modal-button.confirm-btn { background: #ff3b30; color: #ffffff; }
    .modal-button.confirm-btn:hover { background: #d70015; }
    .modal-button.cancel-btn { background: transparent; color: var(--sb-primary); }
    .modal-button.cancel-btn:hover { background: var(--sb-hover); }

    /* Responsive */
    @media (max-width: 1024px) { 
        .admin-sidebar { width: var(--sb-width-collapsed); } 
        .user-info, .nav-link span, .nav-label, .logout-link span, .submenu-icon { display: none; opacity: 0; } 
        .nav-link { justify-content: center; padding: 0.8rem; } 
        .nav-icon { margin: 0; font-size: 1.2rem; } 
        .submenu { display: none !important; }
        .sidebar-footer { flex-direction: column; gap: 1rem; }
    }
    @media (max-width: 767px) { 
        .admin-sidebar { width: var(--sb-width); transform: translateX(-100%); } 
        .admin-sidebar.show { transform: translateX(0); } 
        .user-info, .nav-link span, .nav-label, .logout-link span, .submenu-icon { display: block; opacity: 1; } 
        .nav-link { justify-content: flex-start; padding: 0.6rem 0.75rem; } 
        .nav-icon { margin-right: 0.75rem; font-size: 1.1rem; } 
        .submenu { display: block !important; }
        .sidebar-footer { flex-direction: row; }
    }
    
    /* Overlay for mobile */
    #mobileSidebarOverlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.3); backdrop-filter: blur(4px); z-index: 1040; opacity: 0; transition: opacity 0.3s; }
    #mobileSidebarOverlay.show { display: block; opacity: 1; }
</style>

<aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
        <!-- Logo Image with text fallback in case it is missing -->
        <img src="<?php echo $base_url; ?>logo.png" alt="GadgetGo Logo" class="sidebar-logo" onerror="this.outerHTML='<h2 style=\'font-weight: 800; color: var(--sb-text); margin: 0; font-size: 1.5rem; letter-spacing: -0.03em;\'>Gadget<span style=\'color: var(--sb-primary);\'>Go</span></h2>'">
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
            <li class="nav-label">Overview</li>
            <li><a href="<?php echo $base_url; ?>admin_dashboard.php" class="nav-link <?php echo isActive('dashboard', $current_page); ?>"><i class="fas fa-border-all nav-icon"></i><span>Dashboard</span></a></li>

            <li class="nav-label">Inventory</li>
            <li><a href="<?php echo $base_url; ?>md.php" class="nav-link <?php echo isActive('devices', $current_page); ?>"><i class="fas fa-mobile-screen nav-icon"></i><span>Devices</span></a></li>

            <li class="nav-label">Device Specs</li>
            <li><a href="<?php echo $base_url; ?>general.php" class="nav-link <?php echo isActive('general', $current_page); ?>"><i class="fas fa-circle-info nav-icon"></i><span>General Info</span></a></li>
            <li><a href="<?php echo $base_url; ?>key_specs.php" class="nav-link <?php echo isActive('key_specs', $current_page); ?>"><i class="fas fa-list-check nav-icon"></i><span>Key Specs</span></a></li>
            <li><a href="<?php echo $base_url; ?>design.php" class="nav-link <?php echo isActive('design', $current_page); ?>"><i class="fas fa-pen-ruler nav-icon"></i><span>Design</span></a></li>
            <li><a href="<?php echo $base_url; ?>display.php" class="nav-link <?php echo isActive('display', $current_page); ?>"><i class="fas fa-desktop nav-icon"></i><span>Display</span></a></li>
            <li><a href="<?php echo $base_url; ?>performance.php" class="nav-link <?php echo isActive('performance', $current_page); ?>"><i class="fas fa-bolt nav-icon"></i><span>Performance</span></a></li>
            <li><a href="<?php echo $base_url; ?>storage.php" class="nav-link <?php echo isActive('storage', $current_page); ?>"><i class="fas fa-hard-drive nav-icon"></i><span>Storage</span></a></li>
            <li><a href="<?php echo $base_url; ?>camera.php" class="nav-link <?php echo isActive('camera', $current_page); ?>"><i class="fas fa-camera nav-icon"></i><span>Camera</span></a></li>
            <li><a href="<?php echo $base_url; ?>battery.php" class="nav-link <?php echo isActive('battery', $current_page); ?>"><i class="fas fa-battery-half nav-icon"></i><span>Battery</span></a></li>
            <li><a href="<?php echo $base_url; ?>multimedia.php" class="nav-link <?php echo isActive('multimedia', $current_page); ?>"><i class="fas fa-film nav-icon"></i><span>Multimedia</span></a></li>
            <li><a href="<?php echo $base_url; ?>network_connectivity.php" class="nav-link <?php echo isActive('network_connectivity', $current_page); ?>"><i class="fas fa-wifi nav-icon"></i><span>Network</span></a></li>
            <li><a href="<?php echo $base_url; ?>sensors.php" class="nav-link <?php echo isActive('sensors', $current_page); ?>"><i class="fas fa-fingerprint nav-icon"></i><span>Sensors</span></a></li>
            <li><a href="<?php echo $base_url; ?>images.php" class="nav-link <?php echo isActive('images', $current_page); ?>"><i class="fas fa-image nav-icon"></i><span>Images</span></a></li>

            <li class="nav-label">Store</li>
            <li><a href="<?php echo $base_url; ?>admin_orders.php" class="nav-link <?php echo isActive('admin_orders', $current_page); ?>"><i class="fas fa-box nav-icon"></i><span>Orders</span></a></li>
            <li><a href="<?php echo $base_url; ?>admin_discounts.php" class="nav-link <?php echo isActive('admin_discounts', $current_page); ?>"><i class="fas fa-tag nav-icon"></i><span>Coupons</span></a></li>
            <li><a href="<?php echo $base_url; ?>admin_users.php" class="nav-link <?php echo isActive('users', $current_page); ?>"><i class="fas fa-user-group nav-icon"></i><span>Customers</span></a></li>
            
            <li class="has-submenu">
                <?php 
                    $sell_ops = ['admin_sell_dashboard', 'admin_sell_requests', 'admin_sell_finance', 'admin_prices', 'employees', 'admin_sell_devices'];
                    $is_sell_active = in_array($current_page, $sell_ops); 
                ?>
                <a href="#" class="nav-link submenu-toggle <?php echo $is_sell_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_sell_active ? 'true' : 'false'; ?>" onclick="const parent=this.parentElement; const ul=parent.querySelector('.submenu'); const isExpanded=this.getAttribute('aria-expanded')==='true'; this.setAttribute('aria-expanded', !isExpanded); ul.classList.toggle('open'); return false;">
                    <div style="display:flex; align-items:center;">
                        <i class="fas fa-recycle nav-icon"></i><span>Trade-ins</span>
                    </div>
                    <i class="fas fa-chevron-down submenu-icon"></i>
                </a>
                <ul class="nav-list submenu <?php echo $is_sell_active ? 'open' : ''; ?>">
                    <li><a href="<?php echo $base_url; ?>admin_sell_dashboard.php" class="nav-link <?php echo isActive('admin_sell_dashboard', $current_page); ?>">Overview</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_sell_requests.php" class="nav-link <?php echo isActive('admin_sell_requests', $current_page); ?>">Requests</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_sell_devices.php" class="nav-link <?php echo isActive('admin_sell_devices', $current_page); ?>">Devices</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_sell_finance.php" class="nav-link <?php echo isActive('admin_sell_finance', $current_page); ?>">Finance</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_emp.php" class="nav-link <?php echo isActive('employees', $current_page); ?>">Agents</a></li>
                    <li><a href="<?php echo $base_url; ?>admin_prices.php" class="nav-link <?php echo isActive('admin_prices', $current_page); ?>">Pricing</a></li>
                </ul>
            </li>

            <li class="nav-label">Marketing</li>
            <li>
                <a href="<?php echo $email_base_url; ?>index.php" class="nav-link <?php echo isActive('email_marketing', $current_page); ?>">
                    <i class="fas fa-envelope nav-icon"></i>
                    <span>Campaigns</span>
                </a>
            </li>
            
        </ul>
    </div>

    <div class="sidebar-footer">
        <a href="#" class="logout-link" id="logoutButton">
            <i class="fas fa-arrow-right-from-bracket"></i>
            <span>Log Out</span>
        </a>
        <button class="theme-toggle-btn" id="themeToggle" title="Toggle theme">
            <i class="fas fa-moon theme-icon"></i>
            <i class="fas fa-sun theme-icon"></i>
        </button>
    </div>
</aside>

<!-- Mobile Overlay -->
<div id="mobileSidebarOverlay"></div>

<div class="logout-modal-overlay" id="logoutModalOverlay">
    <div class="logout-modal">
        <h2>Log Out</h2>
        <p>Are you sure you want to log out of the admin session?</p>
        <div class="logout-modal-actions">
            <a href="<?php echo $base_url; ?>logout.php" class="modal-button confirm-btn" id="confirmLogout">Log Out</a>
            <button class="modal-button cancel-btn" id="cancelLogout">Cancel</button>
        </div>
    </div>
</div>

<script>
    if (typeof sidebarScriptsInitialized === 'undefined') {
        var sidebarScriptsInitialized = true;
        document.addEventListener('DOMContentLoaded', () => {
            // Theme Toggle
            const themeToggle = document.getElementById('themeToggle');
            const htmlEl = document.documentElement;
            const savedTheme = localStorage.getItem('theme');
            if (savedTheme) { 
                htmlEl.classList.toggle('dark', savedTheme === 'dark'); 
            } else if (window.matchMedia('(prefers-color-scheme: dark)').matches) { 
                htmlEl.classList.add('dark'); 
            }
            themeToggle.addEventListener('click', () => { 
                htmlEl.classList.toggle('dark'); 
                localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light'); 
            });
            
            // Logout Modal
            const logoutBtn = document.getElementById('logoutButton');
            const modalOverlay = document.getElementById('logoutModalOverlay');
            const cancelBtn = document.getElementById('cancelLogout');
            if (logoutBtn && modalOverlay && cancelBtn) {
                logoutBtn.addEventListener('click', (e) => { 
                    e.preventDefault(); 
                    modalOverlay.classList.add('show'); 
                });
                cancelBtn.addEventListener('click', () => { 
                    modalOverlay.classList.remove('show'); 
                });
                modalOverlay.addEventListener('click', (e) => { 
                    if (e.target === modalOverlay) modalOverlay.classList.remove('show'); 
                });
            }

            // Mobile Toggle Logic
            const adminSidebar = document.getElementById('adminSidebar');
            const mobileOverlay = document.getElementById('mobileSidebarOverlay');
            
            // Look for a hamburger button in the parent document (like in admin_dashboard.php header)
            // Note: Since this is an included file, we attach a global function that the header can call.
            window.toggleAdminSidebar = function() {
                if (adminSidebar) {
                    adminSidebar.classList.toggle('show');
                    if (mobileOverlay) {
                        mobileOverlay.classList.toggle('show');
                    }
                }
            };

            if (mobileOverlay) {
                mobileOverlay.addEventListener('click', () => {
                    adminSidebar.classList.remove('show');
                    mobileOverlay.classList.remove('show');
                });
            }
        });
    }
</script>