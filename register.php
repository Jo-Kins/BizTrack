
<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

if (is_logged_in()) {
    header("Location: index.php");
    exit;
}

$name = '';
$email = '';
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (!verify_csrf_token()) {
        $error = "Invalid request. Please refresh the page and try again.";
    } elseif ($name === '' || $email === '' || $password === '' || $confirm_password === '') {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Your passwords do not match.";
    } else {
        try {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);

            if ($check->fetch()) {
                $error = "An account with this email already exists.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password) VALUES (?, ?, ?)"
                );

                $stmt->execute([$name, $email, $hashed_password]);

                $success = "Account created successfully. You can now log in.";
                $name = '';
                $email = '';
            }
        } catch (PDOException $e) {
            $error = "Registration failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | BizTrack</title>

    <style>
        * {
            box-sizing: border-box;
        }

        :root {
            --blue: #2478f2;
            --cyan: #35c9f2;
            --navy: #071426;
            --muted: #64748b;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 20px;
            font-family: "Segoe UI", Arial, sans-serif;
            background: #080b14;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .main-scene {
            position: relative;
            width: 100%;
            max-width: 1500px;
            min-height: 720px;
            overflow: hidden;
            border-radius: 20px;

            background-image:
                linear-gradient(
                    90deg,
                    rgba(4, 15, 32, 0.94) 0%,
                    rgba(4, 15, 32, 0.82) 42%,
                    rgba(4, 15, 32, 0.57) 100%
                ),
                url("https://images.pexels.com/photos/3769021/pexels-photo-3769021.jpeg");

            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;

            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.4);
        }

        .scene-content {
            position: relative;
            min-height: 720px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 65px 8%;
            gap: 45px;
        }

        .intro-section {
            width: 55%;
            max-width: 650px;
            color: #fff;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 65px;
        }

        .brand-icon {
            width: 43px;
            height: 43px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #2478f2, #35c9f2);
            color: white;
            font-size: 23px;
            font-weight: 800;
        }

        .brand-name {
            font-size: 27px;
            font-weight: 800;
            letter-spacing: -1px;
        }

        .brand-name span {
            color: var(--cyan);
        }

        .eyebrow {
            display: inline-block;
            padding: 8px 14px;
            border: 1px solid rgba(53, 201, 242, 0.4);
            border-radius: 30px;
            color: var(--cyan);
            background: rgba(53, 201, 242, 0.09);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            margin-bottom: 22px;
        }

        .intro-section h1 {
            font-size: clamp(36px, 4.3vw, 58px);
            line-height: 1.12;
            letter-spacing: -1.8px;
            margin: 0 0 20px;
            max-width: 620px;
        }

        .intro-section h1 span {
            color: var(--cyan);
        }

        .intro-description {
            color: rgba(255, 255, 255, 0.76);
            font-size: 16px;
            line-height: 1.8;
            max-width: 510px;
            margin-bottom: 30px;
        }

        .features {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px;
            max-width: 520px;
        }

        .feature {
            padding: 15px;
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 12px;
            background: rgba(8, 25, 47, 0.65);
            backdrop-filter: blur(8px);
        }

        .feature-icon {
            font-size: 21px;
            margin-bottom: 8px;
        }

        .feature strong {
            display: block;
            font-size: 13px;
            color: #fff;
            margin-bottom: 5px;
        }

        .feature small {
            color: rgba(255, 255, 255, 0.65);
            font-size: 11px;
            line-height: 1.5;
        }

        .register-card {
            position: relative;
            width: 100%;
            max-width: 390px;
            flex-shrink: 0;
            padding: 30px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.97);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }

        .card-heading {
            text-align: center;
            margin-bottom: 23px;
        }

        .card-heading h2 {
            color: #10233e;
            font-size: 25px;
            margin: 0 0 8px;
            font-weight: 800;
        }

        .card-heading p {
            color: #718096;
            font-size: 13px;
            margin: 0;
        }

        .message {
            padding: 11px 13px;
            border-radius: 8px;
            margin-bottom: 17px;
            font-size: 13px;
            line-height: 1.5;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .success a {
            color: #166534;
            font-weight: 800;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            color: #24364f;
            font-size: 12px;
            font-weight: 700;
        }

        .input-wrapper {
            position: relative;
        }

        input {
            width: 100%;
            height: 43px;
            padding: 0 13px;
            border: 1px solid #d8e0eb;
            border-radius: 8px;
            background: #f8fafc;
            color: #172b46;
            font-size: 13px;
            font-family: inherit;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        input:focus {
            outline: none;
            border-color: var(--blue);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(36, 120, 242, 0.1);
        }

        .password-input {
            padding-right: 65px;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 11px;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #2478f2;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            padding: 5px;
        }

        .password-hint {
            color: #8492a6;
            font-size: 10px;
            margin-top: 5px;
        }

        .register-button {
            width: 100%;
            min-height: 45px;
            border: none;
            border-radius: 8px;
            margin-top: 5px;
            background: linear-gradient(110deg, #1768e8, #27a9ed);
            color: #fff;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 7px 18px rgba(36, 120, 242, 0.22);
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .register-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px rgba(36, 120, 242, 0.3);
        }

        .footer {
            text-align: center;
            color: #718096;
            font-size: 12px;
            margin-top: 20px;
        }

        .footer a {
            color: #1768e8;
            font-weight: 800;
            text-decoration: none;
        }

        .footer a:hover {
            text-decoration: underline;
        }

        .security-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            color: #8492a6;
            font-size: 10px;
            margin-top: 16px;
        }

        .scene-footer {
            position: absolute;
            bottom: 25px;
            left: 8%;
            color: rgba(255, 255, 255, 0.58);
            font-size: 11px;
        }

        @media (max-width: 900px) {
            .scene-content {
                padding: 45px 5%;
                gap: 25px;
            }

            .intro-section {
                width: 50%;
            }

            .register-card {
                max-width: 360px;
                padding: 25px;
            }

            .intro-section h1 {
                font-size: 39px;
            }
        }

        @media (max-width: 760px) {
            body {
                padding: 10px;
                align-items: flex-start;
            }

            .main-scene {
                border-radius: 15px;
                min-height: calc(100vh - 20px);
            }

            .scene-content {
                min-height: calc(100vh - 20px);
                flex-direction: column;
                justify-content: flex-start;
                padding: 30px 20px 65px;
                gap: 25px;
            }

            .intro-section {
                width: 100%;
                max-width: 500px;
            }

            .brand {
                margin-bottom: 25px;
            }

            .intro-section h1 {
                font-size: 34px;
            }

            .intro-description {
                font-size: 13px;
                margin-bottom: 18px;
            }

            .features {
                display: none;
            }

            .register-card {
                max-width: 430px;
                padding: 25px;
            }

            .scene-footer {
                left: 20px;
                bottom: 17px;
            }
        }

        @media (max-width: 400px) {
            .register-card {
                padding: 20px;
            }

            .intro-section h1 {
                font-size: 29px;
            }
        }
    </style>
</head>

<body>

<div class="main-scene">

    <div class="scene-content">

        <section class="intro-section">

            <div class="brand">
                <div class="brand-icon">B</div>
                <div class="brand-name">Biz<span>Track</span></div>
            </div>

            <div class="eyebrow">Start managing smarter</div>

            <h1>
                Your business deserves
                <span>better financial control.</span>
            </h1>

            <p class="intro-description">
                Create your BizTrack account and take control of your
                business income, expenses and financial performance
                from one simple platform.
            </p>

            <div class="features">

                <div class="feature">
                    <div class="feature-icon">📊</div>
                    <strong>Track Performance</strong>
                    <small>Understand how your business is performing.</small>
                </div>

                <div class="feature">
                    <div class="feature-icon">💰</div>
                    <strong>Manage Finances</strong>
                    <small>Keep your income and expenses organized.</small>
                </div>

                <div class="feature">
                    <div class="feature-icon">📈</div>
                    <strong>View Reports</strong>
                    <small>Make better decisions using financial reports.</small>
                </div>

                <div class="feature">
                    <div class="feature-icon">🔒</div>
                    <strong>Private Account</strong>
                    <small>Keep your business records under your account.</small>
                </div>

            </div>

        </section>

        <section class="register-card">

            <div class="card-heading">
                <h2>Create Account</h2>
                <p>Join BizTrack and manage your business finances.</p>
            </div>

            <?php if ($error): ?>
                <div class="message error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="message success">
                    <?= e($success) ?>
                    <br><br>
                    <a href="login.php">Go to Login →</a>
                </div>
            <?php endif; ?>

            <?php if (!$success): ?>

                <form method="POST" action="">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>"
                    >

                    <div class="form-group">
                        <label for="name">Full Name</label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            placeholder="Enter your full name"
                            value="<?= e($name) ?>"
                            autocomplete="name"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            value="<?= e($email) ?>"
                            autocomplete="email"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>

                        <div class="input-wrapper">
                            <input
                                class="password-input"
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Create a password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle-password"
                                onclick="togglePassword('password', this)"
                            >
                                Show
                            </button>
                        </div>

                        <div class="password-hint">
                            Password must contain at least 8 characters.
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>

                        <div class="input-wrapper">
                            <input
                                class="password-input"
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Enter your password again"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle-password"
                                onclick="togglePassword('confirm_password', this)"
                            >
                                Show
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="register-button">
                        Create My Account →
                    </button>

                </form>

            <?php endif; ?>

            <div class="footer">
                Already have an account?
                <a href="login.php">Login here</a>
            </div>

            <div class="security-note">
                🔒 Your account information is protected.
            </div>

        </section>

    </div>

    <div class="scene-footer">
        © <?= date('Y') ?> BizTrack. Business Finance Management System.
    </div>

</div>

<script>
function togglePassword(fieldId, button) {
    const field = document.getElementById(fieldId);

    if (field.type === 'password') {
        field.type = 'text';
        button.textContent = 'Hide';
    } else {
        field.type = 'password';
        button.textContent = 'Show';
    }
}
</script>

</body>
</html>
