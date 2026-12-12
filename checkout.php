<?php
declare(strict_types=1);

/**
 * JOEL ICT LEARNING PLATFORM
 * Premium Student Checkout & Payment Verification
 *
 * File: checkout.php
 *
 * Requirements:
 * - PHP 8+
 * - MySQL 8+
 * - Existing JOEL ICT Learning bootstrap and middleware
 * - Upgraded payment database migration
 */

require_once __DIR__ . '/middleware/student.php';

$user = Auth::user();

if (!$user) {
    header('Location: ' . url('login.php'));
    exit;
}

/* =========================================================
   HELPERS
========================================================= */

if (!function_exists('checkoutEscape')) {
    function checkoutEscape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('checkoutAsset')) {
    function checkoutAsset(?string $path): string
    {
        $path = trim((string)$path);

        if ($path === '') {
            return '';
        }

        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }

        return url(ltrim($path, '/'));
    }
}

if (!function_exists('checkoutMoney')) {
    function checkoutMoney($amount, string $currency = 'TZS'): string
    {
        return strtoupper($currency) . ' ' . number_format((float)$amount, 2);
    }
}

if (!function_exists('checkoutStatusLabel')) {
    function checkoutStatusLabel(string $status): string
    {
        return match ($status) {
            'paid' => 'Payment confirmed',
            'under_review' => 'Under verification',
            'failed' => 'Payment unsuccessful',
            'refunded' => 'Payment refunded',
            default => 'Awaiting payment'
        };
    }
}

if (!function_exists('checkoutStatusClass')) {
    function checkoutStatusClass(string $status): string
    {
        return match ($status) {
            'paid' => 'paid',
            'under_review' => 'review',
            'failed', 'refunded' => 'failed',
            default => 'pending'
        };
    }
}

/* =========================================================
   INITIAL VALUES
========================================================= */

$error = '';
$success = '';

$reference = trim(
    (string)($_GET['reference'] ?? $_POST['reference'] ?? '')
);

if ($reference === '') {
    http_response_code(400);
    exit('Payment reference is missing. Please return to your enrollment page.');
}

/* =========================================================
   LOAD PAYMENT
========================================================= */

$paymentQuery = $pdo->prepare("
    SELECT
        p.id,
        p.user_id,
        p.course_id,
        p.payment_method_id,
        p.amount,
        p.currency,
        p.transaction_reference,
        p.provider_reference,
        p.payer_phone,
        p.receipt_path,
        p.status,
        p.gateway,
        p.gateway_transaction_id,
        p.submitted_at,
        p.verified_at,
        p.created_at,
        p.admin_note,

        c.title AS course_title,
        c.short_description,
        c.thumbnail

    FROM payments p

    INNER JOIN courses c
        ON c.id = p.course_id

    WHERE p.transaction_reference = ?
      AND p.user_id = ?

    LIMIT 1
");

$paymentQuery->execute([
    $reference,
    $user['id']
]);

$payment = $paymentQuery->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    http_response_code(404);
    exit('Payment record not found. Please check your payment reference.');
}

/* =========================================================
   LOAD ACTIVE PAYMENT METHODS
========================================================= */

