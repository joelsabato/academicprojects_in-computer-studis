<?php
declare(strict_types=1);

/**
 * JOEL ICT LEARNING PLATFORM
 * Professional Student Learning Classroom
 * File: lesson.php
 */

require_once __DIR__ . '/middleware/student.php';

$user = Auth::user();

if (!$user) {
    header('Location: ' . url('login.php'));
    exit;
}

if (!function_exists('lesson_e')) {
    function lesson_e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('lesson_url')) {
    function lesson_url(string $path): string
    {
        return url(ltrim($path, '/'));
    }
}

$userId = (int)$user['id'];
$lessonId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$lessonId || $lessonId < 1) {
    http_response_code(400);
    exit('Invalid lesson request.');
}

/* -------------------------------------------------------
   LOAD LESSON, SECTION AND COURSE
------------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        l.*,
        s.id AS section_id,
        s.title AS section_title,
        s.position AS section_position,
        c.id AS course_id,
        c.title AS course_title,
        c.thumbnail AS course_thumbnail,
        c.status AS course_status
    FROM lessons l
    INNER JOIN sections s ON s.id = l.section_id
    INNER JOIN courses c ON c.id = s.course_id
    WHERE l.id = ?
      AND l.status = 'published'
      AND c.status = 'published'
    LIMIT 1
");

$stmt->execute([$lessonId]);
$lesson = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lesson) {
    http_response_code(404);
    exit('Lesson not found or unavailable.');
}

$courseId = (int)$lesson['course_id'];

/* -------------------------------------------------------
   VERIFY ENROLLMENT
------------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT id, status, progress_percent
    FROM enrollments
    WHERE user_id = ?
      AND course_id = ?
    LIMIT 1
");

$stmt->execute([$userId, $courseId]);
$enrollment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$hasAccess = $enrollment &&
    in_array($enrollment['status'], ['active', 'completed'], true);

$isPreview = (int)($lesson['is_preview'] ?? 0) === 1;

if (!$hasAccess && !$isPreview) {
    if ($enrollment && $enrollment['status'] === 'pending') {
        header('Location: ' . lesson_url(
            'course.php?id=' . $courseId
        ));
        exit;
    }

    header('Location: ' . lesson_url(
        'course.php?id=' . $courseId
    ));
    exit;
}

/* -------------------------------------------------------
   LOAD ALL PUBLISHED COURSE LESSONS
------------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        s.id AS section_id,
        s.title AS section_title,
        s.position AS section_position,
        l.id AS lesson_id,
        l.title AS lesson_title,
        l.duration_minutes,
        l.is_preview,
        l.position AS lesson_position,
        COALESCE(lp.completed, 0) AS completed
    FROM sections s
    INNER JOIN lessons l ON l.section_id = s.id
    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
       AND lp.user_id = ?
    WHERE s.course_id = ?
      AND l.status = 'published'
    ORDER BY s.position ASC, l.position ASC
");

$stmt->execute([$userId, $courseId]);
$courseLessons = $stmt->fetchAll(PDO::FETCH_ASSOC);

$currentIndex = null;

foreach ($courseLessons as $index => $item) {
    if ((int)$item['lesson_id'] === $lessonId) {
        $currentIndex = $index;
        break;
    }
}

if ($currentIndex === null) {
    http_response_code(404);
    exit('This lesson is not part of the published course curriculum.');
}

$previousLesson = $courseLessons[$currentIndex - 1] ?? null;
$nextLesson = $courseLessons[$currentIndex + 1] ?? null;

$totalLessons = count($courseLessons);
$completedLessons = 0;

foreach ($courseLessons as $item) {
    if ((int)$item['completed'] === 1) {
        $completedLessons++;
    }
}

/* -------------------------------------------------------
   LOAD CURRENT LESSON PROGRESS
------------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT completed, last_position_seconds
    FROM lesson_progress
    WHERE user_id = ?
      AND lesson_id = ?
    LIMIT 1
");

$stmt->execute([$userId, $lessonId]);
$progressRecord = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$isCompleted = (int)($progressRecord['completed'] ?? 0) === 1;
$lastPosition = (int)($progressRecord['last_position_seconds'] ?? 0);

/* -------------------------------------------------------
   LOAD LESSON RESOURCES
------------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT id, title, file_path, file_type
    FROM resources
    WHERE lesson_id = ?
    ORDER BY id ASC
");

$stmt->execute([$lessonId]);
$resources = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* -------------------------------------------------------
   AJAX: SAVE PROGRESS AND COMPLETE LESSON
------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    $token = $_POST['csrf_token'] ?? '';

    if (!class_exists('Security') ||
        !method_exists('Security', 'verifyCsrf') ||
        !Security::verifyCsrf($token)) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Your session has expired. Refresh the page.'
        ]);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if (!$hasAccess) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'You do not have permission to update this lesson.'
        ]);
        exit;
    }

    if ($action === 'save_position') {
        $position = max(0, min(86400, (int)($_POST['position'] ?? 0)));

        $stmt = $pdo->prepare("
            INSERT INTO lesson_progress
                (user_id, lesson_id, completed, last_position_seconds)
            VALUES (?, ?, 0, ?)
            ON DUPLICATE KEY UPDATE
                last_position_seconds = VALUES(last_position_seconds)
        ");

        $stmt->execute([$userId, $lessonId, $position]);

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'complete_lesson') {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO lesson_progress
                    (user_id, lesson_id, completed, completed_at, last_position_seconds)
                VALUES (?, ?, 1, NOW(), ?)
                ON DUPLICATE KEY UPDATE
                    completed = 1,
                    completed_at = NOW()
            ");

            $stmt->execute([
                $userId,
                $lessonId,
                $lastPosition
            ]);

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM lessons l
                INNER JOIN sections s ON s.id = l.section_id
                WHERE s.course_id = ?
                  AND l.status = 'published'
            ");
            $stmt->execute([$courseId]);
            $total = (int)$stmt->fetchColumn();

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM lesson_progress lp
                INNER JOIN lessons l ON l.id = lp.lesson_id
                INNER JOIN sections s ON s.id = l.section_id
                WHERE s.course_id = ?
                  AND lp.user_id = ?
                  AND lp.completed = 1
                  AND l.status = 'published'
            ");
            $stmt->execute([$courseId, $userId]);
            $completed = (int)$stmt->fetchColumn();

            $percentage = $total > 0
                ? round(($completed / $total) * 100, 2)
                : 0;

            $newStatus = ($total > 0 && $completed >= $total)
                ? 'completed'
                : 'active';

            $stmt = $pdo->prepare("
                UPDATE enrollments
                SET progress_percent = ?,
                    status = ?,
                    completed_at = CASE
                        WHEN ? = 'completed' THEN COALESCE(completed_at, NOW())
                        ELSE NULL
                    END
                WHERE user_id = ?
                  AND course_id = ?
                  AND status IN ('active', 'completed')
            ");

            $stmt->execute([
                $percentage,
                $newStatus,
                $newStatus,
                $userId,
                $courseId
            ]);

            $pdo->commit();

            echo json_encode([
                'success' => true,
                'percentage' => $percentage,
                'completed' => $completed,
                'total' => $total,
                'course_completed' => $newStatus === 'completed'
            ]);
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Unable to update lesson progress.'
            ]);
            exit;
        }
    }

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid action.'
    ]);
    exit;
}

/* -------------------------------------------------------
   VIDEO URL HANDLING
------------------------------------------------------- */

