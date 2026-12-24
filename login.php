
<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

if (is_logged_in()) {
    header("Location: index.php");
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!verify_csrf_token()) {
        $error = "Invalid request. Please refresh the page.";
    } elseif ($email === '' || $password === '') {
        $error = "Please enter your email and password.";
    } else {
        $stmt = $pdo->prepare(
            "SELECT id, name, email, password FROM users WHERE email = ? LIMIT 1"
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];

            unset($_SESSION['csrf_token']);

            header("Location: index.php");
            exit;
        } else {
            $error = "Invalid email or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BizTrack | Welcome</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 15px;
    background: #080b14;
    font-family: "Segoe UI", Arial, sans-serif;
}

.design {
    width: min(1500px, 100%);
    min-height: 700px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) 82px;
    gap: 12px;
}

.main-scene {
    position: relative;
    min-height: 700px;
    overflow: hidden;
    border-radius: 20px;
    background: #080b14;
    box-shadow: 0 20px 70px rgba(0,0,0,.45);
}

/* BUSINESS SLIDESHOW */

.slideshow {
    position: absolute;
    inset: 0;
    z-index: 0;
    overflow: hidden;
    background: transparent;
}

.slide {
    position: absolute;
    inset: 0;
    background-size: cover;
    background-position: center;
    opacity: 0;
    z-index: 0;
    transform: scale(1.04);
    transition: opacity 1.2s ease-in-out,
                transform 4.5s ease-in-out;
    will-change: opacity, transform;
}

.slide.active {
    opacity: 1;
    z-index: 2;
    transform: scale(1);
}

.slideshow::after {
    content: "";
    position: absolute;
    inset: 0;
    z-index: 3;
    background: linear-gradient(
        90deg,
        rgba(4,15,36,.92) 0%,
        rgba(5,17,40,.78) 32%,
        rgba(7,18,42,.43) 65%,
        rgba(5,13,32,.42) 100%
    );
    pointer-events: none;
}

/* BRAND */

.brand {
    position: absolute;
    top: 30px;
    left: 35px;
    z-index: 4;
    display: flex;
    align-items: center;
    gap: 10px;
    color: white;
}

