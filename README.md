# GadgetGo.com

![GadgetGo Banner](https://img.shields.io/badge/GadgetGo-E--commerce%20%26%20Device%20Buyback-10b981?style=for-the-badge&logo=appveyor)

GadgetGo is a comprehensive, full-stack e-commerce and device buyback platform. It allows users to seamlessly purchase gadgets while also providing a robust, automated ecosystem for users to sell their used devices. The system dynamically evaluates device conditions (screen, battery, body, etc.) to generate instant price estimates, manages logistics through dedicated employee portals, and ties everything together with a stunning, modern administrative dashboard.

## 🚀 Key Features

### 🛍️ User Portal (E-Commerce & Sell)
- **Dynamic Device Selling:** Users can select their phone brand, model, and answer a quick condition questionnaire (battery life, screen scratches, physical damage) to get an instant AI-adjusted price estimate.
- **E-Commerce Storefront:** Browse and purchase products, add to cart, and process payments securely.
- **Wallet System:** A built-in virtual wallet for users to receive payouts from selling devices and use those funds for future purchases.
- **Order Tracking:** Real-time visibility into purchase delivery and pickup logistics for sold devices.
- **Address Management:** Integrated with Google Maps API for precise location saving and pickup scheduling.

### 🛡️ Admin Dashboard (Soft-UI)
The administrative backend features a beautiful, "Glassmorphism" (Soft-UI) design utilizing modern TailwindCSS frameworks.
- **Comprehensive Analytics:** Live statistics, revenue charts, and operational metrics.
- **Sell Requests Management:** Beautiful grid-based card layouts to manage incoming user devices. Features a "Comprehensive Device Report" modal to view uploaded images, condition matrix, and calculate final agreed prices with bonuses.
- **Financial Module:** Centralized pricing control, base-price adjustments, margin calculations, and payout tracking.
- **User Management:** Full CRM capabilities including viewing user history, addresses, past orders, and current sell requests simultaneously.
- **Email Marketing Suite:** An integrated mass-emailing module (using PHPMailer) to send promotions and system notifications to user segments.

### 🚚 Employee/Logistics Portal
- **Agent Dashboard:** Dedicated views for field agents to see assigned device pickups.
- **On-site Verification:** Agents can verify the condition of the phone at the user's doorstep, compare it to the user's declared condition, and finalize the pricing.

## 🛠️ Technology Stack

- **Frontend:** HTML5, CSS3, Vanilla JavaScript, jQuery, TailwindCSS (for the Admin Suite), FontAwesome.
- **Backend:** PHP 8+
- **Database:** MySQL / MariaDB (Relational schema handling users, products, variants, conditions, logs, and wallets)
- **Integrations:**
  - Google Maps API (Geolocation & Address management)
  - PHPMailer (Transactional & Marketing Emails)
  - TCPDF (Invoice and Report generation)

## 📁 Project Architecture

```text
GadgetGo/
├── admin/          # Administrative Dashboard (Soft-UI)
│   ├── admin_users.php        # User CRM and Sell Request management
│   ├── admin_sell_devices.php # Sell request master list
│   ├── admin_finance.php      # Pricing and payout adjustments
│   ├── admin_orders.php       # E-commerce order fulfillment
│   └── get_sell_image.php     # High-performance BLOB image server
├── user/           # Customer Facing Portal (Store & Sell)
│   ├── index.php              # Storefront
│   ├── sell_phone.php         # Device condition questionnaire
│   ├── wallet.php             # User wallet management
│   └── profile.php            # Order & Sell history
├── employ/         # Field Agent Portal
│   └── index.php              # Logistics and pickup verification
└── email/          # Built-in Marketing & Email Suite
```

## ⚡ Performance Optimizations

- **Dynamic Image Serving:** Solved PHP `Allowed memory size exhausted` issues by streaming database BLOB images via `get_sell_image.php` instead of base64 encoding them into the DOM, ensuring instant load times even with thousands of device pictures.
- **AJAX Interactions:** The admin panel uses non-blocking AJAX for approving/rejecting requests, updating prices, and fetching reports to provide a seamless Single Page Application (SPA) feel.

## ⚙️ Installation & Setup

1. **Clone the repository:**
   ```bash
   git clone https://github.com/PoojanPatel7/GadgetGo.com.git
   ```
2. **Environment Setup:**
   - Ensure you are running a server environment (XAMPP/WAMP/LAMP/MAMP) with PHP 8.0+ and MySQL.
   - Place the project directory into your server's root (`htdocs` or `www`).
3. **Database Configuration:**
   - Import the GadgetGo SQL database schema into your MySQL server.
   - Update `db.php` in the root (and respective subfolders) with your database credentials.
4. **API Keys:**
   - Insert your Google Maps API Key in the relevant script tags across the user and admin address modules.
   - Configure SMTP credentials inside the `email/` directory settings for PHPMailer to function.

## 🔒 Security

- Role-based Session Authentication (Admin vs User vs Employee).
- Prepared Statements (SQLi protection) across all database interactions.
- Secured API endpoints enforcing appropriate permission boundaries.

## 📝 License

This project is proprietary and confidential. Unauthorized copying of these files, via any medium, is strictly prohibited.

---
*Built by Poojan Patel*
