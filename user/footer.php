<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GadgetGo - Professional Light Footer</title>
  
  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

  <style>
    /* Global Reset & Variables - Light Theme */
    :root {
      --bg-main: #ffffff;
      --bg-secondary: #f8fafc; /* Very light slate for contrast sections */
      --text-main: #0f172a;    /* Dark slate for headings */
      --text-muted: #475569;   /* Medium slate for paragraphs/links */
      --accent-primary: #2563eb; /* Blue */
      --accent-hover: #1d4ed8;   /* Darker Blue */
      --border-color: #e2e8f0;   /* Light gray borders */
      --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Inter', sans-serif;
      background: #f1f5f9; /* Slightly darker than footer to show distinction */
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      color: var(--text-main);
    }

    /* Spacer to push footer to bottom in this demo */
    .content-placeholder {
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 50px;
      text-align: center;
      color: var(--text-muted);
    }

    a {
      text-decoration: none;
      color: inherit;
    }

    ul {
      list-style: none;
    }

    /* =========================================
       Professional Light Footer Styles
       ========================================= */
    .site-footer {
      background-color: var(--bg-main);
      color: var(--text-main);
      position: relative;
      border-top: 1px solid var(--border-color);
      box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.02);
    }

    .footer-container {
      max-width: 1400px;
      margin: 0 auto;
      padding: 0 32px;
      position: relative;
    }

    /* --- Newsletter Section --- */
    .footer-newsletter-wrapper {
      background-color: var(--bg-secondary);
      border-bottom: 1px solid var(--border-color);
    }

    .footer-newsletter {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 40px 0;
      flex-wrap: wrap;
      gap: 30px;
    }

    .newsletter-text h3 {
      font-size: 24px;
      font-weight: 700;
      margin-bottom: 6px;
      color: var(--text-main);
    }

    .newsletter-text p {
      color: var(--text-muted);
      font-size: 15px;
    }

    .newsletter-form {
      display: flex;
      width: 100%;
      max-width: 550px;
      background: #ffffff;
      border: 1px solid var(--border-color);
      border-radius: 6px;
      overflow: hidden;
      transition: var(--transition);
      box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    }

    .newsletter-form:focus-within {
      border-color: var(--accent-primary);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }

    .newsletter-form input {
      flex: 1;
      border: none;
      padding: 14px 20px;
      color: var(--text-main);
      font-size: 15px;
      outline: none;
      font-family: inherit;
    }

    .newsletter-form input::placeholder {
      color: #94a3b8;
    }

    .newsletter-form button {
      background: var(--accent-primary);
      color: white;
      border: none;
      padding: 0 32px;
      font-weight: 600;
      cursor: pointer;
      transition: var(--transition);
      font-family: inherit;
      font-size: 15px;
    }

    .newsletter-form button:hover {
      background: var(--accent-hover);
    }

    /* --- Main Footer Links Grid --- */
    .footer-main {
      display: grid;
      grid-template-columns: 2.5fr 1fr 1fr 1fr 1.5fr;
      gap: 40px;
      padding: 60px 0;
    }

    /* Brand Section */
    .footer-brand .logo {
      font-size: 24px;
      font-weight: 800;
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 20px;
      color: var(--text-main);
      letter-spacing: -0.5px;
    }

    .footer-brand .logo i {
      color: var(--accent-primary);
      font-size: 28px;
    }

    .footer-brand p {
      color: var(--text-muted);
      line-height: 1.7;
      margin-bottom: 25px;
      font-size: 14px;
      max-width: 380px;
    }

    .app-downloads {
      display: flex;
      gap: 12px;
    }

    .app-btn {
      display: flex;
      align-items: center;
      gap: 8px;
      background: #111827; /* Dark buttons stand out on light bg */
      color: white;
      padding: 8px 14px;
      border-radius: 6px;
      transition: var(--transition);
      border: 1px solid transparent;
    }

    .app-btn:hover {
      background: #1f2937;
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }

    .app-btn i {
      font-size: 24px;
    }

    .app-btn .btn-text {
      display: flex;
      flex-direction: column;
    }

    .app-btn .btn-text span:first-child {
      font-size: 10px;
      color: #9ca3af;
      line-height: 1;
      margin-bottom: 2px;
    }

    .app-btn .btn-text span:last-child {
      font-size: 13px;
      font-weight: 600;
      line-height: 1;
    }

    /* Link Columns */
    .footer-col h4 {
      font-size: 16px;
      font-weight: 700;
      margin-bottom: 20px;
      color: var(--text-main);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .footer-col ul li {
      margin-bottom: 12px;
    }

    .footer-col ul li a {
      color: var(--text-muted);
      font-size: 14px;
      transition: var(--transition);
      display: inline-block;
    }

    .footer-col ul li a:hover {
      color: var(--accent-primary);
      transform: translateX(3px);
    }

    /* Contact Info styling */
    .contact-info li {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      margin-bottom: 16px;
      color: var(--text-muted);
      line-height: 1.5;
      font-size: 14px;
    }

    .contact-info li i {
      color: var(--accent-primary);
      font-size: 16px;
      margin-top: 3px;
    }

    /* Social Icons */
    .social-icons {
      display: flex;
      gap: 10px;
      margin-top: 25px;
    }

    .social-icons a {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 36px;
      height: 36px;
      background: var(--bg-secondary);
      border: 1px solid var(--border-color);
      border-radius: 50%;
      color: var(--text-muted);
      transition: var(--transition);
    }

    .social-icons a:hover {
      background: var(--accent-primary);
      border-color: var(--accent-primary);
      color: white;
      transform: translateY(-3px);
      box-shadow: 0 4px 10px rgba(37, 99, 235, 0.2);
    }

    /* --- Footer Bottom --- */
    .footer-bottom {
      background-color: var(--bg-main);
      padding: 24px 0;
      border-top: 1px solid var(--border-color);
    }

    .footer-bottom-content {
      max-width: 1400px;
      margin: 0 auto;
      padding: 0 32px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 20px;
    }

    .copyright {
      color: var(--text-muted);
      font-size: 14px;
    }

    .bottom-center-links {
      display: flex;
      gap: 24px;
      flex-wrap: wrap;
      justify-content: center;
    }

    .bottom-center-links a {
      color: var(--text-muted);
      font-size: 14px;
      transition: var(--transition);
    }

    .bottom-center-links a:hover {
      color: var(--accent-primary);
    }

    .bottom-right-utils {
      display: flex;
      align-items: center;
      gap: 24px;
    }

    /* Language/Region Selector */
    .region-selector {
      display: flex;
      align-items: center;
      gap: 6px;
      color: var(--text-muted);
      font-size: 14px;
      cursor: pointer;
      padding: 6px 12px;
      border: 1px solid var(--border-color);
      border-radius: 4px;
      transition: var(--transition);
    }

    .region-selector:hover {
      border-color: var(--text-muted);
      color: var(--text-main);
    }

    .payment-methods {
      display: flex;
      gap: 12px;
      font-size: 24px;
      color: #94a3b8; /* Lighter gray for payment icons to make them subtle */
    }

    /* =========================================
       Responsive Design
       ========================================= */
    @media (max-width: 1200px) {
      .footer-main {
        grid-template-columns: 2fr 1fr 1fr 1fr;
      }
      .footer-main > .footer-col:last-child {
        grid-column: 1 / -1;
        margin-top: 20px;
        padding-top: 40px;
        border-top: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
      }
      .footer-main > .footer-col:last-child ul.contact-info {
        display: flex;
        gap: 30px;
      }
      .footer-main > .footer-col:last-child .social-icons {
        margin-top: 0;
      }
    }

    @media (max-width: 992px) {
      .footer-newsletter {
        flex-direction: column;
        text-align: center;
      }
      .newsletter-text h3 {
        font-size: 22px;
      }
      .footer-main {
        grid-template-columns: 1fr 1fr;
        gap: 40px;
      }
      .footer-brand {
        grid-column: 1 / -1;
      }
      .footer-main > .footer-col:last-child {
        flex-direction: column;
      }
      .footer-main > .footer-col:last-child ul.contact-info {
        flex-direction: column;
        gap: 0;
      }
      .footer-bottom-content {
        flex-direction: column;
        text-align: center;
      }
    }

    @media (max-width: 576px) {
      .footer-container {
        padding: 0 20px;
      }
      .app-downloads {
        flex-direction: column;
        align-items: flex-start;
      }
      .app-btn {
        width: 100%;
        justify-content: center;
      }
      .newsletter-form {
        flex-direction: column;
        border: none;
        box-shadow: none;
        gap: 10px;
        background: transparent;
      }
      .newsletter-form input {
        border: 1px solid var(--border-color);
        border-radius: 6px;
        width: 100%;
      }
      .newsletter-form button {
        border-radius: 6px;
        width: 100%;
        padding: 14px;
      }
      .footer-main {
        grid-template-columns: 1fr;
        padding: 40px 0;
      }
      .bottom-center-links {
        flex-direction: column;
        gap: 12px;
      }
      .bottom-right-utils {
        flex-direction: column;
      }
    }
  </style>
</head>
<body>

  <!-- Page content placeholder -->
  

  <!-- Professional Light Footer -->
  <footer class="site-footer">
    
    <!-- Newsletter Section (Full Width Background) -->
    <div class="footer-newsletter-wrapper">
      <div class="footer-container">
        <div class="footer-newsletter">
          <div class="newsletter-text">
            <h3>Subscribe to Our Newsletter</h3>
            <p>Get the latest updates on new products, exclusive deals, and tech news.</p>
          </div>
          <form class="newsletter-form">
            <input type="email" placeholder="Enter your business email address" required>
            <button type="submit">Subscribe</button>
          </form>
        </div>
      </div>
    </div>

    <div class="footer-container">
      <!-- Main Footer Content Grid -->
      <div class="footer-main">
        
        <!-- Column 1: Brand Info -->
        <div class="footer-col footer-brand">
          <a href="#" class="logo">
            <i class="fas fa-microchip"></i> GadgetGo
          </a>
          <p>GadgetGo is the premier global marketplace for buying, selling, and certified refurbishing of premium electronics. We provide unmatched quality, secure transactions, and exceptional customer service.</p>
          <div class="app-downloads">
            <a href="#" class="app-btn">
              <i class="fab fa-apple"></i>
              <div class="btn-text">
                <span>Download on the</span>
                <span>App Store</span>
              </div>
            </a>
            <a href="#" class="app-btn">
              <i class="fab fa-google-play"></i>
              <div class="btn-text">
                <span>GET IT ON</span>
                <span>Google Play</span>
              </div>
            </a>
          </div>
        </div>

        <!-- Column 2: Shop / Products -->
        <div class="footer-col">
          <h4>Shop</h4>
          <ul>
            <li><a href="buy_p.php">Latest Smartphones</a></li>
            <li><a href="#">Certified Refurbished</a></li>
            <li><a href="#">Laptops & Tablets</a></li>
            <li><a href="#">Smartwatches & Wearables</a></li>
            <li><a href="#">Audio & Accessories</a></li>
            <li><a href="#">Weekly Deals</a></li>
          </ul>
        </div>

        <!-- Column 3: Customer Service -->
        <div class="footer-col">
          <h4>Support</h4>
          <ul>
            <li><a href="#">Help Center & FAQ</a></li>
            <li><a href="sell_p.php">Trade-In Program</a></li>
            <li><a href="#">Track Your Order</a></li>
            <li><a href="#">Shipping & Delivery</a></li>
            <li><a href="#">Returns & Exchanges</a></li>
            <li><a href="#">Warranty Information</a></li>
          </ul>
        </div>

        <!-- Column 4: Company Info -->
        <div class="footer-col">
          <h4>Company</h4>
          <ul>
            <li><a href="about_us.php">About Us</a></li>
            <li><a href="#">Careers</a></li>
            <li><a href="#">Press & Media</a></li>
            <li><a href="#">Sustainability</a></li>
            <li><a href="#">Affiliate Program</a></li>
            <li><a href="#">Investor Relations</a></li>
          </ul>
        </div>

        <!-- Column 5: Contact & Socials -->
        <div class="footer-col">
          <h4>Contact Us</h4>
          <ul class="contact-info">
            <li>
              <i class="fas fa-building"></i>
              <span><strong>Headquarters:</strong><br>Rollwala Computer Center,<br>Gujarat University, Navrangpura,<br>Ahmedabad, GJ 380009</span>
            </li>
            <li>
              <i class="fas fa-headset"></i>
              <span><strong>Toll-Free Support:</strong><br>+91 7210 5050 00<br><small>Mon-Fri, 9am - 6pm IST</small></span>
            </li>
            <li>
              <i class="fas fa-envelope"></i>
              <span><strong>Email:</strong><br>support@gadgetgo.com</span>
            </li>
          </ul>
          <div class="social-icons">
            <a href="#" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
            <a href="#" aria-label="Twitter"><i class="fab fa-twitter"></i></a>
            <a href="#" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
            <a href="#" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
            <a href="#" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
          </div>
        </div>

      </div>
    </div>

    <!-- Footer Bottom Area -->
    <div class="footer-bottom">
      <div class="footer-bottom-content">
        
        <p class="copyright">&copy; 2026 GadgetGo Inc. All Rights Reserved.</p>
        
        <div class="bottom-center-links">
          <a href="#">Privacy Policy</a>
          <a href="#">Terms of Service</a>
          <a href="#">Cookie Policy</a>
          <a href="#">Accessibility</a>
          <a href="#">Sitemap</a>
        </div>

        <div class="bottom-right-utils">
          <!-- Regional Selector -->
          <div class="region-selector" title="Change Region or Language">
            <i class="fas fa-globe"></i>
            <span>India (EN)</span>
            <i class="fas fa-chevron-down" style="font-size: 10px; margin-left: 4px;"></i>
          </div>

          <!-- Payment Methods -->
          <div class="payment-methods">
            <i class="fab fa-cc-visa" title="Visa"></i>
            <i class="fab fa-cc-mastercard" title="Mastercard"></i>
            <i class="fab fa-cc-amex" title="American Express"></i>
            <i class="fab fa-cc-paypal" title="PayPal"></i>
            <i class="fab fa-cc-apple-pay" title="Apple Pay"></i>
          </div>
        </div>

      </div>
    </div>
  </footer>

</body>
</html>