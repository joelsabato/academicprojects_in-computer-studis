<?php
require_once __DIR__ . '/bootstrap.php';

/* Fetch published courses */
$stmt = $pdo->query("
    SELECT c.*, cat.name AS category
    FROM courses c
    LEFT JOIN categories cat ON cat.id = c.category_id
    WHERE c.status = 'published'
    ORDER BY c.created_at DESC
");
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalCourses = count($courses);
$freeCourses = 0;
$paidCourses = 0;
$categories = [];

foreach ($courses as $course) {
    if ((float)($course['price'] ?? 0) > 0) {
        $paidCourses++;
    } else {
        $freeCourses++;
    }

    $category = $course['category'] ?: 'General';
    $categories[$category] = $category;
}
$categories = array_values($categories);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/partials/head.php'; ?>

    <meta name="description" content="Explore professional ICT courses at JOEL ICT Learning Platform. Learn programming, web development, databases and more.">

    <style>
    :root {
        --primary: #155eef;
        --primary-dark: #0b3ba8;
        --navy: #071b38;
        --navy-light: #102b50;
        --text: #172b4d;
        --muted: #74839b;
        --light: #f5f8ff;
        --white: #ffffff;
        --border: #e8edf5;
        --success: #12a878;
        --shadow: 0 15px 45px rgba(16, 42, 87, .09);
    }

    * {
        box-sizing: border-box;
    }

    body {
        background: #f7f9fd;
        color: var(--text);
        overflow-x: hidden;
    }

    html {
        scroll-behavior: smooth;
    }

    .catalogue {
        font-family: inherit;
    }

    /* HERO */
    .catalogue-hero {
        position: relative;
        overflow: hidden;
        padding: 95px 0 115px;
        background:
            radial-gradient(circle at 85% 20%, rgba(46,137,255,.27), transparent 30%),
            radial-gradient(circle at 10% 90%, rgba(0,208,255,.13), transparent 30%),
            linear-gradient(125deg, #06162f 0%, #0b2852 55%, #104c9e 100%);
        color: white;
    }

    .hero-orb {
        position: absolute;
        border-radius: 50%;
        border: 1px solid rgba(255,255,255,.12);
        pointer-events: none;
        animation: orbFloat 9s ease-in-out infinite;
    }

    .hero-orb.one {
        width: 350px;
        height: 350px;
        right: -100px;
        top: -100px;
    }

    .hero-orb.two {
        width: 230px;
        height: 230px;
        right: 17%;
        bottom: -150px;
        animation-delay: 2s;
    }

    .hero-orb.three {
        width: 100px;
        height: 100px;
        right: 38%;
        top: 25%;
        animation-delay: 1s;
    }

    @keyframes orbFloat {
        0%,100% { transform: translateY(0) rotate(0); }
        50% { transform: translateY(-20px) rotate(15deg); }
    }

    .hero-content {
        position: relative;
        z-index: 2;
        max-width: 850px;
        animation: heroReveal .9s ease both;
    }

    @keyframes heroReveal {
        from { opacity: 0; transform: translateY(35px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .hero-label {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        padding: 9px 16px;
        border-radius: 50px;
        background: rgba(255,255,255,.1);
        border: 1px solid rgba(255,255,255,.19);
        color: #c7e3ff;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 2px;
        margin-bottom: 25px;
    }

    .hero-label i {
        color: #55dcff;
    }

    .hero-content h1 {
        font-size: clamp(38px, 6vw, 67px);
        line-height: 1.08;
        letter-spacing: -2.5px;
        font-weight: 850;
        color: white;
        margin: 0 0 22px;
    }

    .hero-content h1 span {
        background: linear-gradient(90deg,#65caff,#b2eaff);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }

    .hero-content > p {
        max-width: 600px;
        font-size: 17px;
        line-height: 1.9;
        color: #c4d5ed;
        margin-bottom: 32px;
    }

    .hero-actions {
        display: flex;
        align-items: center;
        gap: 15px;
        flex-wrap: wrap;
    }

    .hero-btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 15px 25px;
        border-radius: 12px;
        font-weight: 750;
        text-decoration: none;
        transition: .3s ease;
    }

    .hero-btn.primary {
        background: white;
        color: #1048a8;
        box-shadow: 0 8px 25px rgba(0,0,0,.15);
    }

    .hero-btn.primary:hover {
        background: #dff3ff;
        transform: translateY(-4px);
    }

    .hero-btn.secondary {
        color: white;
        border: 1px solid rgba(255,255,255,.3);
        background: rgba(255,255,255,.06);
    }

    .hero-btn.secondary:hover {
        background: rgba(255,255,255,.15);
    }

    /* STATISTICS */
    .stats-wrapper {
        position: relative;
        z-index: 3;
        margin-top: -48px;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(3,1fr);
        gap: 18px;
    }

    .stat-card {
        background: white;
        border: 1px solid var(--border);
        padding: 25px;
        border-radius: 17px;
        box-shadow: var(--shadow);
        display: flex;
        align-items: center;
        gap: 18px;
        transition: .35s ease;
    }

    .stat-card:hover {
        transform: translateY(-7px);
        box-shadow: 0 20px 45px rgba(16,42,87,.13);
    }

    .stat-icon {
        width: 55px;
        height: 55px;
        flex-shrink: 0;
        display: grid;
        place-items: center;
        border-radius: 15px;
        font-size: 21px;
    }

    .stat-icon.blue { background: #eaf1ff; color: #2463e9; }
    .stat-icon.green { background: #e6faf2; color: #0b9b68; }
    .stat-icon.orange { background: #fff3e7; color: #ef8a28; }

    .stat-info strong {
        display: block;
        font-size: 27px;
        font-weight: 850;
        color: var(--navy);
        line-height: 1.2;
    }

    .stat-info span {
        font-size: 12px;
        color: var(--muted);
        font-weight: 650;
    }

    /* MAIN CATALOGUE */
    .catalogue-section {
        padding: 85px 0 100px;
    }

    .section-heading {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 20px;
        margin-bottom: 32px;
    }

    .section-heading .eyebrow {
        color: var(--primary);
        font-size: 11px;
        font-weight: 850;
        letter-spacing: 2px;
        display: block;
        margin-bottom: 12px;
    }

    .section-heading h2 {
        font-size: clamp(28px,4vw,40px);
        font-weight: 850;
        letter-spacing: -1.3px;
        color: var(--navy);
        margin: 0 0 10px;
    }

    .section-heading p {
        color: var(--muted);
        margin: 0;
        font-size: 14px;
    }

    .course-count {
        color: #53647e;
        background: white;
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: 12px 17px;
        font-size: 13px;
        font-weight: 750;
        white-space: nowrap;
    }

    /* SEARCH */
    .catalogue-tools {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        flex-wrap: wrap;
        padding: 20px;
        background: white;
        border: 1px solid var(--border);
        border-radius: 17px;
        margin-bottom: 25px;
        box-shadow: 0 5px 20px rgba(16,42,87,.035);
    }

    .search-box {
        position: relative;
        flex: 1;
        min-width: 230px;
        max-width: 430px;
    }

    .search-box i {
        position: absolute;
        left: 17px;
        top: 50%;
        transform: translateY(-50%);
        color: #8b9ab1;
    }

    .search-box input {
        width: 100%;
        padding: 14px 15px 14px 45px;
        border: 1px solid #e7ecf4;
        border-radius: 11px;
        background: #f8faff;
        outline: none;
        font-size: 13px;
        transition: .3s;
    }

    .search-box input:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(21,94,239,.09);
        background: white;
    }

    .category-filters {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .filter-btn {
        border: 1px solid #e8edf5;
        background: #fff;
        padding: 10px 15px;
        border-radius: 9px;
        color: #65748d;
        font-size: 12px;
        font-weight: 750;
        cursor: pointer;
        transition: .25s;
    }

    .filter-btn:hover,
    .filter-btn.active {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
        box-shadow: 0 5px 14px rgba(21,94,239,.2);
    }

    /* COURSE GRID */
    .course-grid {
        display: grid;
        grid-template-columns: repeat(3,minmax(0,1fr));
        gap: 25px;
    }

    .course-card {
        background: white;
        border: 1px solid #e9eef6;
        border-radius: 17px;
        overflow: hidden;
        transition: transform .35s ease, box-shadow .35s ease, opacity .3s;
        animation: cardReveal .65s both;
        animation-delay: calc(var(--i,0) * 80ms);
    }

    @keyframes cardReveal {
        from { opacity: 0; transform: translateY(25px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .course-card:hover {
        transform: translateY(-9px);
        box-shadow: 0 22px 50px rgba(16,42,87,.12);
        border-color: #cbdcff;
    }

    .course-thumb {
        height: 190px;
        position: relative;
        overflow: hidden;
        display: grid;
        place-items: center;
        background:
            radial-gradient(circle at 80% 20%,rgba(255,255,255,.22),transparent 30%),
            linear-gradient(135deg,#0a2860,#1767d9);
    }

    .course-card:nth-child(3n+2) .course-thumb {
        background: linear-gradient(135deg,#123b55,#0796a6);
    }

    .course-card:nth-child(3n+3) .course-thumb {
        background: linear-gradient(135deg,#39266f,#8060df);
    }

    .course-thumb::before,
    .course-thumb::after {
        content: "";
        position: absolute;
        border: 1px solid rgba(255,255,255,.16);
        border-radius: 50%;
    }

    .course-thumb::before {
        width: 180px;
        height: 180px;
        right: -45px;
        top: -75px;
    }

    .course-thumb::after {
        width: 130px;
        height: 130px;
        left: -55px;
        bottom: -65px;
    }

    .course-thumb i {
        font-size: 65px;
        color: white;
        opacity: .95;
        z-index: 1;
        transition: transform .5s ease;
        filter: drop-shadow(0 10px 12px rgba(0,0,0,.15));
    }

    .course-card:hover .course-thumb i {
        transform: scale(1.2) rotate(-7deg);
    }

    .course-badge {
        position: absolute;
        z-index: 2;
        top: 15px;
        left: 15px;
        background: rgba(255,255,255,.95);
        color: #1752b9;
        padding: 7px 11px;
        border-radius: 7px;
        font-size: 10px;
        font-weight: 850;
        letter-spacing: .5px;
    }

    .course-body {
        padding: 23px;
    }

    .course-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 14px;
    }

    .chip {
        display: inline-block;
        padding: 7px 11px;
        border-radius: 7px;
        background: #edf3ff;
        color: #2560cb;
        font-size: 10px;
        font-weight: 800;
    }

    .course-type {
        color: #0b9c6a;
        background: #e8f9f1;
        padding: 6px 9px;
        border-radius: 6px;
        font-size: 10px;
        font-weight: 850;
    }

    .course-body h3 {
        color: var(--navy);
        font-size: 19px;
        line-height: 1.45;
        font-weight: 800;
        margin: 0 0 11px;
        min-height: 55px;
    }

    .course-body p {
        font-size: 13px;
        line-height: 1.8;
        color: #78869a;
        margin: 0 0 22px;
        min-height: 47px;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .course-bottom {
        padding-top: 17px;
        border-top: 1px solid #edf0f6;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }

    .course-price {
        font-size: 18px;
        font-weight: 850;
        color: var(--navy);
    }

    .course-bottom a {
        text-decoration: none;
        padding: 11px 15px;
        background: #edf3ff;
        color: #155eef;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 800;
        transition: .3s;
        white-space: nowrap;
    }

    .course-bottom a:hover {
        color: white;
        background: var(--primary);
        transform: translateX(3px);
    }

    .course-bottom a i {
        margin-left: 5px;
    }

    /* EMPTY STATE */
    .empty-state {
        grid-column: 1/-1;
        padding: 75px 20px;
        background: white;
        border: 1px dashed #cdd9eb;
        border-radius: 18px;
        text-align: center;
    }

    .empty-state i {
        font-size: 55px;
        color: #b3c8ec;
        margin-bottom: 20px;
    }

    .empty-state h3 {
        color: var(--navy);
        font-weight: 800;
    }

    .empty-state p {
        color: var(--muted);
        font-size: 14px;
    }

    .empty-state[hidden] {
        display: none;
    }

    /* CTA */
    .learning-cta {
        position: relative;
        overflow: hidden;
        background: linear-gradient(120deg,#071b38,#104ba0);
        padding: 55px 45px;
        border-radius: 22px;
        color: white;
        margin-top: 75px;
    }

    .learning-cta h2 {
        color: white;
        font-size: clamp(25px,4vw,36px);
        font-weight: 850;
        margin: 0 0 13px;
    }

    .learning-cta p {
        color: #c4d7f1;
        font-size: 14px;
        line-height: 1.8;
        max-width: 600px;
    }

    .cta-link {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: white;
        color: #104ba0;
        padding: 14px 22px;
        border-radius: 10px;
        font-weight: 800;
        text-decoration: none;
        margin-top: 10px;
        transition: .3s;
    }

    .cta-link:hover {
        transform: translateY(-4px);
        background: #e4f1ff;
    }

    /* RESPONSIVE */
    @media(max-width: 992px) {
        .course-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .catalogue-section { padding-top: 70px; }
    }

    @media(max-width: 650px) {
        .catalogue-hero { padding: 70px 0 90px; }
        .hero-content h1 { letter-spacing: -1.5px; }
        .stats-grid { grid-template-columns: 1fr; gap: 11px; }
        .stat-card { padding: 17px; }
        .course-grid { grid-template-columns: 1fr; gap: 20px; }
        .section-heading { align-items: flex-start; flex-direction: column; }
        .catalogue-tools { padding: 15px; }
        .search-box { max-width: 100%; width: 100%; }
        .category-filters { width: 100%; }
        .learning-cta { padding: 35px 23px; }
        .course-thumb { height: 180px; }
    }

    @media(prefers-reduced-motion: reduce) {
        *, *::before, *::after {
            animation-duration: .01ms !important;
            animation-iteration-count: 1 !important;
            scroll-behavior: auto !important;
            transition-duration: .01ms !important;
        }
    }
    </style>
</head>

<body>

<?php include __DIR__ . '/partials/nav.php'; ?>

<main class="catalogue">

    <!-- HERO SECTION -->
    <section class="catalogue-hero">
        <div class="hero-orb one"></div>
        <div class="hero-orb two"></div>
        <div class="hero-orb three"></div>

        <div class="container">
            <div class="hero-content">

                <div class="hero-label">
                    <i class="fa-solid fa-graduation-cap"></i>
                    JOEL ICT LEARNING PLATFORM
                </div>

                <h1>
                    Discover Skills.<br>
                    Build Your <span>Future.</span>
                </h1>

                <p>
                    Explore practical, career-focused courses designed
                    to help you develop valuable digital skills, master
                    technology and achieve your professional goals.
                </p>

                <div class="hero-actions">
                    <a href="#available-courses" class="hero-btn primary">
                        Explore Courses
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                    <a href="#learning-benefits" class="hero-btn secondary">
                        <i class="fa-solid fa-circle-play"></i>
                        Why Learn With Us?
                    </a>
                </div>

            </div>
        </div>
    </section>

    <!-- STATISTICS -->
    <div class="container stats-wrapper">
        <div class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="fa-solid fa-book-open"></i>
                </div>
                <div class="stat-info">
                    <strong><?= number_format($totalCourses) ?></strong>
                    <span>Published Courses</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="fa-solid fa-gift"></i>
                </div>
                <div class="stat-info">
                    <strong><?= number_format($freeCourses) ?></strong>
                    <span>Free Courses</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="fa-solid fa-certificate"></i>
                </div>
                <div class="stat-info">
                    <strong><?= number_format(count($categories)) ?></strong>
                    <span>Learning Categories</span>
                </div>
            </div>

        </div>
    </div>

    <!-- COURSES -->
    <section class="catalogue-section" id="available-courses">
        <div class="container">

            <div class="section-heading">
                <div>
                    <span class="eyebrow">EXPLORE & LEARN</span>
                    <h2>Explore Our Courses</h2>
                    <p>Find the right course and take your next step towards success.</p>
                </div>

                <div class="course-count">
                    <i class="fa-solid fa-layer-group"></i>
                    <?= number_format($totalCourses) ?> Courses Available
                </div>
            </div>

            <!-- SEARCH AND FILTERS -->
            <div class="catalogue-tools">

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="search"
                        id="courseSearch"
                        placeholder="Search courses, skills or topics..."
                        aria-label="Search courses"
                    >
                </div>

                <div class="category-filters">
                    <button class="filter-btn active" data-category="all">
                        All Courses
                    </button>

                    <?php foreach ($categories as $category): ?>
                        <button
                            class="filter-btn"
                            data-category="<?= Security::e($category) ?>"
                        >
                            <?= Security::e($category) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

            </div>

            <!-- COURSE CARDS -->
            <div class="course-grid" id="courseGrid">

                <?php foreach ($courses as $index => $c): ?>
                    <?php
                    $category = $c['category'] ?: 'General';
                    $price = (float)($c['price'] ?? 0);
                    $description = $c['short_description'] ?? '';
                    ?>

                    <article
                        class="course-card"
                        style="--i: <?= (int)$index % 8 ?>"
                        data-category="<?= Security::e($category) ?>"
                        data-search="<?= Security::e(strtolower($c['title'].' '.$description.' '.$category)) ?>"
                    >

                        <div class="course-thumb">

                            <span class="course-badge">
                                <i class="fa-solid fa-star"></i>
                                FEATURED LEARNING
                            </span>

                            <i class="fa-solid fa-book-open"></i>

                        </div>

                        <div class="course-body">

                            <div class="course-meta">
                                <span class="chip">
                                    <?= Security::e($category) ?>
                                </span>

                                <span class="course-type">
                                    <?= $price > 0 ? 'PAID COURSE' : 'FREE COURSE' ?>
                                </span>
                            </div>

                            <h3><?= Security::e($c['title']) ?></h3>

                            <p>
                                <?= Security::e($description ?: 'Explore this course and develop practical knowledge and valuable professional skills.') ?>
                            </p>

                            <div class="course-bottom">

                                <strong class="course-price">
                                    <?= $price > 0
                                        ? money_tzs($price)
                                        : 'FREE' ?>
                                </strong>

                                <a href="<?= Security::e(url('course-details.php?id='.(int)$c['id'])) ?>">
                                    View Details
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

                <div class="empty-state" id="noResults" hidden>
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <h3>No matching courses found</h3>
                    <p>Try another keyword or select a different category.</p>
                </div>

                <?php if (!$courses): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-book-open"></i>
                        <h3>Courses Coming Soon!</h3>
                        <p>We are preparing exciting learning opportunities for you. Please check back soon.</p>
                    </div>
                <?php endif; ?>

            </div>

            <!-- CTA -->
            <div class="learning-cta" id="learning-benefits">
                <h2>Your Learning Journey Starts Here.</h2>

                <p>
                    Every skill you develop is an investment in your future.
                    Start learning today, build practical knowledge and
                    move closer to your career ambitions.
                </p>

                <a href="#available-courses" class="cta-link">
                    Start Exploring
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>

        </div>
    </section>

</main>

<?php include __DIR__ . '/partials/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('courseSearch');
    const filterButtons = document.querySelectorAll('.filter-btn');
    const cards = document.querySelectorAll('.course-card');
    const noResults = document.getElementById('noResults');

    let activeCategory = 'all';

    function filterCourses() {
        const keyword = searchInput.value.toLowerCase().trim();
        let visibleCount = 0;

        cards.forEach(card => {
            const category = card.dataset.category;
            const searchText = card.dataset.search;

            const categoryMatch =
                activeCategory === 'all' ||
                category === activeCategory;

            const searchMatch = searchText.includes(keyword);

            const visible = categoryMatch && searchMatch;

            card.hidden = !visible;

            if (visible) visibleCount++;
        });

        noResults.hidden = visibleCount !== 0;
    }

    searchInput.addEventListener('input', filterCourses);

    filterButtons.forEach(button => {
        button.addEventListener('click', function () {

            filterButtons.forEach(btn => btn.classList.remove('active'));

            this.classList.add('active');

            activeCategory = this.dataset.category;

            filterCourses();
        });
    });

});
</script>

</body>
</html>
