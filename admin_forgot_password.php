<?php
// =============================================================================
// admin_forgot_password.php - Admin Password Reset Flow
// =============================================================================
session_start();
include "db.php";
require_once "mail_helper.php";

$error = "";
$message = "";

// Ensure reset columns exist in admins table
try {
    if ($pdo) {
        $cols = $pdo->query("SHOW COLUMNS FROM admins LIKE 'reset_code'")->fetch();
        if (!$cols) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN reset_code VARCHAR(10) NULL, ADD COLUMN reset_expires DATETIME NULL");
        }
    } elseif ($conn) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM admins LIKE 'reset_code'");
        if ($res && mysqli_num_rows($res) === 0) {
            @mysqli_query($conn, "ALTER TABLE admins ADD COLUMN reset_code VARCHAR(10) NULL, ADD COLUMN reset_expires DATETIME NULL");
        }
    }
} catch (Exception $e) {}

if (isset($_GET['action']) && $_GET['action'] === 'cancel') {
    unset($_SESSION['admin_reset_email'], $_SESSION['admin_reset_notice']);
    header("Location: admin_forgot_password.php");
    exit();
}

$current_step = 1;
if (isset($_GET['step']) && $_GET['step'] === 'verify' && !empty($_SESSION['admin_reset_email'])) {
    $current_step = 2;
    if (!empty($_SESSION['admin_reset_notice'])) {
        $message = $_SESSION['admin_reset_notice'];
        unset($_SESSION['admin_reset_notice']);
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'resend' && !empty($_SESSION['admin_reset_email'])) {
    $target_email = $_SESSION['admin_reset_email'];
    $admin = null;

    if ($pdo) {
        $stmt = $pdo->prepare("SELECT admin_id, full_name, email FROM admins WHERE email = ? LIMIT 1");
        $stmt->execute([$target_email]);
        $admin = $stmt->fetch();
    } elseif ($conn) {
        $stmt = mysqli_prepare($conn, "SELECT admin_id, full_name, email FROM admins WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $target_email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $admin = mysqli_fetch_assoc($res);
    }

    if ($admin && !empty($admin['email'])) {
        $new_code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $expires = date('Y-m-d H:i:s', time() + (15 * 60));

        if ($pdo) {
            $up = $pdo->prepare("UPDATE admins SET reset_code = ?, reset_expires = ? WHERE admin_id = ?");
            $up->execute([$new_code, $expires, $admin['admin_id']]);
        } elseif ($conn) {
            $up = mysqli_prepare($conn, "UPDATE admins SET reset_code = ?, reset_expires = ? WHERE admin_id = ?");
            mysqli_stmt_bind_param($up, "ssi", $new_code, $expires, $admin['admin_id']);
            mysqli_stmt_execute($up);
        }

        $mail_result = send_password_reset_code($admin['email'], $admin['full_name'], $new_code);
        if ($mail_result['success']) {
            $message = "A new verification code has been sent to your Gmail inbox.";
        } else {
            $error = $mail_result['message'];
        }
        $current_step = 2;
    } else {
        unset($_SESSION['admin_reset_email'], $_SESSION['admin_reset_notice']);
        header("Location: admin_forgot_password.php");
        exit();
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btn_request_code'])) {
    $email = is_string($_POST["email"] ?? null) ? trim($_POST["email"]) : "";

    if ($email === "") {
        $error = "Please enter your registered Gmail address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!$pdo && !$conn) {
        $error = "Database connection error.";
    } else {
        $admin = null;
        if ($pdo) {
            $stmt = $pdo->prepare("SELECT admin_id, full_name, email FROM admins WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $admin = $stmt->fetch();
        } elseif ($conn) {
            $stmt = mysqli_prepare($conn, "SELECT admin_id, full_name, email FROM admins WHERE email = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $admin = mysqli_fetch_assoc($res);
        }

        if ($admin && !empty($admin['email'])) {
            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $expires = date('Y-m-d H:i:s', time() + (15 * 60));

            if ($pdo) {
                $up = $pdo->prepare("UPDATE admins SET reset_code = ?, reset_expires = ? WHERE admin_id = ?");
                $up->execute([$code, $expires, $admin['admin_id']]);
            } elseif ($conn) {
                $up = mysqli_prepare($conn, "UPDATE admins SET reset_code = ?, reset_expires = ? WHERE admin_id = ?");
                mysqli_stmt_bind_param($up, "ssi", $code, $expires, $admin['admin_id']);
                mysqli_stmt_execute($up);
            }

            $mail_res = send_password_reset_code($admin['email'], $admin['full_name'], $code);

            if ($mail_res['success']) {
                $_SESSION['admin_reset_email'] = $admin['email'];
                $_SESSION['admin_reset_notice'] = "A 6-digit verification code has been sent to your Gmail (" . htmlspecialchars($admin['email']) . "). Please check your inbox.";
                header("Location: admin_forgot_password.php?step=verify");
                exit();
            } else {
                $error = $mail_res['message'];
            }
        } else {
            $error = "No admin account was found with that Gmail address.";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btn_reset_password'])) {
    $target_email     = $_SESSION['admin_reset_email'] ?? '';
    $entered_code     = is_string($_POST["code"] ?? null) ? trim($_POST["code"]) : "";
    $new_password     = is_string($_POST["new_password"] ?? null) ? $_POST["new_password"] : "";
    $confirm_password = is_string($_POST["confirm_password"] ?? null) ? $_POST["confirm_password"] : "";

    $current_step = 2;

    if ($target_email === "") {
        header("Location: admin_forgot_password.php");
        exit();
    } elseif ($entered_code === "") {
        $error = "Please enter the 6-digit verification code.";
    } elseif (strlen($new_password) < 8) {
        $error = "New password must be at least 8 characters long.";
    } elseif ($new_password !== $confirm_password) {
        $error = "New password and confirmation password do not match.";
    } else {
        $admin = null;
        if ($pdo) {
            $stmt = $pdo->prepare("SELECT admin_id, reset_code, reset_expires FROM admins WHERE email = ? LIMIT 1");
            $stmt->execute([$target_email]);
            $admin = $stmt->fetch();
        } elseif ($conn) {
            $stmt = mysqli_prepare($conn, "SELECT admin_id, reset_code, reset_expires FROM admins WHERE email = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "s", $target_email);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $admin = mysqli_fetch_assoc($res);
        }

        if (!$admin) {
            $error = "Admin record not found. Please start over.";
        } else {
            $db_code = trim((string)($admin['reset_code'] ?? ''));
            $expires = $admin['reset_expires'] ?? null;
            $now = date('Y-m-d H:i:s');

            if ($db_code === "" || $db_code !== $entered_code) {
                $error = "The verification code you entered is invalid.";
            } elseif ($expires && $expires < $now) {
                $error = "This verification code has expired. Please click 'Resend Code'.";
            } else {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);

                if ($pdo) {
                    $up = $pdo->prepare("UPDATE admins SET password = ?, reset_code = NULL, reset_expires = NULL WHERE admin_id = ?");
                    $up->execute([$hashed, $admin['admin_id']]);
                } elseif ($conn) {
                    $up = mysqli_prepare($conn, "UPDATE admins SET password = ?, reset_code = NULL, reset_expires = NULL WHERE admin_id = ?");
                    mysqli_stmt_bind_param($up, "si", $hashed, $admin['admin_id']);
                    mysqli_stmt_execute($up);
                }

                unset($_SESSION['admin_reset_email'], $_SESSION['admin_reset_notice']);
                header("Location: admin.php?msg=reset_success");
                exit();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Forgot Password - BarangayGo</title>
    <link rel="stylesheet" href="styles.css?v=1796827805">
    <style>
        body.page-center { background-color: #f8fafc; }
        .form-box { background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
        .otp-input { text-align: center; letter-spacing: 6px; font-size: 1.35rem; font-weight: 700; font-family: 'Consolas', 'Courier New', monospace; background-color: #ffffff; color: #0f172a; border: 1.5px solid #cbd5e1; }
        .step-info { background-color: #f1f5f9; border: 1px solid #e2e8f0; border-radius: var(--radius); padding: 12px 14px; font-size: 0.85rem; color: #334155; margin-bottom: 16px; line-height: 1.5; }
        .forgot-logo-container { text-align: center; margin-bottom: 16px; }
        .forgot-logo-img { max-height: 65px; width: auto; object-fit: contain; display: inline-block; }
    </style>
</head>
<body class="page-center">

<div class="form-box" style="max-width: 440px; width: 100%;">
    <div class="forgot-logo-container">
        <img src="barangaygo/barangaygo-hero.png" alt="BarangayGo Logo" class="forgot-logo-img">
    </div>

    <h1>ADMIN PASSWORD RESET</h1>

    <?php if ($current_step === 1): ?>
        <p class="sub">Enter your registered Admin Gmail address and we will send a 6-digit verification code to reset your password.</p>
    <?php else: ?>
        <p class="sub">Enter the 6-digit code sent to your Gmail inbox and create your new secure password.</p>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <p class="message" role="alert"><?= htmlspecialchars($error, ENT_QUOTES); ?></p>
    <?php endif; ?>

    <?php if ($message !== ""): ?>
        <p class="success" role="alert"><?= htmlspecialchars($message, ENT_QUOTES); ?></p>
    <?php endif; ?>

    <?php if ($current_step === 1): ?>
        <form action="admin_forgot_password.php" method="post">
            <div class="field">
                <label for="email" style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">Admin Gmail Address</label>
                <input type="email" id="email" name="email" placeholder="admin@gmail.com" autocomplete="email" required autofocus>
            </div>

            <div class="field login-action" style="margin-top: 20px;">
                <button type="submit" name="btn_request_code" class="btn-block">SEND VERIFICATION CODE</button>
            </div>

            <div class="field" style="margin-top: 16px; text-align: center;">
                <a href="admin.php" class="forgot-link">← Back to Admin Login</a>
            </div>
        </form>
    <?php else: ?>
        <div class="step-info">
            Verification code sent to Gmail:<br>
            <strong style="color: #0f172a; word-break: break-all;"><?= htmlspecialchars($_SESSION['admin_reset_email'] ?? '', ENT_QUOTES); ?></strong>
            <div style="margin-top: 6px;">
                <a href="admin_forgot_password.php?action=cancel" style="font-size: 0.8rem; color: #6d4df2; text-decoration: underline;">Change Gmail address</a>
            </div>
        </div>

        <form action="admin_forgot_password.php?step=verify" method="post">
            <div class="field">
                <label for="code" style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">6-Digit Verification Code</label>
                <input type="text" id="code" name="code" class="otp-input" placeholder="000000" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required autofocus>
            </div>

            <div class="field" style="margin-top: 14px;">
                <label for="new_password" style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">New Password (min. 8 characters)</label>
                <input type="password" id="new_password" name="new_password" placeholder="Enter new password" minlength="8" autocomplete="new-password" required>
            </div>

            <div class="field" style="margin-top: 14px;">
                <label for="confirm_password" style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">Confirm New Password</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-type new password" minlength="8" autocomplete="new-password" required>
            </div>

            <div class="field login-action" style="margin-top: 20px;">
                <button type="submit" name="btn_reset_password" class="btn-block">RESET PASSWORD</button>
            </div>

            <div class="field" style="margin-top: 16px; display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem;">
                <a href="admin_forgot_password.php?action=resend" class="forgot-link">Resend Code</a>
                <a href="admin.php" class="forgot-link">Back to Admin Login</a>
            </div>
        </form>
    <?php endif; ?>
</div>

</body>
</html>