$methodsQuery = $pdo->query("
    SELECT
        id,
        name,
        provider,
        instructions,
        account_name,
        account_number,
        account_details,
        logo_path,
        currency,
        sort_order,
        is_default

    FROM payment_methods

    WHERE status = 'active'

    ORDER BY
        sort_order ASC,
        is_default DESC,
        name ASC
");

$paymentMethods = $methodsQuery->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   PAYMENT SUBMISSION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Security::verifyCsrf($_POST['_csrf'] ?? null);

    if ($payment['status'] !== 'pending') {

        if ($payment['status'] === 'under_review') {
            $error = 'Your payment details have already been submitted and are awaiting verification.';
        } elseif ($payment['status'] === 'paid') {
            $success = 'Your payment has already been confirmed.';
        } else {
            $error = 'This payment cannot currently be updated. Please contact the administrator.';
        }

    } else {

        $methodId = (int)($_POST['payment_method_id'] ?? 0);

        $providerReference = trim(
            (string)($_POST['provider_reference'] ?? '')
        );

        $payerPhone = trim(
            (string)($_POST['payer_phone'] ?? '')
        );

        $receiptPath = $payment['receipt_path'] ?? null;
        $newReceiptPath = null;

        $uploadError = '';

        /* ---------------------------------------------
           BASIC VALIDATION
        --------------------------------------------- */

        if ($methodId <= 0) {
            $error = 'Please select a payment method.';
        } elseif ($providerReference === '') {
            $error = 'Enter the transaction reference from your payment receipt.';
        } elseif (strlen($providerReference) > 150) {
            $error = 'The transaction reference must not exceed 150 characters.';
        } elseif (strlen($payerPhone) > 30) {
            $error = 'Please enter a valid phone number.';
        }

        /* ---------------------------------------------
           CHECK PAYMENT METHOD
        --------------------------------------------- */

        $selectedMethod = null;

        if ($error === '') {

            $methodCheck = $pdo->prepare("
                SELECT id, name, provider
                FROM payment_methods
                WHERE id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            $methodCheck->execute([$methodId]);

            $selectedMethod = $methodCheck->fetch(PDO::FETCH_ASSOC);

            if (!$selectedMethod) {
                $error = 'The selected payment method is unavailable.';
            }
        }

        /* ---------------------------------------------
           PREVENT DUPLICATE PROVIDER REFERENCES
        --------------------------------------------- */

        if ($error === '') {

            $duplicateCheck = $pdo->prepare("
                SELECT id
                FROM payments
                WHERE provider_reference = ?
                  AND id <> ?
                  AND status IN ('under_review', 'paid')
                LIMIT 1
            ");

            $duplicateCheck->execute([
                $providerReference,
                $payment['id']
            ]);

            if ($duplicateCheck->fetch()) {
                $error = 'This transaction reference has already been submitted. Please check your receipt.';
            }
        }

        /* ---------------------------------------------
           SECURE RECEIPT UPLOAD
        --------------------------------------------- */

        if (
            $error === '' &&
            isset($_FILES['receipt']) &&
            $_FILES['receipt']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            $file = $_FILES['receipt'];

            if ($file['error'] !== UPLOAD_ERR_OK) {

                $uploadError = 'The receipt could not be uploaded. Please try again.';

            } elseif ($file['size'] > 5 * 1024 * 1024) {

                $uploadError = 'The receipt must not exceed 5 MB.';

            } else {

                $allowedMimeTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'application/pdf' => 'pdf'
                ];

                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($file['tmp_name']);

                if (!isset($allowedMimeTypes[$mimeType])) {

                    $uploadError = 'Only JPG, PNG, WEBP and PDF receipts are allowed.';

                } else {

                    $uploadDirectory = __DIR__ . '/uploads/payment-receipts/';

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true) &&
                        !is_dir($uploadDirectory)
                    ) {
                        $uploadError = 'The receipt upload directory could not be created.';
                    } else {

                        $fileName = bin2hex(random_bytes(20))
                            . '.'
                            . $allowedMimeTypes[$mimeType];

                        $destination = $uploadDirectory . $fileName;

                        if (move_uploaded_file($file['tmp_name'], $destination)) {

                            $newReceiptPath = 'uploads/payment-receipts/' . $fileName;
                            $receiptPath = $newReceiptPath;

                        } else {

                            $uploadError = 'The receipt could not be saved. Please try again.';

                        }
                    }
                }
            }

            if ($uploadError !== '') {
                $error = $uploadError;
            }
        }

        /* ---------------------------------------------
           SAVE PAYMENT SUBMISSION
        --------------------------------------------- */

        if ($error === '') {

            try {

                $pdo->beginTransaction();

                /*
                 * Lock the payment record to prevent
                 * simultaneous duplicate submissions.
                 */

                $lockQuery = $pdo->prepare("
                    SELECT id, status
                    FROM payments
                    WHERE id = ?
                      AND user_id = ?
                    FOR UPDATE
                ");

                $lockQuery->execute([
                    $payment['id'],
                    $user['id']
                ]);

                $lockedPayment = $lockQuery->fetch(PDO::FETCH_ASSOC);

                if (
                    !$lockedPayment ||
                    $lockedPayment['status'] !== 'pending'
                ) {
                    throw new RuntimeException(
                        'This payment has already been submitted or updated.'
                    );
                }

                /*
                 * Save the student's payment evidence.
                 * A payment remains unavailable until verified.
                 */

                $updatePayment = $pdo->prepare("
                    UPDATE payments

                    SET
                        payment_method_id = ?,
                        provider_reference = ?,
                        payer_phone = ?,
                        receipt_path = ?,
                        status = 'under_review',
                        submitted_at = NOW()

                    WHERE id = ?
                      AND user_id = ?
                      AND status = 'pending'
                ");

                $updatePayment->execute([
                    $methodId,
                    $providerReference,
                    $payerPhone !== '' ? $payerPhone : null,
                    $receiptPath,
                    $payment['id'],
                    $user['id']
                ]);

                if ($updatePayment->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Payment submission could not be completed.'
                    );
                }

                /*
                 * Record the status transition if the
                 * migration-created history table exists.
                 */

                try {

                    $history = $pdo->prepare("
                        INSERT INTO payment_status_history
                        (
                            payment_id,
                            old_status,
                            new_status,
                            changed_by,
                            note,
                            created_at
                        )
                        VALUES (?, 'pending', 'under_review', ?, ?, NOW())
                    ");

                    $history->execute([
                        $payment['id'],
                        $user['id'],
                        'Student submitted payment details for verification.'
                    ]);

                } catch (PDOException $historyError) {

                    /*
                     * The payment submission itself must not
                     * be lost because of an optional history
                     * table compatibility issue.
                     */
                    error_log(
                        'Payment history log error: '
                        . $historyError->getMessage()
                    );
                }

                $pdo->commit();

                $success = 'Your payment details have been submitted successfully. The administrator will verify your transaction before activating your course.';

                /*
                 * Refresh payment details.
                 */

                $paymentQuery->execute([
                    $reference,
                    $user['id']
                ]);

                $payment = $paymentQuery->fetch(PDO::FETCH_ASSOC);

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                /*
                 * Remove the newly uploaded file if the
                 * database operation failed.
                 */

                if (
                    $newReceiptPath !== null &&
                    is_file(__DIR__ . '/' . $newReceiptPath)
                ) {
                    unlink(__DIR__ . '/' . $newReceiptPath);
                }

                error_log(
                    'JOEL ICT Checkout Error: '
                    . $e->getMessage()
                );

                $error = 'We could not submit your payment details. Please refresh the page and try again.';
            }
        }
    }
}

/* =========================================================
   DISPLAY DATA
========================================================= */

$status = (string)$payment['status'];

$statusLabel = checkoutStatusLabel($status);
$statusClass = checkoutStatusClass($status);

$studentName = checkoutEscape($user['full_name'] ?? 'Student');
$studentEmail = checkoutEscape($user['email'] ?? '');

$courseTitle = checkoutEscape($payment['course_title']);
$courseDescription = checkoutEscape(
    $payment['short_description'] ?? 'Course enrollment'
);

$transactionReference = checkoutEscape(
    $payment['transaction_reference']
);

$amount = checkoutMoney(
    $payment['amount'],
    $payment['currency'] ?: 'TZS'
);

$logo = checkoutAsset('assets/images/e.jpg');
$courseImage = checkoutAsset($payment['thumbnail'] ?? '');

$myLearningUrl = url('student/my-learning.php');
$availableCoursesUrl = url('student/available-courses.php');

$canSubmitPayment = $status === 'pending';

/*
 * A gateway is not enabled until a provider adapter,
 * credentials and verified callback handler are configured.
 *
 * Do not enable this flag just to display a payment option.
 */
$automaticGatewayConfigured = false;

$initialMethodId = (int)($payment['payment_method_id'] ?? 0);

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Secure Checkout | JOEL ICT Learning</title>

<meta
    name="description"
    content="Secure course checkout and payment verification at JOEL ICT Learning."
>

<meta name="theme-color" content="#07152d">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link
    href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
>

<style>

:root {
    --navy: #07152d;
    --navy-2: #10284b;
    --blue: #246bfe;
    --blue-dark: #1554d5;
    --cyan: #17bfd6;
    --ink: #17243b;
    --muted: #718096;
    --line: #e8edf5;
    --surface: #ffffff;
    --background: #f3f6fc;
    --green: #159b69;
    --orange: #c17b12;
    --red: #bd3945;
    --shadow: 0 22px 65px rgba(19, 43, 82, .09);
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--ink);
    min-height: 100vh;
}

