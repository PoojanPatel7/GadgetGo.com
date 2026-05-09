<?php
// ==========================================
// 1. SYSTEM CONFIGURATION & SETUP
// ==========================================
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// Enable Error Reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Prevent Timeout during bulk sending
if (function_exists('set_time_limit')) {
    set_time_limit(300); // 5 minutes
}

define('BASE_PATH', __DIR__ . '/');

// Check Required Files
if (!file_exists(BASE_PATH . 'db.php')) die("<div style='color:red;padding:20px;font-family:sans-serif;'><strong>Error:</strong> db.php is missing.</div>");
require_once BASE_PATH . 'db.php';

$mailerFiles = ['PHPMailer/src/Exception.php', 'PHPMailer/src/PHPMailer.php', 'PHPMailer/src/SMTP.php'];
foreach ($mailerFiles as $f) {
    if (!file_exists(BASE_PATH . $f)) die("<div style='color:red;padding:20px;font-family:sans-serif;'><strong>Error:</strong> $f is missing.</div>");
    require_once BASE_PATH . $f;
}

session_start();
$DAILY_LIMIT = 500; 

// ==========================================
// 2. AUTHENTICATION
// ==========================================
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin/login.php");
    exit();
}
$isLoggedIn = true;
$active_page = 'email_marketing';

// Handle logout is done by main admin

if (isset($_POST['action']) && $_POST['action'] === 'delete_history' && isset($_POST['hist_id'])) {
    if ($conn) {
        $hid = intval($_POST['hist_id']);
        $conn->query("DELETE FROM email_history WHERE history_id = $hid");
        header("Location: index.php?msg=deleted");
        exit;
    }
}

// ==========================================
// 3. BACKEND LOGIC
// ==========================================
$alertMsg = '';
$alertType = '';
$sentToday = 0;
$limitPercent = 0;
$users = [];
$history = [];

if (isset($_GET['msg']) && $_GET['msg'] == 'deleted') {
    $alertMsg = "Record deleted successfully."; $alertType = "success";
}

