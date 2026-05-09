<?php
session_start();

// === DATABASE CONNECTION ===
// Ensure db.php exists and provides $conn
require_once 'db.php';

// === ADMIN LOGIN CHECK ===
if (!isset($_SESSION['admin_id'])) {
    die('<div style="text-align:center; margin:100px; color:red; font-size:20px;">Access Denied! <a href="login.php">Login First</a></div>');
}

// ==========================================
//      AJAX HANDLER (MUST BE AT TOP)
// ==========================================
if (isset($_GET['ajax_activity'])) {
    $user_id = (int)$_GET['ajax_activity'];
    
    // Check if user exists
    $userQ = $conn->query("SELECT u_name FROM user WHERE user_id = $user_id");
    if ($userQ && $userQ->num_rows > 0) {
        $user = $userQ->fetch_assoc();
        
        echo "<h2 class='text-2xl font-bold mb-4'>Activity of <span class='text-blue-600'>" . htmlspecialchars($user['u_name']) . "</span></h2>";

        // 1. ORDERS
        $orders = $conn->query("
            SELECT o.order_id, o.total_amount, o.status, o.order_date, a.add1, a.area
            FROM orders o
            JOIN address a ON o.add_id = a.add_id
            WHERE o.user_id = $user_id
            ORDER BY o.order_date DESC
        ");
        
        echo "<h3 class='text-xl font-semibold mb-3 text-green-700'>Orders (" . ($orders->num_rows) . ")</h3>";
        
        if ($orders->num_rows > 0) {
            while ($o = $orders->fetch_assoc()) {
                // Determine color based on order status
                $statusColor = match($o['status']) {
                    'Delivered' => 'green',
                    'Pending' => 'orange',
                    'Cancelled' => 'red',
                    default => 'blue'
                };
                
                echo "<div class='activity-card'>
                    <div class='flex justify-between'>
                        <strong>Order #{$o['order_id']}</strong>
                        <span class='font-bold text-{$statusColor}-600'>{$o['status']}</span>
                    </div>
                    <div>Amount: ₹" . number_format($o['total_amount'], 2) . "</div>
                    <small class='text-gray-500'>Date: " . date('d M Y', strtotime($o['order_date'])) . " | Loc: {$o['area']}</small>
                </div>";
            }
        } else {
            echo "<p class='text-gray-500 italic mb-4'>No orders placed.</p>";
        }

        // 2. SELL REQUESTS
        // Note: Ensure table names 'model_variants', 'models', 'colors' exist in your DB
        $sells = $conn->query("
            SELECT sr.*, m.model_name, v.ram, v.rom, c.color_name
            FROM sell_requests sr
            JOIN model_variants v ON sr.variant_id = v.variant_id
            JOIN models m ON v.model_id = m.model_id
            JOIN colors c ON sr.color_id = c.color_id
            WHERE sr.user_id = $user_id
            ORDER BY sr.created_at DESC
        ");

        echo "<h3 class='text-xl font-semibold mb-3 text-purple-700 mt-6'>Sell Requests (" . ($sells->num_rows) . ")</h3>";
        
        if ($sells->num_rows > 0) {
            while ($s = $sells->fetch_assoc()) {
                // FIXED: Removed 'status' field to prevent "Undefined array key" warning
                echo "<div class='activity-card'>
                    <strong>{$s['model_name']} ({$s['ram']}/{$s['rom']}) - {$s['color_name']}</strong><br>
                    Condition: {$s['device_condition']} | Battery: {$s['battery_life']}<br>
                    <small>Price: ₹" . number_format($s['best_price'] ?? 0, 0) . "</small>
                </div>";
            }
        } else {
            echo "<p class='text-gray-500 italic mb-4'>No sell requests found.</p>";
        }

        // 3. ADDRESSES
        $addrs = $conn->query("SELECT * FROM address WHERE user_id = $user_id");
        echo "<h3 class='text-xl font-semibold mb-3 text-indigo-700 mt-6'>Saved Addresses (" . ($addrs->num_rows) . ")</h3>";
        
        if ($addrs->num_rows > 0) {
            while ($a = $addrs->fetch_assoc()) {
                echo "<div class='activity-card'>
                    <strong>{$a['add1']}</strong><br>
                    {$a['add2']}, {$a['area']} - {$a['pincode']}<br>
                    <small>Phone: {$a['phone']}</small>
                </div>";
            }
        } else {
            echo "<p class='text-gray-500 italic'>No addresses saved.</p>";
        }

    } else {
        echo "<p class='no-data text-red-500'>User not found.</p>";
    }
    
    // STOP EXECUTION HERE so the main dashboard HTML doesn't load during AJAX call
    exit(); 
}

// ==========================================
//           MAIN DASHBOARD LOGIC
// ==========================================

// --- UPDATE USER ---
if (isset($_POST['update_user'])) {
    $id = (int)$_POST['user_id'];
    $name = $conn->real_escape_string($_POST['u_name']);
    $email = $conn->real_escape_string($_POST['email']);
    $phone = $conn->real_escape_string($_POST['phone_no']);
    $city = $conn->real_escape_string($_POST['city']);

    $sql = "UPDATE user SET u_name='$name', email='$email', phone_no='$phone', city='$city' WHERE user_id=$id";
    if ($conn->query($sql)) {
        echo "<script>alert('User details updated successfully!'); window.location.href='admin_user.php';</script>";
    } else {
        echo "<script>alert('Error updating user: " . $conn->error . "');</script>";
    }
}

// --- FETCH USERS ---
$users = $conn->query("
    SELECT user_id, u_name, email, phone_no, city, 
           DATE_FORMAT(created_at, '%d %b %Y') as joined 
    FROM user ORDER BY user_id DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - All Users & Activity</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f4f6f9; margin:0; padding-top:80px; }
        header { position:fixed; top:0; left:0; width:100%; background:#1e40af; color:white; padding:1rem 2rem; display:flex; justify-content:space-between; align-items:center; box-shadow:0 4px 10px rgba(0,0,0,0.1); z-index:1000; }
        .container { max-width:1400px; margin:auto; padding:2rem; }
        .search { width:100%; max-width:500px; padding:12px 40px 12px 16px; border:1px solid #ddd; border-radius:50px; font-size:16px; outline:none; transition:0.3s; }
        .search:focus { border-color: #1e40af; box-shadow: 0 0 8px rgba(30,64,175,0.2); }
        .tabs { display:flex; background:white; border-radius:12px; overflow:hidden; box-shadow:0 4px 15px rgba(0,0,0,0.1); margin:20px 0; }
        .tab { flex:1; padding:16px; text-align:center; cursor:pointer; font-weight:600; background:#f1f5f9; transition:0.3s; }
        .tab.active, .tab:hover { background:#1e40af; color:white; }
        .content { display:none; background:white; padding:30px; border-radius:12px; box-shadow:0 4px 15px rgba(0,0,0,0.1); min-height: 400px; }
        .content.active { display:block; animation: fadeIn 0.3s ease-in-out; }
        @keyframes fadeIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
        
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th { background:#1e40af; color:white; padding:16px; text-align:left; border-radius: 6px 6px 0 0; }
        td { padding:14px 16px; border-bottom:1px solid #eee; color: #333; }
        tr:hover { background:#f8f9ff; }
        
        .btn { padding:8px 16px; border:none; border-radius:6px; cursor:pointer; font-size:14px; margin:0 4px; transition:0.2s; }
        .btn-edit { background:#f59e0b; color:white; }
        .btn-edit:hover { background:#d97706; }
        .btn-view { background:#1e40af; color:white; }
        .btn-view:hover { background:#1e3a8a; }
        
        .modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:2000; backdrop-filter: blur(4px); }
        .modal-content { background:white; padding:30px; border-radius:12px; width:90%; max-width:500px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1); animation: slideDown 0.3s ease; }
        @keyframes slideDown { from { transform:translateY(-50px); opacity:0; } to { transform:translateY(0); opacity:1; } }
        
        .close { float:right; font-size:28px; cursor:pointer; color: #666; }
        .close:hover { color: #000; }
        
        .activity-card { background:#fff; padding:16px; border-radius:8px; margin:12px 0; border: 1px solid #e5e7eb; border-left:5px solid #1e40af; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .no-data { text-align:center; padding:40px; color:#666; font-size:18px; }
        .loading { text-align:center; padding:40px; color:#1e40af; font-size: 1.2rem; }
    </style>
</head>
<body>
    <header>
        <div class="flex items-center gap-3">
            <i class="fas fa-users-cog text-2xl"></i>
            <h1 class="text-2xl font-bold">User Management</h1>
        </div>
        <div class="flex gap-4">
             <a href="admin_dashboard.php" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded transition">Dashboard</a>
             <a href="logout.php" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded transition">Logout</a>
        </div>
    </header>

    <div class="container">
        <div class="text-center my-6">
            <div class="relative inline-block w-full max-w-[500px]">
                <i class="fas fa-search absolute left-4 top-4 text-gray-400"></i>
                <input type="text" id="searchInput" class="search" placeholder="Search users by name, email, phone..." onkeyup="searchUsers()">
            </div>
        </div>

        <div class="tabs">
            <div class="tab active" onclick="openTab('users')"><i class="fas fa-list mr-2"></i>All Users</div>
            <div class="tab" onclick="openTab('activity')"><i class="fas fa-history mr-2"></i>User Activity</div>
        </div>

        <div id="users" class="content active">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-2xl font-bold text-gray-800">All Registered Users</h2>
                <span class="bg-blue-100 text-blue-800 text-sm font-medium px-3 py-1 rounded-full">Total: <?php echo $users->num_rows; ?></span>
            </div>
            
            <div class="overflow-x-auto">
                <table id="usersTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>City</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Reset pointer in case it was used elsewhere
                        $users->data_seek(0); 
                        if ($users->num_rows > 0):
                            while ($u = $users->fetch_assoc()): 
                        ?>
                        <tr>
                            <td class="font-mono text-sm"><?= $u['user_id'] ?></td>
                            <td class="font-semibold"><?= htmlspecialchars($u['u_name']) ?></td>
                            <td><?= htmlspecialchars($u['email']) ?></td>
                            <td><?= htmlspecialchars($u['phone_no']) ?></td>
                            <td><?= htmlspecialchars($u['city']) ?></td>
                            <td class="text-sm text-gray-500"><?= $u['joined'] ?></td>
                            <td class="flex gap-1">
                                <button class="btn btn-edit" onclick='editUser(<?= json_encode($u) ?>)' title="Edit User"><i class="fas fa-pen"></i></button>
                                <button class="btn btn-view" onclick="viewActivity(<?= $u['user_id'] ?>)" title="View Activity"><i class="fas fa-eye"></i> View</button>
                            </td>
                        </tr>
                        <?php 
                            endwhile; 
                        else:
                        ?>
                        <tr>
                            <td colspan="7" class="text-center py-6 text-gray-500">No users found in database.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="activity" class="content">
            <h2 class="text-2xl font-bold mb-4 text-gray-800">User Activity Log</h2>
            <div class="mb-6">
                <label class="block mb-2 text-sm font-medium text-gray-900">Select User</label>
                <select id="userSelect" onchange="loadActivity()" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full max-w-md p-2.5">
                    <option value="">-- Choose a user to view details --</option>
                    <?php
                    $users->data_seek(0);
                    while ($u = $users->fetch_assoc()) {
                        echo "<option value='{$u['user_id']}'>" . htmlspecialchars($u['u_name']) . " (ID: {$u['user_id']})</option>";
                    }
                    ?>
                </select>
            </div>
            <hr class="border-gray-200 mb-6">
            <div id="activityContainer">
                <div class="text-center py-10 text-gray-400">
                    <i class="fas fa-mouse-pointer text-4xl mb-3"></i>
                    <p>Select a user from the dropdown above to see their Orders, Sell Requests, and Addresses.</p>
                </div>
            </div>
        </div>
    </div>

    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <div class="flex items-center gap-2 mb-4 text-blue-800">
                <i class="fas fa-user-edit text-xl"></i>
                <h2 class="text-2xl font-bold">Edit User Details</h2>
            </div>
            
            <form method="POST">
                <input type="hidden" name="user_id" id="edit_id">
                
                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Full Name</label>
                    <input type="text" name="u_name" id="edit_name" class="w-full p-3 border border-gray-300 rounded focus:border-blue-500 outline-none" required>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-700 font-bold mb-2">Email Address</label>
                    <input type="email" name="email" id="edit_email" class="w-full p-3 border border-gray-300 rounded focus:border-blue-500 outline-none" required>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div class="mb-4">
                        <label class="block text-gray-700 font-bold mb-2">Phone</label>
                        <input type="text" name="phone_no" id="edit_phone" class="w-full p-3 border border-gray-300 rounded focus:border-blue-500 outline-none" required>
                    </div>
                    <div class="mb-4">
                        <label class="block text-gray-700 font-bold mb-2">City</label>
                        <input type="text" name="city" id="edit_city" class="w-full p-3 border border-gray-300 rounded focus:border-blue-500 outline-none" required>
                    </div>
                </div>

                <button type="submit" name="update_user" class="w-full bg-blue-600 text-white py-3 rounded font-bold hover:bg-blue-700 transition shadow-lg mt-2">
                    <i class="fas fa-save mr-2"></i> Update User
                </button>
            </form>
        </div>
    </div>

    <script>
        // Tab Switching Logic
        function openTab(tab) {
            // Remove active class from all tabs and contents
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.content').forEach(c => c.classList.remove('active'));
            
            // Add active class to clicked tab and corresponding content
            const clickedTab = document.querySelector(`.tab[onclick="openTab('${tab}')"]`);
            if(clickedTab) clickedTab.classList.add('active');
            
            const targetContent = document.getElementById(tab);
            if(targetContent) targetContent.classList.add('active');
        }

        // Live Search Logic
        function searchUsers() {
            const input = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('#usersTable tbody tr');
            
            rows.forEach(row => {
                // Combine text from relevant columns (Name, Email, Phone, City)
                const text = Array.from(row.cells).slice(1, 5).map(c => c.textContent).join(' ').toLowerCase();
                row.style.display = text.includes(input) ? '' : 'none';
            });
        }

        // Open Modal and Fill Data
        function editUser(user) {
            document.getElementById('edit_id').value = user.user_id;
            document.getElementById('edit_name').value = user.u_name;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_phone').value = user.phone_no;
            document.getElementById('edit_city').value = user.city;
            document.getElementById('editModal').style.display = 'flex';
        }

        // Close Modal
        function closeModal() {
            document.getElementById('editModal').style.display = 'none';
        }

        // Switch to Activity Tab and Select User
        function viewActivity(userId) {
            openTab('activity');
            const select = document.getElementById('userSelect');
            select.value = userId;
            // Trigger the load function manually
            loadActivity();
            // Scroll to top of tab
            document.getElementById('activity').scrollIntoView({behavior: 'smooth'});
        }

        // AJAX: Fetch User Activity
        function loadActivity() {
            const userId = document.getElementById('userSelect').value;
            const container = document.getElementById('activityContainer');
            
            if (!userId) {
                container.innerHTML = `
                <div class="text-center py-10 text-gray-400">
                    <i class="fas fa-mouse-pointer text-4xl mb-3"></i>
                    <p>Select a user from the dropdown above to see details.</p>
                </div>`;
                return;
            }

            // Show Loading Spinner
            container.innerHTML = '<p class="loading"><i class="fas fa-spinner fa-spin fa-2x"></i><br><br>Loading user activity...</p>';

            // Fetch Data
            fetch(`admin_user.php?ajax_activity=${userId}`)
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.text();
                })
                .then(html => {
                    container.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error:', error);
                    container.innerHTML = '<p class="text-red-600 text-center py-10">Error loading data. Please try again.</p>';
                });
        }

        // Close Modal when clicking outside
        window.onclick = function(e) {
            const modal = document.getElementById('editModal');
            if (e.target === modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>