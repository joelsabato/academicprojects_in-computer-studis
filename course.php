<?php
declare(strict_types=1);

/**
 * JOEL ICT LEARNING PLATFORM
 * Professional Student Course Overview
 * File: course.php
 */

require_once __DIR__ . '/bootstrap.php';

/* =========================================================
   HELPERS
========================================================= */

if (!function_exists('course_page_e')) {
    function course_page_e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('course_page_url')) {
    function course_page_url(string $path): string
    {
        return url(ltrim($path, '/'));
    }
}

if (!function_exists('course_page_asset')) {
    function course_page_asset(?string $path): string
    {
        $path = trim((string)$path);

        if ($path === '') {
            return '';
        }

        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }

        return course_page_url($path);
    }
}

/* =========================================================
   CURRENT USER
========================================================= */

$user = Auth::user();
$userId = $user ? (int)$user['id'] : 0;

$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$courseId || $courseId < 1) {
    http_response_code(400);
    exit('Invalid course selected.');
}

/* =========================================================
   LOAD COURSE
========================================================= */

$stmt = $pdo->prepare("
    SELECT
        c.*,
        cat.name AS category_name,
        u.full_name AS instructor_name
    FROM courses c
    LEFT JOIN categories cat
        ON cat.id = c.category_id
    LEFT JOIN users u
        ON u.id = c.instructor_id
    WHERE c.id = ?
      AND c.status = 'published'
    LIMIT 1
");

$stmt->execute([$courseId]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    http_response_code(404);
    exit('This course is unavailable or has not been published.');
}

/* =========================================================
   VERIFY PAYMENT AND ACTIVATE ENROLLMENT

   A student is activated only when a matching payment has
   already been verified with status = paid.

   Pending, failed, refunded and under_review payments do
   not grant course access.
========================================================= */

if ($userId > 0) {
    $stmt = $pdo->prepare("
        SELECT id
        FROM payments
        WHERE user_id = ?
          AND course_id = ?
          AND status = 'paid'
        ORDER BY paid_at DESC, id DESC
        LIMIT 1
    ");

    $stmt->execute([$userId, $courseId]);
    $verifiedPayment = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($verifiedPayment) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO enrollments (
                    user_id,
                    course_id,
                    status,
                    progress_percent,
                    enrolled_at,
                    created_at
                )
                VALUES (?, ?, 'active', 0, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    status = CASE
                        WHEN status = 'completed' THEN 'completed'
                        ELSE 'active'
                    END,
                    enrolled_at = COALESCE(enrolled_at, NOW())
            ");

            $stmt->execute([$userId, $courseId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('COURSE ENROLLMENT ACTIVATION: ' . $e->getMessage());
        }
    }
}

/* =========================================================
   LOAD ENROLLMENT
========================================================= */

$enrollment = null;
$enrollmentStatus = 'not_enrolled';
$hasAccess = false;
$enrollmentProgress = 0;

if ($userId > 0) {
    $stmt = $pdo->prepare("
        SELECT
            id,
            status,
            progress_percent,
            enrolled_at,
            completed_at
        FROM enrollments
        WHERE user_id = ?
          AND course_id = ?
        LIMIT 1
    ");

    $stmt->execute([$userId, $courseId]);
    $enrollment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($enrollment) {
        $enrollmentStatus = (string)$enrollment['status'];

        $hasAccess = in_array(
            $enrollmentStatus,
            ['active', 'completed'],
            true
        );

        $enrollmentProgress = (float)$enrollment['progress_percent'];
    }
}

/* =========================================================
   LATEST PAYMENT
========================================================= */

$latestPayment = null;

if ($userId > 0) {
    $stmt = $pdo->prepare("
        SELECT
            id,
            transaction_reference,
            amount,
            currency,
            status,
            created_at,
            paid_at
        FROM payments
        WHERE user_id = ?
          AND course_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([$userId, $courseId]);
    $latestPayment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/* =========================================================
   LOAD PUBLISHED CURRICULUM

   The curriculum editor stores lessons using:
   sections.course_id
   lessons.section_id

   Only published lessons are displayed to students.
========================================================= */

$stmt = $pdo->prepare("
    SELECT
        s.id AS section_id,
        s.title AS section_title,
        s.description AS section_description,
        s.position AS section_position,

        l.id AS lesson_id,
        l.title AS lesson_title,
        l.content AS lesson_content,
        l.duration_minutes,
        l.position AS lesson_position,
        l.is_preview,

        COALESCE(lp.completed, 0) AS completed

    FROM sections s

    LEFT JOIN lessons l
        ON l.section_id = s.id
       AND l.status = 'published'

    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
       AND lp.user_id = ?

    WHERE s.course_id = ?

    ORDER BY
        s.position ASC,
        s.id ASC,
        l.position ASC,
        l.id ASC
");

$stmt->execute([$userId, $courseId]);
$curriculumRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   GROUP LESSONS BY SECTION
========================================================= */

$sections = [];

foreach ($curriculumRows as $row) {
    $sectionId = (int)$row['section_id'];

    if (!isset($sections[$sectionId])) {
        $sections[$sectionId] = [
            'id' => $sectionId,
            'title' => $row['section_title'],
            'description' => $row['section_description'],
            'position' => (int)$row['section_position'],
            'lessons' => []
        ];
    }

    if (!empty($row['lesson_id'])) {
        $sections[$sectionId]['lessons'][] = [
            'id' => (int)$row['lesson_id'],
            'title' => $row['lesson_title'],
            'content' => $row['lesson_content'],
            'duration' => (int)$row['duration_minutes'],
            'position' => (int)$row['lesson_position'],
            'is_preview' => (int)$row['is_preview'],
            'completed' => (int)$row['completed']
        ];
    }
}

/* Remove sections that have no published lessons. */

$sections = array_filter(
    $sections,
    static function ($section) {
        return count($section['lessons']) > 0;
    }
);

/* =========================================================
   CURRICULUM STATISTICS
========================================================= */

$totalSections = count($sections);
$totalLessons = 0;
$completedLessons = 0;
$previewLessons = 0;
$totalMinutes = 0;

$firstLessonId = 0;
$nextLessonId = 0;

foreach ($sections as $section) {
    foreach ($section['lessons'] as $lesson) {
        $totalLessons++;

        $totalMinutes += $lesson['duration'];

        if ($lesson['completed'] === 1) {
            $completedLessons++;
        }

        if ($lesson['is_preview'] === 1) {
            $previewLessons++;
        }

        if ($firstLessonId === 0) {
            $firstLessonId = $lesson['id'];
        }

        if (
            $nextLessonId === 0 &&
            $lesson['completed'] === 0
        ) {
            $nextLessonId = $lesson['id'];
        }
    }
}

if ($nextLessonId === 0) {
    $nextLessonId = $firstLessonId;
}

$calculatedProgress = $totalLessons > 0
    ? round(($completedLessons / $totalLessons) * 100, 2)
    : 0;

/*
 * The lesson progress records are the direct source of truth.
 * Use the greater value to avoid showing a lower percentage
 * when an older enrollment record has not yet been refreshed.
 */

$progress = $hasAccess
    ? max($enrollmentProgress, $calculatedProgress)
    : 0;

$progress = max(0, min(100, $progress));

$remainingLessons = max(0, $totalLessons - $completedLessons);

$totalHours = intdiv($totalMinutes, 60);
$remainingMinutes = $totalMinutes % 60;

/* =========================================================
   COURSE ACTIONS
========================================================= */

$mainActionUrl = '';
$mainActionLabel = '';
$mainActionIcon = 'fa-play';
$mainActionClass = 'primary';

if (!$user) {
    $mainActionUrl = course_page_url('login.php');
    $mainActionLabel = 'Sign in to Enroll';
    $mainActionIcon = 'fa-right-to-bracket';

} elseif ($hasAccess) {
    if ($nextLessonId > 0) {
        $mainActionUrl = course_page_url(
            'lesson.php?id=' . $nextLessonId
        );

        if ($enrollmentStatus === 'completed') {
            $mainActionLabel = 'Review Course';
            $mainActionIcon = 'fa-rotate-left';
        } elseif ($completedLessons > 0) {
            $mainActionLabel = 'Continue Learning';
            $mainActionIcon = 'fa-play';
        } else {
            $mainActionLabel = 'Start Learning';
            $mainActionIcon = 'fa-play';
        }
    } else {
        $mainActionUrl = '#curriculum';
        $mainActionLabel = 'View Curriculum';
        $mainActionIcon = 'fa-list';
    }

} elseif (
    $enrollmentStatus === 'pending' ||
    ($latestPayment && in_array(
        $latestPayment['status'],
        ['pending', 'under_review'],
        true
    ))
) {
    if (
        $latestPayment &&
        !empty($latestPayment['transaction_reference'])
    ) {
        $mainActionUrl = course_page_url(
            'checkout.php?reference=' .
            rawurlencode($latestPayment['transaction_reference'])
        );

        $mainActionLabel = 'Continue Payment';
        $mainActionIcon = 'fa-credit-card';
    } else {
        $mainActionUrl = '#enrollment-status';
        $mainActionLabel = 'Payment Under Review';
        $mainActionIcon = 'fa-clock';
    }

} else {
    $mainActionUrl = course_page_url(
        'enroll.php?course_id=' . $courseId
    );

    $mainActionLabel = 'Enroll in This Course';
    $mainActionIcon = 'fa-arrow-right';
}

/* =========================================================
   DISPLAY INFORMATION
========================================================= */

$courseTitle = (string)$course['title'];

$courseDescription = trim(
    (string)($course['description'] ?? '')
);

$shortDescription = trim(
    (string)($course['short_description'] ?? '')
);

if ($shortDescription === '') {
    $shortDescription = $courseDescription;
}

$thumbnail = course_page_asset(
    (string)($course['thumbnail'] ?? '')
);

$categoryName = trim(
    (string)($course['category_name'] ?? '')
);

$categoryName = $categoryName !== ''
    ? $categoryName
    : 'General Course';

$instructorName = trim(
    (string)($course['instructor_name'] ?? '')
);

$instructorName = $instructorName !== ''
    ? $instructorName
    : 'JOEL ICT Learning Team';

$level = ucfirst(
    strtolower((string)($course['level'] ?? 'Beginner'))
);

$language = (string)($course['language'] ?? 'English');

$price = (float)($course['price'] ?? 0);

$isFree = $price <= 0;

$formattedPrice = $isFree
    ? 'FREE'
    : 'TZS ' . number_format($price, 0);

$studentName = trim(
    (string)($user['full_name'] ?? 'Student')
);

$studentInitials = strtoupper(
    substr($studentName, 0, 1)
);

$enrollmentMessage = '';

if ($enrollmentStatus === 'pending') {
    $enrollmentMessage = 'Your enrollment is awaiting payment confirmation.';
} elseif (
    $latestPayment &&
    $latestPayment['status'] === 'under_review'
) {
    $enrollmentMessage = 'Your payment receipt is being reviewed. Course access will be activated after verification.';
} elseif (
    $latestPayment &&
    $latestPayment['status'] === 'failed'
) {
    $enrollmentMessage = 'Your previous payment was unsuccessful. Please complete a new payment.';
} elseif (
    $latestPayment &&
    $latestPayment['status'] === 'refunded'
) {
    $enrollmentMessage = 'Your previous payment was refunded. Please contact support if you need assistance.';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#08162d">

    <title><?= course_page_e($courseTitle) ?> | JOEL ICT Learning</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --navy:#08162d;
            --navy2:#10294d;
            --blue:#2878f0;
            --cyan:#24c8e8;
            --ink:#17243b;
            --muted:#8291a6;
            --line:#e8edf4;
            --bg:#f4f7fb;
            --green:#13a878;
            --orange:#df9631;
            --shadow:0 12px 35px rgba(20,43,78,.06);
        }

        * {
            box-sizing:border-box;
        }

        html {
            scroll-behavior:smooth;
        }

        body {
            margin:0;
            background:var(--bg);
            color:var(--ink);
            font-family:'DM Sans',sans-serif;
        }

        a {
            color:inherit;
            text-decoration:none;
        }

        button {
            font:inherit;
        }

        .topbar {
            height:72px;
            padding:0 5.5%;
            display:flex;
            align-items:center;
            justify-content:space-between;
            background:#fff;
            border-bottom:1px solid var(--line);
            position:sticky;
            top:0;
            z-index:30;
        }

        .brand {
            display:flex;
            align-items:center;
            gap:11px;
            font-family:Manrope,sans-serif;
            font-weight:800;
            font-size:15px;
            color:var(--navy);
        }

        .brand-icon {
            width:41px;
            height:41px;
            display:grid;
            place-items:center;
            border-radius:12px;
            color:#fff;
            background:linear-gradient(135deg,var(--blue),var(--cyan));
            box-shadow:0 7px 18px rgba(40,120,240,.2);
        }

        .brand small {
            display:block;
            margin-top:3px;
            color:#91a0b4;
            font-family:'DM Sans',sans-serif;
            font-size:8px;
            letter-spacing:1.5px;
        }

        .top-actions {
            display:flex;
            align-items:center;
            gap:23px;
        }

        .top-link {
            font-size:11px;
            font-weight:700;
            color:#62728a;
            transition:.2s;
        }

        .top-link:hover {
            color:var(--blue);
        }

        .top-login {
            padding:10px 16px;
            border-radius:9px;
            color:#fff;
            background:var(--navy);
            font-size:10px;
            font-weight:800;
        }

        .student-profile {
            display:flex;
            align-items:center;
            gap:9px;
            font-size:11px;
            font-weight:800;
        }

        .avatar {
            width:35px;
            height:35px;
            border-radius:11px;
            display:grid;
            place-items:center;
            color:#fff;
            background:linear-gradient(135deg,var(--blue),var(--cyan));
        }

        .page {
            width:min(1250px,92%);
            margin:30px auto 65px;
        }

        .breadcrumb {
            display:flex;
            align-items:center;
            flex-wrap:wrap;
            gap:9px;
            margin-bottom:22px;
            color:#9aa6b7;
            font-size:10px;
        }

        .breadcrumb a {
            color:#6f83a0;
            font-weight:700;
        }

        .breadcrumb a:hover {
            color:var(--blue);
        }

        /* COURSE HERO */

        .hero {
            position:relative;
            display:grid;
            grid-template-columns:minmax(0,1.35fr) minmax(280px,.65fr);
            gap:30px;
            min-height:315px;
            padding:37px;
            overflow:hidden;
            border-radius:23px;
            color:#fff;
            background:
                radial-gradient(circle at 80% 15%,rgba(45,190,230,.24),transparent 30%),
                linear-gradient(115deg,#0b1b37 0%,#173b78 57%,#176b9b 100%);
            box-shadow:0 20px 50px rgba(17,51,105,.15);
        }

        .hero:before,
        .hero:after {
            content:"";
            position:absolute;
            border:1px solid rgba(255,255,255,.1);
            border-radius:50%;
            pointer-events:none;
        }

        .hero:before {
            width:440px;
            height:440px;
            right:90px;
            top:-300px;
        }

        .hero:after {
            width:300px;
            height:300px;
            right:-100px;
            bottom:-200px;
        }

        .hero-content {
            position:relative;
            z-index:2;
            align-self:center;
        }

        .eyebrow {
            display:inline-flex;
            align-items:center;
            gap:8px;
            padding:8px 12px;
            border:1px solid rgba(255,255,255,.16);
            border-radius:30px;
            color:#d6edff;
            background:rgba(255,255,255,.09);
            font-size:9px;
            font-weight:800;
            letter-spacing:1.2px;
            text-transform:uppercase;
        }

        .hero h1 {
            max-width:700px;
            margin:17px 0 12px;
            font-family:Manrope,sans-serif;
            font-size:clamp(27px,4vw,43px);
            font-weight:800;
            line-height:1.15;
            letter-spacing:-1.5px;
        }

        .hero-description {
            max-width:650px;
            color:#c3d4ec;
            font-size:12px;
            line-height:1.9;
        }

        .hero-meta {
            display:flex;
            flex-wrap:wrap;
            gap:17px;
            margin-top:22px;
            color:#d9e7f8;
            font-size:10px;
            font-weight:700;
        }

        .hero-meta span {
            display:flex;
            align-items:center;
            gap:7px;
        }

        .hero-meta i {
            color:#65d7ef;
        }

        .hero-art {
            position:relative;
            z-index:2;
            align-self:center;
            justify-self:center;
            width:220px;
            height:205px;
            display:grid;
            place-items:center;
            border:1px solid rgba(255,255,255,.18);
            border-radius:27px;
            background:linear-gradient(145deg,rgba(255,255,255,.18),rgba(255,255,255,.045));
            box-shadow:inset 0 1px 0 rgba(255,255,255,.2),0 20px 45px rgba(0,0,0,.13);
            transform:rotate(3deg);
        }

        .hero-art i {
            color:#fff;
            font-size:82px;
            filter:drop-shadow(0 12px 15px rgba(0,0,0,.22));
        }

        .hero-art .art-caption {
            position:absolute;
            bottom:17px;
            left:0;
            right:0;
            text-align:center;
            color:#d6ecff;
            font-size:9px;
            font-weight:800;
            letter-spacing:2px;
        }

        /* QUICK DETAILS */

        .quick-details {
            display:grid;
            grid-template-columns:repeat(4,1fr);
            gap:13px;
            margin:19px 0 27px;
        }

        .quick-card {
            display:flex;
            align-items:center;
            gap:12px;
            min-height:76px;
            padding:14px 16px;
            border:1px solid var(--line);
            border-radius:14px;
            background:#fff;
            box-shadow:var(--shadow);
        }

        .quick-icon {
            width:39px;
            height:39px;
            flex-shrink:0;
            display:grid;
            place-items:center;
            border-radius:11px;
            color:var(--blue);
            background:#edf3ff;
        }

        .quick-card:nth-child(2) .quick-icon {
            color:#0c9c75;
            background:#e9f8f2;
        }

        .quick-card:nth-child(3) .quick-icon {
            color:#bd8429;
            background:#fff5e5;
        }

        .quick-card:nth-child(4) .quick-icon {
            color:#119bb5;
            background:#e9f8fb;
        }

        .quick-card strong {
            display:block;
            font-family:Manrope,sans-serif;
            font-size:13px;
            font-weight:800;
        }

        .quick-card small {
            display:block;
            margin-top:4px;
            color:#929fb1;
            font-size:9px;
        }

        /* MAIN GRID */

        .content-grid {
            display:grid;
            grid-template-columns:minmax(0,1fr) 340px;
            gap:23px;
            align-items:start;
        }

        .main-column,
        .side-column {
            min-width:0;
        }

        .panel {
            margin-bottom:20px;
            overflow:hidden;
            border:1px solid var(--line);
            border-radius:17px;
            background:#fff;
            box-shadow:var(--shadow);
        }

        .panel-head {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:12px;
            padding:20px 22px;
            border-bottom:1px solid #eef1f6;
        }

        .panel-head h2 {
            margin:0;
            font-family:Manrope,sans-serif;
            font-size:16px;
            font-weight:800;
            letter-spacing:-.4px;
        }

        .panel-head p {
            margin:5px 0 0;
            color:#8d9bad;
            font-size:10px;
        }

        .panel-body {
            padding:22px;
        }

        .course-description {
            color:#5d6d83;
            font-size:12px;
            line-height:2;
            overflow-wrap:anywhere;
        }

        .course-description p:first-child {
            margin-top:0;
        }

        .course-description p:last-child {
            margin-bottom:0;
        }

        .description-empty {
            color:#9aa6b6;
            font-size:11px;
        }

        /* LEARNING OUTLINE */

        .curriculum-summary {
            display:flex;
            align-items:center;
            gap:10px;
            flex-wrap:wrap;
            color:#8291a6;
            font-size:10px;
            font-weight:700;
        }

        .curriculum-summary span {
            padding:7px 9px;
            border-radius:8px;
            background:#f3f6fb;
        }

        .section-block {
            border-bottom:1px solid #edf1f6;
        }

        .section-block:last-child {
            border-bottom:0;
        }

        .section-header {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:12px;
            padding:16px 20px;
            background:#fbfcfe;
        }

        .section-title-wrap {
            display:flex;
            align-items:center;
            gap:11px;
            min-width:0;
        }

        .section-number {
            width:32px;
            height:32px;
            flex-shrink:0;
            display:grid;
            place-items:center;
            border-radius:9px;
            color:var(--blue);
            background:#eaf1ff;
            font-size:10px;
            font-weight:800;
        }

        .section-title {
            font-family:Manrope,sans-serif;
            font-size:12px;
            font-weight:800;
            overflow-wrap:anywhere;
        }

        .section-count {
            color:#8b99ab;
            font-size:9px;
            white-space:nowrap;
        }

        .lesson-list {
            padding:4px 13px 11px;
        }

        .lesson-row {
            display:flex;
            align-items:center;
            gap:11px;
            padding:12px 9px;
            border-radius:10px;
            transition:.2s;
        }

        .lesson-row:hover {
            background:#f5f8fd;
        }

        .lesson-symbol {
            width:33px;
            height:33px;
            flex-shrink:0;
            display:grid;
            place-items:center;
            border-radius:9px;
            color:#7d8ca1;
            background:#f0f3f8;
            font-size:11px;
        }

        .lesson-row.done .lesson-symbol {
            color:#0c9b70;
            background:#e6f7ef;
        }

        .lesson-row.current .lesson-symbol {
            color:#fff;
            background:var(--blue);
        }

        .lesson-info {
            flex:1;
            min-width:0;
        }

        .lesson-info strong {
            display:block;
            color:#42536b;
            font-size:11px;
            font-weight:700;
            line-height:1.5;
            overflow-wrap:anywhere;
        }

        .lesson-info small {
            display:block;
            margin-top:4px;
            color:#9aa6b5;
            font-size:9px;
        }

        .lesson-action {
            display:flex;
            align-items:center;
            gap:7px;
            flex-shrink:0;
            color:#7d8da3;
            font-size:9px;
            font-weight:800;
        }

        .lesson-action.preview {
            color:#139b76;
        }

        .lesson-action.locked {
            color:#a2adbb;
        }

        .lesson-action.open {
            color:var(--blue);
        }

        .lesson-action i {
            font-size:11px;
        }

        .empty-curriculum {
            padding:38px 20px;
            text-align:center;
        }

        .empty-curriculum i {
            display:block;
            margin-bottom:13px;
            color:#b5c3d5;
            font-size:35px;
        }

        .empty-curriculum strong {
            display:block;
            font-family:Manrope,sans-serif;
            font-size:13px;
        }

        .empty-curriculum p {
            max-width:400px;
            margin:8px auto 0;
            color:#8d9bad;
            font-size:10px;
            line-height:1.8;
        }

        /* SIDEBAR CARDS */

        .enroll-card {
            position:sticky;
            top:92px;
            padding:22px;
        }

        .course-image {
            height:165px;
            margin-bottom:19px;
            overflow:hidden;
            border-radius:13px;
            background:
                radial-gradient(circle at 75% 20%,rgba(36,200,232,.32),transparent 35%),
                linear-gradient(135deg,#0b1b37,#1e5797);
            display:grid;
            place-items:center;
        }

        .course-image img {
            width:100%;
            height:100%;
            object-fit:cover;
        }

        .course-image i {
            color:#fff;
            font-size:54px;
        }

        .price-label {
            color:#91a0b3;
            font-size:9px;
            font-weight:800;
            letter-spacing:1.2px;
            text-transform:uppercase;
        }

        .price {
            margin:5px 0 15px;
            color:var(--navy);
            font-family:Manrope,sans-serif;
            font-size:27px;
            font-weight:800;
            letter-spacing:-1px;
        }

        .btn-main {
            width:100%;
            min-height:48px;
            display:flex;
            align-items:center;
            justify-content:center;
            gap:10px;
            padding:12px 16px;
            border:0;
            border-radius:10px;
            color:#fff;
            background:linear-gradient(100deg,#2878f0,#20b9dc);
            box-shadow:0 9px 20px rgba(40,120,240,.17);
            font-size:11px;
            font-weight:800;
            transition:.25s;
        }

        .btn-main:hover {
            transform:translateY(-2px);
            box-shadow:0 13px 25px rgba(40,120,240,.23);
        }

        .btn-main.completed {
            background:linear-gradient(100deg,#0b966d,#18b98a);
        }

        .secure-caption {
            margin:12px 0 19px;
            text-align:center;
            color:#98a5b5;
            font-size:9px;
            line-height:1.7;
        }

        .enroll-divider {
            height:1px;
            margin:17px 0;
            background:#edf1f6;
        }

        .includes-title {
            margin-bottom:13px;
            font-family:Manrope,sans-serif;
            font-size:12px;
            font-weight:800;
        }

        .include-item {
            display:flex;
            align-items:center;
            gap:10px;
            margin:12px 0;
            color:#65758b;
            font-size:10px;
        }

        .include-item i {
            width:17px;
            color:#159e78;
            text-align:center;
        }

        /* PROGRESS */

        .progress-card {
            padding:20px;
        }

        .progress-heading {
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:10px;
            margin-bottom:13px;
        }

        .progress-heading strong {
            font-family:Manrope,sans-serif;
            font-size:12px;
        }

        .progress-heading span {
            color:var(--blue);
            font-size:12px;
            font-weight:800;
        }

        .progress-track {
            height:8px;
            overflow:hidden;
            border-radius:20px;
            background:#eaf0f8;
        }

        .progress-fill {
            height:100%;
            border-radius:20px;
            background:linear-gradient(90deg,#2878f0,#22c6dc);
            transition:width .5s ease;
        }

        .progress-caption {
            margin-top:10px;
            color:#91a0b2;
            font-size:9px;
        }

        /* STATUS */

        .status-card {
            padding:16px;
            border:1px solid #f0dfbd;
            border-radius:13px;
            background:#fff9ed;
        }

        .status-card strong {
            display:flex;
            align-items:center;
            gap:8px;
            color:#94631e;
            font-size:11px;
        }

        .status-card p {
            margin:8px 0 0;
            color:#927c59;
            font-size:10px;
            line-height:1.8;
        }

        .status-card a {
            display:inline-block;
            margin-top:10px;
            color:#a56d1d;
            font-size:10px;
            font-weight:800;
        }

        .instructor-card {
            display:flex;
            align-items:center;
            gap:12px;
        }

        .instructor-avatar {
            width:43px;
            height:43px;
            display:grid;
            place-items:center;
            flex-shrink:0;
            border-radius:13px;
            color:#2878f0;
            background:#eaf2ff;
            font-size:17px;
        }

        .instructor-card strong {
            display:block;
            font-size:11px;
        }

        .instructor-card small {
            display:block;
            margin-top:5px;
            color:#98a5b5;
            font-size:9px;
        }

        /* FOOTER */

        .footer {
            padding:25px 15px;
            text-align:center;
            color:#9aa6b5;
            font-size:10px;
        }

        .footer strong {
            color:#53657e;
        }

        /* ANIMATIONS */

        .animate-in {
            animation:rise .55s ease both;
        }

        @keyframes rise {
            from {
                opacity:0;
                transform:translateY(12px);
            }
            to {
                opacity:1;
                transform:translateY(0);
            }
        }

        /* RESPONSIVE */

        @media(max-width:1000px) {
            .content-grid {
                grid-template-columns:minmax(0,1fr) 300px;
            }

            .hero {
                grid-template-columns:minmax(0,1fr) 190px;
                padding:29px;
            }

            .hero-art {
                width:175px;
                height:175px;
            }

            .quick-details {
                grid-template-columns:repeat(2,1fr);
            }
        }

        @media(max-width:760px) {
            .topbar {
                padding:0 4%;
            }

            .top-actions {
                gap:12px;
            }

            .top-link {
                display:none;
            }

            .page {
                width:94%;
                margin-top:20px;
            }

            .hero {
                grid-template-columns:1fr;
                padding:26px;
            }

            .hero-art {
                display:none;
            }

            .content-grid {
                grid-template-columns:1fr;
            }

            .enroll-card {
                position:static;
            }

            .side-column {
                display:grid;
                grid-template-columns:1fr 1fr;
                gap:15px;
                align-items:start;
            }

            .side-column .panel {
                margin:0;
            }
        }

        @media(max-width:520px) {
            .brand {
                font-size:12px;
            }

            .brand-icon {
                width:36px;
                height:36px;
            }

            .top-login {
                padding:9px 11px;
                font-size:9px;
            }

            .student-profile span:last-child {
                display:none;
            }

            .hero {
                padding:23px 20px;
                border-radius:17px;
            }

            .hero h1 {
                font-size:27px;
            }

            .hero-description {
                font-size:11px;
            }

            .quick-details {
                gap:9px;
            }

            .quick-card {
                padding:11px;
                gap:8px;
            }

            .quick-icon {
                width:33px;
                height:33px;
            }

            .quick-card strong {
                font-size:11px;
            }

            .quick-card small {
                font-size:8px;
            }

            .panel-head,
            .panel-body {
                padding:17px;
            }

            .panel-head h2 {
                font-size:14px;
            }

            .curriculum-summary {
                display:none;
            }

            .section-header {
                padding:13px;
            }

            .lesson-list {
                padding:4px 8px 9px;
            }

            .lesson-row {
                gap:8px;
                padding:11px 5px;
            }

            .lesson-action {
                font-size:8px;
            }

            .side-column {
                display:flex;
                flex-direction:column;
            }

            .side-column > * {
                width:100%;
            }
        }
    </style>
</head>

<body>

<!-- =====================================================
     NAVIGATION
===================================================== -->

<header class="topbar">

    <a href="<?= course_page_e(course_page_url('index.php')) ?>" class="brand">
        <span class="brand-icon">
            <i class="fa-solid fa-graduation-cap"></i>
        </span>

        <span>
            JOEL ICT
            <small>LEARNING PLATFORM</small>
        </span>
    </a>

    <nav class="top-actions">

        <a class="top-link"
           href="<?= course_page_e(course_page_url('index.php')) ?>">
            Home
        </a>

        <a class="top-link"
           href="<?= course_page_e(course_page_url('courses.php')) ?>">
            Explore Courses
        </a>

        <?php if ($user): ?>

            <a class="top-link"
               href="<?= course_page_e(course_page_url('student/my-learning.php')) ?>">
                My Learning
            </a>

            <div class="student-profile">
                <span class="avatar">
                    <?= course_page_e($studentInitials) ?>
                </span>

                <span>
                    <?= course_page_e($studentName) ?>
                </span>
            </div>

        <?php else: ?>

            <a class="top-login"
               href="<?= course_page_e(course_page_url('login.php')) ?>">
                Sign In
            </a>

        <?php endif; ?>

    </nav>

</header>

<div class="page">

    <!-- BREADCRUMB -->

    <div class="breadcrumb">
        <a href="<?= course_page_e(course_page_url('index.php')) ?>">
            Home
        </a>

        <i class="fa-solid fa-chevron-right"></i>

        <a href="<?= course_page_e(course_page_url('courses.php')) ?>">
            Courses
        </a>

        <i class="fa-solid fa-chevron-right"></i>

        <span><?= course_page_e($courseTitle) ?></span>
    </div>

    <!-- =================================================
         COURSE HERO
    ================================================== -->

    <section class="hero animate-in">

        <div class="hero-content">

            <span class="eyebrow">
                <i class="fa-solid fa-book-open"></i>
                <?= course_page_e($categoryName) ?>
            </span>

            <h1><?= course_page_e($courseTitle) ?></h1>

            <div class="hero-description">
                <?= nl2br(course_page_e($shortDescription)) ?>
            </div>

            <div class="hero-meta">

                <span>
                    <i class="fa-solid fa-signal"></i>
                    <?= course_page_e($level) ?>
                </span>

                <span>
                    <i class="fa-solid fa-globe"></i>
                    <?= course_page_e($language) ?>
                </span>

                <span>
                    <i class="fa-solid fa-user-tie"></i>
                    <?= course_page_e($instructorName) ?>
                </span>

            </div>

        </div>

        <div class="hero-art">
            <i class="fa-solid fa-laptop-code"></i>
            <div class="art-caption">LEARN • PRACTICE • GROW</div>
        </div>

    </section>

    <!-- =================================================
         QUICK DETAILS
    ================================================== -->

    <section class="quick-details">

        <div class="quick-card">
            <div class="quick-icon">
                <i class="fa-solid fa-layer-group"></i>
            </div>

            <div>
                <strong><?= $totalSections ?></strong>
                <small>Learning sections</small>
            </div>
        </div>

        <div class="quick-card">
            <div class="quick-icon">
                <i class="fa-solid fa-circle-play"></i>
            </div>

            <div>
                <strong><?= $totalLessons ?></strong>
                <small>Published lessons</small>
            </div>
        </div>

        <div class="quick-card">
            <div class="quick-icon">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div>
                <strong>
                    <?php if ($totalMinutes > 0): ?>
                        <?php if ($totalHours > 0): ?>
                            <?= $totalHours ?>h <?= $remainingMinutes ?>m
                        <?php else: ?>
                            <?= $totalMinutes ?> min
                        <?php endif; ?>
                    <?php else: ?>
                        Flexible
                    <?php endif; ?>
                </strong>

                <small>Estimated lesson time</small>
            </div>
        </div>

        <div class="quick-card">
            <div class="quick-icon">
                <i class="fa-solid fa-eye"></i>
            </div>

            <div>
                <strong><?= $previewLessons ?></strong>
                <small>Free preview lessons</small>
            </div>
        </div>

    </section>

    <!-- =================================================
         MAIN CONTENT
    ================================================== -->

    <div class="content-grid">

        <main class="main-column">

            <!-- COURSE OVERVIEW -->

            <section class="panel animate-in">

                <div class="panel-head">
                    <div>
                        <h2>About This Course</h2>
                        <p>Discover what this course offers and how it is organised.</p>
                    </div>

                    <i class="fa-solid fa-book-open"
                       style="color:#2878f0;font-size:19px"></i>
                </div>

                <div class="panel-body">

                    <div class="course-description">

                        <?php if ($courseDescription !== ''): ?>

                            <?= nl2br(course_page_e($courseDescription)) ?>

                        <?php else: ?>

                            <p class="description-empty">
                                The course instructor has not added a detailed
                                description yet.
                            </p>

                        <?php endif; ?>

                    </div>

                </div>

            </section>

            <!-- COURSE CURRICULUM -->

            <section class="panel animate-in" id="curriculum">

                <div class="panel-head">

                    <div>
                        <h2>Course Curriculum</h2>
                        <p>
                            Explore the sections and lessons included in this course.
                        </p>
                    </div>

                    <div class="curriculum-summary">
                        <span>
                            <?= $totalSections ?> Sections
                        </span>

                        <span>
                            <?= $totalLessons ?> Lessons
                        </span>
                    </div>

                </div>

                <?php if (!$sections): ?>

                    <div class="empty-curriculum">

                        <i class="fa-solid fa-book-open"></i>

                        <strong>Course curriculum is being prepared</strong>

                        <p>
                            The instructor has not published any lessons for
                            this course yet. Please check again later.
                        </p>

                    </div>

                <?php else: ?>

                    <?php $sectionNumber = 0; ?>

                    <?php foreach ($sections as $section): ?>

                        <?php $sectionNumber++; ?>

                        <div class="section-block">

                            <div class="section-header">

                                <div class="section-title-wrap">

                                    <span class="section-number">
                                        <?= str_pad(
                                            (string)$sectionNumber,
                                            2,
                                            '0',
                                            STR_PAD_LEFT
                                        ) ?>
                                    </span>

                                    <span class="section-title">
                                        <?= course_page_e($section['title']) ?>
                                    </span>

                                </div>

                                <span class="section-count">
                                    <?= count($section['lessons']) ?>
                                    <?= count($section['lessons']) === 1 ? 'Lesson' : 'Lessons' ?>
                                </span>

                            </div>

                            <div class="lesson-list">

                                <?php foreach ($section['lessons'] as $lesson): ?>

                                    <?php
                                    $lessonId = (int)$lesson['id'];

                                    $isPreview = $lesson['is_preview'] === 1;
                                    $isCompleted = $lesson['completed'] === 1;

                                    $canOpen = $hasAccess || $isPreview;

                                    $lessonUrl = course_page_url(
                                        'lesson.php?id=' . $lessonId
                                    );
                                    ?>

                                    <div class="lesson-row <?= $isCompleted ? 'done' : '' ?>">

                                        <div class="lesson-symbol">

                                            <?php if ($isCompleted): ?>

                                                <i class="fa-solid fa-check"></i>

                                            <?php elseif ($canOpen): ?>

                                                <i class="fa-solid fa-play"></i>

                                            <?php else: ?>

                                                <i class="fa-solid fa-lock"></i>

                                            <?php endif; ?>

                                        </div>

                                        <div class="lesson-info">

                                            <strong>
                                                <?= course_page_e($lesson['title']) ?>
                                            </strong>

                                            <small>

                                                <?php if ($lesson['duration'] > 0): ?>
                                                    <?= (int)$lesson['duration'] ?> minutes
                                                <?php else: ?>
                                                    Learning material
                                                <?php endif; ?>

                                                <?php if ($isPreview): ?>
                                                    &nbsp;·&nbsp; Free preview
                                                <?php endif; ?>

                                            </small>

                                        </div>

                                        <?php if ($isCompleted): ?>

                                            <a class="lesson-action open"
                                               href="<?= course_page_e($lessonUrl) ?>">
                                                Review
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                            </a>

                                        <?php elseif ($hasAccess): ?>

                                            <a class="lesson-action open"
                                               href="<?= course_page_e($lessonUrl) ?>">
                                                Open
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                            </a>

                                        <?php elseif ($isPreview): ?>

                                            <a class="lesson-action preview"
                                               href="<?= course_page_e($lessonUrl) ?>">
                                                Preview
                                                <i class="fa-solid fa-eye"></i>
                                            </a>

                                        <?php else: ?>

                                            <span class="lesson-action locked">
                                                Locked
                                                <i class="fa-solid fa-lock"></i>
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </section>

        </main>

        <!-- =================================================
             RIGHT SIDEBAR
        ================================================== -->

        <aside class="side-column">

            <!-- ENROLLMENT CARD -->

            <section class="panel enroll-card">

                <div class="course-image">

                    <?php if ($thumbnail !== ''): ?>

                        <img
                            src="<?= course_page_e($thumbnail) ?>"
                            alt="<?= course_page_e($courseTitle) ?>"
                        >

                    <?php else: ?>

                        <i class="fa-solid fa-laptop-code"></i>

                    <?php endif; ?>

                </div>

                <div class="price-label">
                    Course access
                </div>

                <div class="price">
                    <?= course_page_e($formattedPrice) ?>
                </div>

                <a
                    class="btn-main <?= $enrollmentStatus === 'completed' ? 'completed' : '' ?>"
                    href="<?= course_page_e($mainActionUrl) ?>"
                >
                    <i class="fa-solid <?= course_page_e($mainActionIcon) ?>"></i>

                    <?= course_page_e($mainActionLabel) ?>
                </a>

                <div class="secure-caption">
                    <i class="fa-solid fa-shield-halved"></i>
                    Secure learning access through your student account.
                </div>

                <?php if ($enrollmentMessage !== '' && !$hasAccess): ?>

                    <div class="status-card" id="enrollment-status">

                        <strong>
                            <i class="fa-solid fa-clock"></i>
                            Enrollment update
                        </strong>

                        <p>
                            <?= course_page_e($enrollmentMessage) ?>
                        </p>

                        <?php if (
                            $latestPayment &&
                            !empty($latestPayment['transaction_reference']) &&
                            in_array(
                                $latestPayment['status'],
                                ['pending', 'failed'],
                                true
                            )
                        ): ?>

                            <a href="<?= course_page_e(
                                course_page_url(
                                    'checkout.php?reference=' .
                                    rawurlencode($latestPayment['transaction_reference'])
                                )
                            ) ?>">
                                View payment
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

                <div class="enroll-divider"></div>

                <div class="includes-title">
                    What is included
                </div>

                <div class="include-item">
                    <i class="fa-solid fa-circle-check"></i>
                    Structured course curriculum
                </div>

                <div class="include-item">
                    <i class="fa-solid fa-circle-check"></i>
                    <?= $totalLessons ?> published lessons
                </div>

                <div class="include-item">
                    <i class="fa-solid fa-circle-check"></i>
                    Lesson notes and learning content
                </div>

                <div class="include-item">
                    <i class="fa-solid fa-circle-check"></i>
                    Personal learning progress
                </div>

                <div class="include-item">
                    <i class="fa-solid fa-circle-check"></i>
                    Learn at your own pace
                </div>

            </section>

            <!-- STUDENT PROGRESS -->

            <?php if ($hasAccess): ?>

                <section class="panel progress-card">

                    <div class="progress-heading">
                        <strong>Your Learning Progress</strong>
                        <span><?= number_format($progress, 0) ?>%</span>
                    </div>

                    <div class="progress-track">
                        <div
                            class="progress-fill"
                            style="width:<?= $progress ?>%"
                        ></div>
                    </div>

                    <div class="progress-caption">
                        <?= $completedLessons ?> of <?= $totalLessons ?>
                        lessons completed.

                        <?php if ($remainingLessons > 0): ?>
                            <?= $remainingLessons ?> remaining.
                        <?php else: ?>
                            Course lessons completed.
                        <?php endif; ?>
                    </div>

                </section>

            <?php endif; ?>

            <!-- INSTRUCTOR -->

            <section class="panel">

                <div class="panel-head">
                    <div>
                        <h2>Course Instructor</h2>
                        <p>Your learning guide</p>
                    </div>
                </div>

                <div class="panel-body">

                    <div class="instructor-card">

                        <div class="instructor-avatar">
                            <i class="fa-solid fa-user-tie"></i>
                        </div>

                        <div>
                            <strong>
                                <?= course_page_e($instructorName) ?>
                            </strong>

                            <small>Course instructor</small>
                        </div>

                    </div>

                </div>

            </section>

        </aside>

    </div>

</div>

<footer class="footer">
    © <?= date('Y') ?> <strong>JOEL ICT Learning Platform</strong>.
    Learn. Practice. Grow.
</footer>

</body>
</html>
