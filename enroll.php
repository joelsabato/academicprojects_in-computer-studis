<?php
declare(strict_types=1);

/**
 * JOEL ICT LEARNING PLATFORM
 * Premium Course Enrollment Page
 * File: enroll.php
 */

require_once __DIR__ . '/middleware/student.php';

$user = Auth::user();

if (!$user) {
    header('Location: ' . url('login.php'));
    exit;
}

if (!function_exists('enrollEscape')) {
    function enrollEscape($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('enrollImage')) {
    function enrollImage($image): string
    {
        $image = trim((string)($image ?? ''));

        if ($image === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $image)) {
            return $image;
        }

        return url(ltrim($image, '/'));
    }
}

$courseId = (int)($_GET['course_id'] ?? $_POST['course_id'] ?? 0);

$error = '';
$success = '';

if ($courseId <= 0) {
    http_response_code(400);
    exit('Invalid course selection.');
}

/*
|--------------------------------------------------------------------------
| Load published course
|--------------------------------------------------------------------------
*/

$courseQuery = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.short_description,
        c.description,
        c.thumbnail,
        c.price,
        c.level,
        c.language,
        c.duration_minutes,
        c.certificate_enabled,
        cat.name AS category
    FROM courses c
    LEFT JOIN categories cat ON cat.id = c.category_id
    WHERE c.id = ?
      AND c.status = 'published'
    LIMIT 1
");

$courseQuery->execute([$courseId]);
$course = $courseQuery->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    http_response_code(404);
    exit('This course is unavailable or has not been published.');
}

/*
|--------------------------------------------------------------------------
| Check existing enrollment
|--------------------------------------------------------------------------
*/

