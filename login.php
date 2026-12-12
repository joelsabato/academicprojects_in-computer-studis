<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::verifyCsrf($_POST['_csrf'] ?? null);

    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (Auth::login($pdo, $email, $password)) {
        $user = Auth::user();
        $role = $user['role'] ?? ROLE_STUDENT;

        redirect(
            in_array($role, [ROLE_ADMIN, ROLE_SUPER_ADMIN], true)
                ? 'admin/'
                : ($role === ROLE_INSTRUCTOR ? 'instructor/' : 'student/')
        );
    }

    $error = 'The email address or password you entered is incorrect.';
}

$logo = url('assets/images/e.jpg');
?>
<!DOCTYPE html>
<html lang="en">
<head>

<?php include __DIR__ . '/partials/head.php'; ?>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#071426">

<title>Secure Sign In | JOEL ICT Learning</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
:root {
    --navy: #071426;
    --navy2: #0c203a;
    --blue: #2878ff;
    --blue2: #4c91ff;
    --cyan: #38d9f5;
    --white: #ffffff;
    --ink: #14243b;
    --muted: #8190a5;
    --line: #e8edf4;
    --body: 'DM Sans', sans-serif;
    --heading: 'Manrope', sans-serif;
}

* {
    box-sizing: border-box;
}

html {
    min-height: 100%;
    scroll-behavior: smooth;
}

body {
    margin: 0;
    min-height: 100vh;
    background: #f3f6fb;
    color: var(--ink);
    font-family: var(--body);
    -webkit-font-smoothing: antialiased;
}

a {
    text-decoration: none;
}

/* MAIN SHELL */

.page-shell {
    min-height: 100vh;
    padding: 22px;
    display: grid;
    grid-template-columns: 1.08fr .92fr;
    gap: 22px;
}

/* LEFT BRAND PANEL */

.brand-panel {
    position: relative;
    min-height: 760px;
    overflow: hidden;
    border-radius: 25px;
    background:
        linear-gradient(135deg, rgba(5,18,37,.97), rgba(8,39,78,.88)),
        url('https://images.unsplash.com/photo-1521737711867-e3b97375f902?w=1600&auto=format&fit=crop')
        center/cover;
    color: white;
    isolation: isolate;
}

.brand-panel::before {
    content: "";
    position: absolute;
    inset: 0;
    z-index: -1;
    background:
        radial-gradient(circle at 85% 20%, rgba(40,120,255,.30), transparent 30%),
        radial-gradient(circle at 20% 85%, rgba(56,217,245,.15), transparent 30%);
}

.brand-panel::after {
    content: "";
    position: absolute;
    width: 550px;
    height: 550px;
    right: -260px;
    bottom: -300px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50%;
    box-shadow:
        0 0 0 35px rgba(255,255,255,.025),
        0 0 0 75px rgba(255,255,255,.02);
    pointer-events: none;
}

.panel-inner {
    position: relative;
    z-index: 2;
    min-height: 760px;
    padding: 45px 55px;
    display: flex;
    flex-direction: column;
}

.brand {
    display: inline-flex;
    align-items: center;
    gap: 13px;
    color: white;
    width: fit-content;
}

.brand img {
    width: 52px;
    height: 52px;
    object-fit: cover;
    border-radius: 13px;
    border: 1px solid rgba(255,255,255,.2);
}

.brand-name {
    font-family: var(--heading);
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -.5px;
}

.brand-name span {
    color: var(--cyan);
}

.brand-caption {
    display: block;
    margin-top: 4px;
    color: #a7bedb;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 2px;
}

/* BRAND CONTENT */

.panel-content {
    margin-top: auto;
    margin-bottom: auto;
    padding: 75px 0;
    max-width: 540px;
    animation: revealUp .9s ease both;
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: #c6eaff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    padding: 10px 15px;
    background: rgba(255,255,255,.07);
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50px;
    margin-bottom: 27px;
}

.eyebrow i {
    color: var(--cyan);
}

.panel-content h1 {
    font-family: var(--heading);
    font-size: clamp(38px, 4.5vw, 64px);
    line-height: 1.12;
    font-weight: 800;
    letter-spacing: -2.8px;
    margin: 0 0 24px;
    color: white;
}

.panel-content h1 span {
    color: var(--cyan);
}

.panel-content > p {
    color: #bacce1;
    font-size: 14px;
    line-height: 2;
    max-width: 460px;
    margin: 0;
}

.panel-points {
    margin-top: 36px;
    display: grid;
    gap: 17px;
}

.panel-point {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #e1ecfa;
    font-size: 12px;
    font-weight: 600;
}

