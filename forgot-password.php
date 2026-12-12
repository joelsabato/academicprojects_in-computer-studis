<?php
declare(strict_types=1);

/**
 * =========================================================
 * JOEL ICT LEARNING PLATFORM
 * PREMIUM SECURE PASSWORD RECOVERY
 * File: forgot-password.php
 * =========================================================
 */

require_once __DIR__ . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

use PHPMailer\PHPMailer\PHPMailer;

/* =========================================================
   AUTOLOAD
========================================================= */

$autoload = __DIR__ . '/vendor/autoload.php';

if (is_file($autoload)) {
    require_once $autoload;
}

/* =========================================================
   HELPERS
========================================================= */

function fp_e($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function fp_url(string $path): string
{
    return function_exists('url') ? url($path) : $path;
}

function fp_send_code(string $recipient, string $code): bool
{
    try {
        $configFile = __DIR__ . '/config/mail.php';

        if (!is_file($configFile)) {
            throw new RuntimeException('Mail configuration file is missing.');
        }

        $config = require $configFile;

        if (!is_array($config)) {
            throw new RuntimeException('Invalid mail configuration.');
        }

        foreach ([
            'host',
            'username',
            'password',
            'encryption',
            'port',
            'from_email',
            'from_name'
        ] as $key) {
            if (!isset($config[$key]) || $config[$key] === '') {
                throw new RuntimeException('Missing mail configuration: ' . $key);
            }
        }

        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException('PHPMailer is not installed.');
        }

        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host = $config['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];
        $mail->SMTPSecure = $config['encryption'];
        $mail->Port = (int)$config['port'];
        $mail->Timeout = 15;

        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            $config['from_email'],
            $config['from_name']
        );

        $mail->addAddress($recipient);
        $mail->isHTML(true);

        $mail->Subject = 'Your Secure Password Recovery Code';

        $safeCode = fp_e($code);

        $mail->Body = '
        <!DOCTYPE html>
        <html>
        <body style="margin:0;background:#f1f5fb;font-family:Arial,sans-serif;padding:35px 12px;">

        <div style="max-width:560px;margin:auto;background:#ffffff;border-radius:18px;overflow:hidden;">

            <div style="background:#102744;padding:30px;text-align:center;color:white;">

                <h2 style="margin:0;font-size:22px;">
                    JOEL ICT
                </h2>

                <p style="font-size:11px;letter-spacing:3px;color:#9fd8f0;">
                    LEARNING PLATFORM
                </p>

            </div>

            <div style="padding:35px;">

                <h2 style="color:#102744;">
                    Password Recovery
                </h2>

                <p style="color:#64748b;line-height:1.8;">
                    We received a request to reset your JOEL ICT Learning Platform
                    account password. Enter the verification code below to
                    confirm your identity.
                </p>

                <div style="background:#eef5ff;border:1px solid #dceaff;border-radius:14px;padding:25px;text-align:center;margin:25px 0;">

                    <p style="font-size:11px;color:#64748b;letter-spacing:2px;">
                        YOUR VERIFICATION CODE
                    </p>

                    <div style="font-size:36px;font-weight:bold;letter-spacing:10px;color:#1769e0;">
                        ' . $safeCode . '
                    </div>

                </div>

                <p style="color:#64748b;line-height:1.8;">
                    This code expires in <strong>10 minutes</strong>
                    and can only be used once.
                </p>

                <p style="color:#64748b;font-size:13px;">
                    If you did not request this password reset,
                    you can safely ignore this email.
                </p>

            </div>

            <div style="background:#f8fafc;padding:20px;text-align:center;border-top:1px solid #e8edf4;">

                <p style="font-size:11px;color:#94a3b8;">
                    JOEL ICT Learning Platform<br>
                    Secure Account Services
                </p>

            </div>

        </div>

        </body>
        </html>';

        $mail->AltBody =
            'Your JOEL ICT password recovery code is ' .
            $code .
            '. It expires in 10 minutes.';

        $mail->send();

        return true;

    } catch (Throwable $e) {

        error_log(
            'Password recovery email error: ' . $e->getMessage()
        );

        return false;
    }
}

/* =========================================================
   SESSION INITIALIZATION
========================================================= */

if (empty($_SESSION['forgot_csrf'])) {
    $_SESSION['forgot_csrf'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['forgot_request_times'])) {
    $_SESSION['forgot_request_times'] = [];
}

if (!isset($_SESSION['forgot_verify_times'])) {
    $_SESSION['forgot_verify_times'] = [];
}

$csrf = $_SESSION['forgot_csrf'];

$stage = 'email';
$message = '';
$messageType = 'info';

$email = (string)($_SESSION['password_reset_email'] ?? '');

if (
    !empty($_SESSION['password_reset_verified']) &&
    !empty($_SESSION['password_reset_id'])
) {
    $stage = 'password';

} elseif (!empty($_SESSION['password_reset_email'])) {

    $stage = 'code';
}