button,
input {
    font: inherit;
}

a {
    color: inherit;
    text-decoration: none;
}

button:focus-visible,
input:focus-visible,
a:focus-visible {
    outline: 3px solid rgba(36,107,254,.35);
    outline-offset: 3px;
}

/* TOP NAVIGATION */

.topbar {
    height: 76px;
    padding: 0 6%;
    background: rgba(255,255,255,.96);
    border-bottom: 1px solid var(--line);
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: relative;
    z-index: 5;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    font-family: 'Manrope', sans-serif;
    font-size: 16px;
    font-weight: 900;
    letter-spacing: -.5px;
}

.brand img {
    width: 43px;
    height: 43px;
    object-fit: contain;
    border-radius: 12px;
}

.secure-label {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #53647d;
    font-size: 12px;
    font-weight: 800;
}

.secure-label i {
    color: var(--green);
    font-size: 16px;
}

/* HERO */

.hero {
    position: relative;
    overflow: hidden;
    padding: 56px 6% 93px;
    color: white;
    background:
        radial-gradient(circle at 88% 20%, rgba(23,191,214,.22), transparent 29%),
        radial-gradient(circle at 10% 100%, rgba(36,107,254,.25), transparent 35%),
        linear-gradient(125deg, #07152d, #102c53 65%, #123b65);
}

.hero::before,
.hero::after {
    content: "";
    position: absolute;
    border: 1px solid rgba(255,255,255,.10);
    border-radius: 50%;
    pointer-events: none;
    animation: orbit 25s linear infinite;
}

.hero::before {
    width: 460px;
    height: 460px;
    right: -120px;
    top: -280px;
}

.hero::after {
    width: 290px;
    height: 290px;
    right: 80px;
    top: -165px;
    animation-direction: reverse;
}

@keyframes orbit {
    to {
        transform: rotate(360deg);
    }
}

.hero-content {
    max-width: 1180px;
    margin: auto;
    position: relative;
    z-index: 1;
    animation: reveal .8s ease both;
}

@keyframes reveal {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 17px;
    color: #a4edf5;
    text-transform: uppercase;
    letter-spacing: 2px;
    font-size: 10px;
    font-weight: 900;
}

.hero h1 {
    font-family: 'Manrope', sans-serif;
    font-size: clamp(32px, 5vw, 48px);
    line-height: 1.12;
    letter-spacing: -2px;
    margin-bottom: 15px;
}

.hero h1 span {
    background: linear-gradient(90deg, #fff, #8eeafa, #85aaff, #fff);
    background-size: 220% auto;
    color: transparent;
    -webkit-background-clip: text;
    background-clip: text;
    animation: gradientText 6s linear infinite;
}

@keyframes gradientText {
    to {
        background-position: 220% center;
    }
}

.hero p {
    max-width: 610px;
    color: #c0cee1;
    font-size: 14px;
    line-height: 1.85;
}

/* MAIN LAYOUT */

.checkout-wrap {
    width: min(1180px, 88%);
    margin: -44px auto 70px;
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(310px, .8fr);
    gap: 25px;
    align-items: start;
    position: relative;
    z-index: 2;
}

.panel {
    min-width: 0;
    padding: 30px;
    background: white;
    border: 1px solid rgba(224,232,243,.9);
    border-radius: 22px;
    box-shadow: var(--shadow);
    animation: reveal .8s ease both;
}

.panel:nth-child(2) {
    animation-delay: .12s;
}

.panel-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 23px;
}

.heading-icon {
    width: 45px;
    height: 45px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    background: #edf3ff;
    color: var(--blue);
    font-size: 17px;
    flex-shrink: 0;
}

.panel-heading h2 {
    font-family: 'Manrope', sans-serif;
    font-size: 19px;
    font-weight: 900;
    letter-spacing: -.5px;
}

.panel-heading p {
    color: var(--muted);
    font-size: 11px;
    margin-top: 4px;
}

/* ALERTS */

.alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 15px 16px;
    border-radius: 13px;
    margin-bottom: 20px;
    font-size: 12px;
    line-height: 1.7;
}

