<?php
$pageTitle = "About GadgetGo - The Future of Tech Trading";
// Ensure your header.php includes the Session start and DB connection.
// If header.php ALREADY has <!DOCTYPE html>, <html>, and <head>, remove the top part of this file.
include 'header.php'; 
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    
    <!-- Premium Web Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        /* --- 1. CORE VARIABLES & RESET --- */
        :root {
            --primary: #4F46E5;       /* Indigo 600 */
            --primary-hover: #4338CA; /* Indigo 700 */
            --secondary: #0F172A;     /* Slate 900 */
            --accent: #10B981;        /* Emerald 500 */
            --text-main: #334155;     /* Slate 700 */
            --text-light: #64748B;    /* Slate 500 */
            --bg-base: #FAFAFA;       /* Very light gray */
            --bg-surface: #FFFFFF;    /* White */
            --border-light: #E2E8F0;  /* Slate 200 */
            --radius-md: 16px;
            --radius-lg: 24px;
            --radius-pill: 999px;
            --shadow-sm: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            --shadow-md: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
            --shadow-lg: 0 25px 50px -12px rgba(0, 0, 0, 0.08);
            --transition-smooth: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            color: var(--text-main);
            background-color: var(--bg-base);
            line-height: 1.6;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        h1, h2, h3, h4 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--secondary);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.02em;
        }

        a { text-decoration: none; transition: var(--transition-smooth); }
        img { max-width: 100%; height: auto; display: block; }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 24px;
        }

        /* Gradient Text Utility */
        .text-gradient {
            background: linear-gradient(135deg, var(--primary), #8B5CF6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .section-header {
            text-align: center;
            max-width: 700px;
            margin: 0 auto 60px;
        }

        .section-header h2 { font-size: 2.5rem; margin-bottom: 16px; }
        .section-header p { font-size: 1.125rem; color: var(--text-light); }

        /* --- 2. ADVANCED ANIMATIONS (Scroll Reveals) --- */
        .reveal {
            opacity: 0;
            transform: translateY(40px);
            transition: opacity 0.8s cubic-bezier(0.5, 0, 0, 1), transform 0.8s cubic-bezier(0.5, 0, 0, 1);
        }
        .reveal.active { opacity: 1; transform: translateY(0); }
        
        .reveal-left { transform: translateX(-40px); }
        .reveal-right { transform: translateX(40px); }
        .reveal-scale { transform: scale(0.95); }

        .delay-100 { transition-delay: 100ms; }
        .delay-200 { transition-delay: 200ms; }
        .delay-300 { transition-delay: 300ms; }
        .delay-400 { transition-delay: 400ms; }

        @keyframes float {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
            100% { transform: translateY(0px); }
        }

        @keyframes pulse-glow {
            0% { opacity: 0.3; transform: scale(1) translate(-50%, -50%); }
            50% { opacity: 0.6; transform: scale(1.05) translate(-50%, -50%); }
            100% { opacity: 0.3; transform: scale(1) translate(-50%, -50%); }
        }

        /* --- 3. IMMERSIVE HERO SECTION --- */
        .hero {
            position: relative;
            padding: 160px 0 120px;
            text-align: center;
            overflow: hidden;
            background: var(--bg-surface);
        }

        /* Background animated blobs */
        .hero::before {
            content: '';
            position: absolute;
            top: 0%;
            left: 50%;
            width: 1000px;
            height: 1000px;
            background: radial-gradient(circle, rgba(79,70,229,0.08) 0%, rgba(139,92,246,0.05) 30%, transparent 70%);
            transform: translate(-50%, -30%);
            animation: pulse-glow 8s infinite ease-in-out;
            z-index: 0;
            pointer-events: none;
        }

        .hero-content { position: relative; z-index: 1; }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(79, 70, 229, 0.1);
            color: var(--primary);
            padding: 8px 20px;
            border-radius: var(--radius-pill);
            font-size: 0.875rem;
            font-weight: 600;
            margin-bottom: 24px;
            border: 1px solid rgba(79, 70, 229, 0.2);
            backdrop-filter: blur(10px);
        }

        .hero h1 {
            font-size: clamp(3rem, 5vw, 4.5rem);
            margin-bottom: 24px;
            max-width: 900px;
            margin-inline: auto;
        }

        .hero p {
            font-size: 1.25rem;
            color: var(--text-light);
            max-width: 650px;
            margin: 0 auto 40px;
        }

        /* --- 4. GLASSMORPHISM STATS BAR --- */
        .stats-wrapper {
            position: relative;
            z-index: 10;
            margin-top: -60px;
        }

        .stats-bar {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            border-radius: var(--radius-lg);
            padding: 40px;
            box-shadow: var(--shadow-lg);
            gap: 24px;
        }

        .stat-item {
            text-align: center;
            position: relative;
        }
        
        .stat-item:not(:last-child)::after {
            content: '';
            position: absolute;
            right: -12px;
            top: 20%;
            height: 60%;
            width: 1px;
            background: var(--border-light);
        }

        .stat-item h3 {
            font-size: 2.5rem;
            color: var(--secondary);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stat-item p {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--text-light);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* --- 5. STORY & VISION SECTION (Image Collage) --- */
        .story-section { padding: 140px 0 100px; background: var(--bg-base); }
        
        .split-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 80px;
            align-items: center;
        }

        .image-collage {
            position: relative;
            height: 550px;
            width: 100%;
        }

        .collage-img-1 {
            position: absolute;
            top: 0;
            left: 0;
            width: 75%;
            height: 400px;
            object-fit: cover;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-md);
            z-index: 1;
            animation: float 7s ease-in-out infinite;
        }

        .collage-img-2 {
            position: absolute;
            bottom: 0;
            right: 0;
            width: 60%;
            height: 350px;
            object-fit: cover;
            border-radius: var(--radius-lg);
            border: 10px solid var(--bg-base);
            box-shadow: var(--shadow-lg);
            z-index: 2;
            animation: float 8s ease-in-out infinite reverse;
        }

        .story-content h2 { font-size: 2.75rem; margin-bottom: 24px; }
        .story-content p { font-size: 1.125rem; color: var(--text-light); margin-bottom: 24px; }

        .feature-list { list-style: none; margin-top: 32px; }
        .feature-list li { display: flex; align-items: flex-start; gap: 16px; margin-bottom: 24px; }
        
        .feature-icon {
            width: 54px; height: 54px;
            border-radius: 14px;
            background: white;
            color: var(--primary);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem; flex-shrink: 0;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }
        
        .feature-text h4 { font-size: 1.25rem; margin-bottom: 6px; }
        .feature-text p { font-size: 1rem; color: var(--text-light); margin-bottom: 0; }

        /* --- 6. HOW IT WORKS (Process Steps) --- */
        .process-section { padding: 100px 0; background: var(--bg-surface); }
        
        .process-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 40px;
            position: relative;
        }

        /* Connecting line for desktop */
        .process-grid::before {
            content: '';
            position: absolute;
            top: 40px;
            left: 15%;
            right: 15%;
            height: 2px;
            background: dashed 2px var(--border-light);
            z-index: 0;
        }

        .process-card {
            text-align: center;
            position: relative;
            z-index: 1;
            background: var(--bg-surface);
            padding: 20px;
        }

        .step-icon-wrapper {
            width: 80px; height: 80px;
            margin: 0 auto 24px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 2rem;
            box-shadow: 0 0 0 10px rgba(79,70,229,0.1);
            position: relative;
            transition: var(--transition-smooth);
        }

        .process-card:hover .step-icon-wrapper {
            transform: scale(1.1);
            box-shadow: 0 0 0 15px rgba(79,70,229,0.15);
        }

        .process-card h3 { font-size: 1.5rem; margin-bottom: 12px; }
        .process-card p { color: var(--text-light); }

        /* --- 7. BENTO GRID VALUES SECTION --- */
        .values-section { padding: 120px 0; background: var(--bg-base); }

        .bento-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            grid-template-rows: repeat(2, minmax(250px, auto));
            gap: 24px;
        }

        .bento-card {
            background: var(--bg-surface);
            border-radius: var(--radius-lg);
            padding: 40px;
            border: 1px solid var(--border-light);
            transition: var(--transition-smooth);
            position: relative;
            overflow: hidden;
            display: flex; flex-direction: column;
        }

        .bento-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-md);
            border-color: #C7D2FE;
        }

        .bento-card.large { grid-column: span 2; }
        
        .bento-card::after {
            content: ''; position: absolute; top: 0; right: 0;
            width: 200px; height: 200px;
            background: radial-gradient(circle, rgba(79,70,229,0.04) 0%, transparent 70%);
            border-radius: 50%;
            transform: translate(30%, -30%);
            transition: var(--transition-smooth);
        }
        .bento-card:hover::after { transform: translate(10%, -10%) scale(1.2); }

        .bento-icon {
            width: 60px; height: 60px;
            background: #EEF2FF; color: var(--primary);
            border-radius: var(--radius-md);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem; margin-bottom: 24px;
        }

        .bento-card h3 { font-size: 1.5rem; margin-bottom: 12px; z-index: 1; }
        .bento-card p { color: var(--text-light); z-index: 1; margin-bottom: 0; }

        /* --- 8. OUR JOURNEY (Timeline) --- */
        .timeline-section { padding: 120px 0; background: var(--secondary); color: white; }
        .timeline-section .section-header h2, .timeline-section .section-header p { color: white; }
        .timeline-section .section-header p { opacity: 0.8; }

        .timeline {
            position: relative;
            max-width: 900px;
            margin: 0 auto;
            padding: 40px 0;
        }

        /* Center Line */
        .timeline::after {
            content: '';
            position: absolute;
            width: 2px;
            background: rgba(255,255,255,0.1);
            top: 0; bottom: 0; left: 50%;
            margin-left: -1px;
        }

        .timeline-item {
            padding: 10px 50px;
            position: relative;
            width: 50%;
            margin-bottom: 40px;
        }

        .timeline-item.left { left: 0; text-align: right; }
        .timeline-item.right { left: 50%; text-align: left; }

        /* The Dots */
        .timeline-item::after {
            content: ''; position: absolute;
            width: 24px; height: 24px;
            right: -12px; top: 15px;
            background: var(--secondary);
            border: 4px solid var(--accent);
            border-radius: 50%; z-index: 1;
        }
        .timeline-item.right::after { left: -12px; right: auto; }

        .timeline-content {
            background: rgba(255,255,255,0.05);
            padding: 30px;
            border-radius: var(--radius-md);
            border: 1px solid rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            transition: var(--transition-smooth);
        }

        .timeline-content:hover { transform: translateY(-5px); background: rgba(255,255,255,0.08); }

        .timeline-year { font-size: 1.25rem; font-weight: 800; color: var(--accent); margin-bottom: 8px; }
        .timeline-content h3 { color: white; font-size: 1.5rem; margin-bottom: 10px; }
        .timeline-content p { color: #94A3B8; margin: 0; font-size: 0.95rem; }

        /* --- 9. TESTIMONIALS --- */
        .testimonials-section { padding: 120px 0; background: var(--bg-surface); }

        .testimonial-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
        }

        .testimonial-card {
            background: var(--bg-base);
            padding: 40px 30px;
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-light);
            position: relative;
        }

        .quote-icon {
            position: absolute; top: 30px; right: 30px;
            font-size: 3rem; color: #EEF2FF; z-index: 0;
        }

        .stars { color: #F59E0B; font-size: 1rem; margin-bottom: 16px; position: relative; z-index: 1; }
        .testimonial-text { font-size: 1.05rem; color: var(--text-main); font-style: italic; margin-bottom: 24px; position: relative; z-index: 1; }
        
        .user-info { display: flex; align-items: center; gap: 16px; position: relative; z-index: 1; }
        .user-info img { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; }
        .user-details h4 { font-size: 1.1rem; margin-bottom: 2px; }
        .user-details p { font-size: 0.85rem; color: var(--text-light); margin: 0; }

        /* --- 10. MODERN TEAM SECTION --- */
        .team-section { padding: 100px 0 140px; background: var(--bg-base); }

        .team-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 32px;
            margin-top: 60px;
        }

        .team-card {
            background: var(--bg-surface);
            border-radius: var(--radius-lg);
            padding: 40px 32px;
            text-align: center;
            border: 1px solid var(--border-light);
            transition: var(--transition-smooth);
        }

        .team-card:hover { box-shadow: var(--shadow-md); transform: translateY(-8px); }

        .team-img-wrapper {
            width: 180px; height: 180px;
            margin: 0 auto 24px;
            border-radius: 50%;
            padding: 6px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            position: relative;
        }

        .team-card img {
            width: 100%; height: 100%;
            object-fit: cover; border-radius: 50%;
            border: 4px solid var(--bg-surface);
            transition: var(--transition-smooth);
        }

        .team-card h3 { font-size: 1.5rem; margin-bottom: 4px; }
        .role { color: var(--primary); font-size: 0.95rem; font-weight: 600; display: block; margin-bottom: 20px; }

        .social-links { display: flex; justify-content: center; gap: 12px; }
        .social-links a {
            width: 40px; height: 40px; border-radius: 50%;
            background: var(--bg-base); color: var(--text-light);
            display: flex; align-items: center; justify-content: center;
            border: 1px solid var(--border-light);
        }
        .social-links a:hover { background: var(--primary); color: white; border-color: var(--primary); transform: translateY(-3px); }

        /* --- 11. PREMIUM CTA SECTION --- */
        .cta-section { padding-bottom: 120px; background: var(--bg-base); }
        
        .cta-container {
            border-radius: 32px;
            padding: 100px 40px;
            text-align: center;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            background: linear-gradient(rgba(15, 23, 42, 0.9), rgba(15, 23, 42, 0.95)), url('https://images.unsplash.com/photo-1550745165-9bc0b252726f?ixlib=rb-4.0.3&auto=format&fit=crop&w=1200&q=80') center/cover;
        }

        .cta-content { position: relative; z-index: 1; max-width: 650px; margin: 0 auto; }
        .cta-content h2 { color: white; font-size: 3.5rem; margin-bottom: 20px; }
        .cta-content p { color: #CBD5E1; font-size: 1.25rem; margin-bottom: 40px; }

        .btn-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 12px;
            background: var(--primary); color: white;
            padding: 18px 48px; font-size: 1.125rem; font-weight: 600;
            border-radius: var(--radius-pill); border: none;
            cursor: pointer; transition: var(--transition-smooth);
            box-shadow: 0 10px 20px -10px var(--primary);
        }
        .btn-primary:hover { background: var(--primary-hover); transform: translateY(-3px); box-shadow: 0 15px 25px -10px var(--primary); }
        .btn-primary i { transition: transform 0.3s; }
        .btn-primary:hover i { transform: translateX(5px); }

        /* --- 12. RESPONSIVE DESIGN --- */
        @media (max-width: 1024px) {
            .hero h1 { font-size: 3.5rem; }
            .split-grid { gap: 40px; }
            .image-collage { height: 450px; }
            .collage-img-1 { height: 350px; }
            .collage-img-2 { height: 250px; }
            .bento-grid, .testimonial-grid, .team-grid { grid-template-columns: repeat(2, 1fr); }
            .bento-card.large { grid-column: span 1; }
        }

        @media (max-width: 768px) {
            .hero { padding: 140px 0 100px; }
            .hero h1 { font-size: 2.5rem; }
            .stats-bar { grid-template-columns: repeat(2, 1fr); gap: 32px 16px; padding: 32px 20px; }
            .stat-item:not(:last-child)::after { display: none; }
            
            .split-grid { grid-template-columns: 1fr; }
            .image-collage { order: -1; margin-bottom: 40px; height: 400px; }
            
            .process-grid::before { display: none; }
            .process-grid { grid-template-columns: 1fr; gap: 30px; }
            
            .bento-grid, .testimonial-grid, .team-grid { grid-template-columns: 1fr; }
            
            /* Timeline Mobile Fix */
            .timeline::after { left: 31px; }
            .timeline-item { width: 100%; padding-left: 80px; padding-right: 0; text-align: left !important; }
            .timeline-item.right { left: 0; }
            .timeline-item.left::after, .timeline-item.right::after { left: 19px; }
            
            .cta-container { padding: 60px 24px; border-radius: 24px; }
            .cta-content h2 { font-size: 2.25rem; }
        }
    </style>
