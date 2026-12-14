
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$message = '';
$messageType = '';

$businessName = '';
$businessType = '';
$phone = '';
$email = '';
$location = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token()) {

        $message = 'Invalid form submission. Please try again.';
        $messageType = 'error';

    } else {

        $businessName = trim($_POST['business_name'] ?? '');
        $businessType = trim($_POST['business_type'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $location = trim($_POST['location'] ?? '');

        if ($businessName === '') {

            $message = 'Please enter your business name.';
            $messageType = 'error';

        } elseif (
            $email !== '' &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $message = 'Please enter a valid business email address.';
            $messageType = 'error';

        } else {

            $saveQuery = $pdo->prepare("
                INSERT INTO business_profiles
                (user_id, business_name, business_type, phone, email, location)
                VALUES (?, ?, ?, ?, ?, ?)

                ON DUPLICATE KEY UPDATE
                    business_name = VALUES(business_name),
                    business_type = VALUES(business_type),
                    phone = VALUES(phone),
                    email = VALUES(email),
                    location = VALUES(location)
            ");

            $saveQuery->execute([
                $userId,
                $businessName,
                $businessType,
                $phone,
                $email,
                $location
            ]);

            $message = 'Business profile saved successfully!';
            $messageType = 'success';
        }
    }
}

// Load saved business profile
$profileQuery = $pdo->prepare("
    SELECT *
    FROM business_profiles
    WHERE user_id = ?
");

$profileQuery->execute([$userId]);

$profile = $profileQuery->fetch(PDO::FETCH_ASSOC);

if ($profile) {
    $businessName = $profile['business_name'];
    $businessType = $profile['business_type'] ?? '';
    $phone = $profile['phone'] ?? '';
    $email = $profile['email'] ?? '';
    $location = $profile['location'] ?? '';
}

$businessTypes = [
    'Retail Shop',
    'Restaurant / Hotel',
    'Salon / Barbershop',
    'Agriculture / Farming',
    'Transport',
    'Wholesale',
    'Hardware',
    'Clothing / Fashion',
    'Professional Services',
    'Other'
];

?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>BizTrack | Business Settings</title>

<link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<div class="container">

<aside class="sidebar">

    <div class="logo">Biz<span>Track</span></div>

    <nav>
        <a href="../index.php">Dashboard</a>
        <a href="income.php">Income</a>
        <a href="expenses.php">Expenses</a>
        <a href="transactions.php">Transactions</a>
        <a href="reports.php">Reports</a>
        <a href="settings.php" class="active">Settings</a>
    </nav>

</aside>
<?php endif; ?>

<main class="main-content">

<style>
.settings-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    max-width: 750px;
    margin-top: 25px;
}

.settings-card h2 {
    margin-bottom: 10px;
}

.settings-description {
    color: #64748b;
    margin-bottom: 25px;
}

.settings-form {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.settings-form .form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.settings-form .form-group label {
    font-weight: 600;
}

.settings-form .form-group input,
.settings-form .form-group select {
    padding: 12px;
    border: 1px solid #dce3ed;
    border-radius: 7px;
    width: 100%;
    box-sizing: border-box;
}

.save-button {
    background: #2368c4;
    color: white;
    padding: 13px 22px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 15px;
    margin-top: 5px;
}

.save-button:hover {
    background: #174f9b;
}

.settings-message {
    padding: 13px;
    border-radius: 7px;
    margin-top: 20px;
}

.settings-message.success {
    background: #dcfce7;
    color: #166534;
}

.settings-message.error {
    background: #fee2e2;
    color: #991b1b;
}

@media(max-width: 600px) {
    .settings-card {
        padding: 18px;
    }
}
</style>

<header class="header">

    <div>
        <h1>Business Settings</h1>
        <p>Manage your business information.</p>
    </div>

    <div>
        <strong>
            <?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?>
        </strong>
        |
        <a href="../logout.php">Logout</a>
    </div>

</header>

<?php if ($message): ?>

<div class="settings-message <?php echo e($messageType); ?>">
    <?php echo e($message); ?>
</div>

<?php endif; ?>

<section class="settings-card">

    <h2>Business Profile</h2>

    <p class="settings-description">
        Enter your business details below. You can update this information whenever necessary.
    </p>

    <form
        method="POST"
        action="settings.php"
        class="settings-form"
        data-spa-form
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo e(csrf_token()); ?>"
        >

        <div class="form-group">

            <label for="business_name">Business Name *</label>

            <input
                type="text"
                id="business_name"
                name="business_name"
                value="<?php echo e($businessName); ?>"
                placeholder="Enter your business name"
                maxlength="150"
                required
            >

        </div>

        <div class="form-group">

            <label for="business_type">Business Type</label>

            <select id="business_type" name="business_type">

                <option value="">Select Business Type</option>

                <?php foreach ($businessTypes as $type): ?>

                    <option
                        value="<?php echo e($type); ?>"
                        <?php echo $businessType === $type ? 'selected' : ''; ?>
                    >
                        <?php echo e($type); ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="form-group">

            <label for="phone">Business Phone Number</label>

            <input
                type="tel"
                id="phone"
                name="phone"
                value="<?php echo e($phone); ?>"
                placeholder="e.g. 0712345678"
                maxlength="30"
            >

        </div>

        <div class="form-group">

            <label for="email">Business Email</label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?php echo e($email); ?>"
                placeholder="business@example.com"
                maxlength="150"
            >

        </div>

        <div class="form-group">

            <label for="location">Business Location</label>

            <input
                type="text"
                id="location"
                name="location"
                value="<?php echo e($location); ?>"
                placeholder="e.g. Chuka, Kenya"
                maxlength="150"
            >

        </div>

        <button type="submit" class="save-button">
            Save Business Profile
        </button>

    </form>

</section>

</main>

<?php if (!$isAjax): ?>

</div>

<script src="../assets/js/app.js"></script>

</body>
</html>

<?php endif; ?>
