
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/uploads.php';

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

$profilePicture = null;
$businessLogo = null;
$coverImage = null;
$dashboardBackground = null;
$theme = 'light';

// Load existing user settings.
$userQuery = $pdo->prepare("
    SELECT profile_picture, theme
    FROM users
    WHERE id = ?
");

$userQuery->execute([$userId]);
$userSettings = $userQuery->fetch(PDO::FETCH_ASSOC);

if ($userSettings) {
    $profilePicture = $userSettings['profile_picture'] ?? null;
    $theme = $userSettings['theme'] ?? 'light';
}

if (!in_array($theme, ['light', 'dark'], true)) {
    $theme = 'light';
}

// Load existing business profile.
$profileQuery = $pdo->prepare("
    SELECT *
    FROM business_profiles
    WHERE user_id = ?
");

$profileQuery->execute([$userId]);
$profile = $profileQuery->fetch(PDO::FETCH_ASSOC);

if ($profile) {
    $businessName = $profile['business_name'] ?? '';
    $businessType = $profile['business_type'] ?? '';
    $phone = $profile['phone'] ?? '';
    $email = $profile['email'] ?? '';
    $location = $profile['location'] ?? '';

    $businessLogo = $profile['business_logo'] ?? null;
    $coverImage = $profile['cover_image'] ?? null;
    $dashboardBackground = $profile['dashboard_background'] ?? null;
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

// Safely delete an old image belonging to the logged-in user.
function delete_old_user_image(?string $imagePath, int $userId): void {

    if (!$imagePath) {
        return;
    }

    $expectedPrefix = 'uploads/users/' . $userId . '/';

    if (strpos($imagePath, $expectedPrefix) !== 0) {
        return;
    }

    $filename = basename($imagePath);

    if ($filename === '' || $filename === '.' || $filename === '..') {
        return;
    }

    $directory = dirname(__DIR__)
        . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR . 'users'
        . DIRECTORY_SEPARATOR . $userId;

    $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;

    $realDirectory = realpath($directory);
    $realFile = realpath($fullPath);

    if (
        $realDirectory !== false &&
        $realFile !== false &&
        dirname($realFile) === $realDirectory &&
        is_file($realFile)
    ) {
        @unlink($realFile);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token()) {

        $message = 'Invalid form submission. Please refresh and try again.';
        $messageType = 'error';

    } else {


        $settingsAction = $_POST['settings_action'] ?? '';

        if ($settingsAction !== '') {

            try {

                if ($settingsAction === 'restore_defaults') {

                    $pdo->beginTransaction();

                    $userUpdate = $pdo->prepare("
                        UPDATE users
                        SET theme = 'light'
                        WHERE id = ?
                    ");
                    $userUpdate->execute([$userId]);

                    $businessUpdate = $pdo->prepare("
                        UPDATE business_profiles
                        SET business_logo = NULL,
                            cover_image = NULL
                        WHERE user_id = ?
                    ");
                    $businessUpdate->execute([$userId]);

                    $pdo->commit();

                    delete_old_user_image($businessLogo, $userId);
                    delete_old_user_image($coverImage, $userId);

                    $businessLogo = null;
                    $coverImage = null;
                    $theme = 'light';

                    $message = 'Settings restored to defaults successfully.';
                    $messageType = 'success';

                } elseif ($settingsAction === 'remove_cover_image') {

                    $pdo->beginTransaction();

                    $update = $pdo->prepare("
                        UPDATE business_profiles
                        SET cover_image = NULL
                        WHERE user_id = ?
                    ");
                    $update->execute([$userId]);

                    $pdo->commit();

                    delete_old_user_image($coverImage, $userId);
                    $coverImage = null;

                    $message = 'Business cover image removed successfully.';
                    $messageType = 'success';

                } elseif ($settingsAction === 'remove_profile_picture') {

                    $pdo->beginTransaction();

                    $update = $pdo->prepare("
                        UPDATE users
                        SET profile_picture = NULL
                        WHERE id = ?
                    ");
                    $update->execute([$userId]);

                    $pdo->commit();

                    delete_old_user_image($profilePicture, $userId);
                    $profilePicture = null;

                    $message = 'Profile picture removed successfully.';
                    $messageType = 'success';

                } else {

                    $message = 'Invalid settings action.';
                    $messageType = 'error';
                }

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('BizTrack settings action error: ' . $exception->getMessage());

                $message = 'Could not complete the requested action. Please try again.';
                $messageType = 'error';
            }

        } else {
        $businessName = trim($_POST['business_name'] ?? '');
        $businessType = trim($_POST['business_type'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $location = trim($_POST['location'] ?? '');

        $newTheme = $_POST['theme'] ?? 'light';

        if (!in_array($newTheme, ['light', 'dark'], true)) {
            $newTheme = 'light';
        }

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

            $newProfilePicture = $profilePicture;
            $newBusinessLogo = $businessLogo;
            $newCoverImage = $coverImage;
            $newDashboardBackground = $dashboardBackground;

            $uploadedPaths = [];

            $uploadFields = [
                [
                    'field' => 'profile_picture',
                    'type' => 'profile_picture',
                    'old' => $profilePicture
                ],
                [
                    'field' => 'business_logo',
                    'type' => 'business_logo',
                    'old' => $businessLogo
                ],
                [
                    'field' => 'cover_image',
                    'type' => 'cover_image',
                    'old' => $coverImage
                ],
                [
                    'field' => 'dashboard_background',
                    'type' => 'dashboard_background',
                    'old' => $dashboardBackground
                ]
            ];

            $uploadError = '';

            foreach ($uploadFields as $upload) {

                $result = upload_user_image(
                    $upload['field'],
                    $upload['type'],
                    $upload['old']
                );

                if (!$result['success']) {
                    $uploadError = $result['message'];
                    break;
                }

                $newPath = $result['path'] ?? null;

                if (
                    $newPath &&
                    $newPath !== $upload['old']
                ) {
                    $uploadedPaths[] = $newPath;
                }

                switch ($upload['type']) {

                    case 'profile_picture':
                        $newProfilePicture = $newPath;
                        break;

                    case 'business_logo':
                        $newBusinessLogo = $newPath;
                        break;

                    case 'cover_image':
                        $newCoverImage = $newPath;
                        break;

                    case 'dashboard_background':
                        $newDashboardBackground = $newPath;
                        break;
                }
            }

            if ($uploadError !== '') {

                foreach ($uploadedPaths as $path) {
                    delete_old_user_image($path, $userId);
                }

                $message = $uploadError;
                $messageType = 'error';

            } else {

                try {

                    $pdo->beginTransaction();

                    $saveQuery = $pdo->prepare("
                        INSERT INTO business_profiles
                        (
                            user_id,
                            business_name,
                            business_type,
                            phone,
                            email,
                            location,
                            business_logo,
                            cover_image,
                            dashboard_background
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)

                        ON DUPLICATE KEY UPDATE
                            business_name = VALUES(business_name),
                            business_type = VALUES(business_type),
                            phone = VALUES(phone),
                            email = VALUES(email),
                            location = VALUES(location),
                            business_logo = VALUES(business_logo),
                            cover_image = VALUES(cover_image),
                            dashboard_background = VALUES(dashboard_background)
                    ");

                    $saveQuery->execute([
                        $userId,
                        $businessName,
                        $businessType,
                        $phone,
                        $email,
                        $location,
                        $newBusinessLogo,
                        $newCoverImage,
                        $newDashboardBackground
                    ]);

                    $userUpdate = $pdo->prepare("
                        UPDATE users
                        SET profile_picture = ?, theme = ?
                        WHERE id = ?
                    ");

                    $userUpdate->execute([
                        $newProfilePicture,
                        $newTheme,
                        $userId
                    ]);

                    $pdo->commit();

                    // Delete replaced images only after successful database save.
                    if (
                        $profilePicture &&
                        $profilePicture !== $newProfilePicture
                    ) {
                        delete_old_user_image($profilePicture, $userId);
                    }

                    if (
                        $businessLogo &&
                        $businessLogo !== $newBusinessLogo
                    ) {
                        delete_old_user_image($businessLogo, $userId);
                    }

                    if (
                        $coverImage &&
                        $coverImage !== $newCoverImage
                    ) {
                        delete_old_user_image($coverImage, $userId);
                    }

                    if (
                        $dashboardBackground &&
                        $dashboardBackground !== $newDashboardBackground
                    ) {
                        delete_old_user_image($dashboardBackground, $userId);
                    }

                    $profilePicture = $newProfilePicture;
                    $businessLogo = $newBusinessLogo;
                    $coverImage = $newCoverImage;
                    $dashboardBackground = $newDashboardBackground;
                    $theme = $newTheme;

                    $message = 'Your BizTrack settings were saved successfully!';
                    $messageType = 'success';

                } catch (Throwable $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    foreach ($uploadedPaths as $path) {
                        delete_old_user_image($path, $userId);
                    }

                    error_log('BizTrack settings error: ' . $exception->getMessage());

                    $message = 'Could not save your settings. Please try again.';
                    $messageType = 'error';
                }
            }
        }
        }
    }
}

// Reload saved business profile.
$profileQuery = $pdo->prepare("
    SELECT *
    FROM business_profiles
    WHERE user_id = ?
");

$profileQuery->execute([$userId]);
$profile = $profileQuery->fetch(PDO::FETCH_ASSOC);

if ($profile) {
    $businessName = $profile['business_name'] ?? '';
    $businessType = $profile['business_type'] ?? '';
    $phone = $profile['phone'] ?? '';
    $email = $profile['email'] ?? '';
    $location = $profile['location'] ?? '';

    $businessLogo = $profile['business_logo'] ?? null;
    $coverImage = $profile['cover_image'] ?? null;
    $dashboardBackground = $profile['dashboard_background'] ?? null;
}

// Reload saved user preferences.
$userQuery = $pdo->prepare("
    SELECT profile_picture, theme
    FROM users
    WHERE id = ?
");

$userQuery->execute([$userId]);
$userSettings = $userQuery->fetch(PDO::FETCH_ASSOC);

if ($userSettings) {
    $profilePicture = $userSettings['profile_picture'] ?? null;
    $theme = $userSettings['theme'] ?? 'light';
}

if (!in_array($theme, ['light', 'dark'], true)) {
    $theme = 'light';
}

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

<body data-theme="<?php echo e($theme); ?>">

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

<main class="main-content" data-theme="<?php echo e($theme); ?>">

<style>
/* SETTINGS PAGE REDESIGN */

.main-content {
    width: 100%;
    min-width: 0;
}

.main-content > .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    margin-bottom: 25px;
}

.main-content > .header h1 {
    color: #17365d;
    font-size: 27px;
    font-weight: 750;
    margin-bottom: 6px;
}

.main-content > .header p {
    color: #64748b;
    font-size: 14px;
}

.main-content > .header a {
    color: #3867d6;
    text-decoration: none;
    font-weight: 600;
}

.settings-card {
    width: 100%;
    max-width: 1100px;
    box-sizing: border-box;
    background: #ffffff;
    padding: 30px;
    border: 1px solid #e8edf5;
    border-radius: 18px;
    margin-top: 20px;
    box-shadow: 0 6px 24px rgba(15, 40, 75, 0.06);
}

.settings-card h2 {
    margin-bottom: 8px;
    color: #17365d;
    font-size: 21px;
    font-weight: 750;
}

.settings-description {
    color: #64748b;
    margin-bottom: 28px;
    line-height: 1.6;
    font-size: 14px;
}

.settings-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.settings-form .form-group {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

.settings-form .form-group label {
    font-weight: 650;
    color: #263449;
    font-size: 14px;
}

.settings-form input,
.settings-form select {
    padding: 13px 14px;
    border: 1px solid #dce3ed;
    border-radius: 10px;
    width: 100%;
    box-sizing: border-box;
    font-size: 14px;
    color: #263449;
    background: #ffffff;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.settings-form input[type="file"] {
    background: #f8fafc;
    padding: 12px;
    cursor: pointer;
}

.settings-form input:focus,
.settings-form select:focus {
    outline: none;
    border-color: #3867d6;
    box-shadow: 0 0 0 3px rgba(56, 103, 214, 0.12);
}

.settings-section {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    border: 1px solid #e8edf4;
    background: #fbfcfe;
    padding: 24px;
    border-radius: 14px;
    margin-top: 8px;
}

.settings-section h3 {
    grid-column: 1 / -1;
    margin: 0;
    color: #17365d;
    font-size: 17px;
    font-weight: 750;
}

.settings-section-description {
    grid-column: 1 / -1;
    color: #64748b;
    font-size: 13px;
    margin: -12px 0 0;
    line-height: 1.6;
}

.settings-section .form-group {
    grid-column: 1 / -1;
}

.settings-section .image-preview + .form-group {
    margin-top: 0;
}

.image-preview {
    width: 115px;
    height: 115px;
    object-fit: cover;
    border-radius: 14px;
    border: 1px solid #dce3ed;
    background: #f1f5f9;
    margin-bottom: 5px;
}

.image-preview.round {
    border-radius: 50%;
}

.cover-preview {
    width: 100%;
    max-width: 480px;
    height: 155px;
    border-radius: 12px;
}

.settings-action-button {
    padding: 12px 20px;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    margin-top: 10px;
    margin-right: 8px;
}

.remove-button {
    background: #fee2e2;
    color: #b91c1c;
}

.restore-button {
    background: #e2e8f0;
    color: #334155;
}

.settings-action-button:hover {
    filter: brightness(0.96);
}

.save-button {
    grid-column: 1 / -1;
    background: linear-gradient(135deg, #3867d6, #2852b5);
    color: white;
    padding: 15px 28px;
    border: none;
    border-radius: 11px;
    cursor: pointer;
    font-size: 15px;
    font-weight: 700;
    margin-top: 5px;
    transition: transform 0.2s, box-shadow 0.2s;
}

.save-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(56, 103, 214, 0.2);
}

.settings-message {
    max-width: 1100px;
    box-sizing: border-box;
    padding: 15px 18px;
    border-radius: 11px;
    margin-top: 20px;
    font-size: 14px;
    font-weight: 600;
}

.settings-message.success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.settings-message.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.settings-hint {
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}

.main-content[data-theme="dark"] .settings-card {
    background: #172337;
    border-color: #293950;
}

.main-content[data-theme="dark"] .settings-card h2,
.main-content[data-theme="dark"] .settings-section h3,
.main-content[data-theme="dark"] > .header h1 {
    color: #e5edf8;
}

.main-content[data-theme="dark"] .settings-description,
.main-content[data-theme="dark"] .settings-section-description,
.main-content[data-theme="dark"] .settings-hint,
.main-content[data-theme="dark"] > .header p {
    color: #a8b7ca;
}

.main-content[data-theme="dark"] .settings-form .form-group label {
    color: #dce6f3;
}

.main-content[data-theme="dark"] .settings-form input,
.main-content[data-theme="dark"] .settings-form select {
    background: #101c2e;
    border-color: #34465f;
    color: #e5edf8;
}

.main-content[data-theme="dark"] .settings-form input[type="file"] {
    background: #1c2a40;
}

.main-content[data-theme="dark"] .settings-section {
    background: #1c2a40;
    border-color: #34465f;
}

.main-content[data-theme="dark"] .image-preview {
    border-color: #34465f;
    background: #101c2e;
}

@media (max-width: 750px) {
    .settings-card {
        padding: 22px;
    }

    .settings-form {
        grid-template-columns: 1fr;
    }

    .settings-section {
        grid-template-columns: 1fr;
        padding: 18px;
    }

    .main-content > .header h1 {
        font-size: 23px;
    }
}

@media (max-width: 480px) {
    .settings-card {
        padding: 17px;
        border-radius: 13px;
    }

    .settings-section {
        padding: 15px;
    }

    .cover-preview {
        height: 120px;
    }

    .settings-action-button {
    padding: 12px 20px;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    margin-top: 10px;
    margin-right: 8px;
}

.remove-button {
    background: #fee2e2;
    color: #b91c1c;
}

.restore-button {
    background: #e2e8f0;
    color: #334155;
}

.settings-action-button:hover {
    filter: brightness(0.96);
}

.save-button {
        width: 100%;
    }
}
</style>

<header class="header">

    <div>
        <h1>Business Settings</h1>
        <p>Personalize your BizTrack account and business profile.</p>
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
        Manage your business information and the details displayed in BizTrack.
    </p>

    <form
        method="POST"
        action="settings.php"
        class="settings-form"
        data-spa-form
        enctype="multipart/form-data"
    >

        <input type="hidden" name="settings_action" id="settings_action" value="">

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

        <div class="settings-section">

            <h3>Personalization</h3>

            <p class="settings-section-description">
                Customize how your BizTrack account looks.
            </p>

            <div class="form-group">
                <label for="theme">Dashboard Appearance</label>

                <select id="theme" name="theme">
                    <option value="light" <?php echo $theme === 'light' ? 'selected' : ''; ?>>
                        Light Mode
                    </option>

                    <option value="dark" <?php echo $theme === 'dark' ? 'selected' : ''; ?>>
                        Dark Mode
                    </option>
                </select>

                <span class="settings-hint">
                    Your selected preference will be saved to your account.
                </span>
            </div>

        </div>

        <div class="settings-section">

            <h3>Profile Picture</h3>

            <p class="settings-section-description">
                Upload a personal picture for your BizTrack account.
            </p>

            <?php if ($profilePicture): ?>
                <img
                    src="../<?php echo e($profilePicture); ?>"
                    alt="Profile picture"
                    class="image-preview round"
                >
            <?php endif; ?>
            <?php if ($profilePicture): ?>
                <button type="submit" class="settings-action-button remove-button" formnovalidate
                    onclick="if (!confirm('Remove your profile picture?')) return false; document.getElementById('settings_action').value='remove_profile_picture';">
                    Remove Profile Picture
                </button>
            <?php endif; ?>

            <div class="form-group">
                <label for="profile_picture">Choose Profile Picture</label>

                <input
                    type="file"
                    id="profile_picture"
                    name="profile_picture"
                    accept="image/jpeg,image/png,image/webp"
                >

                <span class="settings-hint">JPEG, PNG or WebP. Maximum 3 MB.</span>
            </div>

        </div>

        <div class="settings-section">

            <h3>Business Branding</h3>

            <p class="settings-section-description">
                Add your business logo and cover image.
            </p>

            <?php if ($businessLogo): ?>
                <img
                    src="../<?php echo e($businessLogo); ?>"
                    alt="Business logo"
                    class="image-preview"
                >
            <?php endif; ?>

            <div class="form-group">
                <label for="business_logo">Business Logo</label>

                <input
                    type="file"
                    id="business_logo"
                    name="business_logo"
                    accept="image/jpeg,image/png,image/webp"
                >

                <span class="settings-hint">JPEG, PNG or WebP. Maximum 3 MB.</span>
            </div>

            <?php if ($coverImage): ?>
                <img
                    src="../<?php echo e($coverImage); ?>"
                    alt="Business cover"
                    class="image-preview cover-preview"
                >
            <?php endif; ?>
            <?php if ($coverImage): ?>
                <button type="submit" class="settings-action-button remove-button" formnovalidate
                    onclick="if (!confirm('Remove your business cover image?')) return false; document.getElementById('settings_action').value='remove_cover_image';">
                    Remove Cover Image
                </button>
            <?php endif; ?>

            <div class="form-group">
                <label for="cover_image">Business Cover Image</label>

                <input
                    type="file"
                    id="cover_image"
                    name="cover_image"
                    accept="image/jpeg,image/png,image/webp"
                >

                <span class="settings-hint">JPEG, PNG or WebP. Maximum 3 MB.</span>
            </div>

        </div>

        <div class="settings-section">

            <h3>Dashboard Background</h3>

            <p class="settings-section-description">
                Choose an image to personalize your dashboard background.
            </p>

            <?php if ($dashboardBackground): ?>
                <img
                    src="../<?php echo e($dashboardBackground); ?>"
                    alt="Dashboard background"
                    class="image-preview cover-preview"
                >
            <?php endif; ?>

            <div class="form-group">
                <label for="dashboard_background">Choose Dashboard Background</label>

                <input
                    type="file"
                    id="dashboard_background"
                    name="dashboard_background"
                    accept="image/jpeg,image/png,image/webp"
                >

                <span class="settings-hint">JPEG, PNG or WebP. Maximum 3 MB.</span>
            </div>

        </div>

        <button type="submit" class="settings-action-button restore-button" formnovalidate
            onclick="if (!confirm('Restore defaults? This will switch to Light Mode and remove the business logo and cover image. Your business details, profile picture and dashboard background will remain unchanged.')) return false; document.getElementById('settings_action').value='restore_defaults';">
            Restore to Defaults
        </button>

        <button type="submit" class="save-button">
            Save All Settings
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