.brand-symbol {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    background: linear-gradient(135deg,#19b9f5,#5265ed);
    box-shadow: 0 7px 22px rgba(40,130,255,.3);
    font-size: 29px;
    font-weight: 900;
}

.brand-name {
    font-size: 25px;
    font-weight: 800;
}

.brand-name span {
    color: #36b7f1;
}

.brand small {
    display: block;
    color: #d2dcef;
    font-size: 9px;
    letter-spacing: 1.2px;
    margin-top: 3px;
}

/* INTRODUCTION */

.intro {
    position: absolute;
    z-index: 4;
    top: 23%;
    left: 4%;
    width: 34%;
    color: white;
}

.intro h1 {
    font-size: clamp(30px,3.5vw,49px);
    line-height: 1.1;
    font-weight: 850;
    letter-spacing: -1.8px;
}

.intro h1 span {
    color: #35c9f2;
}

.intro p {
    margin-top: 17px;
    color: #e0e8f7;
    font-size: 13px;
    line-height: 1.7;
    max-width: 360px;
}

.features {
    margin-top: 25px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: 285px;
}

.feature {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 13px;
    border-radius: 12px;
    background: rgba(10,30,69,.78);
    border: 1px solid rgba(255,255,255,.14);
    backdrop-filter: blur(10px);
    animation: float 5s ease-in-out infinite;
}

.feature:nth-child(2) {
    animation-delay: .8s;
}

.feature:nth-child(3) {
    animation-delay: 1.6s;
}

.feature-icon {
    font-size: 23px;
}

.feature strong {
    display: block;
    font-size: 11px;
}

.feature small {
    display: block;
    margin-top: 3px;
    color: #c7d7f1;
    font-size: 9px;
}

/* GROWTH CARD */

.growth-card {
    position: absolute;
    z-index: 4;
    left: 37%;
    bottom: 20%;
    width: 170px;
    padding: 15px;
    color: white;
    border-radius: 15px;
    border: 1px solid rgba(255,255,255,.35);
    background: rgba(22,48,87,.78);
    backdrop-filter: blur(15px);
    transform: rotate(-5deg);
    animation: float 5s ease-in-out infinite;
}

.growth-card small {
    font-size: 9px;
    color: #d4e2f8;
}

.growth-card strong {
    display: block;
    font-size: 23px;
    margin: 7px 0;
}

.growth-card span {
    color: #58edaa;
    font-size: 11px;
}

/* LOGIN PANEL */

.login-card {
    position: absolute;
    z-index: 5;
    top: 50%;
    right: 5%;
    transform: translateY(-50%);
    width: 300px;
    padding: 25px 23px;
    background: rgba(255,255,255,.97);
    border-radius: 18px;
    box-shadow: 0 20px 55px rgba(0,0,0,.28);
    animation: appear .8s ease both;
}

.login-logo {
    text-align: center;
    color: #174d9b;
    font-size: 25px;
    font-weight: 850;
}

.login-logo span {
    color: #2379e8;
}

.login-subtitle {
    text-align: center;
    color: #738096;
    font-size: 9px;
    margin-top: 3px;
}

.login-heading {
    text-align: center;
    margin: 24px 0 19px;
}

.login-heading h2 {
    font-size: 19px;
    color: #152744;
}

.login-heading p {
    color: #758198;
    font-size: 10px;
    margin-top: 6px;
}

.error {
    background: #fff0f0;
    color: #b42318;
    padding: 9px;
    border-radius: 7px;
    margin-bottom: 12px;
    font-size: 11px;
}

.form-group {
    margin-bottom: 13px;
}

.form-group label {
    display: block;
    font-size: 10px;
    color: #34445e;
    font-weight: 700;
    margin-bottom: 6px;
}

.input-wrap {
    position: relative;
}

.input-wrap .icon {
    position: absolute;
    left: 11px;
    top: 50%;
    transform: translateY(-50%);
    color: #7186a8;
    font-size: 13px;
}

.form-group input {
    width: 100%;
    height: 39px;
    border: 1px solid #dce3ed;
    border-radius: 8px;
    background: #f8faff;
    padding: 0 35px;
    font-size: 11px;
    outline: none;
}

.form-group input:focus {
    border-color: #2872e8;
    box-shadow: 0 0 0 3px rgba(40,114,232,.1);
}

.password-toggle {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    cursor: pointer;
}

.login-button {
    width: 100%;
    height: 41px;
    margin-top: 5px;
    border: none;
    border-radius: 8px;
    background: linear-gradient(100deg,#1765d7,#347df1);
    color: white;
    font-size: 12px;
    font-weight: 750;
    cursor: pointer;
    box-shadow: 0 6px 15px rgba(35,102,215,.25);
    transition: .25s;
}

.login-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 9px 20px rgba(35,102,215,.35);
}

.or {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 16px 0;
    color: #9ba5b5;
    font-size: 10px;
}

.or::before,
.or::after {
    content: "";
    flex: 1;
    height: 1px;
    background: #e5e9f1;
}

.signup {
    text-align: center;
    font-size: 10px;
    color: #718096;
}

.signup a {
    display: inline-block;
    margin-top: 8px;
    color: #1765d7;
    font-size: 12px;
    font-weight: 750;
    text-decoration: none;
}

/* RIGHT IMAGE PREVIEWS */

.preview-strip {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.preview {
    height: 145px;
    border-radius: 13px;
    overflow: hidden;
    border: 2px solid #324c75;
    background-size: cover;
    background-position: center;
    transition: .3s;
}

.preview:hover {
    border-color: #40baff;
    transform: scale(1.03);
}

/* FOOTER */

.footer {
    position: absolute;
    bottom: 16px;
    left: 25px;
    z-index: 4;
    color: #d9e7ff;
    font-size: 10px;
}

/* ANIMATIONS */

@keyframes float {
    0%,100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-7px);
    }
}

