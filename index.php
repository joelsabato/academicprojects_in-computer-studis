
<?php
/**
 * JOEL ICT LEARNING PLATFORM
 * Premium International Public Homepage
 * File: learning/index.php
 */

require_once __DIR__ . '/bootstrap.php';

$baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '/learning';
$logo = $baseUrl . '/assets/images/e.jpg';

if (!function_exists('h')) {
    function h($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function homepageImage($image, $baseUrl): string {
    $image = trim((string)$image);

    if ($image === '') {
        return 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=900';
    }

    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }

    return rtrim($baseUrl, '/') . '/' . ltrim($image, '/');
}

$courses = [];
$courseCount = 0;
$databaseAvailable = isset($pdo) && $pdo instanceof PDO;

if ($databaseAvailable) {
    try {
        $courseCount = (int)$pdo->query(
            "SELECT COUNT(*) FROM courses WHERE status = 'published'"
        )->fetchColumn();

        $stmt = $pdo->query("
            SELECT
                c.id,
                c.title,
                c.short_description,
                c.price,
                c.thumbnail,
                c.created_at,
                cat.name AS category
            FROM courses c
            LEFT JOIN categories cat ON cat.id = c.category_id
            WHERE c.status = 'published'
            ORDER BY c.created_at DESC
            LIMIT 6
        ");

        $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('JOEL ICT homepage: ' . $e->getMessage());
        $courses = [];
        $courseCount = 0;
    }
}

$features = [
    [
        'icon' => 'fa-graduation-cap',
        'title' => 'Structured Education',
        'description' => 'Explore organised learning experiences that make it easier to understand subjects, develop knowledge and progress confidently.'
    ],
    [
        'icon' => 'fa-laptop-code',
        'title' => 'Practical ICT Skills',
        'description' => 'Discover technology-focused learning and develop digital capabilities that are relevant in an increasingly connected world.'
    ],
    [
        'icon' => 'fa-clock',
        'title' => 'Flexible Learning',
        'description' => 'Access your learning environment online and organise your learning around your personal schedule.'
    ],
    [
        'icon' => 'fa-chart-line',
        'title' => 'Continuous Growth',
        'description' => 'Build your abilities progressively, explore new ideas and take meaningful steps towards your educational goals.'
    ]
];

$learningAreas = [
    [
        'icon' => 'fa-code',
        'title' => 'Programming & Development',
        'description' => 'Explore programming concepts, software development and the technologies behind digital solutions.'
    ],
    [
        'icon' => 'fa-computer',
        'title' => 'Computer Applications',
        'description' => 'Improve your understanding of computer systems, digital tools and productivity applications.'
    ],
    [
        'icon' => 'fa-globe',
        'title' => 'Web Technologies',
        'description' => 'Discover the technologies used to create websites, online services and interactive digital experiences.'
    ],
    [
        'icon' => 'fa-chalkboard-user',
        'title' => 'Educational Technology',
        'description' => 'Explore how technology can support teaching, learning, communication and educational development.'
    ]
];

$galleryImages = [
    [
        'image' => 'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?w=900',
        'title' => 'Collaborative Learning',
        'subtitle' => 'Ideas become stronger together'
    ],
    [
        'image' => 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=900',
        'title' => 'Digital Innovation',
        'subtitle' => 'Explore the possibilities of technology'
    ],
    [
        'image' => 'https://images.unsplash.com/photo-1531482615713-2afd69097998?w=900',
        'title' => 'Practical Knowledge',
        'subtitle' => 'Transform understanding into ability'
    ]
];

$faqs = [
    [
        'question' => 'What is JOEL ICT Learning Platform?',
        'answer' => 'JOEL ICT Learning is a digital learning environment designed to provide access to organised courses, educational resources and technology-focused learning opportunities.'
    ],
    [
        'question' => 'How can I start learning?',
        'answer' => 'Create an account, sign in to the platform, explore the available course catalogue and select a course that matches your learning interests.'
    ],
    [
        'question' => 'Can I access the platform using my phone?',
        'answer' => 'Yes. The public website is designed to work on desktop computers, tablets and mobile phones with a responsive interface.'
    ],
    [
        'question' => 'Are all courses free?',
        'answer' => 'Course prices are displayed in the course catalogue. Some courses may be free while others may have a listed price.'
    ],
    [
        'question' => 'Do I need an account?',
        'answer' => 'You can explore the public homepage and course catalogue without an account. Registration is required to access account-based learning features.'
    ]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>JOEL ICT Learning | Digital Education & Professional Skills</title>

    <meta name="description" content="Discover digital education, practical ICT skills and online learning opportunities with JOEL ICT Learning Platform. Learn, develop and grow.">
    <meta name="theme-color" content="#07152b">

    <meta property="og:title" content="JOEL ICT Learning Platform">
    <meta property="og:description" content="Discover knowledge. Develop skills. Build your future.">
    <meta property="og:type" content="website">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
    :root {
        --navy: #07152b;
        --navy2: #0b2141;
        --blue: #286cff;
        --blue2: #4b91ff;
        --cyan: #42dcf5;
        --purple: #9872ff;
        --gold: #f5bd61;
        --ink: #15243b;
        --muted: #718096;
        --light: #f5f8fd;
        --border: #e8edf5;
        --heading: 'Manrope', sans-serif;
        --body: 'DM Sans', sans-serif;
        --shadow: 0 20px 60px rgba(12,36,72,.09);
    }

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    html {
        scroll-behavior: smooth;
        scroll-padding-top: 100px;
    }

    body {
        font-family: var(--body);
        color: var(--ink);
        background: #fff;
        overflow-x: hidden;
        -webkit-font-smoothing: antialiased;
    }

    a {
        text-decoration: none;
    }

    button {
        font: inherit;
    }

    img {
        max-width: 100%;
    }

    .container {
        max-width: 1210px;
    }

    .section {
        padding: 105px 0;
    }

    .section-kicker {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 17px;
        color: var(--blue);
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 2.2px;
        text-transform: uppercase;
    }

    .section-kicker::before {
        content: "";
        width: 26px;
        height: 2px;
        background: currentColor;
    }

    .section-heading {
        max-width: 720px;
        margin: 0 auto 55px;
        text-align: center;
    }

    .section-heading .section-kicker {
        justify-content: center;
    }

    .section-heading h2 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: clamp(31px,4vw,46px);
        font-weight: 800;
        letter-spacing: -2px;
        line-height: 1.2;
        margin-bottom: 17px;
    }

    .section-heading p {
        color: var(--muted);
        font-size: 13px;
        line-height: 2;
        margin: 0;
    }

    /* ANNOUNCEMENT */

    .announcement {
        overflow: hidden;
        background: #030e20;
        color: #c4d3e8;
        padding: 10px 0;
        font-size: 10px;
    }

    .announcement-track {
        display: flex;
        width: max-content;
        animation: announcementMove 42s linear infinite;
    }

    .announcement-track span {
        padding: 0 35px;
        white-space: nowrap;
    }

    .announcement-track i {
        color: var(--cyan);
        margin-right: 8px;
    }

    @keyframes announcementMove {
        from { transform: translateX(0); }
        to { transform: translateX(-50%); }
    }

    /* NAVIGATION */

    .main-nav {
        position: sticky;
        top: 0;
        z-index: 1000;
        background: rgba(255,255,255,.94);
        backdrop-filter: blur(18px);
        border-bottom: 1px solid rgba(228,235,245,.8);
        transition: box-shadow .3s;
    }

    .main-nav.scrolled {
        box-shadow: 0 10px 35px rgba(7,21,43,.09);
    }

    .nav-inner {
        min-height: 82px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
    }

    .brand {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-shrink: 0;
    }

    .brand-logo {
        width: 48px;
        height: 48px;
        border-radius: 13px;
        border: 1px solid var(--border);
        object-fit: cover;
        background: white;
    }

    .brand-name {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 18px;
        font-weight: 800;
        letter-spacing: -.6px;
    }

    .brand-name span {
        color: var(--blue);
    }

    .brand-subtitle {
        display: block;
        margin-top: 4px;
        color: #8794a8;
        font-size: 8px;
        font-weight: 800;
        letter-spacing: 1.8px;
    }

    .nav-links {
        display: flex;
        align-items: center;
        gap: 28px;
    }

    .nav-links a {
        position: relative;
        color: #53637b;
        font-size: 11px;
        font-weight: 800;
        transition: color .25s;
    }

    .nav-links a::after {
        position: absolute;
        content: "";
        left: 0;
        bottom: -9px;
        height: 2px;
        width: 0;
        background: var(--blue);
        transition: width .3s;
    }

    .nav-links a:hover {
        color: var(--blue);
    }

    .nav-links a:hover::after {
        width: 100%;
    }

    .nav-actions {
        display: flex;
        align-items: center;
        gap: 19px;
    }

    .login-link {
        color: var(--navy);
        font-size: 11px;
        font-weight: 800;
    }

    .login-link:hover {
        color: var(--blue);
    }

    .primary-btn {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        min-height: 49px;
        padding: 14px 23px;
        border: 1px solid transparent;
        border-radius: 10px;
        background: linear-gradient(110deg,#2161f5,#438bff,#42c9ed);
        background-size: 200% 100%;
        color: white;
        font-size: 11px;
        font-weight: 800;
        box-shadow: 0 10px 25px rgba(40,108,255,.22);
        transition: transform .3s, box-shadow .3s, background-position .5s;
    }

    .primary-btn:hover {
        color: white;
        transform: translateY(-3px);
        background-position: 100% 0;
        box-shadow: 0 16px 34px rgba(40,108,255,.32);
    }

    .primary-btn:focus-visible,
    .outline-btn:focus-visible,
    button:focus-visible,
    a:focus-visible {
        outline: 3px solid rgba(66,220,245,.8);
        outline-offset: 4px;
    }

    .outline-btn {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        gap: 10px;
        min-height: 49px;
        padding: 13px 22px;
        border: 1px solid rgba(255,255,255,.25);
        border-radius: 10px;
        color: white;
        background: rgba(255,255,255,.06);
        font-size: 11px;
        font-weight: 800;
        transition: .3s;
    }

    .outline-btn:hover {
        color: white;
        border-color: rgba(255,255,255,.55);
        background: rgba(255,255,255,.13);
        transform: translateY(-3px);
    }

    .mobile-toggle {
        display: none;
        width: 43px;
        height: 43px;
        border: 0;
        border-radius: 11px;
        background: #edf3ff;
        color: var(--navy);
        font-size: 17px;
    }

    /* HERO */

    .hero {
        position: relative;
        overflow: hidden;
        min-height: 670px;
        padding: 100px 0 95px;
        color: white;
        background:
            radial-gradient(ellipse at 85% 20%,rgba(40,108,255,.3),transparent 33%),
            radial-gradient(ellipse at 5% 90%,rgba(66,220,245,.13),transparent 35%),
            linear-gradient(125deg,#061329,#0a2142 55%,#102e58);
    }

    .hero::before {
        position: absolute;
        content: "";
        width: 600px;
        height: 600px;
        top: -280px;
        right: -180px;
        border: 1px solid rgba(255,255,255,.08);
        border-radius: 50%;
        animation: orbit 35s linear infinite;
    }

    .hero::after {
        position: absolute;
        content: "";
        width: 420px;
        height: 420px;
        top: -180px;
        right: -90px;
        border: 1px solid rgba(66,220,245,.15);
        border-radius: 50%;
        animation: orbit 25s linear infinite reverse;
    }

    @keyframes orbit {
        to { transform: rotate(360deg); }
    }

    .hero-grid {
        position: absolute;
        inset: 0;
        opacity: .12;
        pointer-events: none;
        background-image:
            linear-gradient(rgba(255,255,255,.1) 1px,transparent 1px),
            linear-gradient(90deg,rgba(255,255,255,.1) 1px,transparent 1px);
        background-size: 65px 65px;
        mask-image: linear-gradient(to right,transparent,black);
    }

    .hero-content {
        position: relative;
        z-index: 2;
    }

    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 10px 15px;
        margin-bottom: 26px;
        border: 1px solid rgba(66,220,245,.27);
        border-radius: 40px;
        background: rgba(66,220,245,.08);
        color: #c2f3fa;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 1.5px;
    }

    .hero-badge .dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #43e5ae;
        box-shadow: 0 0 0 5px rgba(67,229,174,.12);
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        50% { box-shadow: 0 0 0 10px rgba(67,229,174,0); }
    }

    .hero h1 {
        max-width: 700px;
        color: white;
        font-family: var(--heading);
        font-size: clamp(44px,5.6vw,72px);
        font-weight: 800;
        letter-spacing: -4px;
        line-height: 1.1;
        margin-bottom: 24px;
    }

    .gradient-text {
        display: inline-block;
        background: linear-gradient(
            100deg,
            #65a8ff,
            #42e0ee,
            #a18aff,
            #65a8ff
        );
        background-size: 300% 300%;
        background-clip: text;
        -webkit-background-clip: text;
        color: transparent;
        animation: gradientFlow 6s ease infinite;
        filter: drop-shadow(0 0 20px rgba(66,220,245,.13));
    }

    @keyframes gradientFlow {
        0% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }

    .hero-description {
        max-width: 550px;
        color: #bdcce0;
        font-size: 13px;
        line-height: 2.05;
        margin-bottom: 30px;
    }

    .hero-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 13px;
    }

    .hero-trust {
        display: flex;
        align-items: center;
        gap: 13px;
        margin-top: 37px;
        color: #9fb2ca;
        font-size: 10px;
    }

    .trust-icons {
        display: flex;
    }

    .trust-icons span {
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        margin-right: -7px;
        border: 2px solid #0a2142;
        border-radius: 50%;
        background: #2469e9;
        color: white;
        font-size: 11px;
    }

    .hero-visual {
        position: relative;
        z-index: 2;
        min-height: 480px;
        display: flex;
        justify-content: center;
        align-items: center;
    }

    .hero-image-frame {
        position: relative;
        width: 88%;
        height: 415px;
        padding: 9px;
        border: 1px solid rgba(255,255,255,.2);
        border-radius: 25px;
        background: rgba(255,255,255,.08);
        box-shadow: 0 30px 90px rgba(0,0,0,.3);
        animation: heroFloat 7s ease-in-out infinite;
    }

    .hero-image-frame::before {
        position: absolute;
        content: "";
        inset: -13px;
        border: 1px solid rgba(66,220,245,.2);
        border-radius: 32px;
        pointer-events: none;
    }

    .hero-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 18px;
    }

    @keyframes heroFloat {
        0%,100% { transform: translateY(0); }
        50% { transform: translateY(-13px); }
    }

    .hero-image-overlay {
        position: absolute;
        inset: 9px;
        border-radius: 18px;
        background: linear-gradient(0deg,rgba(4,16,36,.8),transparent 65%);
    }

    .image-caption {
        position: absolute;
        z-index: 2;
        left: 29px;
        bottom: 27px;
        color: white;
    }

    .image-caption span {
        display: block;
        margin-bottom: 7px;
        color: #83dff2;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 2px;
    }

    .image-caption strong {
        font-family: var(--heading);
        font-size: 19px;
        font-weight: 800;
    }

    .floating-card {
        position: absolute;
        z-index: 4;
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 17px;
        border: 1px solid rgba(255,255,255,.7);
        border-radius: 14px;
        background: rgba(255,255,255,.97);
        box-shadow: 0 18px 50px rgba(0,0,0,.2);
        animation: floatingCard 5s ease-in-out infinite;
    }

    .floating-card.top {
        top: 35px;
        left: -10px;
    }

    .floating-card.bottom {
        right: -15px;
        bottom: 35px;
        animation-delay: 1.5s;
    }

    @keyframes floatingCard {
        0%,100% { transform: translateY(0); }
        50% { transform: translateY(-11px); }
    }

    .floating-icon {
        width: 43px;
        height: 43px;
        display: grid;
        place-items: center;
        border-radius: 12px;
        background: #edf4ff;
        color: var(--blue);
        font-size: 17px;
    }

    .floating-card strong {
        display: block;
        color: var(--navy);
        font-family: var(--heading);
        font-size: 11px;
        font-weight: 800;
    }

    .floating-card small {
        display: block;
        margin-top: 4px;
        color: #8492a7;
        font-size: 9px;
    }

    /* TRUST / STATS */

    .stats-section {
        padding: 34px 0;
        background: white;
        border-bottom: 1px solid var(--border);
    }

    .stat-item {
        position: relative;
        padding: 13px;
        text-align: center;
    }

    .stat-item:not(:last-child)::after {
        position: absolute;
        content: "";
        top: 20%;
        right: 0;
        height: 60%;
        width: 1px;
        background: var(--border);
    }

    .stat-number {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 31px;
        font-weight: 800;
        letter-spacing: -1px;
    }

    .stat-label {
        margin-top: 5px;
        color: #8996a9;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 1px;
        text-transform: uppercase;
    }

    /* FEATURES */

    .features-section {
        background: white;
    }

    .feature-card {
        position: relative;
        height: 100%;
        overflow: hidden;
        padding: 30px 25px;
        border: 1px solid var(--border);
        border-radius: 17px;
        background: white;
        transition: .4s;
    }

    .feature-card::after {
        position: absolute;
        content: "";
        width: 110px;
        height: 110px;
        right: -60px;
        bottom: -60px;
        border-radius: 50%;
        background: rgba(40,108,255,.04);
        transition: transform .5s;
    }

    .feature-card:hover {
        transform: translateY(-9px);
        border-color: #bad0ff;
        box-shadow: var(--shadow);
    }

    .feature-card:hover::after {
        transform: scale(2.8);
    }

    .feature-icon {
        width: 55px;
        height: 55px;
        display: grid;
        place-items: center;
        margin-bottom: 27px;
        border-radius: 15px;
        background: linear-gradient(145deg,#edf4ff,#e2edff);
        color: var(--blue);
        font-size: 21px;
        transition: .35s;
    }

    .feature-card:hover .feature-icon {
        color: white;
        background: linear-gradient(145deg,var(--blue),#5b9aff);
        transform: rotate(-7deg);
    }

    .feature-card h3 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 15px;
        font-weight: 800;
        margin-bottom: 12px;
    }

    .feature-card p {
        color: var(--muted);
        font-size: 11px;
        line-height: 1.9;
        margin: 0;
    }

    /* LEARNING AREAS */

    .areas-section {
        position: relative;
        overflow: hidden;
        background: #f5f8fd;
    }

    .area-card {
        display: flex;
        gap: 19px;
        height: 100%;
        padding: 25px;
        border: 1px solid #e8edf5;
        border-radius: 16px;
        background: white;
        transition: transform .35s, box-shadow .35s;
    }

    .area-card:hover {
        transform: translateY(-7px);
        box-shadow: var(--shadow);
    }

    .area-icon {
        flex-shrink: 0;
        width: 50px;
        height: 50px;
        display: grid;
        place-items: center;
        border-radius: 14px;
        background: #edf4ff;
        color: var(--blue);
        font-size: 19px;
    }

    .area-card h3 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 14px;
        font-weight: 800;
        margin: 3px 0 9px;
    }

    .area-card p {
        color: var(--muted);
        font-size: 11px;
        line-height: 1.8;
        margin: 0;
    }

    /* COURSES */

    .courses-section {
        position: relative;
        overflow: hidden;
        background: white;
    }

    .course-card {
        height: 100%;
        overflow: hidden;
        border: 1px solid #e9eef6;
        border-radius: 17px;
        background: white;
        transition: transform .4s, box-shadow .4s;
    }

    .course-card:hover {
        transform: translateY(-9px);
        box-shadow: 0 24px 55px rgba(12,36,72,.12);
    }

    .course-image-wrap {
        position: relative;
        height: 210px;
        overflow: hidden;
        background: #eaf0f9;
    }

    .course-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform .7s;
    }

    .course-card:hover .course-image {
        transform: scale(1.08);
    }

    .course-category {
        position: absolute;
        z-index: 2;
        top: 15px;
        left: 15px;
        padding: 8px 12px;
        border: 1px solid rgba(255,255,255,.7);
        border-radius: 30px;
        background: rgba(255,255,255,.96);
        color: var(--blue);
        font-size: 9px;
        font-weight: 800;
    }

    .course-body {
        padding: 22px;
    }

    .course-body h3 {
        min-height: 48px;
        color: var(--navy);
        font-family: var(--heading);
        font-size: 15px;
        font-weight: 800;
        line-height: 1.5;
        margin-bottom: 10px;
    }

    .course-body p {
        min-height: 44px;
        color: #8190a5;
        font-size: 11px;
        line-height: 1.8;
        margin-bottom: 18px;
    }

    .course-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-top: 16px;
        border-top: 1px solid #edf1f6;
    }

    .course-price {
        color: var(--blue);
        font-family: var(--heading);
        font-size: 13px;
        font-weight: 800;
    }

    .course-link {
        color: var(--navy);
        font-size: 10px;
        font-weight: 800;
        transition: color .25s;
    }

    .course-link:hover {
        color: var(--blue);
    }

    .empty-courses {
        padding: 55px 20px;
        border: 1px dashed #cbd8e9;
        border-radius: 17px;
        background: #f9fbff;
        text-align: center;
    }

    .empty-icon {
        width: 68px;
        height: 68px;
        display: grid;
        place-items: center;
        margin: 0 auto 18px;
        border-radius: 20px;
        background: #edf4ff;
        color: var(--blue);
        font-size: 26px;
    }

    .empty-courses h3 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 19px;
        font-weight: 800;
    }

    .empty-courses p {
        color: var(--muted);
        font-size: 12px;
    }

    /* ABOUT */

    .experience-section {
        overflow: hidden;
        background: #f5f8fd;
    }

    .experience-visual {
        position: relative;
        min-height: 440px;
        padding: 15px;
    }

    .experience-image {
        width: 100%;
        height: 410px;
        object-fit: cover;
        border-radius: 20px;
        box-shadow: var(--shadow);
    }

    .experience-accent {
        position: absolute;
        z-index: 0;
        left: -5px;
        bottom: 0;
        width: 130px;
        height: 130px;
        border: 14px solid #dce9ff;
        border-radius: 22px;
    }

    .experience-content {
        padding-left: 35px;
    }

    .experience-content h2 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: clamp(30px,3.5vw,42px);
        font-weight: 800;
        letter-spacing: -2px;
        line-height: 1.2;
        margin-bottom: 20px;
    }

    .experience-content > p {
        color: var(--muted);
        font-size: 12px;
        line-height: 1.9;
        margin-bottom: 28px;
    }

    .experience-point {
        display: flex;
        gap: 15px;
        margin-bottom: 22px;
    }

    .experience-point-icon {
        flex-shrink: 0;
        width: 40px;
        height: 40px;
        display: grid;
        place-items: center;
        border-radius: 12px;
        background: #e7f0ff;
        color: var(--blue);
    }

    .experience-point h4 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 12px;
        font-weight: 800;
        margin-bottom: 5px;
    }

    .experience-point p {
        color: var(--muted);
        font-size: 10px;
        line-height: 1.7;
        margin: 0;
    }

    /* PROCESS */

    .process-section {
        background: white;
    }

    .process-card {
        position: relative;
        height: 100%;
        padding: 30px 23px;
        border: 1px solid var(--border);
        border-radius: 16px;
        background: white;
        text-align: center;
        transition: .35s;
    }

    .process-card:hover {
        transform: translateY(-7px);
        box-shadow: var(--shadow);
    }

    .process-number {
        width: 58px;
        height: 58px;
        display: grid;
        place-items: center;
        margin: 0 auto 20px;
        border-radius: 17px;
        background: linear-gradient(135deg,#eaf2ff,#dce9ff);
        color: var(--blue);
        font-family: var(--heading);
        font-size: 20px;
        font-weight: 800;
    }

    .process-card h3 {
        color: var(--navy);
        font-family: var(--heading);
        font-size: 14px;
        font-weight: 800;
        margin-bottom: 10px;
    }

    .process-card p {
        color: var(--muted);
        font-size: 11px;
        line-height: 1.8;
        margin: 0;
    }

    /* GALLERY */

    .gallery-section {
        background: #f5f8fd;
    }

    .gallery-card {
        position: relative;
        height: 290px;
        overflow: hidden;
        border-radius: 17px;
        background: #dce7f5;
    }

    .gallery-card img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform .7s;
    }

    .gallery-card:hover img {
        transform: scale(1.1);
    }

    .gallery-card::after {
        position: absolute;
        content: "";
        inset: 0;
        background: linear-gradient(0deg,rgba(5,19,41,.85),transparent 75%);
    }

    .gallery-caption {
        position: absolute;
        z-index: 2;
        left: 23px;
        right: 20px;
        bottom: 22px;
        color: white;
    }

    .gallery-caption small {
        display: block;
        color: #80dff0;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 1.5px;
        margin-bottom: 7px;
        text-transform: uppercase;
    }

    .gallery-caption h3 {
        font-family: var(--heading);
        font-size: 17px;
        font-weight: 800;
        margin: 0;
    }

    /* FAQ */

    .faq-section {
        background: white;
    }

    .faq-list {
        max-width: 850px;
        margin: auto;
    }

    .faq-item {
        margin-bottom: 13px;
        overflow: hidden;
        border: 1px solid var(--border);
        border-radius: 13px;
        background: white;
        transition: box-shadow .3s;
    }

    .faq-item[open] {
        box-shadow: 0 12px 30px rgba(12,36,72,.07);
        border-color: #cbdcff;
    }

    .faq-item summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
        padding: 20px 23px;
        color: var(--navy);
        font-family: var(--heading);
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        list-style: none;
    }

    .faq-item summary::-webkit-details-marker {
        display: none;
    }

    .faq-item summary::after {
        content: "+";
        flex-shrink: 0;
        width: 27px;
        height: 27px;
        display: grid;
        place-items: center;
        border-radius: 8px;
        background: #edf4ff;
        color: var(--blue);
        font-size: 18px;
        transition: .3s;
    }

    .faq-item[open] summary::after {
        content: "−";
        transform: rotate(180deg);
    }

    .faq-answer {
        padding: 0 23px 20px;
        color: var(--muted);
        font-size: 11px;
        line-height: 1.9;
    }

    /* CTA */

    .cta-section {
        position: relative;
        overflow: hidden;
        padding: 90px 0;
        background:
            radial-gradient(circle at 90% 0%,rgba(66,220,245,.19),transparent 30%),
            linear-gradient(120deg,#07152b,#103768);
    }

    .cta-section::before,
    .cta-section::after {
        position: absolute;
        content: "";
        border: 1px solid rgba(255,255,255,.09);
        border-radius: 50%;
    }

    .cta-section::before {
        width: 430px;
        height: 430px;
        top: -250px;
        right: 5%;
    }

    .cta-section::after {
        width: 300px;
        height: 300px;
        bottom: -200px;
        right: 15%;
    }

    .cta-content {
        position: relative;
        z-index: 2;
    }

    .cta-content .section-kicker {
        color: var(--cyan);
    }

    .cta-content h2 {
        max-width: 690px;
        color: white;
        font-family: var(--heading);
        font-size: clamp(31px,4.2vw,47px);
        font-weight: 800;
        letter-spacing: -2px;
        line-height: 1.2;
        margin-bottom: 18px;
    }

    .cta-content p {
        max-width: 650px;
        color: #b9cbe2;
        font-size: 12px;
        line-height: 1.9;
    }

    .cta-action {
        position: relative;
        z-index: 2;
    }

    /* FOOTER */

    .footer {
        padding: 75px 0 25px;
        background: #041024;
        color: #a8b9ce;
    }

    .footer-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 20px;
    }

    .footer-brand img {
        width: 45px;
        height: 45px;
        object-fit: cover;
        border-radius: 11px;
    }

    .footer-brand strong {
        display: block;
        color: white;
        font-family: var(--heading);
        font-size: 15px;
        font-weight: 800;
    }

    .footer-brand small {
        display: block;
        color: #8297b3;
        font-size: 9px;
        letter-spacing: 1.3px;
        margin-top: 3px;
    }

    .footer-description {
        max-width: 330px;
        color: #8fa3bd;
        font-size: 11px;
        line-height: 1.9;
    }

    .footer h4 {
        color: white;
        font-family: var(--heading);
        font-size: 12px;
        font-weight: 800;
        margin-bottom: 22px;
    }

    .footer-links {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .footer-links li {
        margin-bottom: 14px;
    }

    .footer-links a {
        color: #91a5bf;
        font-size: 10px;
        transition: color .25s;
    }

    .footer-links a:hover {
        color: var(--cyan);
    }

    .footer-bottom {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 50px;
        padding-top: 22px;
        border-top: 1px solid rgba(255,255,255,.09);
        color: #7188a5;
        font-size: 9px;
    }

    /* BACK TO TOP */

    .back-top {
        position: fixed;
        right: 23px;
        bottom: 23px;
        z-index: 900;
        width: 49px;
        height: 49px;
        display: grid;
        place-items: center;
        border: 0;
        border-radius: 13px;
        background: var(--blue);
        color: white;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1px;
        box-shadow: 0 10px 25px rgba(40,108,255,.3);
        opacity: 0;
        visibility: hidden;
        transform: translateY(10px);
        transition: .3s;
    }

    .back-top.show {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }

    .back-top:hover {
        background: var(--navy);
    }

    /* REVEAL */

    .reveal,
    .reveal-left,
    .reveal-right {
        opacity: 0;
        transition: opacity .8s ease, transform .8s cubic-bezier(.2,.7,.2,1);
    }

    .reveal {
        transform: translateY(30px);
    }

    .reveal-left {
        transform: translateX(-35px);
    }

    .reveal-right {
        transform: translateX(35px);
    }

    .reveal.active,
    .reveal-left.active,
    .reveal-right.active {
        opacity: 1;
        transform: translate(0,0);
    }

    .delay-1 { transition-delay: .12s; }
    .delay-2 { transition-delay: .22s; }
    .delay-3 { transition-delay: .32s; }

    /* RESPONSIVE */

    @media(max-width:991px) {
        .nav-links {
            position: fixed;
            top: 82px;
            left: 0;
            right: 0;
            display: none;
            align-items: stretch;
            gap: 0;
            padding: 12px 25px 24px;
            background: white;
            border-bottom: 1px solid var(--border);
            box-shadow: 0 20px 35px rgba(7,21,43,.1);
        }

        .nav-links.open {
            display: flex;
            flex-direction: column;
        }

        .nav-links a {
            padding: 14px 4px;
            border-bottom: 1px solid #f0f3f8;
        }

        .nav-links a::after {
            display: none;
        }

        .mobile-toggle {
            display: grid;
            place-items: center;
        }

        .hero {
            padding: 75px 0 80px;
        }

        .hero-visual {
            margin-top: 35px;
        }

        .experience-content {
            padding: 35px 0 0;
        }

        .cta-action {
            margin-top: 25px;
        }
    }

    @media(max-width:575px) {
        .announcement {
            font-size: 9px;
        }

        .nav-inner {
            min-height: 72px;
        }

        .brand-logo {
            width: 40px;
            height: 40px;
        }

        .brand-name {
            font-size: 15px;
        }

        .brand-subtitle {
            font-size: 7px;
        }

        .nav-actions {
            gap: 9px;
        }

        .nav-actions .primary-btn {
            min-height: 40px;
            padding: 10px 12px;
            font-size: 9px;
        }

        .nav-links {
            top: 72px;
        }

        .hero {
            padding: 65px 0 55px;
        }

        .hero h1 {
            font-size: 42px;
            letter-spacing: -2.6px;
        }

        .hero-description {
            font-size: 11px;
        }

        .hero-visual {
            min-height: 350px;
        }

        .hero-image-frame {
            width: 88%;
            height: 310px;
        }

        .floating-card {
            padding: 10px;
            gap: 8px;
        }

        .floating-card.top {
            top: 10px;
            left: -5px;
        }

        .floating-card.bottom {
            right: -5px;
            bottom: 12px;
        }

        .floating-icon {
            width: 33px;
            height: 33px;
            font-size: 13px;
        }

        .floating-card strong {
            font-size: 9px;
        }

        .floating-card small {
            font-size: 7px;
        }

        .section {
            padding: 72px 0;
        }

        .section-heading {
            margin-bottom: 38px;
        }

        .section-heading h2 {
            font-size: 30px;
            letter-spacing: -1.5px;
        }

        .stat-item {
            padding: 15px 5px;
        }

        .stat-item:nth-child(2)::after {
            display: none;
        }

        .stat-number {
            font-size: 25px;
        }

        .stat-label {
            font-size: 8px;
        }

        .experience-image {
            height: 300px;
        }

        .experience-visual {
            min-height: 330px;
        }

        .gallery-card {
            height: 250px;
        }

        .footer {
            padding-top: 55px;
        }

        .footer-bottom {
            flex-direction: column;
        }
    }

    @media(prefers-reduced-motion:reduce) {
        *,
        *::before,
        *::after {
            animation-duration: .01ms !important;
            animation-iteration-count: 1 !important;
            scroll-behavior: auto !important;
            transition-duration: .01ms !important;
        }

        .reveal,
        .reveal-left,
        .reveal-right {
            opacity: 1;
            transform: none;
        }
    }
    </style>
</head>

<body>

<!-- ANNOUNCEMENT -->
<div class="announcement">
    <div class="announcement-track" aria-hidden="true">
        <?php for ($i = 0; $i < 2; $i++): ?>
            <span><i class="fa-solid fa-circle-check"></i> Welcome to JOEL ICT Learning Platform</span>
            <span><i class="fa-solid fa-graduation-cap"></i> Learn New Skills. Build Your Future.</span>
            <span><i class="fa-solid fa-laptop-code"></i> Explore Digital Learning Opportunities</span>
            <span><i class="fa-solid fa-lightbulb"></i> Knowledge. Technology. Growth.</span>
        <?php endfor; ?>
    </div>
</div>

<!-- NAVIGATION -->
<header class="main-nav" id="mainNav">
    <div class="container">
        <div class="nav-inner">

            <a href="<?= h($baseUrl) ?>/" class="brand" aria-label="JOEL ICT Learning homepage">
                <img src="<?= h($logo) ?>" class="brand-logo" alt="JOEL ICT logo">
                <div>
                    <div class="brand-name">JOEL <span>ICT</span></div>
                    <span class="brand-subtitle">LEARNING PLATFORM</span>
                </div>
            </a>

            <nav class="nav-links" id="navLinks" aria-label="Main navigation">
                <a href="<?= h($baseUrl) ?>/">Home</a>
                <a href="<?= h($baseUrl) ?>/courses.php">Courses</a>
                <a href="#features">Features</a>
                <a href="#areas">Learning Areas</a>
                <a href="#about">About</a>
                <a href="#faq">FAQ</a>
            </nav>

            <div class="nav-actions">
                <a href="<?= h($baseUrl) ?>/login.php" class="login-link">Sign In</a>

                <a href="<?= h($baseUrl) ?>/register.php" class="primary-btn">
                    Get Started
                </a>

                <button class="mobile-toggle" id="mobileToggle"
                        aria-label="Open navigation menu"
                        aria-expanded="false"
                        aria-controls="navLinks">
                    <i class="fa-solid fa-bars"></i>
                </button>
            </div>

        </div>
    </div>
</header>

<!-- HERO -->
<section class="hero">
    <div class="hero-grid"></div>

    <div class="container position-relative">
        <div class="row align-items-center">

            <div class="col-lg-6 hero-content reveal-left">

                <div class="hero-badge">
                    <span class="dot"></span>
                    KNOWLEDGE FOR A DIGITAL WORLD
                </div>

                <h1>
                    Discover Knowledge.<br>
                    Develop Skills.<br>
                    <span class="gradient-text">Create Your Future.</span>
                </h1>

                <p class="hero-description">
                    Welcome to JOEL ICT Learning Platform, a digital
                    learning environment designed to connect education
                    with technology. Explore learning opportunities,
                    strengthen your knowledge and develop practical
                    digital skills for a changing world.
                </p>

                <div class="hero-buttons">
                    <a href="<?= h($baseUrl) ?>/courses.php" class="primary-btn">
                        Explore Courses
                    </a>

                    <a href="#about" class="outline-btn">
                        <i class="fa-regular fa-circle-play"></i>
                        Discover the Platform
                    </a>
                </div>

                <div class="hero-trust">
                    <div class="trust-icons">
                        <span><i class="fa-solid fa-book-open"></i></span>
                        <span><i class="fa-solid fa-laptop"></i></span>
                        <span><i class="fa-solid fa-graduation-cap"></i></span>
                    </div>
                    <span>Education, technology and continuous development.</span>
                </div>

            </div>

            <div class="col-lg-6 reveal-right">
                <div class="hero-visual">

                    <div class="hero-image-frame">
                        <img
                            src="https://images.unsplash.com/photo-1521737711867-e3b97375f902?w=1200"
                            class="hero-image"
                            alt="People collaborating in a modern learning environment"
                            fetchpriority="high">

                        <div class="hero-image-overlay"></div>

                        <div class="image-caption">
                            <span>THE FUTURE OF LEARNING</span>
                            <strong>Discover. Learn. Achieve.</strong>
                        </div>
                    </div>

                    <div class="floating-card top">
                        <div class="floating-icon">
                            <i class="fa-solid fa-book-open"></i>
                        </div>
                        <div>
                            <strong>Quality Education</strong>
                            <small>Knowledge that matters</small>
                        </div>
                    </div>

                    <div class="floating-card bottom">
                        <div class="floating-icon">
                            <i class="fa-solid fa-laptop-code"></i>
                        </div>
                        <div>
                            <strong>Digital Skills</strong>
                            <small>Learn and improve</small>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>
</section>

<!-- STATISTICS -->
<section class="stats-section">
    <div class="container">
        <div class="row">

            <div class="col-6 col-lg-3 stat-item reveal">
                <div class="stat-number">
                    <span class="counter" data-count="<?= $courseCount ?>">0</span>
                </div>
                <div class="stat-label">Published Courses</div>
            </div>

            <div class="col-6 col-lg-3 stat-item reveal delay-1">
                <div class="stat-number">24/7</div>
                <div class="stat-label">Online Access</div>
            </div>

            <div class="col-6 col-lg-3 stat-item reveal delay-2">
                <div class="stat-number">01</div>
                <div class="stat-label">Learning Environment</div>
            </div>

            <div class="col-6 col-lg-3 stat-item reveal delay-3">
                <div class="stat-number"><i class="fa-solid fa-infinity"></i></div>
                <div class="stat-label">Opportunities to Grow</div>
            </div>

        </div>
    </div>
</section>

<!-- FEATURES -->
<section class="section features-section" id="features">
    <div class="container">

        <div class="section-heading reveal">
            <span class="section-kicker">Why JOEL ICT</span>
            <h2>A Better Environment for Learning and Growth</h2>
            <p>
                Discover an organised digital environment that brings
                learning opportunities, technology and personal
                development together.
            </p>
        </div>

        <div class="row g-4">

            <?php foreach ($features as $index => $feature): ?>
                <div class="col-md-6 col-lg-3 reveal delay-<?= ($index % 3) + 1 ?>">
                    <article class="feature-card">

                        <div class="feature-icon">
                            <i class="fa-solid <?= h($feature['icon']) ?>"></i>
                        </div>

                        <h3><?= h($feature['title']) ?></h3>
                        <p><?= h($feature['description']) ?></p>

                    </article>
                </div>
            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- LEARNING AREAS -->
<section class="section areas-section" id="areas">
    <div class="container">

        <div class="section-heading reveal">
            <span class="section-kicker">Explore Knowledge</span>
            <h2>Learning Areas for a Technology-Driven World</h2>
            <p>
                Explore important areas of digital knowledge and
                discover subjects that can support your academic,
                professional and personal development.
            </p>
        </div>

        <div class="row g-4">

            <?php foreach ($learningAreas as $index => $area): ?>
                <div class="col-md-6 reveal delay-<?= ($index % 3) + 1 ?>">
                    <article class="area-card">
                        <div class="area-icon">
                            <i class="fa-solid <?= h($area['icon']) ?>"></i>
                        </div>

                        <div>
                            <h3><?= h($area['title']) ?></h3>
                            <p><?= h($area['description']) ?></p>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- COURSES -->
<section class="section courses-section" id="courses">
    <div class="container">

        <div class="section-heading reveal">
            <span class="section-kicker">Course Catalogue</span>
            <h2>Explore Our Learning Opportunities</h2>
            <p>
                Discover available courses, explore their content
                and identify learning opportunities that match
                your interests and goals.
            </p>
        </div>

        <?php if (!empty($courses)): ?>

            <div class="row g-4">

                <?php foreach ($courses as $index => $course): ?>
                    <?php
                    $price = (float)($course['price'] ?? 0);
                    $thumbnail = homepageImage($course['thumbnail'] ?? '', $baseUrl);
                    ?>

                    <div class="col-md-6 col-lg-4 reveal delay-<?= ($index % 3) + 1 ?>">

                        <article class="course-card">

                            <div class="course-image-wrap">

                                <img
                                    src="<?= h($thumbnail) ?>"
                                    class="course-image"
                                    alt="<?= h($course['title']) ?>"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=900';">

                                <span class="course-category">
                                    <?= h($course['category'] ?: 'Learning') ?>
                                </span>

                            </div>

                            <div class="course-body">

                                <h3><?= h($course['title']) ?></h3>

                                <p>
                                    <?= h($course['short_description'] ?: 'Explore this course and discover new learning opportunities.') ?>
                                </p>

                                <div class="course-footer">

                                    <span class="course-price">
                                        <?= $price > 0
                                            ? 'TZS ' . number_format($price)
                                            : 'Free Course' ?>
                                    </span>

                                    <a href="<?= h($baseUrl) ?>/course.php?id=<?= (int)$course['id'] ?>"
                                       class="course-link">
                                        View Course
                                    </a>

                                </div>

                            </div>

                        </article>

                    </div>
                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-courses reveal">
                <div class="empty-icon">
                    <i class="fa-solid fa-book-open"></i>
                </div>

                <h3>New Learning Opportunities Are Being Prepared</h3>

                <p>
                    Our course catalogue is being prepared.
                    Visit again to discover available learning opportunities.
                </p>
            </div>

        <?php endif; ?>

        <div class="text-center mt-5 reveal">
            <a href="<?= h($baseUrl) ?>/courses.php" class="primary-btn">
                View Complete Course Catalogue
            </a>
        </div>

    </div>
</section>

<!-- ABOUT -->
<section class="section experience-section" id="about">
    <div class="container">
        <div class="row align-items-center">

            <div class="col-lg-6 reveal-left">
                <div class="experience-visual">

                    <img
                        src="https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=1200"
                        class="experience-image"
                        alt="Digital education and computer technology"
                        loading="lazy">

                    <div class="experience-accent"></div>

                </div>
            </div>

            <div class="col-lg-6 reveal-right">
                <div class="experience-content">

                    <span class="section-kicker">About Our Platform</span>

                    <h2>
                        Connecting Education with the
                        <span class="gradient-text">Digital Future.</span>
                    </h2>

                    <p>
                        JOEL ICT Learning Platform is designed to provide
                        an accessible digital environment for learning
                        and knowledge development. It brings course
                        content and learning opportunities into one
                        organised platform.
                    </p>

                    <div class="experience-point">
                        <div class="experience-point-icon">
                            <i class="fa-solid fa-layer-group"></i>
                        </div>
                        <div>
                            <h4>Organised Learning Environment</h4>
                            <p>Explore structured learning materials and course information in one place.</p>
                        </div>
                    </div>

                    <div class="experience-point">
                        <div class="experience-point-icon">
                            <i class="fa-solid fa-laptop-code"></i>
                        </div>
                        <div>
                            <h4>Technology-Focused Education</h4>
                            <p>Discover digital concepts and build understanding of modern technology.</p>
                        </div>
                    </div>

                    <div class="experience-point">
                        <div class="experience-point-icon">
                            <i class="fa-solid fa-chart-line"></i>
                        </div>
                        <div>
                            <h4>Continuous Development</h4>
                            <p>Strengthen your knowledge progressively through continuous learning.</p>
                        </div>
                    </div>

                    <a href="<?= h($baseUrl) ?>/register.php" class="primary-btn mt-2">
                        Become a Learner
                    </a>

                </div>
            </div>

        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section class="section process-section">
    <div class="container">

        <div class="section-heading reveal">
            <span class="section-kicker">Your Learning Journey</span>
            <h2>Getting Started Is Simple</h2>
            <p>
                Begin your learning experience through a few
                straightforward steps.
            </p>
        </div>

        <div class="row g-4">

            <div class="col-md-6 col-lg-3 reveal">
                <article class="process-card">
                    <div class="process-number">01</div>
                    <h3>Create Your Account</h3>
                    <p>Register on the platform and establish your personal learning account.</p>
                </article>
            </div>

            <div class="col-md-6 col-lg-3 reveal delay-1">
                <article class="process-card">
                    <div class="process-number">02</div>
                    <h3>Explore Courses</h3>
                    <p>Browse the course catalogue and discover subjects that interest you.</p>
                </article>
            </div>

            <div class="col-md-6 col-lg-3 reveal delay-2">
                <article class="process-card">
                    <div class="process-number">03</div>
                    <h3>Start Learning</h3>
                    <p>Access your learning environment and work through available course materials.</p>
                </article>
            </div>

            <div class="col-md-6 col-lg-3 reveal delay-3">
                <article class="process-card">
                    <div class="process-number">04</div>
                    <h3>Develop Your Skills</h3>
                    <p>Continue learning, strengthen your understanding and work towards your goals.</p>
                </article>
            </div>

        </div>

    </div>
</section>

<!-- GALLERY -->
<section class="section gallery-section">
    <div class="container">

        <div class="section-heading reveal">
            <span class="section-kicker">Learning in Action</span>
            <h2>Explore the World of Knowledge</h2>
            <p>
                Learning is a journey of discovery, creativity,
                collaboration and continuous improvement.
            </p>
        </div>

        <div class="row g-4">

            <?php foreach ($galleryImages as $index => $item): ?>
                <div class="col-md-4 reveal delay-<?= $index + 1 ?>">

                    <article class="gallery-card">

                        <img
                            src="<?= h($item['image']) ?>"
                            alt="<?= h($item['title']) ?>"
                            loading="lazy">

                        <div class="gallery-caption">
                            <small><?= h($item['subtitle']) ?></small>
                            <h3><?= h($item['title']) ?></h3>
                        </div>

                    </article>

                </div>
            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- FAQ -->
<section class="section faq-section" id="faq">
    <div class="container">

        <div class="section-heading reveal">
            <span class="section-kicker">Frequently Asked Questions</span>
            <h2>Everything You Need to Know</h2>
            <p>
                Find answers to common questions about the
                JOEL ICT Learning Platform.
            </p>
        </div>

        <div class="faq-list reveal">

            <?php foreach ($faqs as $index => $faq): ?>
                <details class="faq-item" <?= $index === 0 ? 'open' : '' ?>>
                    <summary><?= h($faq['question']) ?></summary>
                    <div class="faq-answer">
                        <?= h($faq['answer']) ?>
                    </div>
                </details>
            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- CTA -->
<section class="cta-section">
    <div class="container">
        <div class="row align-items-center">

            <div class="col-lg-8 cta-content reveal-left">

                <span class="section-kicker">Your Next Chapter Starts Here</span>

                <h2>
                    Invest in Knowledge.
                    Develop Your Skills.
                    Shape Your Future.
                </h2>

                <p>
                    Discover courses, explore digital learning
                    opportunities and take meaningful steps towards
                    your educational and professional goals.
                </p>

            </div>

            <div class="col-lg-4 text-lg-end cta-action reveal-right">

                <a href="<?= h($baseUrl) ?>/register.php" class="primary-btn">
                    Create Your Account
                </a>

            </div>

        </div>
    </div>
</section>

<!-- FOOTER -->
<footer class="footer" id="contact">
    <div class="container">

        <div class="row g-5">

            <div class="col-lg-4">

                <div class="footer-brand">
                    <img src="<?= h($logo) ?>" alt="JOEL ICT logo">

                    <div>
                        <strong>JOEL ICT LEARNING</strong>
                        <small>LEARN. CREATE. ACHIEVE.</small>
                    </div>
                </div>

                <p class="footer-description">
                    A digital learning platform dedicated to supporting
                    knowledge development, technology education and
                    practical digital skills.
                </p>

            </div>

            <div class="col-6 col-lg-2">

                <h4>Platform</h4>

                <ul class="footer-links">
                    <li><a href="<?= h($baseUrl) ?>/">Home</a></li>
                    <li><a href="<?= h($baseUrl) ?>/courses.php">Courses</a></li>
                    <li><a href="<?= h($baseUrl) ?>/login.php">Sign In</a></li>
                    <li><a href="<?= h($baseUrl) ?>/register.php">Create Account</a></li>
                </ul>

            </div>

            <div class="col-6 col-lg-3">

                <h4>Explore</h4>

                <ul class="footer-links">
                    <li><a href="#features">Platform Features</a></li>
                    <li><a href="#areas">Learning Areas</a></li>
                    <li><a href="#about">About Us</a></li>
                    <li><a href="#faq">Frequently Asked Questions</a></li>
                </ul>

            </div>

            <div class="col-lg-3">

                <h4>Start Your Journey</h4>

                <p class="footer-description">
                    Explore available courses and continue building
                    your knowledge through digital learning.
                </p>

                <a href="<?= h($baseUrl) ?>/register.php" class="primary-btn">
                    Join the Platform
                </a>

            </div>

        </div>

        <div class="footer-bottom">
            <span>
                &copy; <?= date('Y') ?> JOEL ICT Learning Platform.
                All rights reserved.
            </span>

            <span>
                Designed for Learning. Powered by Technology.
            </span>
        </div>

    </div>
</footer>

<!-- BACK TO TOP -->
<button class="back-top" id="backTop" aria-label="Back to top">
    TOP
</button>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const nav = document.getElementById('mainNav');
    const toggle = document.getElementById('mobileToggle');
    const navLinks = document.getElementById('navLinks');
    const backTop = document.getElementById('backTop');

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    /* MOBILE MENU */

    function closeMenu() {
        navLinks.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Open navigation menu');
        toggle.innerHTML = '<i class="fa-solid fa-bars"></i>';
    }

    toggle.addEventListener('click', function () {
        const isOpen = navLinks.classList.toggle('open');

        toggle.setAttribute('aria-expanded', String(isOpen));

        toggle.setAttribute(
            'aria-label',
            isOpen ? 'Close navigation menu' : 'Open navigation menu'
        );

        toggle.innerHTML = isOpen
            ? '<i class="fa-solid fa-xmark"></i>'
            : '<i class="fa-solid fa-bars"></i>';
    });

    navLinks.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', closeMenu);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeMenu();
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 991) closeMenu();
    });

    /* NAVIGATION SCROLL EFFECT */

    function handleScroll() {
        const position = window.scrollY;

        nav.classList.toggle('scrolled', position > 25);
        backTop.classList.toggle('show', position > 450);
    }

    window.addEventListener('scroll', handleScroll, { passive: true });
    handleScroll();

    /* SCROLL REVEAL */

    const revealItems = document.querySelectorAll(
        '.reveal, .reveal-left, .reveal-right'
    );

    if (!('IntersectionObserver' in window) || reducedMotion) {
        revealItems.forEach(item => item.classList.add('active'));
    } else {
        const revealObserver = new IntersectionObserver(function (entries) {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('active');
                    revealObserver.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.12,
            rootMargin: '0px 0px -35px 0px'
        });

        revealItems.forEach(item => revealObserver.observe(item));
    }

    /* ANIMATED COURSE COUNTER */

    const counters = document.querySelectorAll('.counter');

    function animateCounter(counter) {
        const target = Number(counter.dataset.count) || 0;

        if (reducedMotion) {
            counter.textContent = target.toLocaleString();
            return;
        }

        const duration = 1400;
        const startTime = performance.now();

        function update(currentTime) {
            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

            const eased = 1 - Math.pow(1 - progress, 3);

            counter.textContent = Math.round(
                target * eased
            ).toLocaleString();

            if (progress < 1) {
                requestAnimationFrame(update);
            }
        }

        requestAnimationFrame(update);
    }

    if ('IntersectionObserver' in window && !reducedMotion) {
        const counterObserver = new IntersectionObserver(function (entries) {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    animateCounter(entry.target);
                    counterObserver.unobserve(entry.target);
                }
            });
        }, { threshold: 0.6 });

        counters.forEach(counter => counterObserver.observe(counter));
    } else {
        counters.forEach(animateCounter);
    }

    /* FAQ: KEEP ONE ITEM OPEN AT A TIME */

    document.querySelectorAll('.faq-item').forEach(item => {
        item.addEventListener('toggle', function () {
            if (!item.open) return;

            document.querySelectorAll('.faq-item').forEach(other => {
                if (other !== item) other.open = false;
            });
        });
    });

    /* BACK TO TOP */

    backTop.addEventListener('click', function () {
        window.scrollTo({
            top: 0,
            behavior: reducedMotion ? 'auto' : 'smooth'
        });
    });

});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