.alert i {
    margin-top: 2px;
}

.alert.error {
    color: #a52c36;
    background: #fff0f1;
    border: 1px solid #ffd6da;
}

.alert.success {
    color: #08734c;
    background: #eafaf3;
    border: 1px solid #c8f0dd;
}

.alert.info {
    color: #2459a6;
    background: #eef5ff;
    border: 1px solid #d6e6ff;
}

/* STUDENT DETAILS */

.student-details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    padding: 18px;
    background: #f7f9fd;
    border: 1px solid var(--line);
    border-radius: 15px;
    margin-bottom: 25px;
}

.detail-label {
    color: var(--muted);
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    margin-bottom: 7px;
}

.detail-value {
    font-size: 13px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

/* PAYMENT METHODS */

.section-label {
    font-family: 'Manrope', sans-serif;
    font-size: 14px;
    font-weight: 900;
    margin: 22px 0 12px;
}

.method-list {
    display: grid;
    gap: 12px;
}

.method-option {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 17px;
    border: 1px solid var(--line);
    border-radius: 15px;
    background: white;
    cursor: pointer;
    transition: .25s ease;
}

.method-option:hover {
    border-color: #a9c5ff;
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(36,107,254,.07);
}

.method-option:has(input:checked) {
    border-color: var(--blue);
    background: #f5f8ff;
    box-shadow: 0 0 0 3px rgba(36,107,254,.08);
}

.method-option input {
    accent-color: var(--blue);
    margin-top: 5px;
}

.method-content {
    flex: 1;
    min-width: 0;
}

.method-title-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    align-items: center;
}

.method-name {
    font-size: 13px;
    font-weight: 900;
}

.method-provider {
    color: var(--blue);
    font-size: 10px;
    font-weight: 800;
    margin-top: 4px;
}

.method-instructions {
    color: #68788e;
    font-size: 11px;
    line-height: 1.7;
    margin-top: 9px;
    white-space: pre-line;
}

.method-account {
    display: grid;
    gap: 7px;
    margin-top: 12px;
    padding: 12px;
    border-radius: 10px;
    background: #f3f7fd;
}

.account-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    font-size: 11px;
}

.account-row span {
    color: var(--muted);
}

.account-row strong {
    text-align: right;
    overflow-wrap: anywhere;
}

.default-tag {
    background: #e8f8f0;
    color: #138258;
    padding: 5px 8px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 900;
    white-space: nowrap;
}

.method-logo {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    border-radius: 11px;
    object-fit: contain;
    padding: 4px;
    border: 1px solid var(--line);
    background: white;
}

/* FORM */

.field-label {
    display: block;
    margin: 22px 0 9px;
    font-size: 12px;
    font-weight: 900;
}

.form-control {
    width: 100%;
    min-height: 51px;
    padding: 13px 15px;
    border: 1px solid #dce4ef;
    border-radius: 12px;
    outline: none;
    color: var(--ink);
    background: white;
    font-size: 13px;
    transition: .2s ease;
}

.form-control:focus {
    border-color: var(--blue);
    box-shadow: 0 0 0 4px rgba(36,107,254,.09);
}

.hint {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
    margin-top: 8px;
}

/* RECEIPT UPLOAD */

.upload-box {
    display: block;
    position: relative;
    padding: 22px;
    border: 1.5px dashed #b9c9e2;
    border-radius: 14px;
    background: #f8faff;
    text-align: center;
    cursor: pointer;
    transition: .25s ease;
}

.upload-box:hover {
    border-color: var(--blue);
    background: #f1f6ff;
}

.upload-box input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}

.upload-icon {
    width: 43px;
    height: 43px;
    margin: 0 auto 10px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: #eaf1ff;
    color: var(--blue);
    font-size: 18px;
}

.upload-title {
    display: block;
    font-size: 12px;
    font-weight: 900;
}

.upload-subtitle {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 6px;
    line-height: 1.6;
}

