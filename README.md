<p align="center">
  <img src="admin/logo.png" alt="GadgetGo Logo" width="120"/>
</p>

<h1 align="center">GadgetGo.com</h1>

<p align="center">
  <strong>A Full-Stack E-Commerce & Device Buyback Platform</strong>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.0+-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP"/>
  <img src="https://img.shields.io/badge/MySQL-Database-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL"/>
  <img src="https://img.shields.io/badge/TailwindCSS-UI-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white" alt="TailwindCSS"/>
  <img src="https://img.shields.io/badge/Chart.js-Analytics-FF6384?style=for-the-badge&logo=chartdotjs&logoColor=white" alt="Chart.js"/>
  <img src="https://img.shields.io/badge/Razorpay-Payments-0C2451?style=for-the-badge&logo=razorpay&logoColor=white" alt="Razorpay"/>
  <img src="https://img.shields.io/badge/Google%20Maps-API-4285F4?style=for-the-badge&logo=googlemaps&logoColor=white" alt="Google Maps"/>
</p>

---

## 📋 Table of Contents

- [Overview](#-overview)
- [Key Features](#-key-features)
- [Technology Stack](#-technology-stack)
- [Project Architecture](#-project-architecture)
- [Module Deep Dive](#-module-deep-dive)
- [Database Schema](#-database-schema)
- [API Endpoints](#-api-endpoints)
- [Performance Optimizations](#-performance-optimizations)
- [Security Implementation](#-security-implementation)
- [Installation & Setup](#-installation--setup)
- [Configuration](#-configuration)
- [Deployment](#-deployment)
- [Screenshots](#-screenshots)
- [Contributing](#-contributing)
- [License](#-license)
- [Author](#-author)

---

## 🌟 Overview

**GadgetGo** is a comprehensive, production-ready web platform that combines two core business models into a single, unified ecosystem:

1. **E-Commerce Store** — Users can browse, compare, and purchase gadgets with a modern shopping experience including cart management, coupon codes, multiple payment methods (Razorpay + Wallet), and order tracking.

2. **Device Buyback (Sell Your Phone)** — Users can sell their used devices through an intelligent condition assessment engine that evaluates screen quality, battery health, body damage, and functional status to generate instant, AI-adjusted price estimates. The entire lifecycle — from submission to doorstep pickup to payout — is managed through dedicated admin and employee portals.

The platform is built for **three distinct user roles**, each with their own authenticated portal and tailored experience.

---

## 🚀 Key Features

### 🛍️ Customer Portal (`/user/`)

| Feature | Description |
|---|---|
| **Dynamic Storefront** | Browse devices by brand with real-time filtering, search, and comparison tools |
| **3D Product Previews** | Interactive `.glb` model viewer for flagship devices (iPhone, Samsung Galaxy) |
| **Smart Cart System** | Real-time stock validation, quantity controls, and persistent cart (session + DB sync) |
| **Coupon Engine** | Apply percentage or fixed-value coupons with auto-revalidation on cart changes |
| **Multi-Payment Checkout** | Razorpay payment gateway integration with wallet balance deduction support |
| **Digital Wallet** | Built-in wallet system — add funds via Razorpay, receive sell payouts, use for purchases |
| **Device Selling** | Step-by-step condition questionnaire → instant price estimate → schedule pickup |
| **Order Tracking** | Real-time order status visibility with progress indicators |
| **Address Management** | Google Maps API integration for precise location saving and pickup scheduling |
| **User Profile** | Complete profile management, password changes, order history, and sell request tracking |
| **About Us Page** | Animated, responsive company information page |
| **Forgot Password** | Secure email-based password recovery flow via PHPMailer |

### 🛡️ Admin Dashboard (`/admin/`)

The admin suite features a stunning **Glassmorphism (Soft-UI)** design with dark mode support, built with TailwindCSS.

| Feature | Description |
|---|---|
| **Analytics Dashboard** | Real-time KPI cards, revenue charts (Chart.js), trend indicators, and system health ribbon |
| **Revenue Overview** | Interactive time-period selector (30 days / This Month / This Year) with gradient area charts |
| **Deep Analytics** | Top devices by revenue, top cities, top users, brands in cart — all visualized with Chart.js |
| **Order Management** | Full order lifecycle management with status updates, search, and invoice generation (TCPDF) |
| **Product Management** | Complete CRUD for devices with multi-step spec entry (battery, camera, display, performance, etc.) |
| **Sell Request Hub** | Card-based grid layout with "Comprehensive Device Report" modal showing uploaded images, condition matrix, and pricing calculator |
| **Sell Dashboard** | Dedicated overview with KPI cards for total/pending/completed requests and payout tracking |
| **Sell Finance** | Payout processing, final price negotiation with bonus system, and financial reporting |
| **User CRM** | Full customer management — view history, addresses, orders, sell requests, and wallet balances |
| **Wallet Administration** | Monitor all user wallet balances and transaction histories |
| **Discount & Coupon Manager** | Full CRUD for coupons with CSRF protection, device-specific targeting, and bulk activate/deactivate |
| **Employee Management** | Manage field agents, assign cities, and monitor pickup performance |
| **Email Marketing Suite** | Integrated mass-email campaign tool with TinyMCE editor, live mobile preview, audience selection, gallery attachments, campaign history, and draft saving |
| **Device Scoring Engine** | Automated spec scoring system (`update_scores.php`) that calculates composite device ratings |
| **Low Stock Alerts** | Real-time pulsing alerts for inventory items below threshold |
| **Dark Mode** | Full dark mode with system preference detection and persistent toggle |

### 🚚 Employee Portal (`/employ/`)

| Feature | Description |
|---|---|
| **Agent Dashboard** | City-filtered view of assigned device pickups |
| **Request Details** | Full device info with brand/model/variant/color, user contact, and declared condition |
| **On-Site Verification** | Compare user-declared condition with actual device status at doorstep |
| **Status Updates** | Real-time logistics status management (Pending → Out for Pickup → Picked Up) |
| **Email Notifications** | Automated PHPMailer notifications to users on status changes |
| **Error Handling** | Global exception handler with clean JSON responses for AJAX operations |

---

## 🛠️ Technology Stack

### Backend
| Technology | Usage |
|---|---|
| **PHP 8.0+** | Server-side logic, session management, API handlers |
| **MySQL / MariaDB** | Relational database with prepared statements |
| **PHPMailer 6.x** | SMTP email delivery (Gmail) for transactional & marketing emails |
| **TCPDF** | PDF invoice and report generation |

### Frontend
| Technology | Usage |
|---|---|
| **HTML5 / CSS3** | Semantic markup and responsive layouts |
| **TailwindCSS (CDN)** | Utility-first styling for admin suite with dark mode |
| **Vanilla JavaScript** | DOM manipulation, AJAX handlers, real-time UI updates |
| **jQuery 3.6** | Select2 integration and legacy compatibility |
| **Chart.js** | Interactive analytics charts (area, bar, doughnut, polar) |
| **Font Awesome 6.x** | Icon library across all portals |
| **TinyMCE 6** | Rich text editor for email campaign composition |
| **SweetAlert2** | Beautiful modal dialogs and confirmations |
| **Select2** | Enhanced searchable dropdowns for device/coupon targeting |
| **Google Fonts** | Plus Jakarta Sans, Inter typography |

### Integrations
| Service | Usage |
|---|---|
| **Google Maps JavaScript API** | Address autocomplete, geolocation, and map rendering |
| **Razorpay Checkout** | Payment gateway for purchases and wallet top-ups |

---

## 📁 Project Architecture

```
GadgetGo/
│
├── README.md                          # This file
│
├── admin/                             # 🛡️ Administrative Dashboard Suite
│   ├── admin_dashboard.php            # Main analytics dashboard with Chart.js
│   ├── admin_sidebar.php              # Unified navigation sidebar component
│   ├── admin_login.php                # Admin authentication
│   ├── admin_orders.php               # Order lifecycle management
│   ├── admin_users.php                # User CRM with sell request integration
│   ├── admin_user.php                 # Individual user detail view
│   ├── admin_device.php               # Product catalog management
│   ├── admin_discounts.php            # Coupon & discount CRUD with CSRF
│   ├── admin_prices.php               # Device pricing configuration
│   ├── admin_wallets.php              # User wallet monitoring
│   ├── admin_emp.php                  # Employee/field agent management
│   ├── admin_sell_dashboard.php       # Sell request overview & KPIs
│   ├── admin_sell_requests.php        # Sell request card grid management
│   ├── admin_sell_devices.php         # Sell device master list
│   ├── admin_sell_finance.php         # Payout processing & financial reports
│   ├── admin_sell_details_template.php # Device report modal template
│   ├── get_sell_image.php             # ⚡ High-performance BLOB image server
│   ├── insert_sell_info.php           # Sell catalog data insertion
│   ├── md.php                         # Multi-step product entry wizard
│   ├── update_scores.php              # Automated device scoring engine
│   ├── setup_admin.php                # First-time admin account setup
│   ├── db.php                         # Database connection configuration
│   ├── logs/                          # Security & error logs
│   │   └── failed_attempts.log        # Login attempt tracking
│   │
│   └── [spec modules]/               # Device specification entry
│       ├── battery.php, camera.php, display.php
│       ├── design.php, general.php, images.php
│       ├── key_specs.php, multimedia.php
│       ├── network_connectivity.php
│       ├── performance.php, sensors.php, storage.php
│       └── check_img.php
│
├── user/                              # 🛍️ Customer-Facing Portal
│   ├── home.php                       # Main storefront & landing page
│   ├── header.php                     # Global navigation header
│   ├── footer.php                     # Global footer component
│   ├── login.php                      # User authentication
│   ├── signup.php                     # User registration with validation
│   ├── logout.php                     # Session destruction
│   ├── forgot_password.php            # Email-based password recovery
│   ├── change_password.php            # Authenticated password change
│   ├── buy_p.php                      # Product listing & browsing
│   ├── full_info_popup.php            # Detailed product specifications modal
│   ├── compare.php                    # Side-by-side device comparison
│   ├── cart.php                       # Shopping cart with coupon integration
│   ├── checkout.php                   # Shipping & address selection
│   ├── payment.php                    # Payment method selection (Razorpay + Wallet)
│   ├── process_payment.php            # Payment processing & order creation
│   ├── payment_confirmation.php       # Order confirmation receipt
│   ├── orders.php                     # Order history & tracking
│   ├── wallet.php                     # Digital wallet management
│   ├── profile.php                    # User profile dashboard
│   ├── edit_profile.php               # Profile editing
│   ├── sell_phone.php                 # Device selling flow & condition assessment
│   ├── sell_p.php                     # Sell landing & brand selection
│   ├── sell_requests.php              # User's sell request history
│   ├── address.php                    # Address management (Google Maps)
│   ├── address_actions.php            # Address CRUD API
│   ├── coupon_check.php               # Coupon validation API
│   ├── about_us.php                   # Company information page
│   ├── send_email.php                 # Transactional email sender
│   ├── sw.js                          # Service worker for PWA support
│   ├── db.php                         # Database connection
│   ├── check_*.php                    # Real-time validation endpoints
│   ├── PHPMailer/                     # Email library
│   ├── TCPDF-main/                    # PDF generation library
│   └── *.glb                          # 3D device models
│
├── employ/                            # 🚚 Field Agent Portal
│   ├── emp.php                        # Agent dashboard & AJAX controller
│   ├── emp_login.php                  # Employee authentication
│   ├── emp_signup.php                 # Employee registration
│   ├── logout.php                     # Session destruction
│   ├── db.php                         # Database connection
│   └── PHPMailer/                     # Email library
│
└── email/                             # 📧 Email Marketing Suite
    ├── index.php                      # Campaign composer with TinyMCE & live preview
    ├── send_email.php                 # Bulk sending engine
    ├── db.php                         # Database connection
    ├── logo.png                       # Email branding asset
    ├── uploads/                       # Campaign media storage
    └── PHPMailer/                     # Email library
```

---

## 🔍 Module Deep Dive

### 1. Device Selling Engine (`sell_phone.php`)

The sell flow implements a **multi-step wizard** pattern:

```
Brand Selection → Series → Model → Variant (RAM/ROM) → Color
    → Condition Assessment (Screen, Battery, Body, Functional)
        → Instant Price Calculation → Image Upload → Submit Request
```

**Condition Assessment Factors:**
- Screen condition (Flawless / Minor Scratches / Cracked / Dead Pixels)
- Battery health (Excellent / Good / Degraded / Replacement Needed)
- Body condition (Like New / Minor Wear / Visible Damage / Heavy Damage)
- Functional status (All Working / Minor Issues / Major Defects)

Each factor applies a **weighted multiplier** to the base price, generating a dynamic `best_price` estimate.

### 2. Admin Analytics Dashboard (`admin_dashboard.php`)

The dashboard aggregates **11 core KPIs** in a single optimized SQL query:
- Total Revenue, Total Orders, Total Discounts Given
- Total Users, Total Products, Cart Items Count
- Pending Sell Requests, Total Wishlist Items
- Total Brands, Average Spec Score, Active Coupons

**Dynamic Charts** (Chart.js):
- Revenue Over Time (30-day / Monthly / Yearly toggle)
- Revenue by Brand (Doughnut)
- Sell Request Conditions (Polar Area)
- Top Devices, Cities, Users by Revenue (Bar)
- Top Brands in Cart (Horizontal Bar)

### 3. Email Marketing Suite (`email/index.php`)

A complete **campaign management system** with:
- **TinyMCE Rich Editor** — Full WYSIWYG email composition
- **Live Mobile Preview** — Real-time phone-frame preview as you type
- **Audience Selector** — Search, filter, and select/deselect recipients
- **Media Attachments** — Header poster image + gallery image grid
- **Campaign History** — View, preview, reuse, or delete past campaigns
- **Draft System** — Save campaigns without sending
- **Daily Limit Tracking** — 500 emails/day with visual progress bar
- **Branded Templates** — Auto-wrapped in GadgetGo branded HTML email

### 4. Digital Wallet System (`wallet.php`)

- **Razorpay Integration** — Add funds via payment gateway
- **Transaction Logging** — Full audit trail with Credit/Debit tracking
- **Purchase Integration** — Use wallet balance during checkout
- **Sell Payouts** — Admin-initiated wallet credits for sold devices
- **Glassmorphism UI** — Dark gradient wallet card with Plus Jakarta Sans

---

## 🗄️ Database Schema

### Core Tables

| Table | Purpose | Key Columns |
|---|---|---|
| `user` | User accounts | `user_id`, `u_name`, `email`, `phone_no`, `password`, `created_at` |
| `device` | Product catalog | `device_id`, `brand`, `model_name` |
| `device_info` | Product variants | `device_info_id`, `device_id`, `color`, `ram`, `storage`, `price`, `quantity`, `type` |
| `images` | Product images (BLOB) | `image_id`, `device_id`, `color`, `image_data` |
| `device_scores` | Spec ratings | `device_id`, `final_score`, and sub-scores |

### Commerce Tables

| Table | Purpose | Key Columns |
|---|---|---|
| `orders` | Purchase orders | `order_id`, `user_id`, `add_id`, `total_amount`, `discount_amount`, `wallet_amount`, `order_date` |
| `order_items` | Order line items | `order_id`, `device_id`, `quantity`, `total_price` |
| `cart_items` | Shopping cart | `user_id`, `device_id`, `color`, `ram`, `storage`, `quantity` |
| `wishlist` | User wishlists | `user_id`, `device_id` |
| `address` | Delivery addresses | `add_id`, `user_id`, `area`, `city`, `state`, `pincode`, `lat`, `lng` |
| `discounts_and_coupons` | Coupon system | `coupon_id`, `coupon_code`, `discount_type`, `discount_value`, `valid_from`, `valid_until`, `status`, `max_uses`, `uses_count`, `min_order_amount`, `device_id` |

### Sell/Buyback Tables

| Table | Purpose | Key Columns |
|---|---|---|
| `sell_requests` | Buyback submissions | `request_id`, `user_id`, `variant_id`, `color_id`, `device_condition`, `best_price`, `final_agreed_price`, `logistics_status`, `payout_status` |
| `brands` | Phone brands | `brand_id`, `brand_name` |
| `series` | Brand series | `series_id`, `brand_id`, `series_name` |
| `models` | Phone models | `model_id`, `series_id`, `model_name` |
| `model_variants` | RAM/ROM variants | `variant_id`, `model_id`, `ram`, `rom` |
| `colors` | Available colors | `color_id`, `color_name` |

### Financial Tables

| Table | Purpose | Key Columns |
|---|---|---|
| `user_wallets` | Wallet balances | `wallet_id`, `user_id`, `balance` |
| `wallet_transactions` | Transaction ledger | `wallet_id`, `amount`, `type` (Credit/Debit), `source`, `reference_id`, `description`, `created_at` |

### System Tables

| Table | Purpose |
|---|---|
| `employees` | Field agent accounts with city assignments |
| `email_history` | Campaign records with recipient data |
| `admin` | Administrator accounts |

---

## 🔌 API Endpoints

### User-Facing APIs

| Endpoint | Method | Purpose |
|---|---|---|
| `cart.php` | POST | Add/remove/update cart items (AJAX) |
| `coupon_check.php` | POST | Validate and apply coupon codes |
| `check_username.php` | POST | Real-time username availability |
| `check_email.php` | POST | Real-time email uniqueness |
| `check_phone.php` | POST | Real-time phone validation |
| `check_availability.php` | POST | Stock availability check |
| `address_actions.php` | POST | Address CRUD operations |
| `get_devices.php` | GET | Fetch device list by brand |
| `sell_phone.php` | POST | Sell flow AJAX (get_colors, get_variants, submit_request) |
| `process_payment.php` | POST | Payment processing & order creation |

### Admin APIs

| Endpoint | Method | Purpose |
|---|---|---|
| `get_sell_image.php` | GET | Stream device images from BLOB storage |
| `admin_discounts.php?action=get_details` | GET | Fetch coupon details |
| `admin_discounts.php` | POST | Coupon CRUD (add/update/delete/activate) |
| `admin_orders.php` | POST | Order status management |
| `admin_users.php` | POST | User management & sell request actions |

### Employee APIs

| Endpoint | Method | Purpose |
|---|---|---|
| `emp.php` | POST | `get_details` — Fetch request info |
| `emp.php` | POST | `update_status` — Update logistics status |
| `emp.php` | POST | `verify_device` — On-site verification |

---

## ⚡ Performance Optimizations

### 1. Dynamic Image Serving (`get_sell_image.php`)
**Problem:** Loading device images as base64-encoded strings in `admin_users.php` caused PHP `Allowed memory size of 536870912 bytes exhausted` errors.

**Solution:** Created a dedicated image streaming endpoint that:
- Accepts `?id={request_id}&field={image_column}` parameters
- Streams binary BLOB data directly with proper `Content-Type` headers
- Never loads full image data into PHP's memory heap
- Enables browser-native caching via HTTP headers

**Result:** Dashboard loads instantly regardless of data volume.

### 2. Optimized SQL Aggregation
The analytics dashboard fetches all 11 KPIs in a **single compound SQL query** using subqueries, eliminating N+1 query patterns.

### 3. AJAX-First Architecture
All admin panel interactions (approve/reject requests, update prices, manage coupons) use non-blocking AJAX calls, providing an SPA-like experience without full page reloads.

### 4. Output Buffering
All PHP files use `ob_start()` / `ob_clean()` to prevent whitespace contamination in JSON API responses, ensuring reliable AJAX communication.

### 5. Debounced Inputs
Cart quantity updates use client-side debouncing (setTimeout pattern) to batch rapid user interactions into single server requests.

---

## 🔒 Security Implementation

| Layer | Implementation |
|---|---|
| **Authentication** | Role-based session auth (Admin / User / Employee) with separate session variables |
| **SQL Injection** | Prepared statements with parameterized queries across all database interactions |
| **CSRF Protection** | Token-based CSRF prevention on coupon management and sensitive operations |
| **XSS Prevention** | `htmlspecialchars()` encoding on all user-generated output |
| **Session Security** | Session validation on every page load with automatic redirect on expiry |
| **Password Security** | `password_hash()` / `password_verify()` with bcrypt |
| **Input Validation** | Server-side type casting (`intval`, `floatval`), `filter_input()` sanitization |
| **File Upload Security** | MIME type validation via `finfo_open()` for sell request images |
| **Rate Limiting** | Failed login attempt logging to `logs/failed_attempts.log` |
| **Error Handling** | Global exception handlers with clean error responses (no stack trace leakage) |

---

## ⚙️ Installation & Setup

### Prerequisites
- PHP 8.0+ with extensions: `mysqli`, `mbstring`, `fileinfo`, `gd`
- MySQL 5.7+ or MariaDB 10.3+
- Web server: Apache (with `mod_rewrite`) or Nginx
- SMTP-capable email account (Gmail recommended)

### Steps

```bash
# 1. Clone the repository
git clone https://github.com/PoojanPatel7/GadgetGo.com.git

# 2. Move to your web server root
# For XAMPP: C:/xampp/htdocs/go/
# For WAMP:  C:/wamp64/www/go/
# For Linux: /var/www/html/go/

# 3. Import the database
mysql -u root -p < database/gadgetgo.sql

# 4. Create initial admin account
# Navigate to: http://localhost/go/admin/setup_admin.php
```

---

## 🔧 Configuration

### Database (`db.php`)
Each module has its own `db.php`. Update all instances:

```php
$conn = new mysqli('localhost', 'your_username', 'your_password', 'your_database');
```

**Files to update:** `admin/db.php`, `user/db.php`, `employ/db.php`, `email/db.php`

### Razorpay (`user/wallet.php`, `user/payment.php`)
```javascript
"key": "YOUR_RAZORPAY_KEY_ID"  // Replace with your Razorpay API key
```

### Google Maps API (`user/address.php`)
```html
<script src="https://maps.googleapis.com/maps/api/js?key=YOUR_API_KEY&libraries=places"></script>
```

### SMTP / PHPMailer (`email/index.php`, `employ/emp.php`)
```php
$mail->Host     = 'smtp.gmail.com';
$mail->Username = 'your_email@gmail.com';
$mail->Password = 'your_app_password';   // Use Gmail App Password
$mail->Port     = 587;
```

### TinyMCE (`email/index.php`)
```html
<script src="https://cdn.tiny.cloud/1/YOUR_TINYMCE_API_KEY/tinymce/6/tinymce.min.js"></script>
```

---

## 🚀 Deployment

### Production Checklist

- [ ] Update all `db.php` files with production database credentials
- [ ] Replace Razorpay test key with live key
- [ ] Configure Google Maps API key with domain restrictions
- [ ] Set up Gmail App Password for PHPMailer
- [ ] Set `display_errors = 0` in all PHP files for production
- [ ] Ensure `logs/` directories have write permissions (chmod 755)
- [ ] Configure HTTPS/SSL certificate
- [ ] Set up automated database backups
- [ ] Test all payment flows in Razorpay live mode

### Hosting Requirements
- **Shared Hosting:** Compatible with InfinityFree, Hostinger, Bluehost (PHP + MySQL)
- **VPS:** Any Linux VPS with LAMP/LEMP stack
- **Local:** XAMPP / WAMP / MAMP for development

---

## 📸 Screenshots

### Customer Storefront
> Modern, responsive product browsing with brand filtering and 3D previews

### Admin Analytics Dashboard
> Real-time KPIs, revenue charts, and system health monitoring with dark mode

### Sell Your Phone Flow
> Step-by-step device condition assessment with instant pricing

### Email Marketing Suite
> Campaign composer with live mobile preview and audience management

### Digital Wallet
> Glassmorphic wallet card with Razorpay integration and transaction history

---

## 🤝 Contributing

This is a proprietary project. For bug reports or feature suggestions, please contact the author directly.

---

## 📝 License

This project is **proprietary and confidential**. Unauthorized copying, distribution, or modification of these files, via any medium, is strictly prohibited without explicit written permission from the author.

---

## 👨‍💻 Author

<table>
  <tr>
    <td align="center">
      <strong>Poojan Patel</strong><br/>
      <a href="https://github.com/PoojanPatel7">GitHub: @PoojanPatel7</a><br/>
      Full-Stack Developer
    </td>
  </tr>
</table>

---

<p align="center">
  Built with ❤️ by <strong>Poojan Patel</strong> — <em>GadgetGo © 2026. All rights reserved.</em>
</p>