@keyframes appear {
    from {
        opacity: 0;
        margin-top: 18px;
    }

    to {
        opacity: 1;
        margin-top: 0;
    }
}

/* MOBILE */

@media(max-width:1050px) {
    .intro {
        width: 35%;
    }

    .login-card {
        width: 280px;
        right: 3%;
        padding: 22px 18px;
    }

    .growth-card {
        left: 37%;
    }
}

@media(max-width:760px) {
    body {
        padding: 0;
        display: block;
    }

    .design {
        display: block;
    }

    .main-scene {
        min-height: 1000px;
        border-radius: 0;
    }

    .intro {
        top: 130px;
        left: 7%;
        width: 85%;
    }

    .intro h1 {
        font-size: 37px;
    }

    .features {
        max-width: 270px;
    }

    .growth-card,
    .preview-strip {
        display: none;
    }

    .login-card {
        top: auto;
        right: 50%;
        bottom: 45px;
        transform: translateX(50%);
        width: min(390px,88%);
    }
}

@media(prefers-reduced-motion:reduce) {
    *,
    *::before,
    *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>
</head>

<body>

<div class="design">

<main class="main-scene">

    <div class="slideshow" aria-hidden="true">

        <!-- 1. FRUIT STORE -->
        <div class="slide active"
             style="background-image:url('https://wallpapercrafter.com/desktop7/1808995-nairobi-kenya-woman-market-water-melons-pineapples.jpg');">
        </div>

        <!-- 2. CLOTHING BOUTIQUE -->
        <div class="slide"
             style="background-image:url('https://cherieblairfoundation.org/wp-content/uploads/2024/09/website-small-40.png');">
        </div>

        <!-- 3. MODERN BARBER SHOP -->
        <div class="slide"
             style="background-image:url('https://static.ntvkenya.co.ke/uploads/2024/09/Screenshot-2024-09-16-at-18.46.09.png');">
        </div>

        <!-- 4. NEIGHBOURHOOD GROCERY SHOP -->
        <div class="slide"
             style="background-image:url('assets/images/grocery-shop.jpg');">
        </div>

    </div>

    <div class="brand">
        <div class="brand-symbol">↗</div>
        <div>
            <div class="brand-name">Biz<span>Track</span></div>
            <small>TRACK • MANAGE • GROW</small>
        </div>
    </div>

    <section class="intro">

        <h1>
            Smarter Business
            Finances, <span>Greater Growth!</span>
        </h1>

        <p>
            Your business deserves more than guesswork.
            Track income, manage expenses, understand
            your performance and make smarter financial
            decisions with BizTrack.
        </p>

        <div class="features">

            <div class="feature">
                <div class="feature-icon">📊</div>
                <div>
                    <strong>Track Income & Expenses</strong>
                    <small>Keep your finances in check.</small>
                </div>
            </div>

            <div class="feature">
                <div class="feature-icon">💡</div>
                <div>
                    <strong>Get Insights</strong>
                    <small>Understand your business performance.</small>
                </div>
            </div>

            <div class="feature">
                <div class="feature-icon">🚀</div>
                <div>
                    <strong>Grow Your Business</strong>
                    <small>Make informed business decisions.</small>
                </div>
            </div>

        </div>

    </section>

    <div class="growth-card">
        <small>YOUR BUSINESS JOURNEY</small>
        <strong>Keep Growing ↗</strong>
        <span>✦ Track • Manage • Improve</span>
    </div>

    <section class="login-card">

        <div class="login-logo">↗ Biz<span>Track</span></div>

        <div class="login-subtitle">
            Business Finance Management System
        </div>

        <div class="login-heading">
            <h2>Welcome Back!</h2>
            <p>Sign in to your account to continue</p>
        </div>

        <?php if ($error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">

            <input type="hidden" name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label for="email">Email Address</label>
                <div class="input-wrap">
                    <span class="icon">✉</span>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($email) ?>"
                        placeholder="Email Address"
                        autocomplete="username"
                        required
                    >
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <span class="icon">🔒</span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Password"
                        autocomplete="current-password"
                        required
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Show password"
                    >👁</button>
                </div>
            </div>

            <button class="login-button" type="submit">
                ⇥ &nbsp; Login to BizTrack
            </button>

        </form>

        <div class="or">OR</div>

        <div class="signup">
            Don't have a BizTrack account?
            <br>
            <a href="register.php">✚ Create Your Account</a>
        </div>

    </section>

    <div class="footer">
        © <?= date('Y') ?> BizTrack. All rights reserved.
    </div>

</main>

<aside class="preview-strip">

    <div class="preview"
         style="background-image:url('https://wallpapercrafter.com/desktop7/1808995-nairobi-kenya-woman-market-water-melons-pineapples.jpg');">
    </div>

    <div class="preview"
         style="background-image:url('https://cherieblairfoundation.org/wp-content/uploads/2024/09/website-small-40.png');">
    </div>

    <div class="preview"
         style="background-image:url('https://static.ntvkenya.co.ke/uploads/2024/09/Screenshot-2024-09-16-at-18.46.09.png');">
    </div>

    <div class="preview"
         style="background-image:url('assets/images/grocery-shop.jpg');">
    </div>

</aside>

</div>

<script>

// SHOW AND HIDE PASSWORD

const password = document.getElementById('password');
const toggle = document.getElementById('togglePassword');

toggle.addEventListener('click', function () {
    const hidden = password.type === 'password';

    password.type = hidden ? 'text' : 'password';
    toggle.textContent = hidden ? '🙈' : '👁';

    toggle.setAttribute(
        'aria-label',
        hidden ? 'Hide password' : 'Show password'
    );
});


// CONTINUOUS FOUR-IMAGE BUSINESS SLIDESHOW

const slides = Array.from(document.querySelectorAll('.slide'));

let currentSlide = 0;
let slideTimer = null;
const slideInterval = 4000;
const fadeDuration = 1200;


// PRELOAD ALL IMAGES

const slideImages = slides.map((slide) => {
    const backgroundImage = slide.style.backgroundImage;
    const match = backgroundImage.match(/url\(["']?(.*?)["']?\)/);

    const image = new Image();

    if (match && match[1]) {
        image.src = match[1];
    }

    return image;
});


// WAIT FOR IMAGE TO LOAD, OR CONTINUE IF IT FAILS

function waitForImage(image) {
    return new Promise((resolve) => {

        if (image.complete) {
            resolve();
            return;
        }

        image.onload = resolve;
        image.onerror = resolve;
    });
}


// SHOW THE NEXT IMAGE

async function changeSlide() {

    const nextSlide = (currentSlide + 1) % slides.length;

    // Keep the current image visible while the next one loads.
    await waitForImage(slideImages[nextSlide]);

    const previousSlide = currentSlide;

    // Fade the next image over the current image.
    slides[nextSlide].classList.add('active');

    currentSlide = nextSlide;

    // Remove the old image after the fade.
    setTimeout(() => {
        slides[previousSlide].classList.remove('active');
    }, fadeDuration + 100);

    // Schedule the next change.
    slideTimer = setTimeout(changeSlide, slideInterval);
}


// START THE SLIDESHOW

function startSlideshow() {

    if (slides.length < 2) {
        return;
    }

    if (slideTimer !== null) {
        clearTimeout(slideTimer);
    }

    slideTimer = setTimeout(changeSlide, slideInterval);
}

startSlideshow();

</script>

</body>
</html>
