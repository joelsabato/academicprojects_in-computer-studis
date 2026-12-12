
<?php
require_once __DIR__ . '/bootstrap.php';

/*
|--------------------------------------------------------------------------
| JOEL ICT LEARNING
| Premium Animated Course Details Page
|--------------------------------------------------------------------------
*/

if (!function_exists('cd_e')) {
    function cd_e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* COURSE ID */
$courseId = (int)($_GET['id'] ?? 0);

if ($courseId <= 0) {
    http_response_code(404);
    exit('Invalid course.');
}

/* COURSE DETAILS */
$courseQuery = $pdo->prepare("
    SELECT c.*, cat.name AS category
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
    exit('Course not found or unavailable.');
}

/* CURRENT USER */
$currentUser = class_exists('Auth') ? Auth::user() : null;
$userId = (int)($currentUser['id'] ?? 0);
$isLoggedIn = $userId > 0;

/* ENROLLMENT */
$isEnrolled = false;
$progress = 0;

if ($isLoggedIn) {
    $enrollmentQuery = $pdo->prepare("
        SELECT id, status, progress_percent
        FROM enrollments
        WHERE user_id = ?
          AND course_id = ?
        LIMIT 1
    ");

    $enrollmentQuery->execute([$userId, $courseId]);
    $enrollment = $enrollmentQuery->fetch(PDO::FETCH_ASSOC);

    if ($enrollment) {
        $isEnrolled = true;
        $progress = max(0, min(100,
            (int)($enrollment['progress_percent'] ?? 0)
        ));
    }
}

/* CURRICULUM: USE ONLY THE CONFIRMED TABLE AND COLUMNS */
$sectionQuery = $pdo->prepare("
    SELECT
        s.id AS section_id,
        s.title AS section_title,
        l.id AS lesson_id,
        l.title AS lesson_title,
        l.duration_minutes
    FROM sections s
    LEFT JOIN lessons l
        ON l.section_id = s.id
       AND l.status = 'published'
    WHERE s.course_id = ?
    ORDER BY s.id ASC, l.id ASC
");

$sectionQuery->execute([$courseId]);
$curriculum = $sectionQuery->fetchAll(PDO::FETCH_ASSOC);

/* GROUP CURRICULUM */
$groupedSections = [];
$firstLessonId = null;
$totalLessons = 0;
$totalDuration = 0;

foreach ($curriculum as $item) {
    $sectionId = (int)$item['section_id'];

    if (!isset($groupedSections[$sectionId])) {
        $groupedSections[$sectionId] = [
            'title' => $item['section_title'],
            'lessons' => []
        ];
    }

    if (!empty($item['lesson_id'])) {
        if ($firstLessonId === null) {
            $firstLessonId = (int)$item['lesson_id'];
        }

        $groupedSections[$sectionId]['lessons'][] = $item;
        $totalLessons++;
        $totalDuration += (int)($item['duration_minutes'] ?? 0);
    }
}

/* PRICE */
$price = (float)($course['price'] ?? 0);

$formattedPrice = $price > 0
    ? (function_exists('money_tzs')
        ? money_tzs($price)
        : 'TZS ' . number_format($price, 2))
    : 'FREE COURSE';

/* LESSON DESTINATION */
$hasLessons = $firstLessonId !== null;

$startLearningUrl = $hasLessons
    ? url('lesson.php?id=' . $firstLessonId)
    : '#';

$sectionCount = count($groupedSections);

?>

<!doctype html>
<html lang="en">

<head>

    <?php include __DIR__ . '/partials/head.php'; ?>

    <meta name="description"
          content="<?= cd_e($course['short_description'] ?? $course['title']) ?>">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap');

        :root {
            --primary: #2878f0;
            --primary-dark: #155ac5;
            --navy: #0b1930;
            --navy-light: #142b4d;
            --text: #182b46;
            --muted: #75849a;
            --border: #e8edf5;
            --surface: #ffffff;
            --background: #f4f7fc;
            --green: #13a879;
            --radius: 20px;
            --shadow: 0 15px 45px rgba(20,43,80,.065);
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
        }

        /* ================= HERO ================= */

        .premium-hero {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            min-height: 430px;
            padding: 90px 0 105px;
            color: white;
            background:
                radial-gradient(ellipse at 80% 25%,
                    rgba(46,130,255,.24), transparent 35%),
                radial-gradient(ellipse at 15% 90%,
                    rgba(0,200,190,.12), transparent 35%),
                linear-gradient(120deg,
                    #07162d 0%,
                    #102849 53%,
                    #124b83 100%);
        }

        .premium-hero::before {
            content: "";
            position: absolute;
            z-index: -1;
            width: 500px;
            height: 500px;
            top: -260px;
            right: -100px;
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 50%;
            box-shadow:
                0 0 0 55px rgba(255,255,255,.025),
                0 0 0 110px rgba(255,255,255,.018),
                0 0 0 165px rgba(255,255,255,.012);
            animation: orbit 25s linear infinite;
        }

        .premium-hero::after {
            content: "";
            position: absolute;
            z-index: -1;
            width: 260px;
            height: 260px;
            bottom: -170px;
            left: 12%;
            border-radius: 50%;
            background: rgba(30,130,255,.12);
            filter: blur(55px);
            animation: floatOrb 7s ease-in-out infinite alternate;
        }

        .hero-grid {
            position: absolute;
            inset: 0;
            z-index: -1;
            opacity: .12;
            background-image:
                linear-gradient(rgba(255,255,255,.12) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.12) 1px, transparent 1px);
            background-size: 55px 55px;
            mask-image: linear-gradient(to bottom, black, transparent);
        }

        @keyframes orbit {
            to { transform: rotate(360deg); }
        }

        @keyframes floatOrb {
            to {
                transform: translate(45px, -25px) scale(1.2);
            }
        }

        .hero-inner {
            position: relative;
            max-width: 920px;
        }

        .hero-kicker {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 9px 15px;
            border: 1px solid rgba(255,255,255,.18);
            border-radius: 50px;
            background: rgba(255,255,255,.075);
            color: #c9e2ff;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.7px;
            text-transform: uppercase;
            backdrop-filter: blur(12px);
            animation: fadeUp .8s both;
        }

        .hero-kicker i {
            color: #72d8ff;
        }

        .hero-title {
            max-width: 850px;
            margin: 27px 0 18px;
            font-family: 'Manrope', sans-serif;
            font-size: clamp(36px, 5.5vw, 65px);
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -2.6px;
            animation: fadeUp .9s .1s both;
        }

        .animated-title {
            display: inline;
            background: linear-gradient(
                90deg,
                #ffffff,
                #8ac8ff,
                #75f1db,
                #ffffff
            );
            background-size: 300% auto;
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            animation: gradientText 7s linear infinite;
        }

        @keyframes gradientText {
            to { background-position: 300% center; }
        }

        .hero-description {
            max-width: 700px;
            margin: 0;
            color: #c3d2e5;
            font-size: 16px;
            line-height: 1.9;
            animation: fadeUp 1s .2s both;
        }

        .hero-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
            margin-top: 26px;
            animation: fadeUp 1s .3s both;
        }

        .hero-meta-item {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: #e2edfa;
            font-size: 13px;
            font-weight: 650;
        }

        .hero-meta-item i {
            color: #72d8ff;
        }

        .meta-separator {
            width: 4px;
            height: 4px;
            border-radius: 50%;
            background: #7899bc;
        }

        .hero-price {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 27px;
            padding: 12px 18px;
            border: 1px solid rgba(143,238,206,.25);
            border-radius: 12px;
            background: rgba(16,160,119,.12);
            color: #a9f0d5;
            font-size: 14px;
            font-weight: 850;
            letter-spacing: .5px;
            animation: fadeUp 1s .4s both;
        }

        /* ================= PAGE LAYOUT ================= */

        .page-main {
            position: relative;
            z-index: 2;
            padding: 0 0 90px;
        }

        .main-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 365px;
            align-items: start;
            gap: 28px;
            margin-top: -35px;
        }

        .left-column {
            min-width: 0;
        }

        .surface-card {
            overflow: hidden;
            padding: 32px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .section-eyebrow {
            display: block;
            margin-bottom: 9px;
            color: var(--primary);
            font-size: 10px;
            font-weight: 850;
            letter-spacing: 1.8px;
            text-transform: uppercase;
        }

        .section-heading {
            margin: 0 0 17px;
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -.7px;
        }

        .course-description {
            color: #66768c;
            font-size: 15px;
            line-height: 1.95;
            overflow-wrap: anywhere;
        }

        /* ================= STATS ================= */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-top: 28px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            padding: 19px 16px;
            border: 1px solid #eaf0f8;
            border-radius: 15px;
            background: linear-gradient(145deg, #ffffff, #f7faff);
            transition: transform .3s, box-shadow .3s, border-color .3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: #cbdfff;
            box-shadow: 0 13px 28px rgba(35,104,200,.09);
        }

        .stat-icon {
            display: grid;
            width: 37px;
            height: 37px;
            margin-bottom: 14px;
            place-items: center;
            border-radius: 11px;
            background: #edf4ff;
            color: var(--primary);
        }

        .stat-value {
            display: block;
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            font-size: 23px;
            font-weight: 850;
        }

        .stat-label {
            display: block;
            margin-top: 3px;
            color: var(--muted);
            font-size: 11px;
            font-weight: 650;
        }

        /* ================= SIDEBAR ================= */

        .right-column {
            position: sticky;
            top: 25px;
        }

        .enroll-card {
            position: relative;
            overflow: hidden;
            padding: 28px;
            border: 1px solid var(--border);
            border-radius: 22px;
            background: white;
            box-shadow: 0 18px 48px rgba(16,42,78,.09);
        }

        .enroll-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(
                90deg, #1769e0, #37b8ed, #20c997
            );
            background-size: 200% auto;
            animation: borderFlow 5s linear infinite;
        }

        @keyframes borderFlow {
            to { background-position: 200% center; }
        }

        .enroll-icon {
            display: grid;
            width: 54px;
            height: 54px;
            margin-bottom: 18px;
            place-items: center;
            border-radius: 16px;
            background: linear-gradient(145deg, #eaf2ff, #f1f8ff);
            color: var(--primary);
            font-size: 21px;
        }

        .enroll-title {
            margin: 0 0 10px;
            font-family: 'Manrope', sans-serif;
            font-size: 22px;
            font-weight: 850;
            letter-spacing: -.6px;
        }

        .enroll-description {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.8;
        }

        .enrolled-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 13px;
            border: 1px solid #c8f0de;
            border-radius: 50px;
            background: #eafaf2;
            color: #13865e;
            font-size: 10px;
            font-weight: 850;
            letter-spacing: .8px;
        }

        /* ================= PROGRESS ================= */

        .progress-area {
            margin-top: 25px;
            padding: 17px;
            border: 1px solid #eaf0f7;
            border-radius: 14px;
            background: #f9fbfe;
        }

        .progress-heading {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            color: #43546c;
            font-size: 12px;
            font-weight: 800;
        }

        .progress-percent {
            color: var(--primary);
        }

        .progress-track {
            height: 9px;
            margin-top: 13px;
            overflow: hidden;
            border-radius: 30px;
            background: #e6edf7;
        }

        .progress-fill {
            width: 0;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #1769e0, #39b7ec, #20c997);
            transition: width 1.5s cubic-bezier(.2,.8,.2,1);
        }

        /* ================= ACTION BUTTONS ================= */

        .start-button {
            position: relative;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 11px;
            width: 100%;
            min-height: 58px;
            margin-top: 21px;
            overflow: hidden;
            border: none;
            border-radius: 13px;
            background: linear-gradient(110deg, #1769e0, #318bfa);
            color: white !important;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: 1px;
            text-decoration: none;
            box-shadow: 0 10px 25px rgba(23,105,224,.25);
            transition: transform .3s, box-shadow .3s;
        }

        .start-button::before {
            content: "";
            position: absolute;
            top: 0;
            left: -120%;
            width: 70%;
            height: 100%;
            background: linear-gradient(
                100deg,
                transparent,
                rgba(255,255,255,.25),
                transparent
            );
            transform: skewX(-20deg);
            animation: buttonShine 4.5s ease-in-out infinite;
        }

        @keyframes buttonShine {
            0%, 55% { left: -120%; }
            85%, 100% { left: 150%; }
        }

        .start-button span,
        .start-button i {
            position: relative;
            z-index: 1;
        }

        .start-button:hover {
            transform: translateY(-4px) scale(1.01);
            color: white;
            box-shadow: 0 16px 34px rgba(23,105,224,.35);
        }

        .start-button:active {
            transform: scale(.98);
        }

        .start-button:focus-visible,
        .secondary-button:focus-visible,
        .lesson-toggle:focus-visible {
            outline: 3px solid #8bbcff;
            outline-offset: 4px;
        }

        .secondary-button {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            min-height: 50px;
            margin-top: 12px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: white;
            color: var(--text);
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
            transition: .25s;
        }

        .secondary-button:hover {
            border-color: #a9c9fa;
            background: #f4f8ff;
            color: var(--primary);
            transform: translateY(-2px);
        }

        .price-box {
            margin-top: 22px;
            padding: 17px;
            border: 1px solid #e6edf7;
            border-radius: 13px;
            background: #f8faff;
        }

        .price-box small {
            display: block;
            margin-bottom: 6px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .price-box strong {
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            font-size: 22px;
            font-weight: 850;
        }

        .security-note {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-top: 22px;
            padding-top: 19px;
            border-top: 1px solid #edf1f6;
            color: #7a899d;
            font-size: 11px;
            line-height: 1.7;
        }

        .security-note i {
            margin-top: 2px;
            color: var(--green);
        }

        /* ================= CURRICULUM ================= */

        .curriculum-area {
            margin-top: 30px;
        }

        .curriculum-top {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 15px;
            margin-bottom: 17px;
        }

        .curriculum-top .section-heading {
            margin: 0;
        }

        .curriculum-total {
            padding: 7px 12px;
            border-radius: 30px;
            background: #eaf2ff;
            color: var(--primary);
            font-size: 10px;
            font-weight: 850;
            white-space: nowrap;
        }

        .module-card {
            margin-bottom: 13px;
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: 16px;
            background: white;
            box-shadow: 0 6px 18px rgba(20,43,80,.025);
            transition: transform .3s, box-shadow .3s, border-color .3s;
        }

        .module-card:hover {
            transform: translateY(-3px);
            border-color: #d3e2f8;
            box-shadow: 0 12px 27px rgba(20,43,80,.065);
        }

        .lesson-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            width: 100%;
            padding: 19px 21px;
            border: none;
            background: #fff;
            color: var(--text);
            text-align: left;
            cursor: pointer;
        }

        .module-info {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
        }

        .module-number {
            display: grid;
            width: 39px;
            height: 39px;
            flex-shrink: 0;
            place-items: center;
            border-radius: 12px;
            background: #edf4ff;
            color: var(--primary);
            font-size: 12px;
            font-weight: 900;
        }

        .module-name {
            display: block;
            font-size: 13px;
            font-weight: 850;
        }

        .module-subtitle {
            display: block;
            margin-top: 4px;
            color: var(--muted);
            font-size: 10px;
        }

        .module-count {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: #8391a5;
            font-size: 11px;
            white-space: nowrap;
        }

        .module-count i {
            transition: transform .3s;
        }

        .module-card.open .module-count i {
            transform: rotate(180deg);
        }

        .lesson-list {
            display: grid;
            grid-template-rows: 0fr;
            transition: grid-template-rows .4s ease;
        }

        .module-card.open .lesson-list {
            grid-template-rows: 1fr;
        }

        .lesson-list-inner {
            min-height: 0;
            overflow: hidden;
        }

        .lesson-row {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 14px 21px;
            border-top: 1px solid #edf1f6;
            background: #fcfdff;
            transition: background .2s;
        }

        .lesson-row:hover {
            background: #f3f7ff;
        }

        .lesson-icon {
            display: grid;
            width: 35px;
            height: 35px;
            flex-shrink: 0;
            place-items: center;
            border-radius: 10px;
            background: #edf4ff;
            color: var(--primary);
            font-size: 13px;
        }

        .lesson-name {
            flex: 1;
            color: #3b4e68;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.5;
        }

        .lesson-time {
            color: #8997a9;
            font-size: 10px;
            white-space: nowrap;
        }

        /* ================= EMPTY STATE ================= */

        .empty-state {
            padding: 45px 20px;
            border: 1px dashed #d7e2f0;
            border-radius: 17px;
            background: white;
            text-align: center;
        }

        .empty-state-icon {
            display: grid;
            width: 65px;
            height: 65px;
            margin: 0 auto 17px;
            place-items: center;
            border-radius: 20px;
            background: #edf4ff;
            color: var(--primary);
            font-size: 25px;
        }

        .empty-state h3 {
            margin-bottom: 8px;
            font-family: 'Manrope', sans-serif;
            font-size: 18px;
            font-weight: 850;
        }

        .empty-state p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
        }

        /* ================= ANIMATIONS ================= */

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(24px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .reveal {
            opacity: 0;
            transform: translateY(28px);
            transition:
                opacity .75s ease,
                transform .75s cubic-bezier(.2,.7,.2,1);
        }

        .reveal.visible {
            opacity: 1;
            transform: translateY(0);
        }

        .reveal-delay-1 { transition-delay: .08s; }
        .reveal-delay-2 { transition-delay: .16s; }
        .reveal-delay-3 { transition-delay: .24s; }

        /* ================= RESPONSIVE ================= */

        @media(max-width: 1000px) {
            .main-grid {
                grid-template-columns: minmax(0, 1fr) 320px;
                gap: 20px;
            }

            .surface-card {
                padding: 25px;
            }
        }

        @media(max-width: 850px) {
            .main-grid {
                grid-template-columns: 1fr;
            }

            .right-column {
                position: static;
            }

            .premium-hero {
                padding: 75px 0 85px;
            }
        }

        @media(max-width: 600px) {
            .premium-hero {
                min-height: auto;
                padding: 62px 0 80px;
            }

            .hero-title {
                font-size: 39px;
                letter-spacing: -1.5px;
            }

            .hero-description {
                font-size: 14px;
            }

            .main-grid {
                margin-top: -25px;
            }

            .surface-card,
            .enroll-card {
                padding: 21px;
                border-radius: 17px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .curriculum-top {
                align-items: flex-start;
                flex-direction: column;
            }

            .curriculum-total {
                margin-top: -10px;
            }

            .lesson-toggle {
                padding: 15px;
            }

            .lesson-row {
                padding: 13px 15px;
            }

            .module-count {
                font-size: 10px;
            }
        }

        @media(prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }

            .reveal {
                opacity: 1;
                transform: none;
            }
        }
    </style>

</head>

<body>

<?php include __DIR__ . '/partials/nav.php'; ?>

<!-- PREMIUM COURSE HERO -->

<section class="premium-hero">

    <div class="hero-grid"></div>

    <div class="container">

        <div class="hero-inner">

            <div class="hero-kicker">
                <i class="fa-solid fa-graduation-cap"></i>
                JOEL ICT LEARNING
                <span>•</span>
                COURSE OVERVIEW
            </div>

            <h1 class="hero-title">
                <span class="animated-title">
                    <?= cd_e($course['title']) ?>
                </span>
            </h1>

            <p class="hero-description">
                <?= cd_e($course['short_description'] ?? '') ?>
            </p>

            <div class="hero-meta">

                <span class="hero-meta-item">
                    <i class="fa-solid fa-layer-group"></i>
                    <?= cd_e($course['category'] ?? 'Learning Course') ?>
                </span>

                <span class="meta-separator"></span>

                <span class="hero-meta-item">
                    <i class="fa-regular fa-circle-play"></i>
                    <?= $totalLessons ?> lessons
                </span>

                <span class="meta-separator"></span>

                <span class="hero-meta-item">
                    <i class="fa-regular fa-clock"></i>
                    <?= $totalDuration ?> minutes
                </span>

            </div>

            <div class="hero-price">
                <i class="fa-solid fa-tag"></i>
                <?= cd_e($formattedPrice) ?>
            </div>

        </div>

    </div>

</section>

<!-- MAIN PAGE -->

<main class="page-main">

    <div class="container">

        <div class="main-grid">

            <!-- LEFT CONTENT -->

            <div class="left-column">

                <!-- ABOUT COURSE -->

                <section class="surface-card reveal">

                    <span class="section-eyebrow">
                        COURSE INTRODUCTION
                    </span>

                    <h2 class="section-heading">
                        About this course
                    </h2>

                    <div class="course-description">
                        <?= nl2br(cd_e(
                            $course['description']
                            ?? 'Course information will be available soon.'
                        )) ?>
                    </div>

                    <div class="stats-grid">

                        <div class="stat-card reveal reveal-delay-1">

                            <div class="stat-icon">
                                <i class="fa-solid fa-book-open"></i>
                            </div>

                            <strong class="stat-value">
                                <?= $totalLessons ?>
                            </strong>

                            <span class="stat-label">
                                Published lessons
                            </span>

                        </div>

                        <div class="stat-card reveal reveal-delay-2">

                            <div class="stat-icon">
                                <i class="fa-regular fa-clock"></i>
                            </div>

                            <strong class="stat-value">
                                <?= $totalDuration ?>
                            </strong>

                            <span class="stat-label">
                                Learning minutes
                            </span>

                        </div>

                        <div class="stat-card reveal reveal-delay-3">

                            <div class="stat-icon">
                                <i class="fa-solid fa-folder-tree"></i>
                            </div>

                            <strong class="stat-value">
                                <?= $sectionCount ?>
                            </strong>

                            <span class="stat-label">
                                Learning modules
                            </span>

                        </div>

                    </div>

                </section>

                <!-- COURSE CURRICULUM -->

                <section class="curriculum-area">

                    <div class="curriculum-top reveal">

                        <div>
                            <span class="section-eyebrow">
                                YOUR LEARNING PATH
                            </span>

                            <h2 class="section-heading">
                                Course curriculum
                            </h2>
                        </div>

                        <span class="curriculum-total">
                            <?= $totalLessons ?> PUBLISHED LESSONS
                        </span>

                    </div>

                    <?php if (!empty($groupedSections)): ?>

                        <?php $moduleNumber = 0; ?>

                        <?php foreach ($groupedSections as $section): ?>

                            <?php $moduleNumber++; ?>

                            <article class="module-card reveal">

                                <button
                                    class="lesson-toggle"
                                    type="button"
                                    aria-expanded="false"
                                >

                                    <span class="module-info">

                                        <span class="module-number">
                                            <?= str_pad($moduleNumber, 2, '0', STR_PAD_LEFT) ?>
                                        </span>

                                        <span>

                                            <span class="module-name">
                                                <?= cd_e($section['title']) ?>
                                            </span>

                                            <span class="module-subtitle">
                                                Learning module
                                            </span>

                                        </span>

                                    </span>

                                    <span class="module-count">

                                        <?= count($section['lessons']) ?>
                                        lessons

                                        <i class="fa-solid fa-chevron-down"></i>

                                    </span>

                                </button>

                                <div class="lesson-list">

                                    <div class="lesson-list-inner">

                                        <?php foreach ($section['lessons'] as $lesson): ?>

                                            <div class="lesson-row">

                                                <div class="lesson-icon">
                                                    <i class="fa-regular fa-circle-play"></i>
                                                </div>

                                                <div class="lesson-name">
                                                    <?= cd_e($lesson['lesson_title']) ?>
                                                </div>

                                                <div class="lesson-time">
                                                    <i class="fa-regular fa-clock"></i>
                                                    <?= (int)($lesson['duration_minutes'] ?? 0) ?> min
                                                </div>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-state reveal">

                            <div class="empty-state-icon">
                                <i class="fa-solid fa-book-open"></i>
                            </div>

                            <h3>Learning content is being prepared</h3>

                            <p>
                                Published lessons will appear here when
                                the course curriculum is ready.
                            </p>

                        </div>

                    <?php endif; ?>

                </section>

            </div>

            <!-- RIGHT ENROLLMENT PANEL -->

            <aside class="right-column reveal">

                <div class="enroll-card">

                    <?php if ($isEnrolled): ?>

                        <span class="enrolled-badge">
                            <i class="fa-solid fa-circle-check"></i>
                            ENROLLED STUDENT
                        </span>

                        <div class="enroll-icon mt-4">
                            <i class="fa-solid fa-graduation-cap"></i>
                        </div>

                        <h2 class="enroll-title">
                            Welcome back!
                        </h2>

                        <p class="enroll-description">
                            Your learning journey is ready.
                            Continue studying and make progress
                            through your course lessons.
                        </p>

                        <div class="progress-area">

                            <div class="progress-heading">
                                <span>YOUR COURSE PROGRESS</span>

                                <span class="progress-percent">
                                    <?= $progress ?>%
                                </span>
                            </div>

                            <div class="progress-track">

                                <div class="progress-fill"
                                     data-progress="<?= $progress ?>">
                                </div>

                            </div>

                        </div>

                        <?php if ($hasLessons): ?>

                            <a href="<?= cd_e($startLearningUrl) ?>"
                               class="start-button">

                                <i class="fa-solid fa-play"></i>

                                <span>
                                    <?= $progress > 0
                                        ? 'CONTINUE LEARNING'
                                        : 'START LEARNING'
                                    ?>
                                </span>

                            </a>

                        <?php else: ?>

                            <button type="button"
                                    class="start-button"
                                    disabled>

                                <i class="fa-solid fa-hourglass-half"></i>

                                <span>LESSONS COMING SOON</span>

                            </button>

                        <?php endif; ?>

                    <?php elseif ($isLoggedIn): ?>

                        <div class="enroll-icon">
                            <i class="fa-solid fa-book-open"></i>
                        </div>

                        <h2 class="enroll-title">
                            Join this course
                        </h2>

                        <p class="enroll-description">
                            You are signed in, but you do not currently
                            have an enrollment record for this course.
                        </p>

                        <div class="price-box">

                            <small>Course investment</small>

                            <strong>
                                <?= cd_e($formattedPrice) ?>
                            </strong>

                        </div>

                        <a href="<?= cd_e(url('courses.php')) ?>"
                           class="start-button">

                            <i class="fa-solid fa-book-open"></i>

                            <span>BROWSE COURSES</span>

                        </a>

                        <div class="security-note">
                            <i class="fa-solid fa-shield-halved"></i>

                            <span>
                                Access becomes available after
                                your enrollment is verified.
                            </span>
                        </div>

                    <?php else: ?>

                        <div class="enroll-icon">
                            <i class="fa-solid fa-graduation-cap"></i>
                        </div>

                        <h2 class="enroll-title">
                            Begin your learning journey
                        </h2>

                        <p class="enroll-description">
                            Create your learner account or sign in
                            to access the learning experience.
                        </p>

                        <div class="price-box">

                            <small>Course price</small>

                            <strong>
                                <?= cd_e($formattedPrice) ?>
                            </strong>

                        </div>

                        <a href="<?= cd_e(url('login.php')) ?>"
                           class="start-button">

                            <i class="fa-solid fa-right-to-bracket"></i>

                            <span>SIGN IN TO CONTINUE</span>

                        </a>

                        <a href="<?= cd_e(url('register.php')) ?>"
                           class="secondary-button">

                            CREATE LEARNER ACCOUNT

                        </a>

                        <div class="security-note">

                            <i class="fa-solid fa-shield-halved"></i>

                            <span>
                                Your learning access is connected
                                to your learner account.
                            </span>

                        </div>

                    <?php endif; ?>

                </div>

            </aside>

        </div>

    </div>

</main>

<?php include __DIR__ . '/partials/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* Scroll entrance animations */
    const revealElements = document.querySelectorAll('.reveal');

    if ('IntersectionObserver' in window) {

        const observer = new IntersectionObserver(function (entries) {

            entries.forEach(function (entry) {

                if (entry.isIntersecting) {
                    entry.target.classList.add('visible');
                    observer.unobserve(entry.target);
                }

            });

        }, {
            threshold: 0.12,
            rootMargin: '0px 0px -35px 0px'
        });

        revealElements.forEach(function (element) {
            observer.observe(element);
        });

    } else {

        revealElements.forEach(function (element) {
            element.classList.add('visible');
        });

    }

    /* Expand and collapse curriculum modules */
    document.querySelectorAll('.lesson-toggle').forEach(function (button) {

        button.addEventListener('click', function () {

            const module = button.closest('.module-card');
            const isOpen = module.classList.toggle('open');

            button.setAttribute('aria-expanded', String(isOpen));

        });

    });

    /* Animate student progress bar */
    const progressBar = document.querySelector('.progress-fill');

    if (progressBar) {

        const progress = Math.max(
            0,
            Math.min(100, Number(progressBar.dataset.progress || 0))
        );

        requestAnimationFrame(function () {
            progressBar.style.width = progress + '%';
        });

    }

});
</script>

</body>
</html>