.point-icon {
    width: 36px;
    height: 36px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    background: rgba(56,217,245,.11);
    color: var(--cyan);
    border: 1px solid rgba(56,217,245,.15);
    transition: .3s ease;
}

.panel-point:hover .point-icon {
    background: rgba(56,217,245,.22);
    transform: translateY(-3px);
}

.panel-bottom {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    align-items: center;
    color: #92a9c6;
    font-size: 10px;
    letter-spacing: .3px;
}

.panel-bottom .online {
    display: flex;
    align-items: center;
    gap: 8px;
}

.online-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #35d39a;
    box-shadow: 0 0 0 4px rgba(53,211,154,.12);
}

/* RIGHT FORM PANEL */

.form-side {
    min-height: 760px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 35px 30px;
}

.form-container {
    width: 100%;
    max-width: 430px;
    animation: revealUp .8s ease both;
}

.mobile-brand {
    display: none;
    margin-bottom: 48px;
}

.form-top {
    margin-bottom: 36px;
}

.form-label {
    color: var(--blue);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2.2px;
    margin-bottom: 16px;
}

.form-container h2 {
    font-family: var(--heading);
    color: var(--navy);
    font-size: 38px;
    font-weight: 800;
    letter-spacing: -1.8px;
    margin: 0 0 12px;
}

.form-description {
    font-size: 13px;
    line-height: 1.9;
    color: var(--muted);
    margin: 0;
}

/* ERROR MESSAGE */

.error-message {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 15px;
    margin-bottom: 23px;
    border: 1px solid #f4cccc;
    border-radius: 12px;
    color: #a52b2b;
    background: #fff5f5;
    font-size: 12px;
    line-height: 1.6;
    animation: shake .35s ease;
}

@keyframes shake {
    0%,100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
}

/* INPUT FIELDS */

.field {
    margin-bottom: 23px;
    animation: fieldAppear .65s ease both;
}

.field:nth-of-type(2) {
    animation-delay: .12s;
}