$videoUrl = trim((string)($lesson['video_url'] ?? ''));
$videoType = 'none';
$videoEmbed = '';

if ($videoUrl !== '') {
    $parsed = parse_url($videoUrl);
    $host = strtolower($parsed['host'] ?? '');

    if (preg_match('/^[a-z0-9.-]+$/i', $host)) {
        if (
            in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)
            && !empty($parsed['query'])
        ) {
            parse_str($parsed['query'], $query);
            $videoId = $query['v'] ?? '';

            if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
                $videoType = 'embed';
                $videoEmbed = 'https://www.youtube-nocookie.com/embed/' . $videoId;
            }
        } elseif (
            $host === 'youtu.be' &&
            !empty($parsed['path'])
        ) {
            $videoId = trim($parsed['path'], '/');

            if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
                $videoType = 'embed';
                $videoEmbed = 'https://www.youtube-nocookie.com/embed/' . $videoId;
            }
        } elseif (
            in_array($host, ['vimeo.com', 'www.vimeo.com'], true)
            && preg_match('~/([0-9]+)$~', $parsed['path'] ?? '', $matches)
        ) {
            $videoType = 'embed';
            $videoEmbed = 'https://player.vimeo.com/video/' . $matches[1];
        } elseif (
            in_array($host, ['www.youtube.com', 'youtube.com'], true)
            && preg_match('~/embed/([a-zA-Z0-9_-]{11})~', $parsed['path'] ?? '', $matches)
        ) {
            $videoType = 'embed';
            $videoEmbed = 'https://www.youtube-nocookie.com/embed/' . $matches[1];
        } elseif (
            preg_match('/\.(mp4|webm|ogg)$/i', $parsed['path'] ?? '')
            && in_array($parsed['scheme'] ?? '', ['http', 'https'], true)
        ) {
            $videoType = 'file';
            $videoEmbed = $videoUrl;
        }
    }
}

