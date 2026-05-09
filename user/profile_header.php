<?php
// -------------------------------------------------------------------------
// 1. SESSION & INIT
// -------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include Database if not already included
if (!isset($db) && !isset($conn)) {
    if (file_exists('db.php')) {
        require_once 'db.php';
    }
}

// Get current page for active state highlighting
$current_page = basename($_SERVER['SCRIPT_NAME']);
$user_logged_in = isset($_SESSION['user_id']);

// --- Logo Logic ---
$logo_html = '<span class="logo-text gradient-text">GadgetGo</span>'; 
if (file_exists('logo1.png')) {
    $logo_html = '<img src="logo1.png" alt="GadgetGo">';
} elseif (file_exists('logo.png')) {
    $logo_html = '<img src="logo.png" alt="GadgetGo">';
}
?>

<!-- Dependencies -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
    /* -------------------------------------------
       VARIABLES & RESET
    ------------------------------------------- */
    :root {
        /* Premium Indigo/Blue Palette */
        --gg-primary: #4f46e5; 
        --gg-primary-dark: #3730a3; 
        --gg-primary-light: #e0e7ff;
        --gg-primary-glow: rgba(79, 70, 229, 0.4);
        --gg-secondary: #8b5cf6;
        
        --gg-text: #0f172a;
        --gg-text-muted: #64748b;
        
        --gg-surface: rgba(255, 255, 255, 0.85);
        --gg-surface-solid: #ffffff;
        
        --gg-border: #e2e8f0;
        --gg-shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        --gg-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.05);
        --gg-shadow-lg: 0 20px 40px -5px rgba(15, 23, 42, 0.08);
        
        --ease-spring: cubic-bezier(0.34, 1.56, 0.64, 1); 
        --ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    }

    body {
        padding-top: 80px !important;
        margin: 0;
        font-family: 'Plus Jakarta Sans', sans-serif;
        background-color: #f8fafc; /* Professional light background */
    }

    .gg-header-wrapper * { box-sizing: border-box; }

    /* -------------------------------------------
       PROFESSIONAL MINIMAL LOADER
    ------------------------------------------- */
    #page-loader {
        position: fixed;
        top: 0; left: 0;
        width: 100%; height: 100vh;
        background: rgba(255, 255, 255, 0.98);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: opacity 0.5s var(--ease-smooth), visibility 0.5s;
    }

    #page-loader.hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }

    .loader-content {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 20px;
    }

    .loader-spinner {
        position: relative;
        width: 64px;
        height: 64px;
    }

    .loader-spinner::before,
    .loader-spinner::after {
        content: '';
        position: absolute;
        border-radius: 50%;
        animation: loader-pulse 1.5s ease-out infinite;
    }

    .loader-spinner::before {
        width: 100%;
        height: 100%;
        border: 3px solid transparent;
        border-top-color: var(--gg-primary);
        border-bottom-color: var(--gg-secondary);
        animation: loader-spin 1.2s cubic-bezier(0.5, 0, 0.5, 1) infinite;
    }

    .loader-spinner::after {
        width: 48px;
        height: 48px;
        top: 8px;
        left: 8px;
        border: 3px solid transparent;
        border-left-color: var(--gg-secondary);
        border-right-color: var(--gg-primary);
        animation: loader-spin-reverse 0.9s cubic-bezier(0.5, 0, 0.5, 1) infinite;
    }

    .loader-brand {
        font-size: 22px;
        font-weight: 800;
        letter-spacing: -0.5px;
        background: linear-gradient(135deg, var(--gg-primary) 0%, var(--gg-secondary) 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        opacity: 0;
        animation: loader-fade-in 0.8s ease-out forwards 0.2s;
    }

    @keyframes loader-spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    @keyframes loader-spin-reverse {
        0% { transform: rotate(360deg); }
        100% { transform: rotate(0deg); }
    }

    @keyframes loader-fade-in {
        0% { opacity: 0; transform: translateY(10px); }
        100% { opacity: 1; transform: translateY(0); }
    }

    /* -------------------------------------------
       NAVBAR (GLASSMORPHISM)
    ------------------------------------------- */
    .gg-navbar {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 80px;
        background: var(--gg-surface);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        z-index: 1000;
        transition: all 0.4s var(--ease-smooth);
    }

    .gg-navbar.scrolled {
        box-shadow: var(--gg-shadow);
        height: 72px;
        background: rgba(255, 255, 255, 0.95);
    }

    .gg-container {
        max-width: 1320px;
        margin: 0 auto;
        padding: 0 24px;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    /* -------------------------------------------
       LOGO
    ------------------------------------------- */
    .gg-logo {
        text-decoration: none;
        display: flex;
        align-items: center;
        transition: transform 0.4s var(--ease-spring);
    }
    
    .gg-logo:hover { transform: scale(1.03); }

    .gg-logo img {
        height: 38px;
        width: auto;
        object-fit: contain;
    }

    .gg-logo .logo-text {
        font-size: 24px;
        font-weight: 900;
        letter-spacing: -0.5px;
    }

    .gg-logo .gradient-text {
        background: linear-gradient(135deg, var(--gg-primary) 0%, #8b5cf6 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    /* -------------------------------------------
       DESKTOP NAVIGATION
    ------------------------------------------- */
    .gg-nav-links { display: none; }

    @media (min-width: 992px) {
        .gg-nav-links {
            display: flex;
            gap: 8px;
            align-items: center;
        }
    }

    .gg-nav-link {
        text-decoration: none;
        color: var(--gg-text-muted);
        font-weight: 600;
        font-size: 15px;
        position: relative;
        padding: 8px 16px;
        border-radius: 20px;
        transition: all 0.3s ease;
    }

    .gg-nav-link:hover {
        color: var(--gg-primary);
        background: rgba(79, 70, 229, 0.04);
    }
    
    .gg-nav-link.active {
        color: var(--gg-primary);
        background: var(--gg-primary-light);
    }

    .gg-nav-link::after {
        content: '';
        position: absolute;
        bottom: 2px;
        left: 50%;
        transform: translateX(-50%) scaleX(0);
        width: 16px;
        height: 3px;
        background: var(--gg-primary);
        border-radius: 4px;
        transition: transform 0.3s var(--ease-spring);
    }

    .gg-nav-link:hover::after, .gg-nav-link.active::after { 
        transform: translateX(-50%) scaleX(1); 
    }

    /* -------------------------------------------
       ACTIONS & BUTTONS
    ------------------------------------------- */
    .gg-actions {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .gg-icon-btn {
        color: var(--gg-text);
        font-size: 18px;
        width: 44px;
        height: 44px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s var(--ease-spring);
        text-decoration: none;
        background: transparent;
        border: 1px solid transparent;
        cursor: pointer;
        position: relative;
    }

    .gg-icon-btn:hover {
        background: #f1f5f9;
        color: var(--gg-primary);
        transform: translateY(-2px);
    }

    .gg-btn {
        padding: 10px 24px;
        border-radius: 50px;
        font-weight: 700;
        font-size: 14px;
        text-decoration: none;
        transition: all 0.3s var(--ease-smooth);
        cursor: pointer;
        display: inline-block;
        border: 1px solid transparent;
        letter-spacing: 0.3px;
    }

    .gg-btn-primary {
        background: var(--gg-primary);
        color: white;
        box-shadow: 0 4px 12px -2px var(--gg-primary-glow); 
    }

    .gg-btn-primary:hover {
        background: var(--gg-primary-dark);
        transform: translateY(-2px);
        box-shadow: 0 6px 16px -3px var(--gg-primary-glow);
    }

    .gg-btn-outline {
        background: transparent;
        color: var(--gg-text);
        border-color: var(--gg-border);
    }

    .gg-btn-outline:hover {
        border-color: var(--gg-text);
        background: var(--gg-text);
        color: #ffffff;
    }

    .gg-btn-danger { background: #ef4444; color: white; }
    .gg-btn-danger:hover { background: #dc2626; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3); transform: translateY(-2px); }

    .gg-desktop-auth { display: none; gap: 12px; }
    @media (min-width: 992px) { .gg-desktop-auth { display: flex; } }

    /* -------------------------------------------
       DROPDOWN MENU
    ------------------------------------------- */
    .gg-dropdown { position: relative; display: inline-block; }

    .gg-dropdown-menu {
        position: absolute;
        top: 130%;
        right: 0;
        width: 280px;
        background: var(--gg-surface-solid);
        border: 1px solid var(--gg-border);
        border-radius: 20px;
        box-shadow: var(--gg-shadow-lg);
        padding: 12px;
        opacity: 0;
        visibility: hidden;
        transform: translateY(15px) scale(0.95);
        transform-origin: top right;
        transition: all 0.3s var(--ease-spring);
        z-index: 1100;
    }

    .gg-dropdown:hover .gg-dropdown-menu,
    .gg-dropdown.active .gg-dropdown-menu {
        opacity: 1;
        visibility: visible;
        transform: translateY(0) scale(1);
        top: 110%;
    }

    .gg-dropdown-menu::before {
        content: '';
        position: absolute;
        top: -6px;
        right: 22px;
        width: 12px;
        height: 12px;
        background: white;
        transform: rotate(45deg);
        border-left: 1px solid var(--gg-border);
        border-top: 1px solid var(--gg-border);
    }

    .gg-dropdown-item {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 12px 16px;
        color: var(--gg-text);
        text-decoration: none;
        font-size: 14px;
        font-weight: 600;
        border-radius: 12px;
        transition: all 0.2s;
    }

    .gg-dropdown-item:hover {
        background: #f8fafc;
        color: var(--gg-primary);
        padding-left: 20px; 
    }
    
    .gg-dropdown-item i { width: 20px; text-align: center; color: var(--gg-text-muted); transition: color 0.2s; font-size: 16px;}
    .gg-dropdown-item:hover i { color: var(--gg-primary); }
    
    .gg-dropdown-divider { height: 1px; background: var(--gg-border); margin: 8px; }
    
    .gg-dropdown-item.danger { color: #ef4444; }
    .gg-dropdown-item.danger i { color: #ef4444; }
    .gg-dropdown-item.danger:hover { background: #fef2f2; color: #dc2626; padding-left: 20px; }

    /* -------------------------------------------
       MOBILE MENU (SLEEK DRAWER)
    ------------------------------------------- */
    .gg-hamburger {
        display: flex;
        flex-direction: column;
        justify-content: center;
        gap: 6px;
        cursor: pointer;
        width: 44px;
        height: 44px;
        align-items: center;
        border-radius: 50%;
        background: transparent;
        transition: background 0.3s ease;
        z-index: 1002;
    }
    .gg-hamburger:hover { background: #f1f5f9; }
    @media (min-width: 992px) { .gg-hamburger { display: none; } }
    
    .gg-bar {
        width: 22px;
        height: 2px;
        background: #0f172a; 
        border-radius: 4px;
        transition: all 0.3s var(--ease-spring);
    }
    
    .gg-hamburger.active .gg-bar:nth-child(1) { transform: translateY(8px) rotate(45deg); width: 24px; }
    .gg-hamburger.active .gg-bar:nth-child(2) { opacity: 0; transform: translateX(10px); }
    .gg-hamburger.active .gg-bar:nth-child(3) { transform: translateY(-8px) rotate(-45deg); width: 24px; }

    .gg-mobile-menu {
        position: fixed;
        top: 0;
        right: 0;
        width: 100%;
        max-width: 340px;
        height: 100dvh;
        background: #ffffff !important;
        box-shadow: -10px 0 40px rgba(15, 23, 42, 0.1);
        transform: translateX(100%);
        transition: transform 0.4s cubic-bezier(0.77, 0, 0.175, 1);
        z-index: 1001;
        display: flex;
        flex-direction: column;
    }
    .gg-mobile-menu.open { transform: translateX(0); }

    .gg-mobile-header { 
        padding: 0 24px; 
        height: 80px; 
        display: flex; 
        align-items: center; 
        border-bottom: 1px solid #f1f5f9;
        flex-shrink: 0; 
    }
    
    .gg-mobile-content { flex: 1; overflow-y: auto; padding: 24px; }
    .gg-mobile-footer { padding: 24px; border-top: 1px solid #f1f5f9; background: #ffffff; flex-shrink: 0; }

    a.gg-mobile-link {
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        width: 100% !important;
        padding: 14px 16px !important;
        margin-bottom: 4px !important;
        background: transparent !important; 
        border-radius: 12px !important;
        text-decoration: none !important;
        opacity: 0;
        transform: translateX(20px);
        transition: all 0.3s ease-out;
    }

    .gg-mobile-menu.open a.gg-mobile-link { opacity: 1 !important; transform: translateX(0) !important; }
    
    .gg-mobile-menu.open a.gg-mobile-link:nth-child(1) { transition-delay: 0.1s; }
    .gg-mobile-menu.open a.gg-mobile-link:nth-child(2) { transition-delay: 0.15s; }
    .gg-mobile-menu.open a.gg-mobile-link:nth-child(3) { transition-delay: 0.2s; }
    .gg-mobile-menu.open a.gg-mobile-link:nth-child(4) { transition-delay: 0.25s; }
    .gg-mobile-menu.open a.gg-mobile-link:nth-child(5) { transition-delay: 0.3s; }

    a.gg-mobile-link span {
        color: #0f172a !important; 
        font-weight: 600 !important;
        font-size: 16px !important;
        display: flex; align-items: center; gap: 12px;
    }
    
    a.gg-mobile-link span i { color: #94a3b8 !important; font-size: 18px; width: 24px; text-align: center; }
    a.gg-mobile-link > i.fa-chevron-right { color: #cbd5e1 !important; font-size: 12px !important; transition: transform 0.2s; }

    a.gg-mobile-link:hover, a.gg-mobile-link.active { background: #f8fafc !important; }
    a.gg-mobile-link:hover span, a.gg-mobile-link.active span,
    a.gg-mobile-link:hover span i, a.gg-mobile-link.active span i { color: var(--gg-primary) !important; }
    a.gg-mobile-link:hover > i.fa-chevron-right { transform: translateX(4px); color: var(--gg-primary) !important; }

    .gg-section-label {
        font-size: 12px; font-weight: 700; color: #94a3b8; 
        text-transform: uppercase; letter-spacing: 1.5px; 
        margin: 24px 0 12px 16px; 
    }

    .gg-mobile-overlay {
        position: fixed; top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(15, 23, 42, 0.4); z-index: 1000;
        opacity: 0; pointer-events: none; transition: opacity 0.4s ease;
        backdrop-filter: blur(4px);
    }
    .gg-mobile-overlay.open { opacity: 1; pointer-events: auto; }

    /* -------------------------------------------
       ILLUSTRATED LOGOUT MODAL
    ------------------------------------------- */
    .gg-modal {
        position: fixed;
        z-index: 2000;
        left: 0; top: 0; width: 100%; height: 100%;
        background: rgba(15, 23, 42, 0.6); 
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        visibility: hidden;
        transition: opacity 0.4s ease, visibility 0.4s ease;
        padding: 20px;
    }

    .gg-modal.show {
        opacity: 1;
        visibility: visible;
    }

    .gg-modal-content {
        background: #ffffff;
        border-radius: 28px;
        width: 100%;
        max-width: 420px;
        text-align: center;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        transform: scale(0.9) translateY(20px);
        opacity: 0;
        transition: transform 0.4s var(--ease-spring), opacity 0.4s ease;
        overflow: hidden; /* For smooth image corners */
    }

    .gg-modal.show .gg-modal-content {
        transform: scale(1) translateY(0);
        opacity: 1;
    }

    /* Modal Image Section */
    .gg-modal-image-container {
        background: linear-gradient(180deg, #f0f4ff 0%, #ffffff 100%);
        padding: 30px 20px 10px;
        display: flex;
        justify-content: center;
        border-bottom: 1px solid rgba(0,0,0,0.02);
    }

    .gg-modal-image-container img {
        width: 100%;
        max-width: 220px;
        height: auto;
        object-fit: contain;
        transform: translateY(10px);
        filter: drop-shadow(0 15px 15px rgba(0,0,0,0.05));
    }

    /* Modal Text Section */
    .gg-modal-body {
        padding: 10px 32px 32px;
    }

    .gg-modal-body h3 {
        font-size: 26px;
        font-weight: 800;
        color: var(--gg-text);
        margin: 0 0 12px 0;
        letter-spacing: -0.5px;
    }

    .gg-modal-body p {
        color: var(--gg-text-muted);
        margin-bottom: 28px;
        font-size: 15px;
        line-height: 1.6;
    }

    .gg-modal-actions {
        display: flex;
        gap: 12px;
        flex-direction: column;
    }

</style>

<!-- Professional Minimal Loader -->
<div id="page-loader">
    <div class="loader-content">
        <div class="loader-spinner"></div>
        <div class="loader-brand">GadgetGo</div>
    </div>
</div>

<div class="gg-header-wrapper">
    
    <header class="gg-navbar" id="mainNavbar">
        <div class="gg-container">
            <a href="home.php" class="gg-logo">
                <?php echo $logo_html; ?>
            </a>

            <nav class="gg-nav-links">
                <a href="home.php" class="gg-nav-link <?= $current_page == 'home.php' ? 'active' : '' ?>">Home</a>
                <a href="buy_p.php" class="gg-nav-link <?= $current_page == 'buy_p.php' ? 'active' : '' ?>">Buy</a>
                <a href="sell_p.php" class="gg-nav-link <?= $current_page == 'sell_p.php' ? 'active' : '' ?>">Sell</a>
                <a href="compare.php" class="gg-nav-link <?= $current_page == 'compare.php' ? 'active' : '' ?>">Compare</a>
                <a href="about_us.php" class="gg-nav-link <?= $current_page == 'about_us.php' ? 'active' : '' ?>">About Us</a>
            </nav>

            <div class="gg-actions">
                <?php if ($user_logged_in): ?>
                    <a href="cart.php" class="gg-icon-btn" title="My Cart">
                        <i class="fa-solid fa-bag-shopping"></i>
                    </a>
                    
                    <div class="gg-dropdown" id="profileDropdown">
                        <div class="gg-icon-btn" role="button" tabindex="0">
                            <i class="fa-regular fa-user"></i>
                        </div>
                        <div class="gg-dropdown-menu">
                            <a href="profile.php" class="gg-dropdown-item <?= $current_page == 'profile.php' ? 'active' : '' ?>">
                                <i class="fa-regular fa-id-badge"></i> My Profile
                            </a>
                            <a href="edit_profile.php" class="gg-dropdown-item <?= $current_page == 'edit_profile.php' ? 'active' : '' ?>">
                                <i class="fa-regular fa-pen-to-square"></i> Edit Profile
                            </a>
                            <a href="address.php" class="gg-dropdown-item <?= $current_page == 'address.php' ? 'active' : '' ?>">
                                <i class="fa-solid fa-location-dot"></i> My Addresses
                            </a>
                            <a href="orders.php" class="gg-dropdown-item <?= $current_page == 'orders.php' ? 'active' : '' ?>">
                                <i class="fa-solid fa-box-open"></i> My Orders
                            </a>
                            <a href="sell_requests.php" class="gg-dropdown-item <?= $current_page == 'sell_requests.php' ? 'active' : '' ?>">
                                <i class="fa-solid fa-tags"></i> Sell Requests
                            </a>
                            <a href="wallet.php" class="gg-dropdown-item <?= $current_page == 'wallet.php' ? 'active' : '' ?>">
                                <i class="fa-solid fa-wallet"></i> My Wallet
                            </a>
                            <a href="change_password.php" class="gg-dropdown-item <?= $current_page == 'change_password.php' ? 'active' : '' ?>">
                                <i class="fa-solid fa-shield-halved"></i> Security
                            </a>
                            <div class="gg-dropdown-divider"></div>
                            <a href="#" onclick="openLogoutModal(); return false;" class="gg-dropdown-item danger">
                                <i class="fa-solid fa-arrow-right-from-bracket"></i> Logout
                            </a>
                        </div>
                    </div>
                    
                <?php else: ?>
                    <div class="gg-desktop-auth">
                        <a href="login.php" class="gg-btn gg-btn-outline">Login</a>
                        <a href="signup.php" class="gg-btn gg-btn-primary">Sign Up</a>
                    </div>
                <?php endif; ?>

                <div class="gg-hamburger" id="mobileMenuBtn">
                    <span class="gg-bar"></span>
                    <span class="gg-bar"></span>
                    <span class="gg-bar"></span>
                </div>
            </div>
        </div>
    </header>

    <div class="gg-mobile-overlay" id="mobileOverlay"></div>

    <div class="gg-mobile-menu" id="mobileMenu">
        
        <div class="gg-mobile-header">
            <div class="gg-logo">
                <?php echo $logo_html; ?>
            </div>
        </div>

        <div class="gg-mobile-content">
            <p class="gg-section-label">Menu</p>
            <a href="home.php" class="gg-mobile-link <?= $current_page == 'home.php' ? 'active' : '' ?>">
                <span><i class="fa-solid fa-house"></i> Home</span> <i class="fa-solid fa-chevron-right"></i>
            </a>
            <a href="buy_p.php" class="gg-mobile-link <?= $current_page == 'buy_p.php' ? 'active' : '' ?>">
                <span><i class="fa-solid fa-mobile-screen"></i> Buy Phone</span> <i class="fa-solid fa-chevron-right"></i>
            </a>
            <a href="sell_p.php" class="gg-mobile-link <?= $current_page == 'sell_p.php' ? 'active' : '' ?>">
                <span><i class="fa-solid fa-tags"></i> Sell Phone</span> <i class="fa-solid fa-chevron-right"></i>
            </a>
            <a href="compare.php" class="gg-mobile-link <?= $current_page == 'compare.php' ? 'active' : '' ?>">
                <span><i class="fa-solid fa-scale-balanced"></i> Compare</span> <i class="fa-solid fa-chevron-right"></i>
            </a>
            <a href="about_us.php" class="gg-mobile-link <?= $current_page == 'about_us.php' ? 'active' : '' ?>">
                <span><i class="fa-solid fa-circle-info"></i> About Us</span> <i class="fa-solid fa-chevron-right"></i>
            </a>
            
            <?php if ($user_logged_in): ?>
                <div style="margin: 24px 0 12px 0; border-top: 1px solid #f1f5f9;"></div>
                <p class="gg-section-label">My Account</p>
                
                <a href="cart.php" class="gg-mobile-link <?= $current_page == 'cart.php' ? 'active' : '' ?>">
                    <span><i class="fa-solid fa-bag-shopping"></i> My Cart</span> <i class="fa-solid fa-chevron-right"></i>
                </a>

                <div id="mobile-profile-section">
                    <a href="profile.php" class="gg-mobile-link <?= $current_page == 'profile.php' ? 'active' : '' ?>">
                        <span><i class="fa-regular fa-id-badge"></i> Profile Overview</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                    <a href="edit_profile.php" class="gg-mobile-link <?= $current_page == 'edit_profile.php' ? 'active' : '' ?>">
                        <span><i class="fa-regular fa-pen-to-square"></i> Edit Details</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                    <a href="address.php" class="gg-mobile-link <?= $current_page == 'address.php' ? 'active' : '' ?>">
                        <span><i class="fa-solid fa-location-dot"></i> Saved Addresses</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                    <a href="orders.php" class="gg-mobile-link <?= $current_page == 'orders.php' ? 'active' : '' ?>">
                        <span><i class="fa-solid fa-box-open"></i> Order History</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                    <a href="sell_requests.php" class="gg-mobile-link <?= $current_page == 'sell_requests.php' ? 'active' : '' ?>">
                        <span><i class="fa-solid fa-hand-holding-dollar"></i> Sell Requests</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                    <a href="wallet.php" class="gg-mobile-link <?= $current_page == 'wallet.php' ? 'active' : '' ?>">
                        <span><i class="fa-solid fa-wallet"></i> Wallet Balance</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                    <a href="change_password.php" class="gg-mobile-link <?= $current_page == 'change_password.php' ? 'active' : '' ?>">
                        <span><i class="fa-solid fa-shield-halved"></i> Security</span> <i class="fa-solid fa-chevron-right"></i>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <div class="gg-mobile-footer">
            <?php if ($user_logged_in): ?>
                <button onclick="openLogoutModal()" class="gg-btn gg-btn-outline" style="width: 100%; border-color: #ef4444; color: #ef4444; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> Logout
                </button>
            <?php else: ?>
                <div style="display: flex; gap: 12px;">
                    <a href="login.php" class="gg-btn gg-btn-outline" style="flex: 1; text-align: center;">Login</a>
                    <a href="signup.php" class="gg-btn gg-btn-primary" style="flex: 1; text-align: center;">Sign Up</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Redesigned Illustrated Logout Modal -->
    <div id="ggLogoutModal" class="gg-modal">
        <div class="gg-modal-content">
            <!-- Modal Image Header -->
            <div class="gg-modal-image-container">
                <img src="https://cdni.iconscout.com/illustration/premium/thumb/log-out-illustration-svg-download-png-6983296.png" alt="Logout Illustration">
            </div>
            
            <!-- Modal Body Content -->
            <div class="gg-modal-body">
                <h3>Logout?</h3>
                <p>
                    Are you sure you want to log out of GadgetGo? You will need to log back in to manage your orders and wallet.
                </p>
                <div class="gg-modal-actions">
                    <a href="logout.php" class="gg-btn gg-btn-danger" style="width: 100%; text-align: center; font-size: 15px; padding: 12px;">Yes, Logout</a>
                    <button onclick="closeLogoutModal()" class="gg-btn gg-btn-outline" style="width: 100%; font-size: 15px; padding: 12px;">Cancel</button>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        // Elements
        const mobileBtn = document.getElementById('mobileMenuBtn');
        const mobileMenu = document.getElementById('mobileMenu');
        const mobileOverlay = document.getElementById('mobileOverlay');
        const navbar = document.getElementById('mainNavbar');
        const profileDropdown = document.getElementById('profileDropdown');
        const modal = document.getElementById('ggLogoutModal');
        const pageLoader = document.getElementById('page-loader');

        // 1. PAGE LOADER: Hide after load, with safety fallback
        window.addEventListener('load', () => {
            if(pageLoader) pageLoader.classList.add('hidden');
        });
        
        // Safety Fallback adjusted for the new clean loader
        setTimeout(() => {
            if(pageLoader && !pageLoader.classList.contains('hidden')) {
                pageLoader.classList.add('hidden');
            }
        }, 2000); 

        // 2. Mobile Menu Toggle
        function toggleMenu() {
            mobileBtn.classList.toggle('active');
            mobileMenu.classList.toggle('open');
            mobileOverlay.classList.toggle('open');
            document.body.style.overflow = mobileMenu.classList.contains('open') ? 'hidden' : '';
        }

        if (mobileBtn) {
            mobileBtn.addEventListener('click', toggleMenu);
            mobileOverlay.addEventListener('click', toggleMenu);
        }

        // 3. Profile Dropdown Logic
        if (profileDropdown) {
            const trigger = profileDropdown.querySelector('.gg-icon-btn');
            
            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                
                // Mobile behavior: open menu and scroll to profile section
                if (window.innerWidth < 992) {
                    if(!mobileMenu.classList.contains('open')) {
                        toggleMenu();
                    }
                    const mobileProfileSection = document.getElementById('mobile-profile-section');
                    if(mobileProfileSection) {
                        setTimeout(() => {
                            mobileProfileSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }, 300); 
                    }
                } else {
                    // Desktop behavior: toggle dropdown
                    profileDropdown.classList.toggle('active');
                }
            });
        }

        // Close Dropdown on Outside Click
        window.addEventListener('click', (e) => {
            if (profileDropdown && !profileDropdown.contains(e.target)) {
                profileDropdown.classList.remove('active');
            }
        });

        // 4. Navbar Scroll Glass Effect
        window.addEventListener('scroll', () => {
            if (window.scrollY > 20) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // 5. Modal Functions
        window.openLogoutModal = function() {
            if(modal) modal.classList.add('show');
            if(mobileMenu.classList.contains('open')) toggleMenu(); 
            if(profileDropdown) profileDropdown.classList.remove('active');
        };

        window.closeLogoutModal = function() {
            if(modal) modal.classList.remove('show');
        };

        // Close Modal on Outside Click
        window.addEventListener('click', (e) => {
            if (e.target === modal) window.closeLogoutModal();
        });
    });
</script>