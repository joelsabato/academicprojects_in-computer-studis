
<?php
require_once __DIR__ . '/bootstrap.php';

$error = '';
$fullName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Security::verifyCsrf($_POST['_csrf'] ?? null);

    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || strlen($fullName) > 150) {
        $error = 'Please enter a valid full name.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';

    } elseif (strlen($password) < 10) {
        $error = 'Password must contain at least 10 characters.';

    } elseif ($password !== $confirmPassword) {
        $error = 'The passwords do not match.';

    } else {

        try {
            $pdo->beginTransaction();

            // Check existing email.
            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? LIMIT 1"
            );
            $check->execute([$email]);

            if ($check->fetch()) {
                $pdo->rollBack();
                $error = 'This email address is already registered.';

            } else {

                // Get student role.
                $roleQuery = $pdo->prepare(
                    "SELECT id FROM roles WHERE name = ? LIMIT 1"
                );
                $roleQuery->execute(['student']);

                $roleId = $roleQuery->fetchColumn();

                if (!$roleId) {
                    throw new RuntimeException(
                        'Student role is missing from the roles table.'
                    );
                }

                // Create user.
                $insert = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, email, password_hash, status)
                    VALUES (?, ?, ?, 'active')"
                );

                $insert->execute([
                    $fullName,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT)
                ]);

                $userId = (int) $pdo->lastInsertId();

                // Assign student role.
                $assign = $pdo->prepare(
                    "INSERT INTO user_roles (user_id, role_id)
                    VALUES (?, ?)"
                );

                $assign->execute([$userId, $roleId]);

                // Create student profile.
                $profile = $pdo->prepare(
                    "INSERT INTO student_profiles (user_id)
                    VALUES (?)"
                );

                $profile->execute([$userId]);

                $pdo->commit();

                flash(
                    'success',
                    'Account created successfully. You can now sign in.'
                );

                redirect('login.php');
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Registration error: ' . $e->getMessage());

            $error = 'Registration failed. Please check your information and try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#07152d">

    <title>Create Account | JOEL ICT Learning</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --navy: #07152d;
            --navy-light: #10294b;
            --blue: #2563eb;
            --cyan: #38d9f5;
            --text: #17243b;
            --muted: #77849a;
            --border: #e5eaf2;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: #f3f6fb;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
        }

        .register-shell {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1fr 1fr;
        }

        /* LEFT BRANDING PANEL */

        .visual-panel {
            position: relative;
            overflow: hidden;
            padding: 50px 8%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: white;
            background:
                linear-gradient(135deg, rgba(5,17,39,.96), rgba(11,42,78,.90)),
                url('https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=1500&q=85')
                center/cover;
        }

        .visual-panel::before {
            content: "";
            position: absolute;
            width: 520px;
            height: 520px;
            right: -230px;
            top: -180px;
            border: 1px solid rgba(56,217,245,.25);
            border-radius: 50%;
        }

        .visual-panel::after {
            content: "";
            position: absolute;
            width: 350px;
            height: 350px;
            right: -140px;
            top: -90px;
            border: 1px solid rgba(56,217,245,.18);
            border-radius: 50%;
        }

        .brand,
        .visual-content,
        .visual-footer {
            position: relative;
            z-index: 2;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 13px;
            color: white;
            text-decoration: none;
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            font-weight: 800;
        }

        .brand img {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            object-fit: cover;
            background: white;
        }

        .brand span span {
            color: var(--cyan);
        }

        .visual-content {
            max-width: 550px;
            margin: 60px 0;
        }

        .visual-tag {
            display: inline-block;
            padding: 9px 15px;
            border: 1px solid rgba(56,217,245,.35);
            border-radius: 30px;
            color: var(--cyan);
            background: rgba(56,217,245,.08);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .visual-content h1 {
            margin: 25px 0 18px;
            font-family: 'Manrope', sans-serif;
            font-size: clamp(38px, 4.5vw, 62px);
            line-height: 1.12;
            font-weight: 800;
        }

        .visual-content h1 span {
            color: var(--cyan);
        }

        .visual-content p {
            max-width: 470px;
            color: #c0cde0;
            line-height: 1.8;
            font-size: 15px;
        }

        .benefits {
            margin-top: 35px;
            display: grid;
            gap: 18px;
        }

        .benefit {
            display: flex;
            align-items: center;
            gap: 13px;
            color: #e3edf9;
            font-size: 14px;
        }

        .benefit i {
            color: var(--cyan);
        }

        .visual-footer {
            color: #9aabc2;
            font-size: 12px;
        }

        /* RIGHT FORM PANEL */

        .register-main {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 45px 7%;
            background: #fff;
        }

        .register-card {
            width: 100%;
            max-width: 460px;
            animation: appear .6s ease both;
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(18px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .mobile-brand {
            display: none;
            align-items: center;
            gap: 12px;
            margin-bottom: 35px;
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-weight: 800;
            text-decoration: none;
        }

        .mobile-brand img {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            object-fit: cover;
        }

        .eyebrow {
            color: var(--blue);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .register-card h2 {
            margin: 12px 0 9px;
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: 36px;
            font-weight: 800;
            letter-spacing: -1.5px;
        }

        .intro {
            margin-bottom: 28px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .alert {
            padding: 14px 15px;
            margin-bottom: 20px;
            border-radius: 11px;
            font-size: 13px;
        }

        .alert-danger {
            color: #a52b38;
            background: #fff0f1;
            border: 1px solid #ffd5d9;
        }

        .form-group {
            margin-bottom: 19px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #27364d;
            font-size: 13px;
            font-weight: 700;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap > i {
            position: absolute;
            top: 50%;
            left: 16px;
            transform: translateY(-50%);
            color: #93a0b3;
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            height: 53px;
            padding: 0 48px 0 44px;
            border: 1px solid var(--border);
            border-radius: 12px;
            outline: none;
            background: #fbfcfe;
            color: var(--text);
            font-family: inherit;
            font-size: 14px;
            transition: .25s ease;
        }

        .form-control:focus {
            border-color: var(--blue);
            background: white;
            box-shadow: 0 0 0 4px rgba(37,99,235,.09);
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 15px;
            transform: translateY(-50%);
            padding: 5px;
            border: 0;
            background: transparent;
            color: #8492a8;
            cursor: pointer;
        }

        .password-strength {
            height: 4px;
            margin-top: 9px;
            overflow: hidden;
            border-radius: 5px;
            background: #e9edf4;
        }

        .password-strength span {
            display: block;
            width: 0;
            height: 100%;
            border-radius: inherit;
            transition: .25s ease;
        }

        .strength-label {
            display: block;
            margin-top: 6px;
            color: var(--muted);
            font-size: 11px;
        }

        .register-button {
            width: 100%;
            height: 54px;
            margin-top: 10px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(110deg, #2563eb, #087fdb);
            color: white;
            font-family: inherit;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 10px 22px rgba(37,99,235,.2);
            transition: .25s ease;
        }

        .register-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 28px rgba(37,99,235,.28);
        }

        .register-bottom {
            margin-top: 25px;
            text-align: center;
            color: var(--muted);
            font-size: 13px;
        }

        .register-bottom a {
            color: var(--blue);
            font-weight: 800;
            text-decoration: none;
        }

        .security-note {
            margin-top: 27px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            color: #9aa6b8;
            font-size: 11px;
        }

        .security-note i {
            color: #16a579;
        }

        @media(max-width: 900px) {
            .register-shell {
                grid-template-columns: 1fr;
            }

            .visual-panel {
                display: none;
            }

            .register-main {
                min-height: 100vh;
                padding: 35px 22px;
            }

            .mobile-brand {
                display: flex;
            }
        }

        @media(max-width: 480px) {
            .register-card h2 {
                font-size: 30px;
            }

            .register-main {
                padding: 25px 20px;
            }
        }
    </style>
</head>

<body>

<div class="register-shell">

    <aside class="visual-panel">

        <a href="<?= Security::e(url('index.php')) ?>" class="brand">
            <img src="<?= Security::e(url('assets/images/e.jpg')) ?>" alt="JOEL ICT Logo">
            <span>JOEL ICT <span>LEARNING</span></span>
        </a>

        <div class="visual-content">

            <span class="visual-tag">YOUR LEARNING JOURNEY STARTS HERE</span>

            <h1>Learn today.<br><span>Lead tomorrow.</span></h1>

            <p>
                Join the JOEL ICT Learning community and develop
                practical digital skills through structured courses
                and guided learning.
            </p>

            <div class="benefits">
                <div class="benefit">
                    <i class="fa-solid fa-circle-check"></i>
                    Access structured learning materials
                </div>

                <div class="benefit">
                    <i class="fa-solid fa-circle-check"></i>
                    Track your learning progress
                </div>

                <div class="benefit">
                    <i class="fa-solid fa-circle-check"></i>
                    Learn at your own pace
                </div>
            </div>

        </div>

        <div class="visual-footer">
            © <?= date('Y') ?> JOEL ICT Learning. All rights reserved.
        </div>

    </aside>

    <main class="register-main">

        <section class="register-card">

            <a href="<?= Security::e(url('index.php')) ?>" class="mobile-brand">
                <img src="<?= Security::e(url('assets/images/e.jpg')) ?>" alt="JOEL ICT Logo">
                JOEL ICT LEARNING
            </a>

            <span class="eyebrow">CREATE YOUR ACCOUNT</span>

            <h2>Start learning.</h2>

            <p class="intro">
                Create your student account to access courses,
                learning resources and your personal dashboard.
            </p>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= Security::e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="on">

                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= Security::e(Security::csrf()) ?>"
                >

                <div class="form-group">
                    <label for="full_name">Full name</label>

                    <div class="input-wrap">
                        <i class="fa-regular fa-user"></i>

                        <input
                            class="form-control"
                            type="text"
                            id="full_name"
                            name="full_name"
                            placeholder="Enter your full name"
                            maxlength="150"
                            value="<?= Security::e($fullName) ?>"
                            autocomplete="name"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email address</label>

                    <div class="input-wrap">
                        <i class="fa-regular fa-envelope"></i>

                        <input
                            class="form-control"
                            type="email"
                            id="email"
                            name="email"
                            placeholder="you@example.com"
                            value="<?= Security::e($email) ?>"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Create password</label>

                    <div class="input-wrap">
                        <i class="fa-solid fa-lock"></i>

                        <input
                            class="form-control"
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Minimum 10 characters"
                            minlength="10"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            onclick="togglePassword('password', this)"
                            aria-label="Show password"
                        >
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>

                    <div class="password-strength">
                        <span id="strengthBar"></span>
                    </div>

                    <small class="strength-label" id="strengthText">
                        Use at least 10 characters.
                    </small>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm password</label>

                    <div class="input-wrap">
                        <i class="fa-solid fa-shield-halved"></i>

                        <input
                            class="form-control"
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Enter your password again"
                            minlength="10"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            onclick="togglePassword('confirm_password', this)"
                            aria-label="Show confirmation password"
                        >
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="register-button">
                    Create my account
                    <i class="fa-solid fa-arrow-right"></i>
                </button>

            </form>

            <p class="register-bottom">
                Already have an account?
                <a href="<?= Security::e(url('login.php')) ?>">Sign in</a>
            </p>

            <div class="security-note">
                <i class="fa-solid fa-shield-halved"></i>
                Your password is securely hashed before storage.
            </div>

        </section>

    </main>

</div>

<script>
function togglePassword(id, button) {
    const input = document.getElementById(id);
    const icon = button.querySelector('i');

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

const passwordInput = document.getElementById('password');
const strengthBar = document.getElementById('strengthBar');
const strengthText = document.getElementById('strengthText');

passwordInput.addEventListener('input', function () {
    const password = this.value;
    let score = 0;

    if (password.length >= 10) score++;
    if (/[A-Z]/.test(password)) score++;
    if (/[a-z]/.test(password)) score++;
    if (/[0-9]/.test(password)) score++;
    if (/[^A-Za-z0-9]/.test(password)) score++;

    const widths = ['0%', '20%', '40%', '60%', '80%', '100%'];

    const labels = [
        'Use at least 10 characters.',
        'Very weak password',
        'Weak password',
        'Fair password',
        'Good password',
        'Strong password'
    ];

    strengthBar.style.width = widths[score];
    strengthText.textContent = labels[score];

    strengthBar.style.background =
        score <= 2 ? '#ef4444' :
        score <= 3 ? '#f59e0b' :
        '#16a579';
});

// Check password confirmation before submission.
document.querySelector('form').addEventListener('submit', function (event) {
    const password = document.getElementById('password').value;
    const confirm = document.getElementById('confirm_password').value;

    if (password !== confirm) {
        event.preventDefault();
        alert('Your passwords do not match.');
        document.getElementById('confirm_password').focus();
    }
});
</script>

</body>
</html>