$enrollmentQuery = $pdo->prepare("
    SELECT id, status, progress_percent
    FROM enrollments
    WHERE user_id = ?
      AND course_id = ?
    LIMIT 1
");

$enrollmentQuery->execute([$user['id'], $courseId]);
$existingEnrollment = $enrollmentQuery->fetch(PDO::FETCH_ASSOC);

if ($existingEnrollment) {
    if (in_array($existingEnrollment['status'], ['active', 'completed'], true)) {
        header('Location: ' . url('student/my-learning.php'));
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| Handle enrollment submission
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Security::verifyCsrf($_POST['_csrf'] ?? null);

    if (empty($_POST['confirm_enrollment'])) {
        $error = 'Please confirm that you want to enroll in this course.';
    } else {

        try {
            $pdo->beginTransaction();

            // Recheck enrollment inside the transaction.
            $check = $pdo->prepare("
                SELECT id, status
                FROM enrollments
                WHERE user_id = ?
                  AND course_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $check->execute([$user['id'], $courseId]);
            $currentEnrollment = $check->fetch(PDO::FETCH_ASSOC);

            if ($currentEnrollment && in_array(
                $currentEnrollment['status'],
                ['active', 'completed'],
                true
            )) {
                $pdo->commit();

                header('Location: ' . url('student/my-learning.php'));
                exit;
            }

            $price = (float)$course['price'];

            /*
            |--------------------------------------------------------------------------
            | FREE COURSE
            |--------------------------------------------------------------------------
            */

            if ($price <= 0) {

                if ($currentEnrollment) {
                    $activate = $pdo->prepare("
                        UPDATE enrollments
                        SET status = 'active'
                        WHERE id = ?
                    ");

                    $activate->execute([$currentEnrollment['id']]);

                } else {
                    $insert = $pdo->prepare("
                        INSERT INTO enrollments (
                            user_id,
                            course_id,
                            status,
                            progress_percent
                        )
                        VALUES (?, ?, 'active', 0)
                    ");

                    $insert->execute([$user['id'], $courseId]);
                }

                $pdo->commit();

                header('Location: ' . url('student/my-learning.php'));
                exit;
            }

            /*
            |--------------------------------------------------------------------------
            | PAID COURSE
            |--------------------------------------------------------------------------
            */

            $paymentQuery = $pdo->prepare("
                SELECT id, transaction_reference
                FROM payments
                WHERE user_id = ?
                  AND course_id = ?
                  AND status = 'pending'
                ORDER BY created_at DESC
                LIMIT 1
                FOR UPDATE
            ");

            $paymentQuery->execute([$user['id'], $courseId]);
            $existingPayment = $paymentQuery->fetch(PDO::FETCH_ASSOC);

            if ($existingPayment) {

                $paymentReference = $existingPayment['transaction_reference'];

                // Keep the pending payment amount aligned with the current price.
                $updatePayment = $pdo->prepare("
                    UPDATE payments
                    SET amount = ?,
                        currency = 'TZS'
                    WHERE id = ?
                ");

                $updatePayment->execute([
                    $price,
                    $existingPayment['id']
                ]);

            } else {

                $paymentReference = 'JICT-' .
                    date('YmdHis') . '-' .
                    strtoupper(bin2hex(random_bytes(5)));

                $insertPayment = $pdo->prepare("
                    INSERT INTO payments (
                        user_id,
                        course_id,
                        amount,
                        currency,
                        transaction_reference,
                        status
                    )
                    VALUES (?, ?, ?, 'TZS', ?, 'pending')
                ");

                $insertPayment->execute([
                    $user['id'],
                    $courseId,
                    $price,
                    $paymentReference
                ]);
            }

            // Create or retain a pending enrollment.
            if ($currentEnrollment) {

                $pendingEnrollment = $pdo->prepare("
                    UPDATE enrollments
                    SET status = 'pending'
                    WHERE id = ?
                ");

                $pendingEnrollment->execute([
                    $currentEnrollment['id']
                ]);

            } else {

                $insertEnrollment = $pdo->prepare("
                    INSERT INTO enrollments (
                        user_id,
                        course_id,
                        status,
                        progress_percent
                    )
                    VALUES (?, ?, 'pending', 0)
                ");

                $insertEnrollment->execute([
                    $user['id'],
                    $courseId
                ]);
            }

            $pdo->commit();

            header(
                'Location: ' .
                url('checkout.php?reference=' . urlencode($paymentReference))
            );
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('JOEL ICT enrollment error: ' . $e->getMessage());

            $error = 'We could not complete your enrollment. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Page information
|--------------------------------------------------------------------------
*/

$price = (float)$course['price'];
$isFree = $price <= 0;

$studentName = enrollEscape($user['full_name'] ?? 'Student');
$studentEmail = enrollEscape($user['email'] ?? '');
$studentPhone = enrollEscape($user['phone'] ?? 'Not provided');

$courseTitle = enrollEscape($course['title']);
$courseDescription = enrollEscape(
    $course['short_description'] ?: 'Build practical knowledge through structured learning.'
);

$category = enrollEscape($course['category'] ?? 'ICT Learning');
$level = ucfirst(enrollEscape($course['level'] ?? 'beginner'));
$language = enrollEscape($course['language'] ?? 'English');

$duration = (int)($course['duration_minutes'] ?? 0);
$durationText = $duration > 0
    ? ($duration >= 60
        ? floor($duration / 60) . ' hours ' . ($duration % 60) . ' minutes'
        : $duration . ' minutes')
    : 'Flexible learning';

$thumbnail = enrollImage($course['thumbnail'] ?? '');
$logo = url('assets/images/e.jpg');

$myLearningUrl = url('student/my-learning.php');
$availableCoursesUrl = url('student/available-courses.php');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Enroll in <?= $courseTitle ?> | JOEL ICT Learning</title>

    <meta name="description" content="Enroll in <?= $courseTitle ?> at JOEL ICT Learning.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --navy: #08162e;
            --navy2: #102b50;
            --blue: #246bfe;
            --cyan: #20c7dc;
            --ink: #18263d;
            --muted: #728096;
            --line: #e7edf5;
            --bg: #f4f7fc;
            --green: #119968;
            --shadow: 0 22px 65px rgba(14, 39, 79, .10);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--ink);
            min-height: 100vh;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button, input {
            font: inherit;
        }

        .topbar {
            height: 76px;
            padding: 0 6%;
            background: rgba(255,255,255,.96);
            border-bottom: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            z-index: 10;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
            letter-spacing: -.5px;
        }

        .brand img {
            width: 43px;
            height: 43px;
            object-fit: contain;
            border-radius: 10px;
        }

        .top-actions {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .top-actions a {
            font-size: 12px;
            font-weight: 800;
            color: #53647d;
        }

        .top-actions a:hover {
            color: var(--blue);
        }

        .profile {
            padding: 9px 14px;
            border-radius: 30px;
            background: #f1f5fc;
            color: #31517c;
            font-size: 11px;
            font-weight: 800;
        }

        .hero {
            position: relative;
            overflow: hidden;
            padding: 64px 6% 95px;
            color: white;
            background:
                radial-gradient(circle at 83% 18%, rgba(32,199,220,.22), transparent 28%),
                radial-gradient(circle at 8% 100%, rgba(36,107,254,.24), transparent 35%),
                linear-gradient(125deg, #07152d, #102b50 62%, #123b65);
        }

        .hero::before,
        .hero::after {
            content: "";
            position: absolute;
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 50%;
            pointer-events: none;
        }

        .hero::before {
            width: 470px;
            height: 470px;
            right: -120px;
            top: -320px;
            animation: orbit 25s linear infinite;
        }

        .hero::after {
            width: 310px;
            height: 310px;
            right: 50px;
            top: -220px;
            animation: orbit 30s linear infinite reverse;
        }

        @keyframes orbit {
            to { transform: rotate(360deg); }
        }

        .hero-content {
            max-width: 1160px;
            margin: auto;
            position: relative;
            z-index: 1;
            animation: enter .8s ease both;
        }

        @keyframes enter {
            from {
                opacity: 0;
                transform: translateY(24px);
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
            color: #9ceaf3;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 19px;
        }

        .hero h1 {
            font-family: 'Manrope', sans-serif;
            font-size: clamp(34px, 5vw, 53px);
            line-height: 1.12;
            letter-spacing: -2px;
            max-width: 750px;
        }

        .hero h1 span {
            background: linear-gradient(90deg, #fff, #8beaf2, #82aaff, #fff);
            background-size: 220% auto;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            animation: gradient 7s linear infinite;
        }

        @keyframes gradient {
            to { background-position: 220% center; }
        }

        .hero p {
            max-width: 610px;
            margin-top: 18px;
            color: #bfcee2;
            line-height: 1.8;
            font-size: 15px;
        }

        .main-wrap {
            width: min(1160px, 88%);
            margin: -48px auto 70px;
            position: relative;
            z-index: 2;
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(300px, .8fr);
            gap: 25px;
            align-items: start;
        }

        .panel {
            background: white;
            border: 1px solid rgba(225,233,244,.95);
            border-radius: 22px;
            box-shadow: var(--shadow);
            padding: 30px;
            animation: enter .85s ease both;
        }

        .panel:nth-child(2) {
            animation-delay: .12s;
        }

        .heading {
            display: flex;
            align-items: center;
            gap: 13px;
            margin-bottom: 24px;
        }

        .heading-icon {
            width: 44px;
            height: 44px;
            display: grid;
            place-items: center;
            border-radius: 13px;
            background: #edf3ff;
            color: var(--blue);
        }

        .heading h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            letter-spacing: -.5px;
        }

        .heading p {
            margin-top: 4px;
            color: var(--muted);
            font-size: 12px;
        }

        .alert {
            border-radius: 12px;
            padding: 14px 16px;
            font-size: 13px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .alert.error {
            color: #a82f3b;
            background: #fff0f1;
            border: 1px solid #ffd5d9;
        }

        .course-preview {
            position: relative;
            min-height: 210px;
            overflow: hidden;
            border-radius: 17px;
            background: linear-gradient(125deg, #0a1e3c, #246bfe, #13b4ce);
            margin-bottom: 23px;
        }

        .course-preview img {
            width: 100%;
            height: 240px;
            object-fit: cover;
            display: block;
        }

        .course-preview.no-image {
            display: grid;
            place-items: center;
            color: white;
        }

        .course-preview.no-image i {
            font-size: 65px;
            opacity: .9;
        }

        .course-information h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            line-height: 1.3;
            letter-spacing: -.8px;
            margin-bottom: 11px;
        }

        .course-information > p {
            color: var(--muted);
            line-height: 1.8;
            font-size: 13px;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 11px;
            margin-top: 23px;
        }

        .meta-item {
            padding: 15px 12px;
            border: 1px solid var(--line);
            background: #fbfcfe;
            border-radius: 13px;
        }

        .meta-item i {
            color: var(--blue);
            font-size: 14px;
            margin-bottom: 9px;
        }

        .meta-item span {
            display: block;
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .meta-item strong {
            font-size: 12px;
            font-weight: 800;
        }

        .student-box {
            padding: 17px;
            border-radius: 14px;
            background: #f7f9fd;
            border: 1px solid var(--line);
            margin-bottom: 20px;
        }

        .student-box h3 {
            font-size: 13px;
            margin-bottom: 14px;
        }

        .student-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px solid #e9eef6;
        }

        .student-row:last-child {
            border-bottom: 0;
        }

        .student-row span {
            color: var(--muted);
            font-size: 11px;
        }

        .student-row strong {
            font-size: 11px;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .price-box {
            border-radius: 16px;
            padding: 21px;
            background: linear-gradient(135deg, #f4f7ff, #f0fbfd);
            border: 1px solid #e2ebfa;
        }

        .price-label {
            color: #6d7b90;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .price {
            margin-top: 8px;
            font-family: 'Manrope', sans-serif;
            font-size: 34px;
            font-weight: 900;
            letter-spacing: -1.4px;
            color: var(--navy);
        }

        .price small {
            color: #6e7d93;
            font-size: 12px;
            letter-spacing: 0;
        }

        .free-label {
            display: inline-flex;
            padding: 7px 12px;
            background: #e5f8ef;
            color: #12845a;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 900;
            margin-top: 11px;
        }

        .benefits {
            display: grid;
            gap: 13px;
            margin: 23px 0;
        }

        .benefit {
            display: flex;
            gap: 11px;
            align-items: flex-start;
            font-size: 12px;
            line-height: 1.6;
            color: #607087;
        }

        .benefit i {
            color: var(--green);
            margin-top: 2px;
        }

        .confirm-row {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 15px;
            border-radius: 12px;
            background: #f7f9fd;
            border: 1px solid var(--line);
            margin-top: 22px;
        }

        .confirm-row input {
            accent-color: var(--blue);
            width: 17px;
            height: 17px;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .confirm-row label {
            font-size: 11px;
            line-height: 1.7;
            color: #65748a;
            cursor: pointer;
        }

        .confirm-row strong {
            color: var(--ink);
        }

        .submit-button {
            width: 100%;
            min-height: 56px;
            margin-top: 18px;
            border: 0;
            border-radius: 13px;
            color: white;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: 1px;
            background: linear-gradient(105deg, #246bfe, #1554d6, #12a9c7);
            background-size: 200% auto;
            cursor: pointer;
            box-shadow: 0 12px 25px rgba(36,107,254,.22);
            transition: .3s ease;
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

        .security-note {
            display: flex;
            gap: 10px;
            margin-top: 18px;
            color: #78879b;
            font-size: 10px;
            line-height: 1.7;
        }

        .security-note i {
            color: var(--green);
            margin-top: 2px;
        }

        .back-link {
            display: inline-block;
            margin-top: 21px;
            color: #3568c5;
            font-size: 12px;
            font-weight: 800;
        }

        .footer {
            text-align: center;
            color: #8290a4;
            font-size: 11px;
            padding: 0 20px 30px;
        }

        @media(max-width: 850px) {
            .main-wrap {
                grid-template-columns: 1fr;
                width: min(650px, 90%);
            }

            .hero {
                padding: 48px 6% 80px;
            }
        }

        @media(max-width: 520px) {
            .topbar {
                height: 67px;
                padding: 0 5%;
            }

            .brand {
                font-size: 13px;
            }

            .brand img {
                width: 36px;
                height: 36px;
            }

            .top-actions {
                gap: 10px;
            }

            .top-actions a {
                font-size: 10px;
            }

            .profile {
                display: none;
            }

            .panel {
                padding: 21px;
                border-radius: 17px;
            }

            .meta-grid {
                grid-template-columns: 1fr 1fr;
            }

            .course-information h3 {
                font-size: 21px;
            }

            .price {
                font-size: 29px;
            }
        }

        @media(prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }
    </style>
</head>

<body>

<header class="topbar">

    <a href="<?= enrollEscape(url('index.php')) ?>" class="brand">
        <img src="<?= enrollEscape($logo) ?>" alt="JOEL ICT Learning">
        <span>JOEL ICT LEARNING</span>
    </a>

    <nav class="top-actions">
        <a href="<?= enrollEscape($availableCoursesUrl) ?>">Available Courses</a>
        <a href="<?= enrollEscape($myLearningUrl) ?>">My Learning</a>
        <span class="profile">
            <i class="fa-solid fa-user"></i>
            <?= $studentName ?>
        </span>
    </nav>

</header>

<section class="hero">
    <div class="hero-content">

        <div class="eyebrow">
            <i class="fa-solid fa-graduation-cap"></i>
            STUDENT ENROLLMENT CENTRE
        </div>

        <h1>
            Take the next step in your
            <span>learning journey.</span>
        </h1>

        <p>
            Review your selected course, confirm your student details
            and complete your enrollment through the JOEL ICT Learning Platform.
        </p>

    </div>
</section>

<main class="main-wrap">

    <section class="panel">

        <div class="heading">
            <div class="heading-icon">
                <i class="fa-solid fa-book-open"></i>
            </div>

            <div>
                <h2>Selected course</h2>
                <p>Review the course before confirming your enrollment.</p>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= enrollEscape($error) ?>
            </div>
        <?php endif; ?>

        <div class="course-preview <?= $thumbnail === '' ? 'no-image' : '' ?>">
            <?php if ($thumbnail !== ''): ?>
                <img
                    src="<?= enrollEscape($thumbnail) ?>"
                    alt="<?= $courseTitle ?>"
                    onerror="this.parentElement.classList.add('no-image');this.remove();"
                >
            <?php else: ?>
                <i class="fa-solid fa-graduation-cap"></i>
            <?php endif; ?>
        </div>

        <div class="course-information">

            <h3><?= $courseTitle ?></h3>

            <p><?= $courseDescription ?></p>

            <div class="meta-grid">

                <div class="meta-item">
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Category</span>
                    <strong><?= $category ?></strong>
                </div>

                <div class="meta-item">
                    <i class="fa-solid fa-chart-simple"></i>
                    <span>Level</span>
                    <strong><?= enrollEscape($level) ?></strong>
                </div>

                <div class="meta-item">
                    <i class="fa-solid fa-language"></i>
                    <span>Language</span>
                    <strong><?= $language ?></strong>
                </div>

                <div class="meta-item">
                    <i class="fa-regular fa-clock"></i>
                    <span>Duration</span>
                    <strong><?= enrollEscape($durationText) ?></strong>
                </div>

                <div class="meta-item">
                    <i class="fa-solid fa-certificate"></i>
                    <span>Certificate</span>
                    <strong>
                        <?= !empty($course['certificate_enabled']) ? 'Available' : 'Not included' ?>
                    </strong>
                </div>

                <div class="meta-item">
                    <i class="fa-solid fa-laptop"></i>
                    <span>Learning mode</span>
                    <strong>Online</strong>
                </div>

            </div>

        </div>

    </section>

    <aside class="panel">

        <div class="heading">
            <div class="heading-icon">
                <i class="fa-solid fa-clipboard-check"></i>
            </div>

            <div>
                <h2>Enrollment summary</h2>
                <p>Confirm your details to continue.</p>
            </div>
        </div>

        <div class="student-box">

            <h3>
                <i class="fa-solid fa-user-graduate"></i>
                Student information
            </h3>

            <div class="student-row">
                <span>Full name</span>
                <strong><?= $studentName ?></strong>
            </div>

            <div class="student-row">
                <span>Email address</span>
                <strong><?= $studentEmail ?></strong>
            </div>

            <div class="student-row">
                <span>Phone number</span>
                <strong><?= $studentPhone ?></strong>
            </div>

        </div>

        <div class="price-box">

            <div class="price-label">Course enrollment fee</div>

            <div class="price">
                <?= $isFree ? 'FREE' : 'TZS ' . number_format($price, 2) ?>
            </div>

            <?php if ($isFree): ?>
                <span class="free-label">
                    <i class="fa-solid fa-circle-check"></i>
                    No payment required
                </span>
            <?php endif; ?>

        </div>

        <div class="benefits">

            <div class="benefit">
                <i class="fa-solid fa-circle-check"></i>
                <span>Access the course through your student account after activation.</span>
            </div>

            <div class="benefit">
                <i class="fa-solid fa-circle-check"></i>
                <span>Track your course learning progress from My Learning.</span>
            </div>

            <div class="benefit">
                <i class="fa-solid fa-circle-check"></i>
                <span>Access published learning materials and lessons available in the course.</span>
            </div>

            <?php if (!empty($course['certificate_enabled'])): ?>
                <div class="benefit">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>Certificate eligibility is available according to course completion requirements.</span>
                </div>
            <?php endif; ?>

        </div>

        <form method="POST" id="enrollmentForm">

            <input type="hidden" name="_csrf"
                   value="<?= enrollEscape(Security::csrf()) ?>">

            <input type="hidden" name="course_id"
                   value="<?= (int)$course['id'] ?>">

            <div class="confirm-row">
                <input
                    type="checkbox"
                    name="confirm_enrollment"
                    id="confirm_enrollment"
                    value="1"
                    required
                >

                <label for="confirm_enrollment">
                    I confirm that my student information is correct
                    and I want to enroll in
                    <strong><?= $courseTitle ?></strong>.
                </label>
            </div>

            <button type="submit" class="submit-button" id="enrollButton">
                <?= $isFree ? 'CONFIRM FREE ENROLLMENT' : 'CONTINUE TO PAYMENT' ?>
            </button>

        </form>

        <div class="security-note">
            <i class="fa-solid fa-shield-halved"></i>
            <span>
                Your enrollment is linked to your student account.
                Paid courses remain pending until payment is verified.
            </span>
        </div>

        <a href="<?= enrollEscape($availableCoursesUrl) ?>" class="back-link">
            Browse other courses
        </a>

    </aside>

</main>

<footer class="footer">
    &copy; <?= date('Y') ?> JOEL ICT Learning. All rights reserved.
</footer>

<script>
    const enrollmentForm = document.getElementById('enrollmentForm');
    const enrollButton = document.getElementById('enrollButton');

    if (enrollmentForm && enrollButton) {
        enrollmentForm.addEventListener('submit', function (event) {

            if (!enrollmentForm.checkValidity()) {
                return;
            }

            enrollButton.disabled = true;
            enrollButton.textContent = 'PROCESSING ENROLLMENT...';

        });
    }
</script>

</body>
</html>