$lessonContent = (string)($lesson['content'] ?? '');
$csrfToken = Security::csrf();

$studentName = trim((string)($user['full_name'] ?? 'Student'));
$studentInitials = strtoupper(substr($studentName, 0, 1));

$lessonNumber = $currentIndex + 1;
$courseProgress = $enrollment
    ? (float)$enrollment['progress_percent']
    : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#08162d">
    <title><?= lesson_e($lesson['title']) ?> | JOEL ICT Learning</title>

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
            --muted:#8492a6;
            --line:#e8edf4;
            --bg:#f3f6fa;
            --green:#13a878;
        }

        * { box-sizing:border-box; }

        body {
            margin:0;
            background:var(--bg);
            color:var(--ink);
            font-family:'DM Sans',sans-serif;
        }

        a { text-decoration:none;color:inherit; }

        .topbar {
            height:68px;
            padding:0 28px;
            display:flex;
            justify-content:space-between;
            align-items:center;
            background:white;
            border-bottom:1px solid var(--line);
            position:sticky;
            top:0;
            z-index:20;
        }

        .brand {
            display:flex;
            align-items:center;
            gap:11px;
            font-family:Manrope,sans-serif;
            font-size:15px;
            font-weight:800;
        }

        .brand-icon {
            width:38px;
            height:38px;
            display:grid;
            place-items:center;
            border-radius:11px;
            color:white;
            background:linear-gradient(135deg,#2878f0,#20c6df);
        }

        .brand small {
            display:block;
            color:#8997a9;
            font-family:'DM Sans',sans-serif;
            font-size:9px;
            letter-spacing:1.3px;
            margin-top:2px;
        }

        .top-actions {
            display:flex;
            align-items:center;
            gap:17px;
        }

        .back-link {
            font-size:12px;
            font-weight:700;
            color:#64748b;
        }

        .back-link:hover { color:var(--blue); }

        .student {
            display:flex;
            align-items:center;
            gap:9px;
            font-size:12px;
            font-weight:700;
        }

        .student-avatar {
            width:34px;
            height:34px;
            border-radius:50%;
            display:grid;
            place-items:center;
            background:#eaf2ff;
            color:#2878f0;
            font-weight:800;
        }

        .layout {
            display:grid;
            grid-template-columns:minmax(0,1fr) 365px;
            min-height:calc(100vh - 68px);
        }

        .learning-area {
            min-width:0;
            padding:28px 34px 55px;
        }

        .course-path {
            font-size:11px;
            color:#8997aa;
            margin-bottom:21px;
        }

        .course-path a {
            color:#2878f0;
            font-weight:700;
        }

        .lesson-heading {
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:20px;
            margin-bottom:21px;
        }

        .lesson-heading h1 {
            font-family:Manrope,sans-serif;
            font-size:25px;
            letter-spacing:-.7px;
            margin:0 0 8px;
        }

        .lesson-heading p {
            color:#8795a8;
            font-size:12px;
            margin:0;
        }

        .lesson-count {
            background:#eaf2ff;
            color:#2878f0;
            border-radius:9px;
            padding:9px 12px;
            font-size:11px;
            font-weight:800;
            white-space:nowrap;
        }

        .video-shell {
            width:100%;
            aspect-ratio:16/9;
            background:#071326;
            border-radius:16px;
            overflow:hidden;
            position:relative;
            box-shadow:0 16px 40px rgba(10,25,50,.13);
        }

        .video-shell iframe,
        .video-shell video {
            width:100%;
            height:100%;
            border:0;
            display:block;
        }

        .video-empty {
            width:100%;
            height:100%;
            display:flex;
            flex-direction:column;
            justify-content:center;
            align-items:center;
            color:white;
            text-align:center;
            padding:20px;
            background:
                radial-gradient(circle at 50% 40%,rgba(38,120,240,.24),transparent 40%),
                linear-gradient(135deg,#0a1930,#10294d);
        }

        .video-empty i {
            font-size:48px;
            color:#55d8ef;
            margin-bottom:18px;
        }

        .video-empty strong { font-size:15px; }

        .video-empty span {
            font-size:11px;
            color:#a9bdd5;
            margin-top:8px;
        }

        .video-controls {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:15px;
            margin:19px 0 25px;
        }

        .video-note {
            color:#8a98aa;
            font-size:10px;
        }

        .complete-btn {
            border:0;
            background:#e7f8f1;
            color:#0a966c;
            padding:12px 16px;
            border-radius:9px;
            font-size:11px;
            font-weight:800;
            cursor:pointer;
            transition:.2s;
        }

        .complete-btn:hover {
            background:#d4f3e6;
            transform:translateY(-1px);
        }

        .complete-btn.completed {
            background:#0d9e73;
            color:white;
        }

        .tabs {
            display:flex;
            gap:25px;
            border-bottom:1px solid var(--line);
            margin-bottom:23px;
        }

        .tab {
            border:0;
            background:none;
            padding:0 0 13px;
            font-size:12px;
            font-weight:800;
            color:#8b98aa;
            cursor:pointer;
            position:relative;
        }

        .tab.active { color:#2878f0; }

        .tab.active::after {
            content:"";
            position:absolute;
            left:0;
            right:0;
            bottom:-1px;
            height:2px;
            background:#2878f0;
        }

        .tab-panel { display:none; }

        .tab-panel.active { display:block; }

        .content-card {
            background:white;
            border:1px solid var(--line);
            border-radius:13px;
            padding:25px;
            margin-bottom:18px;
        }

        .content-card h2 {
            font-family:Manrope,sans-serif;
            font-size:16px;
            margin:0 0 15px;
        }

        .lesson-content {
            color:#596a81;
            font-size:13px;
            line-height:2;
            white-space:pre-wrap;
            overflow-wrap:anywhere;
        }

        .navigation {
            display:flex;
            justify-content:space-between;
            gap:13px;
            margin-top:25px;
        }

        .nav-lesson {
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:9px;
            min-height:45px;
            padding:0 17px;
            border:1px solid #e2eaf4;
            border-radius:9px;
            background:white;
            color:#50627b;
            font-size:11px;
            font-weight:800;
        }

        .nav-lesson.next {
            color:white;
            background:linear-gradient(100deg,#2878f0,#20b9dc);
            border:0;
        }

        .nav-lesson.disabled {
            opacity:.4;
            pointer-events:none;
        }

        .resource {
            display:flex;
            align-items:center;
            gap:12px;
            padding:13px 0;
            border-bottom:1px solid #eef2f6;
        }

        .resource:last-child { border-bottom:0; }

        .resource-icon {
            width:37px;
            height:37px;
            display:grid;
            place-items:center;
            border-radius:9px;
            background:#edf4ff;
            color:#2878f0;
        }

        .resource-info { flex:1;min-width:0; }

        .resource-info strong {
            display:block;
            font-size:11px;
            overflow-wrap:anywhere;
        }

        .resource-info small {
            display:block;
            font-size:10px;
            color:#8b98aa;
            margin-top:4px;
        }

        .resource-download {
            color:#2878f0;
            font-size:11px;
            font-weight:800;
        }

        /* Curriculum sidebar */

        .sidebar {
            background:white;
            border-left:1px solid var(--line);
            padding:25px 20px;
            height:calc(100vh - 68px);
            position:sticky;
            top:68px;
            overflow-y:auto;
        }

        .sidebar-heading {
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:10px;
            margin-bottom:7px;
        }

        .sidebar-heading h2 {
            font-family:Manrope,sans-serif;
            font-size:15px;
            margin:0;
        }

        .sidebar-heading span {
            color:#2878f0;
            font-size:10px;
            font-weight:800;
        }

        .course-name {
            font-size:11px;
            color:#8290a3;
            line-height:1.6;
            margin-bottom:19px;
        }

        .progress-area {
            padding:15px;
            background:#f2f7ff;
            border-radius:11px;
            margin-bottom:21px;
        }

        .progress-top {
            display:flex;
            justify-content:space-between;
            font-size:10px;
            font-weight:800;
            margin-bottom:10px;
        }

        .progress-top span:last-child { color:#2878f0; }

        .progress-track {
            height:6px;
            background:#dce8f8;
            border-radius:20px;
            overflow:hidden;
        }

        .progress-fill {
            height:100%;
            background:linear-gradient(90deg,#2878f0,#22c5dd);
            border-radius:20px;
        }

        .progress-caption {
            font-size:9px;
            color:#8191a6;
            margin-top:8px;
        }

        .curriculum-section { margin-bottom:12px; }

        .curriculum-section-title {
            padding:13px 11px;
            border-radius:9px;
            background:#f7f9fc;
            display:flex;
            justify-content:space-between;
            gap:10px;
            font-size:10px;
            font-weight:800;
            color:#44546b;
        }

        .curriculum-section-title span:last-child {
            color:#91a0b2;
            font-weight:600;
            white-space:nowrap;
        }

        .sidebar-lesson {
            display:flex;
            align-items:center;
            gap:10px;
            padding:12px 10px;
            border-radius:8px;
            margin-top:4px;
            transition:.2s;
        }

        .sidebar-lesson:hover { background:#f3f7fd; }

        .sidebar-lesson.current {
            background:#eaf2ff;
            border-left:3px solid #2878f0;
        }

        .sidebar-lesson-icon {
            width:26px;
            height:26px;
            display:grid;
            place-items:center;
            flex-shrink:0;
            border-radius:7px;
            background:#eff3f8;
            color:#8190a4;
            font-size:10px;
        }

        .sidebar-lesson.current .sidebar-lesson-icon {
            background:#2878f0;
            color:white;
        }

        .sidebar-lesson.done .sidebar-lesson-icon {
            background:#e4f7ef;
            color:#0c9d71;
        }

        .sidebar-lesson-name {
            flex:1;
            min-width:0;
            font-size:10px;
            font-weight:700;
            color:#56667c;
            line-height:1.5;
        }

        .sidebar-lesson.current .sidebar-lesson-name {
            color:#2168d1;
        }

        .sidebar-lesson-duration {
            font-size:9px;
            color:#98a5b5;
            white-space:nowrap;
        }

        .toast {
            position:fixed;
            bottom:22px;
            right:22px;
            padding:14px 19px;
            border-radius:10px;
            background:#10294d;
            color:white;
            font-size:12px;
            box-shadow:0 12px 30px rgba(0,0,0,.2);
            display:none;
            z-index:100;
        }

        .toast.show { display:block;animation:fadeUp .3s ease; }

        @keyframes fadeUp {
            from { opacity:0;transform:translateY(10px); }
            to { opacity:1;transform:translateY(0); }
        }

        @media(max-width:1050px) {
            .layout { grid-template-columns:minmax(0,1fr) 320px; }
            .learning-area { padding:24px 22px 45px; }
        }

        @media(max-width:800px) {
            .layout { grid-template-columns:1fr; }
            .sidebar {
                position:static;
                height:auto;
                border-left:0;
                border-top:1px solid var(--line);
                padding:25px 20px;
            }
            .learning-area { padding:22px 16px 40px; }
            .topbar { padding:0 16px; }
            .student-name { display:none; }
        }

        @media(max-width:500px) {
            .lesson-heading h1 { font-size:21px; }
            .lesson-heading { display:block; }
            .lesson-count { display:inline-block;margin-top:12px; }
            .video-controls { align-items:flex-start;flex-direction:column; }
            .complete-btn { width:100%; }
            .content-card { padding:19px; }
            .navigation { flex-direction:column; }
            .nav-lesson { width:100%; }
        }
    </style>
</head>

<body>

<header class="topbar">
    <a href="<?= lesson_e(lesson_url('student/my-learning.php')) ?>" class="brand">
        <span class="brand-icon"><i class="fa-solid fa-graduation-cap"></i></span>
        <span>
            JOEL ICT
            <small>LEARNING CLASSROOM</small>
        </span>
    </a>

    <div class="top-actions">
        <a class="back-link" href="<?= lesson_e(lesson_url('course.php?id=' . $courseId)) ?>">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Course
        </a>

        <div class="student">
            <span class="student-avatar"><?= lesson_e($studentInitials) ?></span>
            <span class="student-name"><?= lesson_e($studentName) ?></span>
        </div>
    </div>
</header>

<div class="layout">

    <main class="learning-area">

        <div class="course-path">
            <a href="<?= lesson_e(lesson_url('student/my-learning.php')) ?>">My Learning</a>
            &nbsp;/&nbsp;
            <a href="<?= lesson_e(lesson_url('course.php?id=' . $courseId)) ?>">
                <?= lesson_e($lesson['course_title']) ?>
            </a>
            &nbsp;/&nbsp;
            <?= lesson_e($lesson['section_title']) ?>
        </div>

        <div class="lesson-heading">
            <div>
                <h1><?= lesson_e($lesson['title']) ?></h1>
                <p>
                    <?= lesson_e($lesson['course_title']) ?>
                    &nbsp;·&nbsp;
                    <?= lesson_e($lesson['section_title']) ?>
                </p>
            </div>

            <span class="lesson-count">
                LESSON <?= $lessonNumber ?> OF <?= $totalLessons ?>
            </span>
        </div>

        <div class="video-shell" id="videoShell">
            <?php if ($videoType === 'embed'): ?>
                <iframe
                    src="<?= lesson_e($videoEmbed) ?>"
                    title="<?= lesson_e($lesson['title']) ?>"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen>
                </iframe>

            <?php elseif ($videoType === 'file'): ?>
                <video id="lessonVideo" controls playsinline preload="metadata">
                    <source src="<?= lesson_e($videoEmbed) ?>">
                    Your browser does not support video playback.
                </video>

            <?php else: ?>
                <div class="video-empty">
                    <i class="fa-solid fa-circle-play"></i>
                    <strong>Learning content</strong>
                    <span>
                        Video content for this lesson has not been added yet.
                        You can continue with the lesson notes below.
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <div class="video-controls">
            <div class="video-note">
                <i class="fa-solid fa-shield-halved"></i>
                Your learning progress is saved to your account.
            </div>

            <?php if ($hasAccess): ?>
                <button type="button"
                        id="completeButton"
                        class="complete-btn <?= $isCompleted ? 'completed' : '' ?>"
                        <?= $isCompleted ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-circle-check"></i>
                    <?= $isCompleted ? 'Lesson Completed' : 'Mark as Complete' ?>
                </button>
            <?php else: ?>
                <span class="complete-btn">
                    <i class="fa-solid fa-eye"></i> Preview Lesson
                </span>
            <?php endif; ?>
        </div>

        <div class="tabs">
            <button class="tab active" data-tab="overview">Lesson Content</button>
            <button class="tab" data-tab="resources">
                Resources (<?= count($resources) ?>)
            </button>
        </div>

        <section class="tab-panel active" id="overview">
            <div class="content-card">
                <h2>About This Lesson</h2>

                <div class="lesson-content">
                    <?php if (trim($lessonContent) !== ''): ?>
                        <?= nl2br(lesson_e($lessonContent)) ?>
                    <?php else: ?>
                        <span style="color:#91a0b2">
                            Learning notes for this lesson have not been published yet.
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="tab-panel" id="resources">
            <div class="content-card">
                <h2>Learning Resources</h2>

                <?php if (!$resources): ?>
                    <p style="font-size:12px;color:#8997a9">
                        No additional resources have been uploaded for this lesson.
                    </p>
                <?php else: ?>
                    <?php foreach ($resources as $resource): ?>
                        <div class="resource">
                            <div class="resource-icon">
                                <i class="fa-solid fa-file-arrow-down"></i>
                            </div>

                            <div class="resource-info">
                                <strong><?= lesson_e($resource['title']) ?></strong>
                                <small><?= lesson_e($resource['file_type'] ?: 'Learning material') ?></small>
                            </div>

                            <a class="resource-download"
                               href="<?= lesson_e(lesson_url((string)$resource['file_path'])) ?>"
                               target="_blank"
                               rel="noopener">
                                Open
                            </a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <div class="navigation">
            <?php if ($previousLesson): ?>
                <a class="nav-lesson"
                   href="<?= lesson_e(lesson_url('lesson.php?id=' . (int)$previousLesson['lesson_id'])) ?>">
                    <i class="fa-solid fa-arrow-left"></i>
                    Previous Lesson
                </a>
            <?php else: ?>
                <span class="nav-lesson disabled">
                    <i class="fa-solid fa-arrow-left"></i>
                    Previous Lesson
                </span>
            <?php endif; ?>

            <?php if ($nextLesson): ?>
                <a class="nav-lesson next"
                   href="<?= lesson_e(lesson_url('lesson.php?id=' . (int)$nextLesson['lesson_id'])) ?>">
                    Next Lesson
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            <?php else: ?>
                <a class="nav-lesson next"
                   href="<?= lesson_e(lesson_url('course.php?id=' . $courseId)) ?>">
                    Finish Course
                    <i class="fa-solid fa-flag-checkered"></i>
                </a>
            <?php endif; ?>
        </div>

    </main>

    <aside class="sidebar">

        <div class="sidebar-heading">
            <h2>Course Curriculum</h2>
            <span><?= $totalLessons ?> LESSONS</span>
        </div>

        <div class="course-name">
            <?= lesson_e($lesson['course_title']) ?>
        </div>

        <div class="progress-area">
            <div class="progress-top">
                <span>YOUR PROGRESS</span>
                <span id="progressPercent"><?= number_format($courseProgress, 0) ?>%</span>
            </div>

            <div class="progress-track">
                <div class="progress-fill"
                     id="progressFill"
                     style="width:<?= max(0, min(100, $courseProgress)) ?>%">
                </div>
            </div>

            <div class="progress-caption" id="progressCaption">
                <?= $completedLessons ?> of <?= $totalLessons ?> lessons completed
            </div>
        </div>

        <?php
        $groupedSections = [];

        foreach ($courseLessons as $item) {
            $sid = (int)$item['section_id'];

            if (!isset($groupedSections[$sid])) {
                $groupedSections[$sid] = [
                    'title' => $item['section_title'],
                    'lessons' => []
                ];
            }

            $groupedSections[$sid]['lessons'][] = $item;
        }

        $sectionCounter = 0;
        ?>

        <?php foreach ($groupedSections as $section): ?>
            <?php $sectionCounter++; ?>

            <div class="curriculum-section">
                <div class="curriculum-section-title">
                    <span>
                        <?= $sectionCounter ?>.
                        <?= lesson_e($section['title']) ?>
                    </span>
                    <span><?= count($section['lessons']) ?> lessons</span>
                </div>

                <?php foreach ($section['lessons'] as $item): ?>
                    <?php
                        $itemId = (int)$item['lesson_id'];
                        $itemDone = (int)$item['completed'] === 1;
                        $isCurrent = $itemId === $lessonId;
                    ?>

                    <a class="sidebar-lesson
                        <?= $isCurrent ? 'current' : '' ?>
                        <?= $itemDone ? 'done' : '' ?>"
                       href="<?= lesson_e(lesson_url('lesson.php?id=' . $itemId)) ?>">

                        <span class="sidebar-lesson-icon">
                            <?php if ($itemDone): ?>
                                <i class="fa-solid fa-check"></i>
                            <?php elseif ($isCurrent): ?>
                                <i class="fa-solid fa-play"></i>
                            <?php else: ?>
                                <i class="fa-regular fa-circle"></i>
                            <?php endif; ?>
                        </span>

                        <span class="sidebar-lesson-name">
                            <?= lesson_e($item['lesson_title']) ?>
                        </span>

                        <span class="sidebar-lesson-duration">
                            <?= (int)$item['duration_minutes'] ?>m
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

    </aside>
</div>

<div class="toast" id="toast"></div>

<script>
const lessonId = <?= (int)$lessonId ?>;
const csrfToken = <?= json_encode($csrfToken) ?>;
const hasAccess = <?= $hasAccess ? 'true' : 'false' ?>;

function showToast(message) {
    const toast = document.getElementById('toast');
    toast.textContent = message;
    toast.classList.add('show');

    setTimeout(() => toast.classList.remove('show'), 3000);
}

/* Tabs */
document.querySelectorAll('.tab').forEach(button => {
    button.addEventListener('click', function() {
        document.querySelectorAll('.tab').forEach(tab =>
            tab.classList.remove('active')
        );

        document.querySelectorAll('.tab-panel').forEach(panel =>
            panel.classList.remove('active')
        );

        this.classList.add('active');

        const panel = document.getElementById(
            this.dataset.tab
        );

        if (panel) panel.classList.add('active');
    });
});

/* Save video position */
const video = document.getElementById('lessonVideo');
let lastSavedPosition = 0;

async function sendProgress(action, extra = {}) {
    const data = new FormData();

    data.append('csrf_token', csrfToken);
    data.append('action', action);

    Object.keys(extra).forEach(key => {
        data.append(key, extra[key]);
    });

    const response = await fetch(
        window.location.href,
        {
            method: 'POST',
            body: data,
            credentials: 'same-origin'
        }
    );

    return await response.json();
}

if (video && hasAccess) {
    video.addEventListener('timeupdate', async function() {
        const position = Math.floor(video.currentTime);

        if (position >= 0 && position - lastSavedPosition >= 15) {
            lastSavedPosition = position;

            try {
                await sendProgress('save_position', {
                    position: position
                });
            } catch (error) {
                console.error('Progress save failed.');
            }
        }
    });

    const savedPosition = <?= (int)$lastPosition ?>;

    if (savedPosition > 0) {
        video.addEventListener('loadedmetadata', function() {
            if (savedPosition < video.duration) {
                video.currentTime = savedPosition;
            }
        }, { once: true });
    }
}

/* Mark lesson complete */
const completeButton = document.getElementById('completeButton');

if (completeButton) {
    completeButton.addEventListener('click', async function() {
        if (this.disabled) return;

        this.disabled = true;
        this.textContent = 'Saving progress...';

        try {
            const result = await sendProgress('complete_lesson');

            if (!result.success) {
                throw new Error(result.message || 'Unable to save progress.');
            }

            this.classList.add('completed');
            this.innerHTML = '<i class="fa-solid fa-circle-check"></i> Lesson Completed';

            document.getElementById('progressPercent').textContent =
                Math.round(result.percentage) + '%';

            document.getElementById('progressFill').style.width =
                result.percentage + '%';

            document.getElementById('progressCaption').textContent =
                result.completed + ' of ' + result.total + ' lessons completed';

            showToast(
                result.course_completed
                    ? 'Congratulations! You completed this course.'
                    : 'Your lesson progress has been saved.'
            );

        } catch (error) {
            this.disabled = false;
            this.innerHTML = '<i class="fa-solid fa-circle-check"></i> Mark as Complete';
            showToast(error.message || 'Something went wrong.');
        }
    });
}
</script>

</body>
</html>