.field-label {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.field-label label {
    color: #35465f;
    font-size: 12px;
    font-weight: 700;
    transition: color .25s ease;
}

.field-box {
    position: relative;
    transition: transform .3s ease;
}

.field-box::after {
    content: "";
    position: absolute;
    left: 12px;
    right: 12px;
    bottom: 0;
    height: 3px;
    border-radius: 10px;
    background: linear-gradient(90deg, #1769ff, #38d9f5);
    transform: scaleX(0);
    transform-origin: center;
    transition: transform .35s ease;
    pointer-events: none;
}

.field-box > i {
    position: absolute;
    left: 17px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 14px;
    color: #96a4b7;
    transition: .25s ease;
}

.field-box input {
    width: 100%;
    height: 57px;
    padding: 0 48px;
    border: 1px solid #e4eaf2;
    border-radius: 12px;
    background: white;
    outline: none;
    color: var(--navy);
    font-family: var(--body);
    font-size: 13px;
    transition:
        border-color .3s ease,
        box-shadow .3s ease,
        background .3s ease;
}

.field-box input::placeholder {
    color: #aab5c3;
}

.field-box:hover input {
    border-color: #b9d1f5;
    background: #fcfdff;
}

.field-box:focus-within {
    transform: translateY(-2px);
}

.field-box:focus-within::after {
    transform: scaleX(1);
}

.field-box input:focus {
    border-color: var(--blue);
    background: #fff;
    box-shadow:
        0 0 0 4px rgba(40,120,255,.09),
        0 8px 20px rgba(40,120,255,.05);
}

.field-box:focus-within > i {
    color: var(--blue);
    transform: translateY(-50%) scale(1.12);
}

.field:focus-within .field-label label {
    color: var(--blue);
}

/* PASSWORD VISIBILITY */

.password-toggle {
    position: absolute;
    top: 50%;
    right: 13px;
    transform: translateY(-50%);
    border: 0;
    background: transparent;
    color: #93a1b4;
    padding: 8px;
    border-radius: 8px;
    cursor: pointer;
    transition: all .25s ease;
}

.password-toggle:hover {
    background: #edf4ff;
    color: var(--blue);
    transform: translateY(-50%) scale(1.08);
}

/* REMEMBER AND FORGOT */

.form-extras {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin: 2px 0 27px;
}

.remember {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #718096;
    font-size: 11px;
    cursor: pointer;
    transition: color .25s ease;
}

.remember:hover {
    color: var(--blue);
}

.remember input {
    accent-color: var(--blue);
    width: 14px;
    height: 14px;
    cursor: pointer;
}

.forgot {
    color: var(--blue);
    font-size: 11px;
    font-weight: 700;
    transition: color .25s ease;
}

.forgot:hover {
    color: #0755d8;
    text-decoration: underline;
}

/* SIGN IN BUTTON */

.submit-btn {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    width: 100%;
    height: 57px;
    border: 0;
    border-radius: 12px;
    background: linear-gradient(110deg, #1769ff, #438dff);
    color: white;
    font-family: var(--body);
    font-size: 13px;
    font-weight: 800;
    letter-spacing: .3px;
    cursor: pointer;
    box-shadow: 0 12px 25px rgba(40,120,255,.20);
    transition:
        transform .3s ease,
        box-shadow .3s ease,
        background .3s ease;
}

.submit-btn::before {
    content: "";
    position: absolute;
    top: 0;
    left: -110%;
    width: 60%;
    height: 100%;
    background: linear-gradient(
        110deg,
        transparent,
        rgba(255,255,255,.25),
        transparent
    );
    transform: skewX(-20deg);
    transition: left .65s ease;
    z-index: -1;
}

.submit-btn:hover::before {
    left: 150%;
}

.submit-btn:hover {
    transform: translateY(-3px);
    background: linear-gradient(110deg, #0755e8, #2878ff);
    box-shadow: 0 17px 32px rgba(40,120,255,.28);
}

.submit-btn:active {
    transform: translateY(0) scale(.99);
}

.submit-btn:disabled {
    opacity: .75;
    cursor: wait;
    transform: none;
}

/* REGISTRATION */

.register-line {
    margin-top: 30px;
    text-align: center;
    color: #8290a5;
    font-size: 12px;
}

.register-line a {
    color: var(--blue);
    font-weight: 800;
}

.register-line a:hover {
    text-decoration: underline;
}

/* SECURITY FOOTER */

.security-line {
    margin-top: 43px;
    padding-top: 22px;
    border-top: 1px solid var(--line);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    color: #98a5b6;
    font-size: 10px;
}

.security-line i {
    color: #1cb789;
}

/* ANIMATIONS */

@keyframes revealUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes fieldAppear {
    from {
        opacity: 0;
        transform: translateY(12px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* AUTOFILL */

.field-box input:-webkit-autofill,
.field-box input:-webkit-autofill:hover,
.field-box input:-webkit-autofill:focus {
    -webkit-text-fill-color: #071426;
    box-shadow: 0 0 0 1000px #ffffff inset;
    transition: background-color 9999s ease-in-out 0s;
}

/* RESPONSIVE */

@media(max-width: 1000px) {
    .page-shell {
        grid-template-columns: .9fr 1.1fr;
    }

    .panel-inner {
        padding: 35px;
    }

    .panel-content h1 {
        font-size: 43px;
    }
}

@media(max-width: 780px) {
    .page-shell {
        display: block;
        padding: 0;
    }

    .brand-panel {
        display: none;
    }

    .form-side {
        min-height: 100vh;
        padding: 35px 25px;
    }

    .mobile-brand {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .mobile-brand img {
        width: 46px;
        height: 46px;
        object-fit: cover;
        border-radius: 12px;
    }

    .mobile-brand strong {
        font-family: var(--heading);
        font-size: 17px;
        font-weight: 800;
        color: var(--navy);
    }

    .mobile-brand span {
        color: var(--blue);
    }
}

@media(max-width: 430px) {
    .form-side {
        padding: 28px 21px;
    }

    .form-container h2 {
        font-size: 32px;
    }

    .form-top {
        margin-bottom: 30px;
    }

    .mobile-brand {
        margin-bottom: 40px;
    }

    .form-extras {
        gap: 6px;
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

<div class="page-shell">

    <!-- LEFT BRAND EXPERIENCE -->

    <aside class="brand-panel">

        <div class="panel-inner">

            <a href="<?= Security::e(url('')) ?>" class="brand">

                <img
                    src="<?= Security::e($logo) ?>"
                    alt="JOEL ICT logo"
                >

                <div>
                    <div class="brand-name">
                        JOEL <span>ICT</span>
                    </div>

                    <span class="brand-caption">
                        LEARNING PLATFORM
                    </span>
                </div>

            </a>

            <div class="panel-content">

                <div class="eyebrow">
                    <i class="fa-solid fa-graduation-cap"></i>
                    YOUR KNOWLEDGE. YOUR FUTURE.
                </div>

                <h1>
                    The future belongs to those who
                    <span>keep learning.</span>
                </h1>

                <p>
                    Enter a learning environment designed to help you
                    explore knowledge, strengthen your skills and
                    achieve your educational goals.
                </p>

                <div class="panel-points">

                    <div class="panel-point">

                        <span class="point-icon">
                            <i class="fa-solid fa-book-open"></i>
                        </span>

                        Access organised courses and lessons

                    </div>

                    <div class="panel-point">

                        <span class="point-icon">
                            <i class="fa-solid fa-chart-line"></i>
                        </span>

                        Follow your learning progress

                    </div>

                    <div class="panel-point">

                        <span class="point-icon">
                            <i class="fa-solid fa-laptop-code"></i>
                        </span>

                        Develop relevant digital skills

                    </div>

                </div>

            </div>

            <div class="panel-bottom">

                <span>JOEL ICT Learning Platform</span>

                <span class="online">
                    <span class="online-dot"></span>
                    LEARN • BUILD • ACHIEVE
                </span>

            </div>

        </div>

    </aside>

    <!-- RIGHT SIGN IN EXPERIENCE -->

    <main class="form-side">

        <div class="form-container">

            <a href="<?= Security::e(url('')) ?>" class="mobile-brand">

                <img
                    src="<?= Security::e($logo) ?>"
                    alt="JOEL ICT logo"
                >

                <strong>
                    JOEL <span>ICT</span>
                </strong>

            </a>

            <div class="form-top">

                <div class="form-label">
                    WELCOME BACK
                </div>

                <h2>Sign in to learn.</h2>

                <p class="form-description">
                    Welcome back to JOEL ICT. Enter your account
                    details to continue where you left off.
                </p>

            </div>

            <?php if ($error): ?>

                <div class="error-message" role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <span>
                        <?= Security::e($error) ?>
                    </span>

                </div>

            <?php endif; ?>

            <form method="POST" action="" autocomplete="on">

                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= Security::e(Security::csrf()) ?>"
                >

                <!-- EMAIL -->

                <div class="field">

                    <div class="field-label">
                        <label for="email">Email address</label>
                    </div>

                    <div class="field-box">

                        <i class="fa-regular fa-envelope"></i>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="name@example.com"
                            value="<?= Security::e($_POST['email'] ?? '') ?>"
                            autocomplete="username"
                            required
                            autofocus
                        >

                    </div>

                </div>

                <!-- PASSWORD -->

                <div class="field">

                    <div class="field-label">
                        <label for="password">Password</label>
                    </div>

                    <div class="field-box">

                        <i class="fa-solid fa-lock"></i>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            id="passwordToggle"
                            aria-label="Show password"
                        >
                            <i class="fa-regular fa-eye"></i>
                        </button>

                    </div>

                </div>

                <!-- FORM OPTIONS -->

                <div class="form-extras">

                    <label class="remember">

                        <input
                            type="checkbox"
                            name="remember"
                            value="1"
                        >

                        Remember me

                    </label>

                    <a
                        href="<?= Security::e(url('forgot-password.php')) ?>"
                        class="forgot"
                    >
                        Forgot Password?
                    </a>

                </div>

                <!-- SIGN IN -->

                <button
                    type="submit"
                    class="submit-btn"
                    id="signInButton"
                >
                    Sign In Securely
                </button>

            </form>

            <!-- REGISTRATION -->

            <div class="register-line">

                Don't have an account?

                <a href="<?= Security::e(url('register.php')) ?>">
                    Create your account
                </a>

            </div>

            <!-- SECURITY -->

            <div class="security-line">

                <i class="fa-solid fa-shield-halved"></i>

                Secure access to your learning environment

            </div>

        </div>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const password = document.getElementById('password');
    const toggle = document.getElementById('passwordToggle');
    const form = document.querySelector('form');
    const signInButton = document.getElementById('signInButton');

    // PASSWORD VISIBILITY

    if (password && toggle) {

        toggle.addEventListener('click', function () {

            const isHidden = password.type === 'password';

            password.type = isHidden ? 'text' : 'password';

            toggle.innerHTML = isHidden
                ? '<i class="fa-regular fa-eye-slash"></i>'
                : '<i class="fa-regular fa-eye"></i>';

            toggle.setAttribute(
                'aria-label',
                isHidden ? 'Hide password' : 'Show password'
            );

        });

    }

    // SIGN-IN LOADING STATE

    if (form && signInButton) {

        form.addEventListener('submit', function (event) {

            if (!form.checkValidity()) {
                return;
            }

            signInButton.disabled = true;

            signInButton.innerHTML =
                '<i class="fa-solid fa-circle-notch fa-spin"></i> Signing you in...';

        });

    }

});
</script>

</body>
</html>