.file-name {
    display: block;
    margin-top: 10px;
    color: var(--blue);
    font-size: 11px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

/* BUTTONS */

.submit-button {
    width: 100%;
    min-height: 55px;
    border: 0;
    border-radius: 13px;
    margin-top: 24px;
    padding: 14px 20px;
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 10px;
    background: linear-gradient(105deg, #246bfe, #1454d8, #12a9ca);
    background-size: 200% auto;
    color: white;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1px;
    cursor: pointer;
    transition: .3s ease;
    box-shadow: 0 12px 25px rgba(36,107,254,.22);
}

.submit-button:hover {
    background-position: right center;
    transform: translateY(-2px);
    box-shadow: 0 16px 30px rgba(36,107,254,.3);
}

.submit-button:disabled {
    opacity: .65;
    cursor: wait;
    transform: none;
}

.secondary-button {
    min-height: 48px;
    width: 100%;
    display: flex;
    justify-content: center;
    align-items: center;
    margin-top: 13px;
    border: 1px solid var(--line);
    border-radius: 12px;
    color: #45628d;
    background: white;
    font-size: 11px;
    font-weight: 900;
}

/* COURSE SUMMARY */

.course-summary {
    display: flex;
    gap: 15px;
    padding-bottom: 23px;
    border-bottom: 1px solid var(--line);
}

.course-thumb {
    width: 90px;
    height: 82px;
    flex-shrink: 0;
    border-radius: 14px;
    background: linear-gradient(135deg, #0d2750, #246bfe);
    display: grid;
    place-items: center;
    color: white;
    overflow: hidden;
}

.course-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.course-thumb i {
    font-size: 26px;
}

.course-summary h3 {
    font-family: 'Manrope', sans-serif;
    font-size: 14px;
    line-height: 1.5;
    margin: 2px 0 7px;
}

.course-summary p {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
}

/* PRICE */

.amount-box {
    padding: 23px 0;
    border-bottom: 1px solid var(--line);
}

.amount-label {
    color: var(--muted);
    font-size: 11px;
    font-weight: 800;
}

.amount {
    color: var(--navy);
    font-family: 'Manrope', sans-serif;
    font-size: 32px;
    font-weight: 900;
    letter-spacing: -1.5px;
    margin-top: 6px;
    overflow-wrap: anywhere;
}

.status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border-radius: 30px;
    padding: 9px 13px;
    font-size: 10px;
    font-weight: 900;
    margin-top: 17px;
}

.status.pending {
    background: #fff7e8;
    color: #a86a08;
}

.status.review {
    background: #edf3ff;
    color: #245bb4;
}

.status.paid {
    background: #e8f8f0;
    color: #128357;
}

.status.failed {
    background: #fff0f1;
    color: #b52f3b;
}

/* REFERENCE */

.reference-box {
    margin-top: 20px;
    padding: 16px;
    border: 1px dashed #b8c9e5;
    border-radius: 13px;
    background: #f7faff;
}

.reference-value-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.reference-value {
    color: #174eb5;
    font-size: 12px;
    font-weight: 900;
    overflow-wrap: anywhere;
    margin-top: 7px;
}

.copy-button {
    border: 0;
    background: #e6efff;
    color: #1b59bd;
    border-radius: 8px;
    padding: 8px 10px;
    cursor: pointer;
    font-size: 10px;
    font-weight: 900;
    flex-shrink: 0;
}

/* TIMELINE */

.steps {
    margin-top: 25px;
}

.steps h3 {
    font-size: 12px;
    font-weight: 900;
    margin-bottom: 17px;
}

.step {
    display: flex;
    gap: 12px;
    margin-bottom: 17px;
}

.step-number {
    width: 27px;
    height: 27px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #edf3ff;
    color: var(--blue);
    display: grid;
    place-items: center;
    font-size: 10px;
    font-weight: 900;
}

.step p {
    color: #68778d;
    font-size: 10px;
    line-height: 1.7;
}

.step strong {
    color: var(--ink);
}

.support-note {
    margin-top: 22px;
    padding: 15px;
    border-radius: 13px;
    background: #f3f8ff;
    color: #64748b;
    font-size: 10px;
    line-height: 1.8;
}

.bottom-links {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    margin-top: 23px;
}

.bottom-links a {
    color: #3567c4;
    font-size: 11px;
    font-weight: 900;
}

.footer {
    text-align: center;
    color: #8491a5;
    font-size: 10px;
    padding: 0 20px 30px;
}

/* GATEWAY PLACEHOLDER */

.gateway-note {
    margin-top: 18px;
    padding: 15px;
    border: 1px solid #dce7f7;
    border-radius: 13px;
    background: #f7faff;
    color: #63748e;
    font-size: 10px;
    line-height: 1.8;
}

.gateway-note strong {
    color: #294c80;
}

/* RESPONSIVE */

@media (max-width: 850px) {
    .checkout-wrap {
        grid-template-columns: 1fr;
        width: min(650px, 90%);
    }

    .hero {
        padding: 45px 6% 75px;
    }
}

@media (max-width: 520px) {
    .topbar {
        padding: 0 5%;
        height: 67px;
    }

    .brand {
        font-size: 12px;
    }

    .brand img {
        width: 36px;
        height: 36px;
    }

    .secure-label {
        font-size: 9px;
    }

    .panel {
        padding: 20px;
        border-radius: 17px;
    }

    .student-details {
        grid-template-columns: 1fr;
    }

    .amount {
        font-size: 27px;
    }

    .method-option {
        padding: 14px;
    }

    .account-row {
        align-items: flex-start;
    }
}

@media (prefers-reduced-motion: reduce) {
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

<header class="topbar">

    <a href="<?= checkoutEscape(url('index.php')) ?>" class="brand">

        <img
            src="<?= checkoutEscape($logo) ?>"
            alt="JOEL ICT Learning logo"
        >

        <span>JOEL ICT LEARNING</span>

    </a>

    <div class="secure-label">
        <i class="fa-solid fa-shield-halved"></i>
        SECURE CHECKOUT
    </div>

</header>

<section class="hero">

    <div class="hero-content">

        <div class="eyebrow">
            <i class="fa-solid fa-lock"></i>
            STUDENT PAYMENT CENTRE
        </div>

        <h1>
            Complete your
            <span>enrollment.</span>
        </h1>

        <p>
            Make your course payment using your preferred payment method.
            Submit your transaction details and track verification securely
            through JOEL ICT Learning.
        </p>

    </div>

</section>

<main class="checkout-wrap">

    <!-- PAYMENT FORM -->

    <section class="panel">

        <div class="panel-heading">

            <div class="heading-icon">
                <i class="fa-solid fa-wallet"></i>
            </div>

            <div>
                <h2>Payment information</h2>
                <p>Choose a payment method and submit your payment evidence.</p>
            </div>

        </div>

        <?php if ($error !== ''): ?>

            <div class="alert error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <div><?= checkoutEscape($error) ?></div>
            </div>

        <?php endif; ?>

        <?php if ($success !== ''): ?>

            <div class="alert success">
                <i class="fa-solid fa-circle-check"></i>
                <div><?= checkoutEscape($success) ?></div>
            </div>

        <?php endif; ?>

        <div class="student-details">

            <div>
                <div class="detail-label">Student name</div>
                <div class="detail-value"><?= $studentName ?></div>
            </div>

            <div>
                <div class="detail-label">Student email</div>
                <div class="detail-value"><?= $studentEmail ?></div>
            </div>

        </div>

        <?php if ($status === 'pending'): ?>

            <?php if (count($paymentMethods) > 0): ?>

                <form
                    method="POST"
                    id="paymentForm"
                    enctype="multipart/form-data"
                >

                    <input
                        type="hidden"
                        name="_csrf"
                        value="<?= checkoutEscape(Security::csrf()) ?>"
                    >

                    <input
                        type="hidden"
                        name="reference"
                        value="<?= $transactionReference ?>"
                    >

                    <div class="section-label">
                        Select your payment method
                    </div>

                    <div class="method-list">

                        <?php foreach ($paymentMethods as $method): ?>

                            <?php
                                $methodName = (string)$method['name'];
                                $methodProvider = (string)($method['provider'] ?? '');
                                $methodLogo = checkoutAsset($method['logo_path'] ?? '');
                                $methodIsDefault = (int)($method['is_default'] ?? 0) === 1;
                            ?>

                            <label class="method-option">

                                <input
                                    type="radio"
                                    name="payment_method_id"
                                    value="<?= (int)$method['id'] ?>"
                                    required
                                    <?= $initialMethodId === (int)$method['id'] || ($initialMethodId === 0 && $methodIsDefault) ? 'checked' : '' ?>
                                >

                                <?php if ($methodLogo !== ''): ?>

                                    <img
                                        src="<?= checkoutEscape($methodLogo) ?>"
                                        alt="<?= checkoutEscape($methodName) ?>"
                                        class="method-logo"
                                    >

                                <?php else: ?>

                                    <div class="heading-icon">
                                        <i class="fa-solid fa-building-columns"></i>
                                    </div>

                                <?php endif; ?>

                                <div class="method-content">

                                    <div class="method-title-row">

                                        <div class="method-name">
                                            <?= checkoutEscape($methodName) ?>
                                        </div>

                                        <?php if ($methodIsDefault): ?>
                                            <span class="default-tag">RECOMMENDED</span>
                                        <?php endif; ?>

                                    </div>

                                    <?php if ($methodProvider !== ''): ?>

                                        <div class="method-provider">
                                            <?= checkoutEscape($methodProvider) ?>
                                        </div>

                                    <?php endif; ?>

                                    <?php if (!empty($method['instructions'])): ?>

                                        <div class="method-instructions">
                                            <?= checkoutEscape($method['instructions']) ?>
                                        </div>

                                    <?php endif; ?>

                                    <?php if (
                                        !empty($method['account_name']) ||
                                        !empty($method['account_number']) ||
                                        !empty($method['account_details'])
                                    ): ?>

                                        <div class="method-account">

                                            <?php if (!empty($method['account_name'])): ?>

                                                <div class="account-row">
                                                    <span>Account name</span>
                                                    <strong><?= checkoutEscape($method['account_name']) ?></strong>
                                                </div>

                                            <?php endif; ?>

                                            <?php if (!empty($method['account_number'])): ?>

                                                <div class="account-row">
                                                    <span>Account / number</span>
                                                    <strong><?= checkoutEscape($method['account_number']) ?></strong>
                                                </div>

                                            <?php endif; ?>

                                            <?php if (!empty($method['account_details'])): ?>

                                                <div class="account-row">
                                                    <span>Additional details</span>
                                                    <strong><?= checkoutEscape($method['account_details']) ?></strong>
                                                </div>

                                            <?php endif; ?>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            </label>

                        <?php endforeach; ?>

                    </div>

                    <div class="gateway-note">

                        <strong>
                            <i class="fa-solid fa-globe"></i>
                            Online gateway payments
                        </strong>

                        <p>
                            Automated gateway payments can be enabled after
                            configuring your chosen provider's API credentials,
                            payment initiation and verified callback endpoint.
                            Until then, use one of the available manual payment
                            methods above.
                        </p>

                    </div>

                    <label
                        class="field-label"
                        for="provider_reference"
                    >
                        Transaction reference
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="provider_reference"
                        name="provider_reference"
                        maxlength="150"
                        placeholder="Enter the reference from your payment receipt"
                        required
                    >

                    <p class="hint">
                        Enter the transaction ID or reference provided by your
                        mobile-money service or bank after making payment.
                    </p>

                    <label
                        class="field-label"
                        for="payer_phone"
                    >
                        Payer phone number
                        <span style="font-weight:500;color:#8794a7;">(optional)</span>
                    </label>

                    <input
                        type="tel"
                        class="form-control"
                        id="payer_phone"
                        name="payer_phone"
                        maxlength="30"
                        placeholder="Example: 2557XXXXXXXX"
                    >

                    <p class="hint">
                        Enter the phone number used to make the payment when
                        paying through mobile money.
                    </p>

                    <label class="field-label">
                        Upload payment receipt
                        <span style="font-weight:500;color:#8794a7;">(optional)</span>
                    </label>

                    <label class="upload-box" for="receipt">

                        <input
                            type="file"
                            id="receipt"
                            name="receipt"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                        >

                        <span class="upload-icon">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                        </span>

                        <span class="upload-title">
                            Choose your payment receipt
                        </span>

                        <span class="upload-subtitle">
                            JPG, PNG, WEBP or PDF · Maximum size 5 MB
                        </span>

                        <span class="file-name" id="fileName">
                            No file selected
                        </span>

                    </label>

                    <div class="alert info" style="margin-top:18px;margin-bottom:0;">
                        <i class="fa-solid fa-shield-halved"></i>
                        <div>
                            Your payment will remain under verification until
                            an administrator confirms the transaction. Do not
                            share your mobile-money PIN or password.
                        </div>
                    </div>

                    <button
                        type="submit"
                        class="submit-button"
                        id="submitButton"
                    >
                        <i class="fa-solid fa-paper-plane"></i>
                        SUBMIT PAYMENT FOR VERIFICATION
                    </button>

                </form>

            <?php else: ?>

                <div class="alert error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <div>
                        No active payment methods are currently configured.
                        Please contact the platform administrator.
                    </div>
                </div>

            <?php endif; ?>

        <?php elseif ($status === 'under_review'): ?>

            <div class="alert info">
                <i class="fa-solid fa-hourglass-half"></i>
                <div>
                    <strong>Your payment details have been received.</strong>
                    The administrator is checking your transaction. Your
                    course access will be activated after successful verification.
                </div>
            </div>

            <div class="student-details">

                <div>
                    <div class="detail-label">Submitted reference</div>
                    <div class="detail-value">
                        <?= checkoutEscape($payment['provider_reference'] ?? 'Not available') ?>
                    </div>
                </div>

                <div>
                    <div class="detail-label">Submitted on</div>
                    <div class="detail-value">
                        <?= !empty($payment['submitted_at'])
                            ? checkoutEscape(date('d M Y, H:i', strtotime($payment['submitted_at'])))
                            : 'Awaiting record' ?>
                    </div>
                </div>

                <div>
                    <div class="detail-label">Payment status</div>
                    <div class="detail-value">Under verification</div>
                </div>

                <div>
                    <div class="detail-label">Receipt</div>
                    <div class="detail-value">
                        <?= !empty($payment['receipt_path']) ? 'Receipt uploaded' : 'No receipt uploaded' ?>
                    </div>
                </div>

            </div>

            <a
                class="submit-button"
                href="<?= checkoutEscape($myLearningUrl) ?>"
            >
                OPEN MY LEARNING
            </a>

        <?php elseif ($status === 'paid'): ?>

            <div class="alert success">
                <i class="fa-solid fa-circle-check"></i>
                <div>
                    <strong>Payment confirmed successfully.</strong>
                    Your course payment has been verified. You can now access
                    your enrolled courses.
                </div>
            </div>

            <?php if (!empty($payment['verified_at'])): ?>

                <p class="hint">
                    Verified on
                    <?= checkoutEscape(date('d M Y, H:i', strtotime($payment['verified_at']))) ?>
                </p>

            <?php endif; ?>

            <a
                class="submit-button"
                href="<?= checkoutEscape($myLearningUrl) ?>"
            >
                <i class="fa-solid fa-graduation-cap"></i>
                OPEN MY LEARNING
            </a>

        <?php else: ?>

            <div class="alert error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <div>
                    This payment is marked as
                    <strong><?= checkoutEscape($status) ?></strong>.
                    Please contact the platform administrator for assistance.
                </div>
            </div>

            <a
                class="secondary-button"
                href="<?= checkoutEscape($availableCoursesUrl) ?>"
            >
                BROWSE AVAILABLE COURSES
            </a>

        <?php endif; ?>

        <div class="bottom-links">
            <a href="<?= checkoutEscape($availableCoursesUrl) ?>">
                Browse courses
            </a>

            <a href="<?= checkoutEscape($myLearningUrl) ?>">
                My learning
            </a>
        </div>

    </section>

    <!-- ORDER SUMMARY -->

    <aside class="panel">

        <div class="panel-heading">

            <div class="heading-icon">
                <i class="fa-solid fa-receipt"></i>
            </div>

            <div>
                <h2>Order summary</h2>
                <p>Review your course enrollment details.</p>
            </div>

        </div>

        <div class="course-summary">

            <div class="course-thumb">

                <?php if ($courseImage !== ''): ?>

                    <img
                        src="<?= checkoutEscape($courseImage) ?>"
                        alt="<?= $courseTitle ?>"
                        onerror="this.style.display='none';"
                    >

                <?php else: ?>

                    <i class="fa-solid fa-graduation-cap"></i>

                <?php endif; ?>

            </div>

            <div>
                <h3><?= $courseTitle ?></h3>
                <p><?= $courseDescription ?></p>
            </div>

        </div>

        <div class="amount-box">

            <div class="amount-label">
                Total amount payable
            </div>

            <div class="amount">
                <?= checkoutEscape($amount) ?>
            </div>

            <div class="status <?= checkoutEscape($statusClass) ?>">
                <i class="fa-solid fa-circle"></i>
                <?= checkoutEscape($statusLabel) ?>
            </div>

        </div>

        <div class="reference-box">

            <div class="detail-label">
                Your platform payment reference
            </div>

            <div class="reference-value-row">

                <div class="reference-value" id="platformReference">
                    <?= $transactionReference ?>
                </div>

                <button
                    type="button"
                    class="copy-button"
                    id="copyReference"
                >
                    <i class="fa-regular fa-copy"></i>
                    COPY
                </button>

            </div>

            <p class="hint">
                Keep this reference when contacting platform support.
                It is different from the transaction reference issued by
                your bank or mobile-money provider.
            </p>

        </div>

        <div class="steps">

            <h3>How your payment works</h3>

            <div class="step">
                <div class="step-number">1</div>
                <p>
                    <strong>Select a payment method.</strong><br>
                    Read the merchant or bank account instructions.
                </p>
            </div>

            <div class="step">
                <div class="step-number">2</div>
                <p>
                    <strong>Make your payment.</strong><br>
                    Pay the exact amount shown in your order summary.
                </p>
            </div>

            <div class="step">
                <div class="step-number">3</div>
                <p>
                    <strong>Submit payment evidence.</strong><br>
                    Enter your provider transaction reference and upload
                    your receipt if available.
                </p>
            </div>

            <div class="step">
                <div class="step-number">4</div>
                <p>
                    <strong>Wait for verification.</strong><br>
                    Your course access is activated after the payment is confirmed.
                </p>
            </div>

        </div>

        <div class="support-note">
            <i class="fa-solid fa-circle-info"></i>
            Keep your payment receipt until your payment has been verified.
            Never share your mobile-money PIN, banking password or OTP.
        </div>

    </aside>

</main>

<footer class="footer">
    &copy; <?= date('Y') ?> JOEL ICT Learning. All rights reserved.
</footer>

<script>

/* =========================================================
   RECEIPT FILE DISPLAY
========================================================= */

const receiptInput = document.getElementById('receipt');
const fileNameDisplay = document.getElementById('fileName');

if (receiptInput && fileNameDisplay) {

    receiptInput.addEventListener('change', function () {

        if (this.files && this.files.length > 0) {

            const file = this.files[0];

            if (file.size > 5 * 1024 * 1024) {
                alert('The receipt must not exceed 5 MB.');
                this.value = '';
                fileNameDisplay.textContent = 'No file selected';
                return;
            }

            fileNameDisplay.textContent = file.name;

        } else {

            fileNameDisplay.textContent = 'No file selected';

        }
    });
}

/* =========================================================
   COPY PLATFORM PAYMENT REFERENCE
========================================================= */

const copyButton = document.getElementById('copyReference');
const platformReference = document.getElementById('platformReference');

if (copyButton && platformReference) {

    copyButton.addEventListener('click', async function () {

        const value = platformReference.textContent.trim();

        try {

            await navigator.clipboard.writeText(value);

            copyButton.innerHTML = '<i class="fa-solid fa-check"></i> COPIED';

            setTimeout(() => {
                copyButton.innerHTML = '<i class="fa-regular fa-copy"></i> COPY';
            }, 1800);

        } catch (error) {

            alert('Please copy this reference manually: ' + value);

        }
    });
}

/* =========================================================
   SUBMISSION BUTTON
========================================================= */

const paymentForm = document.getElementById('paymentForm');
const submitButton = document.getElementById('submitButton');

if (paymentForm && submitButton) {

    paymentForm.addEventListener('submit', function (event) {

        if (!paymentForm.checkValidity()) {
            return;
        }

        const selectedMethod = paymentForm.querySelector(
            'input[name="payment_method_id"]:checked'
        );

        if (!selectedMethod) {
            event.preventDefault();
            alert('Please select a payment method.');
            return;
        }

        submitButton.disabled = true;

        submitButton.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i> SUBMITTING PAYMENT...';
    });
}

</script>

</body>
</html>