/* =========================================================
   POST PROCESSING
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = (string)($_POST['_csrf'] ?? '');

    if (!hash_equals($csrf, $submittedToken)) {

        $message = 'Your session has expired. Please refresh the page.';
        $messageType = 'error';

    } else {

        $action = (string)($_POST['action'] ?? '');

        /* =================================================
           STEP 1: REQUEST CODE
        ================================================= */

        if ($action === 'request_code') {

            $email = strtolower(
                trim((string)($_POST['email'] ?? ''))
            );

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

                $message = 'Please enter a valid email address.';
                $messageType = 'error';
                $stage = 'email';

            } else {

                $now = time();

                $requestTimes = array_filter(
                    $_SESSION['forgot_request_times'],
                    fn($time) => $time > $now - 900
                );

                if (count($requestTimes) >= 3) {

                    $message = 'Too many recovery requests. Please wait before trying again.';
                    $messageType = 'error';
                    $stage = 'email';

                } else {

                    $_SESSION['forgot_request_times'] = array_values(
                        $requestTimes
                    );

                    $_SESSION['forgot_request_times'][] = $now;

                    unset(
                        $_SESSION['password_reset_verified'],
                        $_SESSION['password_reset_id'],
                        $_SESSION['password_reset_email']
                    );

                    $stage = 'code';

                    try {

                        $stmt = $pdo->prepare("
                            SELECT id
                            FROM users
                            WHERE email = ?
                            AND status = 'active'
                            LIMIT 1
                        ");

                        $stmt->execute([$email]);

                        $account = $stmt->fetch(PDO::FETCH_ASSOC);

                        /*
                         * Store the email for this recovery attempt.
                         * Both existing and unknown addresses receive
                         * the same public response.
                         */

                        $_SESSION['password_reset_email'] = $email;

                        if ($account) {

                            $userId = (int)$account['id'];

                            /*
                             * Invalidate previous unused codes.
                             */

                            $invalidate = $pdo->prepare("
                                UPDATE password_reset_codes
                                SET used_at = NOW()
                                WHERE user_id = ?
                                AND used_at IS NULL
                            ");

                            $invalidate->execute([$userId]);

                            /*
                             * Count recent recovery requests.
                             */

                            $limit = $pdo->prepare("
                                SELECT COUNT(*)
                                FROM password_reset_codes
                                WHERE user_id = ?
                                AND created_at >=
                                    DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                            ");

                            $limit->execute([$userId]);

                            if ((int)$limit->fetchColumn() < 3) {

                                $code = (string)random_int(100000, 999999);

                                $hash = password_hash(
                                    $code,
                                    PASSWORD_DEFAULT
                                );

                                $insert = $pdo->prepare("
                                    INSERT INTO password_reset_codes
                                    (
                                        user_id,
                                        email,
                                        code_hash,
                                        expires_at
                                    )
                                    VALUES
                                    (
                                        ?,
                                        ?,
                                        ?,
                                        DATE_ADD(NOW(), INTERVAL 10 MINUTE)
                                    )
                                ");

                                $insert->execute([
                                    $userId,
                                    $email,
                                    $hash
                                ]);

                                $resetId = (int)$pdo->lastInsertId();

                                if (!fp_send_code($email, $code)) {

                                    $delete = $pdo->prepare("
                                        DELETE FROM password_reset_codes
                                        WHERE id = ?
                                    ");

                                    $delete->execute([$resetId]);

                                    error_log(
                                        'Password recovery email could not be delivered.'
                                    );
                                }
                            }
                        }

                        $message =
                            'If an active account exists with that email address, a verification code will be sent. Please check your inbox and spam folder.';

                        $messageType = 'success';

                    } catch (Throwable $e) {

                        error_log(
                            'Password recovery request error: ' .
                            $e->getMessage()
                        );

                        $message =
                            'We could not process your request at this time. Please try again later.';

                        $messageType = 'error';
                        $stage = 'email';
                    }
                }
            }
        }

        /* =================================================
           STEP 2: VERIFY CODE
        ================================================= */

        elseif ($action === 'verify_code') {

            $code = trim((string)($_POST['code'] ?? ''));

            $email = (string)(
                $_SESSION['password_reset_email'] ?? ''
            );

            $stage = 'code';

            $now = time();

            $verifyTimes = array_filter(
                $_SESSION['forgot_verify_times'],
                fn($time) => $time > $now - 900
            );

            $_SESSION['forgot_verify_times'] = array_values(
                $verifyTimes
            );

            if (count($verifyTimes) >= 10) {

                $message = 'Too many verification attempts. Please restart the recovery process.';
                $messageType = 'error';

            } elseif (
                !preg_match('/^\d{6}$/', $code) ||
                $email === ''
            ) {

                $message = 'Enter a valid six-digit verification code.';
                $messageType = 'error';

            } else {

                $_SESSION['forgot_verify_times'][] = $now;

                try {

                    $stmt = $pdo->prepare("
                        SELECT
                            id,
                            user_id,
                            code_hash,
                            attempts
                        FROM password_reset_codes
                        WHERE email = ?
                        AND used_at IS NULL
                        AND verified_at IS NULL
                        AND expires_at > NOW()
                        ORDER BY id DESC
                        LIMIT 1
                    ");

                    $stmt->execute([$email]);

                    $reset = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (
                        !$reset ||
                        (int)$reset['attempts'] >= 5
                    ) {

                        $message =
                            'The verification code is invalid or expired. Request a new code.';

                        $messageType = 'error';

                    } else {

                        $attempt = $pdo->prepare("
                            UPDATE password_reset_codes
                            SET attempts = attempts + 1
                            WHERE id = ?
                            AND attempts < 5
                        ");

                        $attempt->execute([$reset['id']]);

                        if (
                            password_verify(
                                $code,
                                $reset['code_hash']
                            )
                        ) {

                            $verify = $pdo->prepare("
                                UPDATE password_reset_codes
                                SET verified_at = NOW()
                                WHERE id = ?
                                AND used_at IS NULL
                                AND verified_at IS NULL
                                AND expires_at > NOW()
                            ");

                            $verify->execute([$reset['id']]);

                            if ($verify->rowCount() === 1) {

                                $_SESSION['password_reset_verified'] = true;

                                $_SESSION['password_reset_id'] =
                                    (int)$reset['id'];

                                $stage = 'password';

                                $message =
                                    'Your email has been successfully verified.';

                                $messageType = 'success';

                                /*
                                 * Reset verification rate limiter
                                 * after successful verification.
                                 */

                                $_SESSION['forgot_verify_times'] = [];

                            } else {

                                $message = 'The verification code has expired.';
                                $messageType = 'error';
                            }

                        } else {

                            $message =
                                'Incorrect verification code. Please try again.';

                            $messageType = 'error';
                        }
                    }

                } catch (Throwable $e) {

                    error_log(
                        'Password verification error: ' .
                        $e->getMessage()
                    );

                    $message = 'Unable to verify your code at this time.';
                    $messageType = 'error';
                }
            }
        }

        /* =================================================
           STEP 3: RESET PASSWORD
        ================================================= */

        elseif ($action === 'reset_password') {

            $stage = 'password';

            if (
                empty($_SESSION['password_reset_verified']) ||
                empty($_SESSION['password_reset_id']) ||
                empty($_SESSION['password_reset_email'])
            ) {

                $message =
                    'Please verify your email before changing your password.';

                $messageType = 'error';

                $stage = 'email';

            } else {

                $password = (string)($_POST['password'] ?? '');

                $confirm = (string)(
                    $_POST['confirm_password'] ?? ''
                );

                if (strlen($password) < 10) {

                    $message =
                        'Your password must contain at least 10 characters.';

                    $messageType = 'error';

                } elseif (
                    !preg_match('/[A-Z]/', $password) ||
                    !preg_match('/[a-z]/', $password) ||
                    !preg_match('/[0-9]/', $password)
                ) {

                    $message =
                        'Include an uppercase letter, lowercase letter and number.';

                    $messageType = 'error';

                } elseif ($password !== $confirm) {

                    $message = 'Your passwords do not match.';
                    $messageType = 'error';

                } else {

                    try {

                        $pdo->beginTransaction();

                        /*
                         * Re-check recovery record under lock.
                         */

                        $stmt = $pdo->prepare("
                            SELECT
                                id,
                                user_id
                            FROM password_reset_codes
                            WHERE id = ?
                            AND email = ?
                            AND verified_at IS NOT NULL
                            AND used_at IS NULL
                            AND expires_at > NOW()
                            FOR UPDATE
                        ");

                        $stmt->execute([
                            (int)$_SESSION['password_reset_id'],
                            $_SESSION['password_reset_email']
                        ]);

                        $reset = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$reset) {
                            throw new RuntimeException(
                                'Recovery session is invalid or expired.'
                            );
                        }

                        $passwordHash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        $update = $pdo->prepare("
                            UPDATE users
                            SET
                                password_hash = ?,
                                updated_at = NOW()
                            WHERE id = ?
                        ");

                        $update->execute([
                            $passwordHash,
                            (int)$reset['user_id']
                        ]);

                        /*
                         * Mark current code as used.
                         */

                        $mark = $pdo->prepare("
                            UPDATE password_reset_codes
                            SET used_at = NOW()
                            WHERE id = ?
                            AND used_at IS NULL
                        ");

                        $mark->execute([(int)$reset['id']]);

                        /*
                         * Invalidate all other outstanding codes.
                         */

                        $invalidate = $pdo->prepare("
                            UPDATE password_reset_codes
                            SET used_at = NOW()
                            WHERE user_id = ?
                            AND used_at IS NULL
                        ");

                        $invalidate->execute([
                            (int)$reset['user_id']
                        ]);

                        $pdo->commit();

                        /*
                         * Clear recovery session.
                         */

                        unset(
                            $_SESSION['password_reset_email'],
                            $_SESSION['password_reset_verified'],
                            $_SESSION['password_reset_id'],
                            $_SESSION['forgot_verify_times'],
                            $_SESSION['forgot_request_times']
                        );

                        $_SESSION['forgot_csrf'] =
                            bin2hex(random_bytes(32));

                        $csrf = $_SESSION['forgot_csrf'];

                        $stage = 'complete';

                        $message =
                            'Your password has been changed successfully. You can now sign in using your new password.';

                        $messageType = 'success';

                    } catch (Throwable $e) {

                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        error_log(
                            'Password reset transaction error: ' .
                            $e->getMessage()
                        );

                        unset(
                            $_SESSION['password_reset_email'],
                            $_SESSION['password_reset_verified'],
                            $_SESSION['password_reset_id']
                        );

                        $stage = 'email';

                        $message =
                            'Your recovery session could not be completed. Please restart the process.';

                        $messageType = 'error';
                    }
                }
            }
        }
    }
}

$csrf = $_SESSION['forgot_csrf'];

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Secure Password Recovery | JOEL ICT</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

:root {
    --navy: #0b1f3a;
    --navy-light: #142e50;
    --blue: #1769e0;
    --blue-light: #348cf2;
    --cyan: #20c5df;
    --text: #172b4d;
    --muted: #738198;
    --border: #e7edf5;
    --white: #ffffff;
    --background: #f4f7fc;
    --green: #12855a;
    --red: #c83e4d;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background: var(--background);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
    overflow-x: hidden;
}

button,
input {
    font-family: inherit;
}

.page {
    min-height: 100vh;
    display: grid;
    grid-template-columns: 1fr 1fr;
}

/* =====================================================
   LEFT AUTHENTICATION PANEL
===================================================== */

.form-side {
    min-height: 100vh;
    background: white;
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 50px clamp(25px, 7vw, 105px);
    position: relative;
    z-index: 2;
}

.brand {
    position: absolute;
    top: 36px;
    left: clamp(25px, 7vw, 105px);
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-logo {
    width: 47px;
    height: 47px;
    object-fit: cover;
    border-radius: 13px;
    box-shadow: 0 5px 15px rgba(10,35,70,.12);
}

.brand-name {
    font-family: Manrope, sans-serif;
    font-size: 17px;
    font-weight: 800;
    color: var(--navy);
    letter-spacing: -.5px;
}

.brand-name span {
    color: var(--blue);
}

.brand-name small {
    display: block;
    font-size: 9px;
    letter-spacing: 2px;
    color: #8a99ad;
    margin-top: 3px;
}

/* FORM CONTENT */

.form-content {
    width: 100%;
    max-width: 445px;
    margin: 70px auto 25px;
    animation: slideUp .8s cubic-bezier(.2,.8,.2,1) both;
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.icon-orbit {
    width: 78px;
    height: 78px;
    border-radius: 23px;
    display: grid;
    place-items: center;
    background: linear-gradient(145deg,#e8f2ff,#f0f8ff);
    color: var(--blue);
    font-size: 29px;
    margin-bottom: 28px;
    position: relative;
    animation: iconFloat 4s ease-in-out infinite;
}

.icon-orbit::after {
    content: "";
    position: absolute;
    inset: -7px;
    border: 1px solid rgba(23,105,224,.12);
    border-radius: 27px;
}

@keyframes iconFloat {
    0%,100% { transform: translateY(0); }
    50% { transform: translateY(-7px); }
}

.eyebrow {
    color: var(--blue);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    margin-bottom: 12px;
}

h1 {
    font-family: Manrope, sans-serif;
    font-size: clamp(30px,3vw,40px);
    line-height: 1.2;
    color: var(--navy);
    font-weight: 800;
    letter-spacing: -1.4px;
    margin-bottom: 14px;
}

.subtitle {
    font-size: 14px;
    line-height: 1.9;
    color: var(--muted);
    margin-bottom: 30px;
}

/* STEP INDICATOR */

.steps {
    display: flex;
    align-items: center;
    margin: 0 0 30px;
    gap: 0;
}

.step {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1;
    position: relative;
}

.step-number {
    width: 29px;
    height: 29px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: #edf1f7;
    color: #8996a9;
    font-size: 11px;
    font-weight: 800;
    flex-shrink: 0;
    transition: .3s;
}

.step-label {
    color: #98a4b5;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.step.active .step-number,
.step.completed .step-number {
    background: var(--blue);
    color: white;
    box-shadow: 0 4px 12px rgba(23,105,224,.22);
}

.step.active .step-label,
.step.completed .step-label {
    color: var(--navy);
}

.step-line {
    height: 2px;
    flex: 1;
    min-width: 12px;
    background: #e7edf5;
    margin: 0 9px;
}

/* FORM FIELDS */

.field-group {
    margin-bottom: 21px;
}

.field-label {
    display: block;
    color: #263b59;
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 9px;
}

.input-wrap {
    position: relative;
}

.input-wrap > i:first-child {
    position: absolute;
    top: 50%;
    left: 17px;
    transform: translateY(-50%);
    color: #94a2b5;
    font-size: 14px;
    transition: .2s;
}

.input-wrap input {
    width: 100%;
    height: 55px;
    border: 1px solid #e3eaf3;
    border-radius: 11px;
    background: #fbfcfe;
    padding: 0 48px;
    outline: none;
    color: var(--text);
    font-size: 13px;
    transition: .25s;
}

.input-wrap input::placeholder {
    color: #a9b4c3;
}

.input-wrap input:focus {
    border-color: var(--blue);
    background: white;
    box-shadow: 0 0 0 4px rgba(23,105,224,.08);
}

.input-wrap:focus-within > i:first-child {
    color: var(--blue);
}

.toggle-password {
    position: absolute;
    top: 50%;
    right: 16px;
    transform: translateY(-50%);
    border: 0;
    background: none;
    color: #8291a5;
    cursor: pointer;
    padding: 8px;
}

.toggle-password:hover {
    color: var(--blue);
}

/* OTP */

.otp-inputs {
    display: flex;
    gap: 10px;
    justify-content: space-between;
    margin: 10px 0 22px;
}

.otp-input {
    width: 100%;
    max-width: 57px;
    height: 62px;
    border: 1px solid #dfe7f2;
    background: #fbfcfe;
    border-radius: 12px;
    text-align: center;
    font-size: 24px;
    font-weight: 800;
    color: var(--blue);
    outline: none;
    transition: .2s;
}

.otp-input:focus {
    border-color: var(--blue);
    background: white;
    box-shadow: 0 0 0 4px rgba(23,105,224,.09);
    transform: translateY(-3px);
}

/* PASSWORD STRENGTH */

.password-strength {
    display: flex;
    gap: 5px;
    margin-top: 10px;
}

.strength-bar {
    flex: 1;
    height: 4px;
    background: #e9edf3;
    border-radius: 10px;
    transition: .3s;
}

.strength-label {
    color: var(--muted);
    font-size: 10px;
    margin-top: 7px;
}

/* BUTTONS */

.primary-btn {
    width: 100%;
    min-height: 55px;
    border: 0;
    border-radius: 11px;
    background: linear-gradient(110deg,#1769e0,#2785ed);
    color: white;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 9px 20px rgba(23,105,224,.19);
    position: relative;
    overflow: hidden;
    transition: .25s;
}

.primary-btn::before {
    content: "";
    position: absolute;
    width: 40%;
    height: 200%;
    top: -50%;
    left: -70%;
    background: rgba(255,255,255,.16);
    transform: rotate(25deg);
    transition: .6s;
}

.primary-btn:hover::before {
    left: 130%;
}

.primary-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 13px 25px rgba(23,105,224,.27);
}

.primary-btn:active {
    transform: scale(.985);
}

.primary-btn:disabled {
    opacity: .7;
    cursor: wait;
    transform: none;
}

.secondary-action {
    width: 100%;
    padding: 13px;
    background: transparent;
    border: 0;
    color: var(--blue);
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
}

.back-link {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    color: #7d8ba0;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    margin-top: 24px;
    transition: .2s;
}

.back-link:hover {
    color: var(--blue);
}

/* ALERTS */

.message {
    padding: 14px 16px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 12px;
    line-height: 1.7;
    display: flex;
    gap: 11px;
    align-items: flex-start;
    animation: messageIn .4s ease both;
}

@keyframes messageIn {
    from {
        opacity: 0;
        transform: translateY(-8px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.message.success {
    color: #11613d;
    background: #eafaf2;
    border: 1px solid #c8efda;
}

.message.error {
    color: #a32929;
    background: #fff0f0;
    border: 1px solid #f7d0d0;
}

.message.info {
    color: #24528b;
    background: #edf5ff;
    border: 1px solid #d5e7ff;
}

.form-footer {
    text-align: center;
    color: #a2adbd;
    font-size: 10px;
    margin-top: 43px;
    line-height: 1.8;
}

/* =====================================================
   RIGHT VISUAL PANEL
===================================================== */

.visual-side {
    min-height: 100vh;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: flex-end;
    padding: clamp(35px,6vw,80px);
    color: white;
    background:
        linear-gradient(180deg,rgba(5,20,42,.25),rgba(5,20,42,.94)),
        url('https://images.unsplash.com/photo-1550751827-4bd374c3f58b?auto=format&fit=crop&w=1500&q=85')
        center/cover no-repeat;
}

/* Animated glow */

.visual-side::before,
.visual-side::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
}

.visual-side::before {
    width: 500px;
    height: 500px;
    top: -180px;
    right: -180px;
    border: 1px solid rgba(32,197,223,.3);
    box-shadow:
        0 0 0 45px rgba(32,197,223,.025),
        0 0 0 90px rgba(32,197,223,.025);
    animation: rotateOrbit 25s linear infinite;
}

.visual-side::after {
    width: 350px;
    height: 350px;
    top: -100px;
    right: -100px;
    border: 1px solid rgba(255,255,255,.15);
    animation: rotateOrbit 35s linear infinite reverse;
}

@keyframes rotateOrbit {
    to { transform: rotate(360deg); }
}

.visual-content {
    position: relative;
    z-index: 2;
    max-width: 520px;
    animation: slideUp 1s .2s both;
}

.visual-tag {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 11px 16px;
    border: 1px solid rgba(255,255,255,.2);
    background: rgba(255,255,255,.1);
    border-radius: 50px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    backdrop-filter: blur(10px);
    margin-bottom: 28px;
}

.visual-tag i {
    color: var(--cyan);
}

.visual-content h2 {
    font-family: Manrope, sans-serif;
    font-size: clamp(34px,4.2vw,54px);
    line-height: 1.17;
    letter-spacing: -1.8px;
    margin-bottom: 22px;
}

.visual-content h2 span {
    color: #5be0ed;
}

.visual-content p {
    color: rgba(255,255,255,.74);
    font-size: 14px;
    line-height: 1.9;
    max-width: 450px;
}

.features {
    display: grid;
    gap: 17px;
    margin-top: 37px;
}

.feature {
    display: flex;
    align-items: center;
    gap: 13px;
    color: rgba(255,255,255,.92);
    font-size: 12px;
    font-weight: 600;
    animation: slideUp .6s both;
}

.feature:nth-child(2) {
    animation-delay: .15s;
}

.feature:nth-child(3) {
    animation-delay: .3s;
}

.feature-icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    background: rgba(32,197,223,.13);
    color: #5be0ed;
}

/* SUCCESS */

.success-panel {
    text-align: center;
}

.success-circle {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    background: #e9f9f0;
    color: #15965d;
    display: grid;
    place-items: center;
    font-size: 43px;
    margin: 0 auto 28px;
    animation: successPop .6s cubic-bezier(.2,.8,.2,1) both;
}

@keyframes successPop {
    0% { transform: scale(.4); opacity: 0; }
    70% { transform: scale(1.12); }
    100% { transform: scale(1); opacity: 1; }
}

/* RESPONSIVE */

@media(max-width: 1000px) {
    .page {
        grid-template-columns: 1fr;
    }

    .visual-side {
        display: none;
    }

    .form-side {
        padding: 35px 25px;
    }

    .brand {
        left: 25px;
        top: 25px;
    }

    .form-content {
        max-width: 460px;
        margin-top: 100px;
    }
}

@media(max-width: 480px) {
    .form-side {
        padding: 25px 20px;
    }

    .form-content {
        margin-top: 95px;
    }

    .steps {
        gap: 0;
    }

    .step-label {
        font-size: 9px;
    }

    .step {
        gap: 5px;
    }

    .step-line {
        margin: 0 5px;
    }

    .otp-inputs {
        gap: 6px;
    }

    .otp-input {
        height: 53px;
        font-size: 20px;
        border-radius: 9px;
    }

    h1 {
        font-size: 31px;
    }
}

@media(prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}

</style>

</head>

<body>

<div class="page">

    <!-- =================================================
         AUTHENTICATION PANEL
    ================================================== -->

    <main class="form-side">

        <div class="brand">

            <img
                src="<?= fp_e(fp_url('assets/images/e.jpg')) ?>"
                class="brand-logo"
                alt="JOEL ICT Logo"
            >

            <div class="brand-name">
                JOEL ICT <span>LEARNING</span>
                <small>LEARNING PLATFORM</small>
            </div>

        </div>

        <div class="form-content">

            <div class="icon-orbit">

                <i class="fa-solid fa-shield-halved"></i>

            </div>

            <?php if ($stage !== 'complete'): ?>

                <div class="eyebrow">
                    SECURE ACCOUNT SERVICES
                </div>

            <?php endif; ?>

            <?php if ($stage === 'complete'): ?>

                <div class="success-panel">

                    <div class="success-circle">
                        <i class="fa-solid fa-check"></i>
                    </div>

                    <div class="eyebrow">
                        PASSWORD RECOVERY COMPLETE
                    </div>

                    <h1>Password updated!</h1>

                    <p class="subtitle">
                        Your password has been successfully changed.
                        Your learning account is ready for you again.
                    </p>

                    <div class="message success">
                        <i class="fa-solid fa-circle-check"></i>
                        <span><?= fp_e($message) ?></span>
                    </div>

                    <a href="<?= fp_e(fp_url('login.php')) ?>"
                       class="primary-btn"
                       style="display:flex;align-items:center;justify-content:center;text-decoration:none;">

                        Continue to Login

                    </a>

                </div>

            <?php else: ?>

                <!-- PROGRESS STEPS -->

                <div class="steps">

                    <div class="step <?= $stage === 'email' ? 'active' : 'completed' ?>">

                        <div class="step-number">
                            <?= $stage === 'email' ? '1' : '<i class="fa-solid fa-check"></i>' ?>
                        </div>

                        <span class="step-label">Email</span>

                    </div>

                    <div class="step-line"></div>

                    <div class="step <?= $stage === 'code' ? 'active' : ($stage === 'password' ? 'completed' : '') ?>">

                        <div class="step-number">
                            <?= $stage === 'password' ? '<i class="fa-solid fa-check"></i>' : '2' ?>
                        </div>

                        <span class="step-label">Verify</span>

                    </div>

                    <div class="step-line"></div>

                    <div class="step <?= $stage === 'password' ? 'active' : '' ?>">

                        <div class="step-number">3</div>

                        <span class="step-label">New Password</span>

                    </div>

                </div>

                <?php if ($message): ?>

                    <div class="message <?= fp_e($messageType) ?>">

                        <i class="fa-solid <?= $messageType === 'success' ? 'fa-circle-check' : ($messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-info') ?>"></i>

                        <span><?= fp_e($message) ?></span>

                    </div>

                <?php endif; ?>

                <!-- ======================================
                     STAGE 1: EMAIL
                ======================================= -->

                <?php if ($stage === 'email'): ?>

                    <h1>Forgot your password?</h1>

                    <p class="subtitle">
                        It happens. Enter your registered email address
                        and we'll help you securely recover your account.
                    </p>

                    <form method="POST" autocomplete="off">

                        <input type="hidden"
                               name="_csrf"
                               value="<?= fp_e($csrf) ?>">

                        <input type="hidden"
                               name="action"
                               value="request_code">

                        <div class="field-group">

                            <label class="field-label">
                                Registered email address
                            </label>

                            <div class="input-wrap">

                                <i class="fa-regular fa-envelope"></i>

                                <input
                                    type="email"
                                    name="email"
                                    placeholder="name@example.com"
                                    value="<?= fp_e($email) ?>"
                                    autocomplete="email"
                                    required
                                >

                            </div>

                        </div>

                        <button type="submit" class="primary-btn">

                            <i class="fa-solid fa-paper-plane"></i>
                            &nbsp; Send Verification Code

                        </button>

                    </form>

                <!-- ======================================
                     STAGE 2: CODE
                ======================================= -->

                <?php elseif ($stage === 'code'): ?>

                    <h1>Check your inbox.</h1>

                    <p class="subtitle">
                        Enter the six-digit verification code sent to
                        your registered email address. It expires in
                        10 minutes.
                    </p>

                    <form method="POST"
                          autocomplete="off"
                          id="verifyForm">

                        <input type="hidden"
                               name="_csrf"
                               value="<?= fp_e($csrf) ?>">

                        <input type="hidden"
                               name="action"
                               value="verify_code">

                        <input type="hidden"
                               name="code"
                               id="combinedCode">

                        <label class="field-label">
                            Verification code
                        </label>

                        <div class="otp-inputs">

                            <?php for ($i = 0; $i < 6; $i++): ?>

                                <input
                                    type="text"
                                    class="otp-input"
                                    inputmode="numeric"
                                    maxlength="1"
                                    autocomplete="one-time-code"
                                    aria-label="Verification digit <?= $i + 1 ?>"
                                    required
                                >

                            <?php endfor; ?>

                        </div>

                        <button type="submit" class="primary-btn">

                            <i class="fa-solid fa-shield-check"></i>
                            &nbsp; Verify My Email

                        </button>

                    </form>

                    <form method="POST" style="margin-top:12px;">

                        <input type="hidden"
                               name="_csrf"
                               value="<?= fp_e($csrf) ?>">

                        <input type="hidden"
                               name="action"
                               value="request_code">

                        <input type="hidden"
                               name="email"
                               value="<?= fp_e($email) ?>">

                        <button type="submit" class="secondary-action">

                            <i class="fa-solid fa-rotate"></i>
                            Request another code

                        </button>

                    </form>

                <!-- ======================================
                     STAGE 3: NEW PASSWORD
                ======================================= -->

                <?php elseif ($stage === 'password'): ?>

                    <h1>Create a new password.</h1>

                    <p class="subtitle">
                        Your email has been verified. Choose a strong
                        password to protect your learning account.
                    </p>

                    <form method="POST"
                          autocomplete="off"
                          id="passwordForm">

                        <input type="hidden"
                               name="_csrf"
                               value="<?= fp_e($csrf) ?>">

                        <input type="hidden"
                               name="action"
                               value="reset_password">

                        <div class="field-group">

                            <label class="field-label">
                                New password
                            </label>

                            <div class="input-wrap">

                                <i class="fa-solid fa-lock"></i>

                                <input
                                    type="password"
                                    name="password"
                                    id="newPassword"
                                    placeholder="Create a strong password"
                                    minlength="10"
                                    required
                                    autocomplete="new-password"
                                >

                                <button type="button"
                                        class="toggle-password"
                                        data-target="newPassword"
                                        aria-label="Show password">

                                    <i class="fa-regular fa-eye"></i>

                                </button>

                            </div>

                            <div class="password-strength">

                                <span class="strength-bar"></span>
                                <span class="strength-bar"></span>
                                <span class="strength-bar"></span>
                                <span class="strength-bar"></span>

                            </div>

                            <div class="strength-label"
                                 id="strengthLabel">

                                Password strength: Not entered

                            </div>

                        </div>

                        <div class="field-group">

                            <label class="field-label">
                                Confirm new password
                            </label>

                            <div class="input-wrap">

                                <i class="fa-solid fa-lock"></i>

                                <input
                                    type="password"
                                    name="confirm_password"
                                    id="confirmPassword"
                                    placeholder="Enter your password again"
                                    minlength="10"
                                    required
                                    autocomplete="new-password"
                                >

                                <button type="button"
                                        class="toggle-password"
                                        data-target="confirmPassword"
                                        aria-label="Show password">

                                    <i class="fa-regular fa-eye"></i>

                                </button>

                            </div>

                        </div>

                        <p class="password-hint"
                           style="font-size:11px;color:#8996a9;line-height:1.8;margin-bottom:20px;">

                            <i class="fa-solid fa-circle-info"></i>
                            At least 10 characters, one uppercase letter,
                            one lowercase letter and one number.

                        </p>

                        <button type="submit" class="primary-btn">

                            <i class="fa-solid fa-shield-halved"></i>
                            &nbsp; Secure My Account

                        </button>

                    </form>

                <?php endif; ?>

                <a href="<?= fp_e(fp_url('login.php')) ?>"
                   class="back-link">

                    <i class="fa-solid fa-arrow-left"></i>
                    Back to Login

                </a>

            <?php endif; ?>

            <div class="form-footer">

                © <?= date('Y') ?> JOEL ICT Learning Platform.<br>

                <i class="fa-solid fa-lock"></i>
                Protected Account Recovery Service

            </div>

        </div>

    </main>

    <!-- =================================================
         VISUAL BRAND PANEL
    ================================================== -->

    <aside class="visual-side">

        <div class="visual-content">

            <div class="visual-tag">

                <i class="fa-solid fa-shield-halved"></i>

                SECURE ACCOUNT RECOVERY

            </div>

            <h2>
                Your learning journey deserves
                <span>protection.</span>
            </h2>

            <p>
                Your account contains your courses, progress and achievements.
                We use email verification and secure password protection
                to help keep your learning experience safe.
            </p>

            <div class="features">

                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-envelope-circle-check"></i>
                    </div>

                    Verified email recovery

                </div>

                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-clock"></i>
                    </div>

                    Time-limited verification codes

                </div>

                <div class="feature">

                    <div class="feature-icon">
                        <i class="fa-solid fa-lock"></i>
                    </div>

                    Secure password protection

                </div>

            </div>

        </div>

    </aside>

</div>

<script>

/* =====================================================
   OTP INPUT EXPERIENCE
===================================================== */

const otpInputs = document.querySelectorAll('.otp-input');

const verifyForm = document.getElementById('verifyForm');

if (otpInputs.length && verifyForm) {

    otpInputs.forEach((input, index) => {

        input.addEventListener('input', function () {

            this.value = this.value.replace(/\D/g, '').slice(0, 1);

            if (this.value && index < otpInputs.length - 1) {
                otpInputs[index + 1].focus();
            }

        });

        input.addEventListener('keydown', function (event) {

            if (
                event.key === 'Backspace' &&
                !this.value &&
                index > 0
            ) {
                otpInputs[index - 1].focus();
            }

        });

        input.addEventListener('paste', function (event) {

            event.preventDefault();

            const pasted = (
                event.clipboardData ||
                window.clipboardData
            ).getData('text').replace(/\D/g, '').slice(0, 6);

            pasted.split('').forEach((digit, i) => {

                if (otpInputs[i]) {
                    otpInputs[i].value = digit;
                }

            });

            const next = Math.min(pasted.length, 5);

            otpInputs[next].focus();

        });

    });

    verifyForm.addEventListener('submit', function (event) {

        const code = Array.from(otpInputs)
            .map(input => input.value)
            .join('');

        if (!/^\d{6}$/.test(code)) {

            event.preventDefault();

            otpInputs[0].focus();

            alert('Please enter all six verification digits.');

            return;
        }

        document.getElementById('combinedCode').value = code;

    });

}

/* =====================================================
   PASSWORD VISIBILITY
===================================================== */

document.querySelectorAll('.toggle-password').forEach(button => {

    button.addEventListener('click', function () {

        const input = document.getElementById(
            this.dataset.target
        );

        if (!input) return;

        const visible = input.type === 'password';

        input.type = visible ? 'text' : 'password';

        this.innerHTML = visible
            ? '<i class="fa-regular fa-eye-slash"></i>'
            : '<i class="fa-regular fa-eye"></i>';

    });

});

/* =====================================================
   LIVE PASSWORD STRENGTH
===================================================== */

const passwordInput = document.getElementById('newPassword');

if (passwordInput) {

    const bars = document.querySelectorAll('.strength-bar');

    const strengthLabel = document.getElementById('strengthLabel');

    passwordInput.addEventListener('input', function () {

        const password = this.value;

        let score = 0;

        if (password.length >= 10) score++;
        if (/[A-Z]/.test(password)) score++;
        if (/[a-z]/.test(password)) score++;
        if (/[0-9]/.test(password)) score++;
        if (/[^A-Za-z0-9]/.test(password)) score++;

        const level = Math.min(4, score);

        bars.forEach((bar, index) => {

            bar.style.background =
                index < level
                    ? (level <= 2
                        ? '#e7a13c'
                        : '#15965d')
                    : '#e9edf3';

        });

        const labels = [
            'Not entered',
            'Very weak',
            'Weak',
            'Fair',
            'Strong',
            'Very strong'
        ];

        strengthLabel.textContent =
            'Password strength: ' + labels[score];

    });

}

/* =====================================================
   SUBMIT BUTTON FEEDBACK
===================================================== */

document.querySelectorAll('form').forEach(form => {

    form.addEventListener('submit', function () {

        const button = this.querySelector(
            'button[type="submit"]'
        );

        if (button && this.checkValidity()) {

            button.style.opacity = '.8';

            button.style.cursor = 'wait';

        }

    });

});

/* =====================================================
   INITIAL OTP FOCUS
===================================================== */

if (otpInputs.length) {

    setTimeout(() => {
        otpInputs[0].focus();
    }, 350);

}

</script>

</body>
</html>