</head>
<body>

    <!-- HERO SECTION -->
    <header class="hero">
        <div class="container hero-content">
            <div class="reveal">
                <div class="badge">
                    <i class="fas fa-sparkles"></i> The Premier Tech Marketplace
                </div>
            </div>
            <h1 class="reveal delay-100">
                Redefining the Way You <br> <span class="text-gradient">Buy & Sell Tech.</span>
            </h1>
            <p class="reveal delay-200">
                GadgetGo bridges the gap between quality, affordability, and absolute trust. Upgrade your lifestyle with certified pre-owned devices at unbeatable prices.
            </p>
        </div>
    </header>

    <!-- STATS SECTION -->
    <div class="container stats-wrapper reveal reveal-scale delay-300">
        <div class="stats-bar">
            <div class="stat-item">
                <h3><span class="counter" data-target="50">0</span>k+</h3>
                <p>Active Users</p>
            </div>
            <div class="stat-item">
                <h3><span class="counter" data-target="25">0</span>k+</h3>
                <p>Devices Traded</p>
            </div>
            <div class="stat-item">
                <h3>$<span class="counter" data-target="2">0</span>M+</h3>
                <p>Paid to Sellers</p>
            </div>
            <div class="stat-item">
                <h3>4.9<i class="fas fa-star" style="font-size: 1.5rem; color: #F59E0B; margin-left: 8px;"></i></h3>
                <p>Trust Score</p>
            </div>
        </div>
    </div>

    <!-- STORY & MISSION SECTION -->
    <section class="story-section">
        <div class="container">
            <div class="split-grid">
                <div class="story-content reveal reveal-left">
                    <h2>Driven by Innovation, <br>Built on <span class="text-gradient">Trust.</span></h2>
                    <p>The secondary tech market has always been a gamble. We built GadgetGo to eliminate the risk of buying used tech and the hassle of selling it. Our platform creates a transparent, seamless ecosystem for everyone.</p>
                    <p>Our mission is simple: to make premium technology accessible to everyone while extending device lifecycles to protect our planet. Every device has a story, and we make sure it continues.</p>
                    
                    <ul class="feature-list">
                        <li class="reveal delay-100">
                            <div class="feature-icon"><i class="fas fa-microchip"></i></div>
                            <div class="feature-text">
                                <h4>Rigorous 40-Point Inspection</h4>
                                <p>Every single gadget is physically and software-tested by our certified technicians before being listed.</p>
                            </div>
                        </li>
                        <li class="reveal delay-200">
                            <div class="feature-icon"><i class="fas fa-brain"></i></div>
                            <div class="feature-text">
                                <h4>AI-Powered Valuation Engine</h4>
                                <p>Our proprietary algorithm analyzes thousands of real-time market data points to guarantee fair pricing.</p>
                            </div>
                        </li>
                    </ul>
                </div>
                
                <div class="image-collage reveal reveal-right delay-200">
                    <img src="https://images.unsplash.com/photo-1522071820081-009f0129c71c?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="GadgetGo Team Collaborating" class="collage-img-1">
                    <img src="https://static.vecteezy.com/system/resources/thumbnails/074/046/631/small/a-worker-in-a-factory-working-on-a-machine-photo.jpg" alt="Smartphone Inspection Process" class="collage-img-2">
                </div>
            </div>
        </div>
    </section>

    <!-- HOW IT WORKS SECTION -->
    <section class="process-section">
        <div class="container">
            <div class="section-header reveal">
                <h2>How GadgetGo Works</h2>
                <p>Whether you're upgrading your setup or cashing in on old tech, we make it effortless.</p>
            </div>

            <div class="process-grid">
                <div class="process-card reveal delay-100">
                    <div class="step-icon-wrapper"><i class="fas fa-search-dollar"></i></div>
                    <h3>1. Get an Instant Quote</h3>
                    <p>Search for your device, answer a few simple questions about its condition, and receive an instant, highly competitive market offer.</p>
                </div>
                <div class="process-card reveal delay-200">
                    <div class="step-icon-wrapper"><i class="fas fa-box-open"></i></div>
                    <h3>2. Ship It For Free</h3>
                    <p>Accept the offer and we'll provide a prepaid shipping label. Pack your device securely and drop it off at any local carrier location.</p>
                </div>
                <div class="process-card reveal delay-300">
                    <div class="step-icon-wrapper"><i class="fas fa-wallet"></i></div>
                    <h3>3. Get Paid Fast</h3>
                    <p>Once we receive and inspect the item to verify its condition, your payment is released instantly via Direct Deposit or PayPal.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- CORE VALUES (BENTO GRID) -->
    <section class="values-section">
        <div class="container">
            <div class="section-header reveal">
                <h2>Our Core Values</h2>
                <p>The foundational principles that guide every feature we build and every transaction we process.</p>
            </div>

            <div class="bento-grid">
                <div class="bento-card large reveal">
                    <div class="bento-icon"><i class="fas fa-shield-check"></i></div>
                    <h3>Bank-Grade Security & Safety</h3>
                    <p>Your data and money are our top priorities. Every transaction uses end-to-end 256-bit encryption. Funds are held securely in escrow until devices are delivered and verified, ensuring 100% fraud protection for both buyers and sellers.</p>
                </div>
                
                <div class="bento-card reveal delay-100">
                    <div class="bento-icon"><i class="fas fa-bolt"></i></div>
                    <h3>Lightning Fast Processing</h3>
                    <p>Time is money. List your device in under 2 minutes, and experience same-day payouts the moment your device passes verification.</p>
                </div>
                
                <div class="bento-card reveal delay-200">
                    <div class="bento-icon"><i class="fas fa-headset"></i></div>
                    <h3>Human-First Support</h3>
                    <p>No endless bot loops. Get 24/7 priority support from real, US-based tech experts who actually understand your devices.</p>
                </div>
                
                <div class="bento-card large reveal delay-300">
                    <div class="bento-icon"><i class="fas fa-leaf"></i></div>
                    <h3>Driving a Sustainable Future</h3>
                    <p>E-waste is the fastest-growing waste stream globally. By choosing GadgetGo, you are actively extending device lifecycles, reducing carbon footprints, preventing toxic materials from entering landfills, and contributing to a circular economy.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- OUR JOURNEY (TIMELINE) -->
    <section class="timeline-section">
        <div class="container">
            <div class="section-header reveal">
                <h2>Our Journey So Far</h2>
                <p>From a small dorm-room idea to the most trusted tech marketplace.</p>
            </div>

            <div class="timeline">
                <div class="timeline-item left reveal">
                    <div class="timeline-content">
                        <div class="timeline-year">2022</div>
                        <h3>The Lightbulb Moment</h3>
                        <p>Frustrated by scams on local marketplaces, our founders envisioned a secure platform for trading electronics without the stress.</p>
                    </div>
                </div>
                <div class="timeline-item right reveal">
                    <div class="timeline-content">
                        <div class="timeline-year">2023</div>
                        <h3>Platform Launch</h3>
                        <p>GadgetGo officially went live, focusing initially on smartphones. We hit our first 5,000 active users within three months.</p>
                    </div>
                </div>
                <div class="timeline-item left reveal">
                    <div class="timeline-content">
                        <div class="timeline-year">2024</div>
                        <h3>Introducing AI Pricing</h3>
                        <p>We revolutionized how gadgets are priced by introducing our proprietary AI engine, ensuring fair market value instantly.</p>
                    </div>
                </div>
                <div class="timeline-item right reveal">
                    <div class="timeline-content">
                        <div class="timeline-year">2025 & Beyond</div>
                        <h3>Expanding Horizons</h3>
                        <p>Now supporting laptops, wearables, and consoles. We are aggressively expanding our logistics network to offer next-day delivery nationwide.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- TESTIMONIALS SECTION -->
    <section class="testimonials-section">
        <div class="container">
            <div class="section-header reveal">
                <h2>Loved by Thousands</h2>
                <p>Don't just take our word for it. Here is what our community has to say.</p>
            </div>

            <div class="testimonial-grid">
                <div class="testimonial-card reveal delay-100">
                    <i class="fas fa-quote-right quote-icon"></i>
                    <div class="stars">★★★★★</div>
                    <p class="testimonial-text">"Sold my old iPhone 13 Pro here. I got a quote instantly, shipped it for free, and the money was in my bank account 2 days later. Absolutely flawless experience."</p>
                    <div class="user-info">
                        <img src="https://images.unsplash.com/photo-1494790108377-be9c29b29330?ixlib=rb-4.0.3&auto=format&fit=crop&w=150&q=80" alt="Sarah J.">
                        <div class="user-details">
                            <h4>Sarah Jenkins</h4>
                            <p>Verified Seller</p>
                        </div>
                    </div>
                </div>
                <div class="testimonial-card reveal delay-200">
                    <i class="fas fa-quote-right quote-icon"></i>
                    <div class="stars">★★★★★</div>
                    <p class="testimonial-text">"I was skeptical about buying a used MacBook online, but the 'Excellent' condition laptop I received from GadgetGo looked literally brand new. Saved $400!"</p>
                    <div class="user-info">
                        <img src="https://images.unsplash.com/photo-1599566150163-29194dcaad36?ixlib=rb-4.0.3&auto=format&fit=crop&w=150&q=80" alt="Michael T.">
                        <div class="user-details">
                            <h4>Michael Torres</h4>
                            <p>Verified Buyer</p>
                        </div>
                    </div>
                </div>
                <div class="testimonial-card reveal delay-300">
                    <i class="fas fa-quote-right quote-icon"></i>
                    <div class="stars">★★★★★</div>
                    <p class="testimonial-text">"As someone who upgrades their phone every year, GadgetGo is a lifesaver. Their trade-in values consistently beat the big carriers and Apple themselves."</p>
                    <div class="user-info">
                        <img src="https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?ixlib=rb-4.0.3&auto=format&fit=crop&w=150&q=80" alt="David L.">
                        <div class="user-details">
                            <h4>David Lin</h4>
                            <p>Tech Enthusiast</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- TEAM SECTION -->
    <section class="team-section">
        <div class="container">
            <div class="section-header reveal">
                <h2>Meet The Leadership Team</h2>
                <p>Passionate engineers, designers, and innovators building a better marketplace.</p>
            </div>

            <div class="team-grid">
                <!-- Member 1 -->
                <div class="team-card reveal delay-100">
                    <div class="team-img-wrapper">
                        <img src="poojan1.jpeg" onerror="this.src='https://ui-avatars.com/api/?name=Poojan+Patel&background=4F46E5&color=fff&size=250&font-size=0.33'" alt="Poojan Patel">
                    </div>
                    <h3>Poojan Patel</h3>
                    <span class="role">Founder & CEO</span>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                    </div>
                </div>

                <!-- Member 2 -->
                <div class="team-card reveal delay-200">
                    <div class="team-img-wrapper">
                        <img src="dev.jpg" onerror="this.src='https://ui-avatars.com/api/?name=Dev+Rabari&background=10B981&color=fff&size=250&font-size=0.33'" alt="Dev Rabari">
                    </div>
                    <h3>Dev Rabari</h3>
                    <span class="role">Chief Technology Officer</span>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fab fa-github"></i></a>
                    </div>
                </div>

                <!-- Member 3 -->
                <div class="team-card reveal delay-300">
                    <div class="team-img-wrapper">
                        <img src="harsh.jpg" onerror="this.src='https://ui-avatars.com/api/?name=Harsh+Parekh&background=8B5CF6&color=fff&size=250&font-size=0.33'" alt="Harsh Parekh">
                    </div>
                    <h3>Harsh Parekh</h3>
                    <span class="role">Head of Customer Operations</span>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fas fa-envelope"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA SECTION -->
    <section class="cta-section">
        <div class="container reveal">
            <div class="cta-container">
                <div class="cta-content">
                    <h2>Ready to Upgrade Your Tech?</h2>
                    <p>Join over 50,000 users who are buying and selling smarter, faster, and safer on GadgetGo today.</p>
                    <a href="buy_p.php" class="btn-primary">
                        Explore Marketplace <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <?php include 'footer.php'; ?>

    <!-- JS FOR ANIMATIONS AND COUNTERS -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            
            // 1. Scroll Reveal Animation
            const revealElements = document.querySelectorAll('.reveal');
            const revealOptions = {
                threshold: 0.15,
                rootMargin: "0px 0px -50px 0px"
            };

            const revealOnScroll = new IntersectionObserver(function(entries, observer) {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('active');
                    }
                });
            }, revealOptions);

            revealElements.forEach(el => revealOnScroll.observe(el));


            // 2. Animated Number Counters
            const counters = document.querySelectorAll('.counter');
            let hasCounted = false; 

            const counterObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting && !hasCounted) {
                        hasCounted = true; 
                        
                        counters.forEach(counter => {
                            const target = +counter.getAttribute('data-target');
                            const duration = 2000; 
                            const increment = target / (duration / 16); 
                            let current = 0;
                            
                            const updateCounter = () => {
                                current += increment;
                                if (current < target) {
                                    counter.innerText = Math.ceil(current);
                                    requestAnimationFrame(updateCounter);
                                } else {
                                    counter.innerText = target;
                                }
                            };
                            updateCounter();
                        });
                        observer.disconnect();
                    }
                });
            }, { threshold: 0.5 });

            const statsContainer = document.querySelector('.stats-bar');
            if(statsContainer) counterObserver.observe(statsContainer);
        });
    </script>
</body>
</html>