if ($isLoggedIn && $conn) {
    // DB Setup
    $conn->query("CREATE TABLE IF NOT EXISTS email_history (history_id INT AUTO_INCREMENT PRIMARY KEY, subject VARCHAR(255), body_content TEXT, poster_path VARCHAR(255), gallery_html TEXT, recipients_count INT, recipients_data LONGTEXT, sent_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
    $cols = $conn->query("SHOW COLUMNS FROM email_history");
    $existing = [];
    while($c=$cols->fetch_assoc()) $existing[]=$c['Field'];
    if(!in_array('recipients_data',$existing)) $conn->query("ALTER TABLE email_history ADD COLUMN recipients_data LONGTEXT");
    if(!in_array('gallery_html',$existing)) $conn->query("ALTER TABLE email_history ADD COLUMN gallery_html TEXT");

    // Limits
    $dRes = $conn->query("SELECT SUM(recipients_count) as total FROM email_history WHERE DATE(sent_at) = CURDATE()");
    $sentToday = ($dRes->fetch_assoc()['total']) ?? 0;
    $limitPercent = ($sentToday / $DAILY_LIMIT) * 100;

    // Process Campaign
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['process_campaign'])) {
        $isDraft = isset($_POST['save_draft_mode']) && $_POST['save_draft_mode'] === '1';
        $recipients = [];

        if (!$isDraft) {
            if (isset($_POST['send_to_all'])) {
                $r = $conn->query("SELECT user_id, u_name, email FROM user");
                while($row=$r->fetch_assoc()) $recipients[]=$row;
            } elseif (isset($_POST['users'])) {
                $ids = implode(',', array_map('intval', $_POST['users']));
                if($ids) {
                    $r = $conn->query("SELECT user_id, u_name, email FROM user WHERE user_id IN ($ids)");
                    while($row=$r->fetch_assoc()) $recipients[]=$row;
                }
            }
        }

        if (!$isDraft && ($sentToday + count($recipients)) > $DAILY_LIMIT) {
            $alertMsg = "Daily limit exceeded."; $alertType = "danger";
        } elseif (!$isDraft && empty($recipients)) {
            $alertMsg = "No recipients selected. Use the search box to find users."; $alertType = "warning";
        } else {
            $upDir = 'uploads/';
            if(!is_dir($upDir)) mkdir($upDir, 0755, true);
            
            $subj = $_POST['subject'];
            $body = $_POST['body_content'];
            
            // Poster
            $postUrl = $_POST['existing_poster_path'] ?? null;
            if (isset($_FILES['poster_image']) && $_FILES['poster_image']['error']==0) {
                $f = time().'_m_'.basename($_FILES['poster_image']['name']);
                if(move_uploaded_file($_FILES['poster_image']['tmp_name'], $upDir.$f)) {
                    $proto = (isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']=='on'?'https':'http');
                    $postUrl = "$proto://$_SERVER[HTTP_HOST]".dirname($_SERVER['PHP_SELF'])."/$upDir$f";
                }
            }
            $postHtml = $postUrl ? "<div style='text-align:center;margin-bottom:20px;'><img src='$postUrl' style='max-width:100%;border-radius:8px;'></div>" : "";

            // Gallery
            $galHtml = "";
            if (isset($_FILES['gallery_images'])) {
                $c = count($_FILES['gallery_images']['name']);
                for($i=0;$i<$c;$i++) {
                    if($_FILES['gallery_images']['error'][$i]==0) {
                        $f = time()."_g_{$i}_".basename($_FILES['gallery_images']['name'][$i]);
                        if(move_uploaded_file($_FILES['gallery_images']['tmp_name'][$i], $upDir.$f)) {
                            $proto = (isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']=='on'?'https':'http');
                            $u = "$proto://$_SERVER[HTTP_HOST]".dirname($_SERVER['PHP_SELF'])."/$upDir$f";
                            $galHtml .= "<img src='$u' style='width:48%;margin:1%;border-radius:4px;display:inline-block;vertical-align:top;'>";
                        }
                    }
                }
            }
            $galBlock = $galHtml ? "<div style='margin-top:20px;text-align:center;'>$galHtml</div>" : ($_POST['existing_gallery_html'] ?? "");

            $count = 0;
            if (!$isDraft) {
                $mail = new PHPMailer(true);
                try {
                    // SERVER SETTINGS
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'panchasarapoojan2004@gmail.com'; // Your Email
                    $mail->Password   = 'dgek oxte mogm lmob';            // Your App Password
                    
                    // Switch to TLS / 587 (Often more compatible with shared hosts)
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587; 

                    $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo');
                    $mail->addReplyTo('panchasarapoojan2004@gmail.com', 'GadgetGo Support');
                    
                    $mail->isHTML(true);
                    $mail->Subject = $subj;

                    // Header styling
                    $brandHeader = "
                    <div style='background:white;padding:25px;text-align:center;border-bottom:1px solid #eee;'>
                        <h1 style=\"font-family: 'Arial Black', sans-serif; color: #3949fd; font-size: 32px; margin: 0; text-transform: uppercase; letter-spacing: 1px;\">GadgetGo</h1>
                    </div>";

                    foreach($recipients as $u) {
                        $mail->clearAddresses();
                        $mail->addAddress($u['email'], $u['u_name']);
                        
                        // Plain text version for spam filters
                        $mail->AltBody = "Hello {$u['u_name']},\n\n$subj\n\nVisit our store: http://gadgetgo.free.nf/go/user/home.php";

                        $mail->Body = "
                        <div style='background:#f4f6f9;padding:40px 0;font-family:sans-serif;'>
                            <div style='max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 10px 25px rgba(0,0,0,0.05);'>
                                $brandHeader
                                <div style='padding:30px;'>
                                    <p style='font-size:18px;color:#1e293b;margin-top:0;'>Hi <strong>{$u['u_name']}</strong>,</p>
                                    $postHtml
                                    <div style='color:#475569;line-height:1.6;font-size:16px;'>$body</div>
                                    $galBlock
                                    <div style='text-align:center;margin-top:40px;'>
                                        <a href='http://gadgetgo.free.nf/go/user/home.php' style='background:#3949fd;color:white;padding:14px 30px;text-decoration:none;border-radius:8px;font-weight:bold;font-size:16px;display:inline-block;box-shadow:0 4px 15px rgba(57, 73, 253, 0.3);'>Visit Store</a>
                                    </div>
                                </div>
                                <div style='background:#f8fafc;padding:20px;text-align:center;font-size:12px;color:#94a3b8;border-top:1px solid #e2e8f0;'>
                                    &copy; ".date('Y')." GadgetGo. All rights reserved.
                                </div>
                            </div>
                        </div>";
                        
                        $mail->send();
                        $count++;
                        // Small pause to be polite to the server
                        usleep(200000); // 0.2 seconds
                    }
                    $alertMsg = "Campaign sent to $count users!"; $alertType = "success";
                } catch (Exception $e) {
                    $alertMsg = "<strong>Mailer Error:</strong> ".$mail->ErrorInfo; $alertType = "danger";
                }
            } else {
                $alertMsg = "Draft Saved."; $alertType = "info";
            }

            // Save History
            $jRec = json_encode($recipients);
            $stmt = $conn->prepare("INSERT INTO email_history (subject, body_content, poster_path, gallery_html, recipients_count, recipients_data) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssis", $subj, $body, $postUrl, $galBlock, $count, $jRec);
            $stmt->execute();

            if(!$isDraft) {
                $sentToday += $count;
                $limitPercent = ($sentToday / $DAILY_LIMIT) * 100;
            }
        }
    }

    $uRes = $conn->query("SELECT user_id, u_name, email FROM user ORDER BY u_name ASC");
    if($uRes) while($r=$uRes->fetch_assoc()) $users[]=$r;
    $hRes = $conn->query("SELECT * FROM email_history ORDER BY sent_at DESC");
    if($hRes) while($r=$hRes->fetch_assoc()) $history[]=$r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Marketing | Admin</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.tiny.cloud/1/1kzxysl2gety620b3ekkiqsfxbwcz8rruhi6ykyttnh6nq6a/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>

    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'] },
                    colors: { primary: {"50":"#eff6ff","100":"#dbeafe","200":"#bfdbfe","300":"#93c5fd","400":"#60a5fa","500":"#3b82f6","600":"#2563eb","700":"#1d4ed8","800":"#1e40af","900":"#1e3a8a","950":"#172554"} }
                }
            }
        }
    </script>

    <style>
        .glass-card { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.4); }
        .dark .glass-card { background: rgba(30, 41, 59, 0.7); border-color: rgba(255, 255, 255, 0.05); }
        .sidebar-transition { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .sidebar-overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); z-index: 40; opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .sidebar-overlay.active { opacity: 1; visibility: visible; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
        .dark .custom-scrollbar::-webkit-scrollbar-thumb { background: #475569; }
        .tab-btn.active { color: #3949fd; border-bottom: 2px solid #3949fd; }
        .dark .tab-btn.active { color: #60a5fa; border-bottom: 2px solid #60a5fa; }
        .user-item.selected { background-color: #eff6ff; border-left: 3px solid #3949fd; }
        .dark .user-item.selected { background-color: rgba(57, 73, 253, 0.15); border-left: 3px solid #60a5fa; }
    </style>
</head>
<body class="bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200 transition-colors duration-200 min-h-screen flex flex-col font-sans">

<?php include '../admin/admin_sidebar.php'; ?>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="sidebar-transition lg:pl-[280px] flex flex-col min-h-screen w-full relative z-10">
    
    <!-- Header -->
    <header class="sticky top-0 z-30 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border-b border-slate-200 dark:border-slate-800 h-20 flex items-center justify-between px-4 sm:px-8 transition-colors duration-200">
        <div class="flex items-center gap-4">
            <button id="mobileMenuBtn" class="lg:hidden w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center hover:bg-emerald-500 hover:text-white transition-colors focus:outline-none">
                <i class="fas fa-bars text-lg"></i>
            </button>
            <div class="hidden md:flex flex-col">
                <h2 class="text-lg font-extrabold text-slate-900 dark:text-white leading-tight">Email Marketing</h2>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Manage and send email campaigns</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
             <button onclick="window.location.reload()" title="Refresh" class="text-slate-500 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400 transition-colors w-10 h-10 rounded-full flex items-center justify-center bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 border border-slate-200 dark:border-slate-700">
                <i class="fas fa-sync-alt"></i>
            </button>
        </div>
    </header>

    <!-- Main Content -->
    <main class="p-4 sm:p-8 flex-1">
        
        <?php if($alertMsg): ?>
            <script>Swal.fire({icon: '<?php echo $alertType==="danger"?"error":$alertType; ?>', title: 'System Message', html: `<?php echo $alertMsg; ?>`, confirmButtonColor: '#3949fd'});</script>
        <?php endif; ?>

        <!-- Controls Bar / Limit -->
        <div class="flex flex-col xl:flex-row justify-between items-start xl:items-center mb-8 gap-4 glass-card p-5 rounded-3xl shadow-sm relative z-20">
            <div class="flex items-center gap-4 w-full xl:w-auto">
                <div class="w-12 h-12 shrink-0 rounded-full bg-primary-100 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 flex items-center justify-center text-xl shadow-inner">
                    <i class="fas fa-paper-plane"></i>
                </div>
                <div>
                    <h3 class="text-2xl font-extrabold text-slate-900 dark:text-white"><?php echo $sentToday; ?> <span class="text-sm font-medium text-slate-500 dark:text-slate-400">/ <?php echo $DAILY_LIMIT; ?> sent today</span></h3>
                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Daily limit usage</p>
                </div>
            </div>
            
            <div class="w-full xl:w-1/3">
                <div class="flex justify-between items-center mb-1">
                    <span class="text-xs font-bold text-slate-500 uppercase">Capacity</span>
                    <span class="text-xs font-bold <?php echo ($limitPercent>90)?'text-red-500':'text-emerald-500'; ?>"><?php echo round($limitPercent);?>%</span>
                </div>
                <div class="w-full bg-slate-200 dark:bg-slate-700 rounded-full h-2.5">
                    <div class="bg-primary-600 h-2.5 rounded-full" style="width: <?php echo $limitPercent;?>%"></div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex border-b border-slate-200 dark:border-slate-700 mb-6">
            <button onclick="switchTab('compose')" id="tabBtn-compose" class="tab-btn active px-6 py-3 font-semibold text-sm text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
                <i class="fas fa-pen-nib mr-2"></i> Compose Campaign
            </button>
            <button onclick="switchTab('history')" id="tabBtn-history" class="tab-btn px-6 py-3 font-semibold text-sm text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
                <i class="fas fa-history mr-2"></i> Campaign History
            </button>
        </div>

        <!-- Compose Pane -->
        <div id="pane-compose" class="block">
            <form method="POST" enctype="multipart/form-data" id="mainForm">
                <input type="hidden" name="process_campaign" value="1">
                <input type="hidden" name="save_draft_mode" id="draftMode" value="0">
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Left: Editor -->
                    <div class="glass-card rounded-3xl p-6 shadow-sm flex flex-col gap-5">
                        <h4 class="font-bold text-lg text-slate-800 dark:text-white border-b border-slate-200 dark:border-slate-700 pb-3"><i class="fas fa-edit text-primary-500 mr-2"></i>Content Editor</h4>
                        
                        <div>
                            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Subject Line</label>
                            <input type="text" name="subject" id="inpSub" placeholder="e.g. Huge Discounts Inside!" oninput="liveUpd()" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Header Image (Poster)</label>
                            <input type="file" name="poster_image" id="inpPost" accept="image/*" onchange="liveUpd()" class="w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:file:bg-slate-700 dark:file:text-slate-200">
                            <input type="hidden" name="existing_poster_path" id="exPost">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Message Body</label>
                            <div class="bg-white dark:bg-slate-800 rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700">
                                <textarea id="editor" name="body_content"></textarea>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Gallery Images</label>
                            <input type="file" name="gallery_images[]" id="inpGal" multiple accept="image/*" onchange="liveUpd()" class="w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 dark:file:bg-slate-700 dark:file:text-slate-200">
                            <input type="hidden" name="existing_gallery_html" id="exGalHtml">
                        </div>
                    </div>

                    <!-- Right: Audience & Preview -->
                    <div class="flex flex-col gap-6">
                        
                        <!-- Audience -->
                        <div class="glass-card rounded-3xl p-6 shadow-sm flex flex-col h-1/2">
                            <h4 class="font-bold text-lg text-slate-800 dark:text-white border-b border-slate-200 dark:border-slate-700 pb-3 mb-4"><i class="fas fa-users text-indigo-500 mr-2"></i>Audience</h4>
                            
                            <div class="relative mb-3">
                                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                                <input type="text" id="userSearch" placeholder="Search users by name or email..." class="w-full pl-10 pr-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-sm focus:outline-none focus:border-primary-500 transition-colors">
                            </div>
                            
                            <label class="flex items-center gap-2 mb-3 cursor-pointer">
                                <input type="checkbox" id="selAll" class="w-4 h-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                                <span class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Select All Visible</span>
                            </label>

                            <div class="flex-1 overflow-y-auto custom-scrollbar border border-slate-200 dark:border-slate-700 rounded-xl bg-white/50 dark:bg-slate-800/30">
                                <?php foreach($users as $u): ?>
                                    <label class="user-item flex items-center gap-3 p-3 border-b border-slate-100 dark:border-slate-700/50 cursor-pointer transition-colors border-l-4 border-l-transparent">
                                        <input type="checkbox" name="users[]" value="<?php echo $u['user_id']; ?>" data-name="<?php echo htmlspecialchars($u['u_name']); ?>" data-email="<?php echo htmlspecialchars($u['email']); ?>" class="u-chk w-4 h-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                                        <div class="w-8 h-8 rounded-full bg-primary-100 dark:bg-primary-900/50 text-primary-700 dark:text-primary-300 flex items-center justify-center font-bold text-sm shrink-0">
                                            <?php echo strtoupper(substr($u['u_name'],0,1)); ?>
                                        </div>
                                        <div class="overflow-hidden">
                                            <div class="font-bold text-sm text-slate-800 dark:text-slate-200 truncate u-name"><?php echo htmlspecialchars($u['u_name']); ?></div>
                                            <div class="text-xs text-slate-500 dark:text-slate-400 truncate u-email"><?php echo htmlspecialchars($u['email']); ?></div>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <div class="grid grid-cols-2 gap-3 mt-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onclick="saveDraft()" class="py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 font-bold text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                                    <i class="fas fa-save mr-2"></i>Save Draft
                                </button>
                                <button type="button" onclick="preSend()" class="py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white font-bold text-sm shadow-md shadow-primary-500/30 transition-all hover:-translate-y-0.5">
                                    <i class="fas fa-paper-plane mr-2"></i>Launch
                                </button>
                            </div>
                        </div>

                        <!-- Live Preview -->
                        <div class="glass-card rounded-3xl p-6 shadow-sm flex flex-col h-1/2">
                            <div class="flex justify-between items-center border-b border-slate-200 dark:border-slate-700 pb-3 mb-4">
                                <h4 class="font-bold text-lg text-slate-800 dark:text-white"><i class="fas fa-mobile-screen text-emerald-500 mr-2"></i>Live Preview</h4>
                                <span class="px-2 py-1 bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 rounded-lg text-xs font-bold animate-pulse">Live</span>
                            </div>
                            
                            <div class="flex-1 bg-slate-100 dark:bg-slate-800 rounded-2xl p-4 overflow-hidden flex justify-center items-center">
                                <div class="w-full max-w-[320px] h-full bg-white dark:bg-slate-900 rounded-[2rem] border-8 border-slate-800 dark:border-slate-950 shadow-xl overflow-hidden relative flex flex-col">
                                    <div class="absolute top-0 left-1/2 -translate-x-1/2 w-1/3 h-4 bg-slate-800 dark:bg-slate-950 rounded-b-lg z-10"></div>
                                    <div id="livePrevContent" class="flex-1 overflow-y-auto custom-scrollbar w-full bg-white text-slate-800 pb-10"></div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </form>
        </div>

        <!-- History Pane -->
        <div id="pane-history" class="hidden">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php foreach($history as $h): 
                    $s=addslashes(htmlspecialchars($h['subject'])); $b=base64_encode($h['body_content']); $g=base64_encode($h['gallery_html']??''); $p=$h['poster_path']; $r=htmlspecialchars($h['recipients_data']??'[]'); $hid=$h['history_id']; $isDraft=($h['recipients_count']==0);
                ?>
                <div class="glass-card rounded-2xl overflow-hidden hover:-translate-y-1 transition-all duration-300 shadow-sm hover:shadow-xl flex flex-col">
                    <div class="p-5 border-b border-slate-200 dark:border-slate-700 flex justify-between items-start bg-white/40 dark:bg-slate-800/40">
                        <div class="flex-1 min-w-0 pr-2">
                            <h3 class="text-lg font-bold text-slate-900 dark:text-white truncate"><?php echo htmlspecialchars($h['subject']); ?></h3>
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-1"><i class="far fa-clock mr-1"></i><?php echo date('M d, Y h:i A', strtotime($h['sent_at'])); ?></p>
                        </div>
                        <?php if($isDraft): ?>
                            <span class="px-2 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-400">DRAFT</span>
                        <?php else: ?>
                            <span class="px-2 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400">SENT</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="p-5 flex-1 flex flex-col justify-between">
                        <div class="mb-4">
                            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100 mb-1"><?php echo $h['recipients_count']; ?></div>
                            <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Recipients</div>
                            <?php if(!$isDraft): ?>
                                <button onclick="viewList('<?php echo $r; ?>')" class="text-xs text-primary-600 dark:text-primary-400 hover:underline mt-2 font-medium">View Audience List</button>
                            <?php endif; ?>
                        </div>
                        
                        <div class="grid grid-cols-3 gap-2">
                            <button onclick="prevHist('<?php echo $s; ?>','<?php echo $b; ?>','<?php echo $p; ?>','<?php echo $g; ?>')" class="py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors flex items-center justify-center" title="Preview">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button onclick="editHist('<?php echo $s; ?>','<?php echo $b; ?>','<?php echo $p; ?>','<?php echo $g; ?>')" class="py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-primary-900/20 transition-colors flex items-center justify-center" title="Edit/Reuse">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button onclick="askDelete(<?php echo $hid; ?>, '<?php echo $s; ?>', '<?php echo $r; ?>', '<?php echo $b; ?>', '<?php echo $p; ?>', '<?php echo $g; ?>')" class="py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors flex items-center justify-center" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if(empty($history)): ?>
                <div class="text-center py-20 text-slate-500">
                    <i class="fas fa-inbox text-4xl mb-3 opacity-50"></i>
                    <p>No campaign history found.</p>
                </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<!-- Modals -->
<!-- Confirm Send Modal -->
<div id="modConf" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 opacity-0 transition-opacity">
    <div class="bg-white dark:bg-slate-800 w-full max-w-4xl rounded-3xl shadow-2xl overflow-hidden flex flex-col md:flex-row max-h-[90vh] transform scale-95 transition-transform" id="modConfContent">
        <div class="w-full md:w-1/3 border-r border-slate-200 dark:border-slate-700 flex flex-col h-full bg-slate-50 dark:bg-slate-800/50">
            <div class="p-6 border-b border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800">
                <h3 class="font-bold text-lg text-slate-900 dark:text-white">Confirm Campaign</h3>
                <div class="mt-3 px-3 py-2 bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300 rounded-xl text-sm font-bold flex items-center gap-2">
                    <i class="fas fa-users"></i> Targeting <span id="cCount">0</span> users
                </div>
            </div>
            <div class="flex-1 overflow-y-auto custom-scrollbar p-4">
                <h4 class="text-xs font-bold text-slate-500 uppercase mb-3">Recipients</h4>
                <div id="cList" class="space-y-2"></div>
            </div>
        </div>
        <div class="w-full md:w-2/3 p-6 bg-slate-100 dark:bg-slate-900 flex flex-col items-center">
            <h4 class="font-bold text-slate-700 dark:text-slate-300 mb-4">Email Preview</h4>
            <div class="w-full max-w-[320px] h-[500px] bg-white dark:bg-slate-900 rounded-[2rem] border-8 border-slate-800 dark:border-slate-950 shadow-xl overflow-hidden relative">
                <div class="absolute top-0 left-1/2 -translate-x-1/2 w-1/3 h-4 bg-slate-800 dark:bg-slate-950 rounded-b-lg z-10"></div>
                <div id="cPrev" class="h-full overflow-y-auto custom-scrollbar pb-10 bg-white text-slate-800"></div>
            </div>
            <div class="mt-6 flex gap-4 w-full justify-center">
                <button onclick="closeModal('modConf')" class="px-6 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-800 transition-colors">Cancel</button>
                <button onclick="finalSend()" class="px-8 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white font-bold shadow-lg shadow-primary-500/30 transition-all hover:-translate-y-0.5"><i class="fas fa-rocket mr-2"></i>Send Now</button>
            </div>
        </div>
    </div>
</div>

<!-- Preview History Modal -->
<div id="modPrev" class="fixed inset-0 z-50 hidden bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4 opacity-0 transition-opacity">
    <div class="w-full max-w-[360px] flex flex-col items-center transform scale-95 transition-transform" id="modPrevContent">
        <div class="w-full h-[600px] bg-white dark:bg-slate-900 rounded-[2rem] border-8 border-slate-800 dark:border-slate-950 shadow-2xl overflow-hidden relative">
            <div class="absolute top-0 left-1/2 -translate-x-1/2 w-1/3 h-4 bg-slate-800 dark:bg-slate-950 rounded-b-lg z-10"></div>
            <div id="prevCon" class="h-full overflow-y-auto custom-scrollbar bg-white text-slate-800 pb-10"></div>
        </div>
        <button onclick="closeModal('modPrev')" class="mt-6 px-6 py-2.5 rounded-full bg-white text-slate-800 font-bold shadow-lg hover:bg-slate-100 transition-colors">Close Preview</button>
    </div>
</div>

<!-- Delete Confirm Modal -->
<div id="modDel" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 opacity-0 transition-opacity">
    <div class="bg-white dark:bg-slate-800 w-full max-w-md rounded-3xl shadow-2xl p-6 transform scale-95 transition-transform text-center" id="modDelContent">
        <div class="w-16 h-16 rounded-full bg-red-100 text-red-600 flex items-center justify-center text-3xl mx-auto mb-4">
            <i class="fas fa-exclamation-triangle"></i>
        </div>
        <h3 class="font-bold text-xl text-slate-900 dark:text-white mb-2">Delete Campaign?</h3>
        <p class="text-sm text-slate-500 dark:text-slate-400 mb-6">Are you sure you want to permanently delete this campaign history? This cannot be undone.</p>
        
        <form method="POST" class="flex gap-3 justify-center">
            <input type="hidden" name="action" value="delete_history">
            <input type="hidden" name="hist_id" id="dId">
            <button type="button" onclick="closeModal('modDel')" class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors flex-1">Cancel</button>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold shadow-lg shadow-red-500/30 transition-colors flex-1">Delete</button>
        </form>
    </div>
</div>

<!-- Audience List Modal -->
<div id="modList" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 opacity-0 transition-opacity">
    <div class="bg-white dark:bg-slate-800 w-full max-w-md rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[80vh] transform scale-95 transition-transform" id="modListContent">
        <div class="p-5 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center bg-slate-50 dark:bg-slate-800/50">
            <h3 class="font-bold text-lg text-slate-900 dark:text-white">Audience List</h3>
            <button onclick="closeModal('modList')" class="text-slate-400 hover:text-slate-600 dark:hover:text-white transition-colors"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div class="flex-1 overflow-y-auto custom-scrollbar p-0">
            <div id="vList" class="flex flex-col"></div>
        </div>
    </div>
</div>

<script>
    // Theme setup based on local storage or system preference
    if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.classList.add('dark');
    }

    // Sidebar Mobile Toggle
    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    const adminSidebar = document.getElementById('adminSidebar');
    
    if (mobileMenuBtn && sidebarOverlay && adminSidebar) {
        const toggleMenu = () => {
            adminSidebar.classList.toggle('show');
            sidebarOverlay.classList.toggle('active');
            document.body.style.overflow = adminSidebar.classList.contains('show') ? 'hidden' : '';
        };
        mobileMenuBtn.addEventListener('click', toggleMenu);
        sidebarOverlay.addEventListener('click', toggleMenu);
    }

    // TinyMCE Init
    tinymce.init({
        selector: '#editor', 
        height: 300,
        skin: (window.matchMedia("(prefers-color-scheme: dark)").matches ? "oxide-dark" : "oxide"),
        content_css: (window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "default"),
        plugins: 'preview searchreplace autolink code visualblocks image link media table charmap lists emoticons',
        toolbar: 'undo redo | bold italic | alignleft aligncenter alignright | bullist numlist | forecolor backcolor | image emoticons code',
        branding: false, menubar: false,
        setup: function(ed) { ed.on('keyup change', liveUpd); }
    });

    // Tab Switching
    function switchTab(tabId) {
        document.getElementById('pane-compose').style.display = tabId === 'compose' ? 'block' : 'none';
        document.getElementById('pane-history').style.display = tabId === 'history' ? 'block' : 'none';
        
        document.getElementById('tabBtn-compose').classList.toggle('active', tabId === 'compose');
        document.getElementById('tabBtn-history').classList.toggle('active', tabId === 'history');
    }

    // Search Logic
    document.getElementById('userSearch').addEventListener('input', function() {
        let filter = this.value.toLowerCase();
        document.querySelectorAll('.user-item').forEach(item => {
            let name = item.querySelector('.u-name').innerText.toLowerCase();
            let email = item.querySelector('.u-email').innerText.toLowerCase();
            item.style.display = (name.includes(filter) || email.includes(filter)) ? 'flex' : 'none';
        });
    });

    // Select All
    document.getElementById('selAll').addEventListener('change', function() {
        const isChecked = this.checked;
        document.querySelectorAll('.user-item').forEach(item => {
            if (item.style.display !== 'none') {
                const chk = item.querySelector('.u-chk');
                chk.checked = isChecked;
                if(isChecked) item.classList.add('selected'); else item.classList.remove('selected');
            }
        });
    });

    // Checkbox styling
    document.querySelectorAll('.u-chk').forEach(chk => {
        chk.addEventListener('change', function() {
            if(this.checked) this.closest('.user-item').classList.add('selected');
            else this.closest('.user-item').classList.remove('selected');
        });
    });

    // HTML Generator for Email Preview
    function genH(s,c,m,g) {
        return `<div style="font-family:sans-serif;background:#f8fafc;padding:0;min-height:100%;"><div style="background:#fff;"><div style="background:linear-gradient(135deg,#3949fd 0%,#2563eb 100%);padding:25px;text-align:center;"><h1 style="font-family:'Arial Black',sans-serif;color:white;font-size:24px;margin:0;text-transform:uppercase;letter-spacing:1px;">GadgetGo</h1></div><div style="padding:20px;"><h3 style="margin-top:0;font-size:18px;color:#1e293b;">${s}</h3>${m}<div style="line-height:1.6;color:#475569;font-size:14px;margin-bottom:20px;">${c}</div>${g}<div style="text-align:center;margin-top:25px;padding-bottom:20px;"><a href="#" style="background:#3949fd;color:white;padding:12px 24px;text-decoration:none;border-radius:8px;font-size:14px;font-weight:bold;display:inline-block;">Visit Store</a></div></div></div></div>`;
    }

    function liveUpd() {
        let s = document.getElementById('inpSub').value || 'Subject Line Preview';
        let c = tinymce.get('editor') ? tinymce.get('editor').getContent() : '';
        let read = (f)=>new Promise(r=>{let fr=new FileReader();fr.onload=e=>r(e.target.result);fr.readAsDataURL(f);});

        let mF = document.getElementById('inpPost').files[0];
        let ex = document.getElementById('exPost').value;
        let mH = ex ? `<img src="${ex}" style="width:100%;border-radius:8px;margin-bottom:15px;">` : '';
        let p1 = mF ? read(mF).then(u=>`<img src="${u}" style="width:100%;border-radius:8px;margin-bottom:15px;">`) : Promise.resolve(mH);

        let gF = document.getElementById('inpGal').files;
        let exG = document.getElementById('exGalHtml').value;
        let gH = exG || '';
        let p2 = gF.length ? Promise.all(Array.from(gF).map(f=>read(f).then(u=>`<img src="${u}" style="width:48%;margin:1%;border-radius:4px;display:inline-block;">`))).then(h=>`<div style="text-align:center;margin-top:15px;">${h.join('')}</div>`) : Promise.resolve(gH);

        Promise.all([p1, p2]).then(([m, g]) => {
            document.getElementById('livePrevContent').innerHTML = genH(s, c, m, g);
        });
    }
    
    // Initial update
    setTimeout(liveUpd, 1000);

    // Modal Helpers
    function openModal(id) {
        const modal = document.getElementById(id);
        const content = document.getElementById(id + 'Content');
        modal.classList.remove('hidden');
        // Trigger reflow
        void modal.offsetWidth;
        modal.classList.remove('opacity-0');
        if(content) { content.classList.remove('scale-95'); content.classList.add('scale-100'); }
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        const content = document.getElementById(id + 'Content');
        modal.classList.add('opacity-0');
        if(content) { content.classList.remove('scale-100'); content.classList.add('scale-95'); }
        setTimeout(() => { modal.classList.add('hidden'); }, 300);
    }

    function preSend() {
        let targets = [];
        document.querySelectorAll('.u-chk:checked').forEach(c=>{targets.push({n:c.dataset.name,e:c.dataset.email});});
        if(targets.length===0) { 
            Swal.fire({icon: 'warning', title: 'No Recipients', text: 'Please select at least one recipient.', confirmButtonColor: '#3949fd'}); 
            return; 
        }

        document.getElementById('cCount').innerText = targets.length;
        document.getElementById('cList').innerHTML = targets.map(t=>`<div class="flex justify-between items-center p-2 border-b border-slate-200 dark:border-slate-700 last:border-0"><span class="font-semibold text-slate-800 dark:text-slate-200 text-sm">${t.n}</span><span class="text-xs text-slate-500">${t.e}</span></div>`).join('');
        
        document.getElementById('cPrev').innerHTML = document.getElementById('livePrevContent').innerHTML;
        openModal('modConf');
    }

    function finalSend() { document.getElementById('draftMode').value='0'; document.getElementById('mainForm').submit(); }
    function saveDraft() { document.getElementById('draftMode').value='1'; document.getElementById('mainForm').submit(); }

    function editHist(s,c,p,g) {
        switchTab('compose');
        document.getElementById('inpSub').value=s;
        if(tinymce.get('editor')) tinymce.get('editor').setContent(atob(c));
        if(p) document.getElementById('exPost').value=p;
        if(g) document.getElementById('exGalHtml').value=atob(g);
        setTimeout(liveUpd, 500);
        window.scrollTo({top: 0, behavior: 'smooth'});
    }

    function prevHist(s,c,p,g) {
        let m = p ? `<img src="${p}" style="width:100%;border-radius:8px;margin-bottom:15px;">`:'';
        document.getElementById('prevCon').innerHTML=genH(s,atob(c),m,atob(g));
        openModal('modPrev');
    }

    function askDelete(id,s,r,c,p,g) {
        document.getElementById('dId').value=id;
        openModal('modDel');
    }

    function viewList(j) {
        let d=document.getElementById('vList'); d.innerHTML='';
        try { 
            const list = JSON.parse(j);
            if(list.length > 0) {
                list.forEach(u=>{
                    d.innerHTML+=`<div class="p-4 border-b border-slate-100 dark:border-slate-700/50 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors"><div class="font-bold text-sm text-slate-800 dark:text-slate-200">${u.u_name}</div><div class="text-xs text-slate-500 dark:text-slate-400 mt-1">${u.email}</div></div>`;
                });
            } else {
                d.innerHTML = '<div class="p-6 text-center text-slate-500">No recipients saved.</div>';
            }
        } catch(e){
            d.innerHTML = '<div class="p-6 text-center text-slate-500">Error parsing recipient list.</div>';
        }
        openModal('modList');
    }
</script>
</body>
</html>
