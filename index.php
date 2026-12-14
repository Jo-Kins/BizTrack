
<?php
require_once __DIR__ . '/config/auth.php';
require_login();

require_once __DIR__ . '/config/database.php';

$userId = current_user_id();

// Get user details
$userQuery = $pdo->prepare("
    SELECT name, profile_picture, theme
    FROM users
    WHERE id = ?
");
$userQuery->execute([$userId]);
$user = $userQuery->fetch(PDO::FETCH_ASSOC);

$userName = $user['name'] ?? 'BizTrack User';
$profilePicture = $user['profile_picture'] ?? null;
$theme = $user['theme'] ?? 'light';

if (!in_array($theme, ['light', 'dark'], true)) {
    $theme = 'light';
}

// Get business details and uploaded images
$businessQuery = $pdo->prepare("
    SELECT business_name, business_logo, cover_image, dashboard_background
    FROM business_profiles
    WHERE user_id = ?
    LIMIT 1
");
$businessQuery->execute([$userId]);
$business = $businessQuery->fetch(PDO::FETCH_ASSOC);

$businessName = $business['business_name'] ?? 'My Business';
$businessLogo = $business['business_logo'] ?? null;
$coverImage = $business['cover_image'] ?? null;
$dashboardBackground = $business['dashboard_background'] ?? null;

// Calculate total income
$incomeQuery = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM transactions
    WHERE transaction_type = 'income'
    AND user_id = ?
");
$incomeQuery->execute([$userId]);
$totalIncome = $incomeQuery->fetchColumn();

// Calculate total expenses
$expenseQuery = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM transactions
    WHERE transaction_type = 'expense'
    AND user_id = ?
");
$expenseQuery->execute([$userId]);
$totalExpenses = $expenseQuery->fetchColumn();

// Calculate balance
$balance = $totalIncome - $totalExpenses;

// Get recent transactions
$transactionQuery = $pdo->prepare("
    SELECT *
    FROM transactions
    WHERE user_id = ?
    ORDER BY transaction_date DESC, id DESC
    LIMIT 10
");
$transactionQuery->execute([$userId]);
$transactions = $transactionQuery->fetchAll(PDO::FETCH_ASSOC);

function money($amount) {
    return 'KSh ' . number_format((float)$amount, 2);
}

// Dashboard background styling
$backgroundStyle = '';

if (!empty($dashboardBackground)) {
    if ($theme === 'dark') {
        $overlay = 'linear-gradient(rgba(16, 24, 39, 0.88), rgba(16, 24, 39, 0.88))';
    } else {
        $overlay = 'linear-gradient(rgba(255, 255, 255, 0.88), rgba(255, 255, 255, 0.88))';
    }

    $backgroundStyle = 'background-image: ' . $overlay . ', url("' . e($dashboardBackground) . '"); background-size: cover; background-position: center; background-attachment: fixed;';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BizTrack | Dashboard</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .dashboard-cover {
            width: 100%;
            min-height: 175px;
            margin: 20px 0;
            border-radius: 16px;
            overflow: hidden;
            display: flex;
            align-items: flex-end;
            background: linear-gradient(120deg, #164e91, #3989d8, #72b7ed);
            background-size: cover;
            background-position: center;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
        }

        .dashboard-cover-content {
            width: 100%;
            padding: 24px;
            color: white;
            background: linear-gradient(transparent, rgba(0, 0, 0, 0.65));
        }

        .dashboard-cover-content h2 {
            margin: 0 0 6px;
            color: white;
            font-size: 25px;
        }

        .dashboard-cover-content p {
            margin: 0;
            color: white;
            opacity: 0.95;
        }

        .dashboard-background-content {
            min-height: 100%;
        }

        @media (max-width: 600px) {
            .dashboard-cover {
                min-height: 135px;
            }

            .dashboard-cover-content {
                padding: 18px;
            }

            .dashboard-cover-content h2 {
                font-size: 20px;
            }
        }
    </style>
</head>

<body data-theme="<?php echo e($theme); ?>">

<div class="container">

    <aside class="sidebar">

        <div class="logo">Biz<span>Track</span></div>

        <nav>
            <a href="index.php" class="active">Dashboard</a>
            <a href="pages/income.php">Income</a>
            <a href="pages/expenses.php">Expenses</a>
            <a href="pages/transactions.php">Transactions</a>
            <a href="pages/reports.php">Reports</a>
            <a href="pages/settings.php">Settings</a>
            <a href="logout.php">Logout</a>
        </nav>

    </aside>

    <main
        class="main-content"
        data-theme="<?php echo e($theme); ?>"
        style="<?php echo $backgroundStyle; ?>"
    >

        <div class="dashboard-background-content">

            <header class="header">

                <div style="display:flex; align-items:center; gap:15px;">

                    <?php if (!empty($businessLogo)): ?>

                        <img
                            src="<?php echo e($businessLogo); ?>"
                            alt="Business Logo"
                            style="width:65px;height:65px;object-fit:cover;border-radius:12px;background:white;padding:4px;"
                        >

                    <?php endif; ?>

                    <div>
                        <h1>Dashboard</h1>
                        <p><?php echo e($businessName); ?></p>
                    </div>

                </div>

                <div style="display:flex;align-items:center;gap:12px;">

                    <?php if (!empty($profilePicture)): ?>

                        <img
                            src="<?php echo e($profilePicture); ?>"
                            alt="Profile Picture"
                            style="width:48px;height:48px;object-fit:cover;border-radius:50%;border:2px solid #2368c4;"
                        >

                    <?php else: ?>

                        <div style="width:48px;height:48px;border-radius:50%;background:#2368c4;color:white;display:flex;align-items:center;justify-content:center;font-weight:bold;">
                            <?php echo e(strtoupper(substr($userName, 0, 1))); ?>
                        </div>

                    <?php endif; ?>

                    <div>
                        <strong><?php echo e($userName); ?></strong>
                        <p style="font-size:12px;color:var(--muted);">
                            Business Owner
                        </p>
                    </div>

                </div>

            </header>

            <!-- Dashboard Cover Image -->
            <section
                class="dashboard-cover"
                <?php if (!empty($coverImage)): ?>
                    style="background-image: url('<?php echo e($coverImage); ?>');"
                <?php endif; ?>
            >

                <div class="dashboard-cover-content">
                    <h2><?php echo e($businessName); ?></h2>
                    <p>Welcome to your business financial dashboard.</p>
                </div>

            </section>

            <!-- Financial Summary -->
            <section class="cards">

                <div class="card">
                    <p>Total Income</p>
                    <h2 class="income">
                        <?php echo money($totalIncome); ?>
                    </h2>
                </div>

                <div class="card">
                    <p>Total Expenses</p>
                    <h2 class="expense">
                        <?php echo money($totalExpenses); ?>
                    </h2>
                </div>

                <div class="card">
                    <p>Available Balance</p>
                    <h2 class="balance">
                        <?php echo money($balance); ?>
                    </h2>
                </div>

            </section>

            <!-- Recent Transactions -->
            <section class="transactions">

                <h2>Recent Transactions</h2>

                <table>

                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>Amount</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($transactions) > 0): ?>

                        <?php foreach ($transactions as $transaction): ?>

                            <tr>

                                <td>
                                    <?php echo e($transaction['transaction_date']); ?>
                                </td>

                                <td>
                                    <?php echo e($transaction['description'] ?? ''); ?>
                                </td>

                                <td>
                                    <?php echo e($transaction['category']); ?>
                                </td>

                                <td>
                                    <?php echo e(ucfirst($transaction['transaction_type'])); ?>
                                </td>

                                <td class="<?php echo $transaction['transaction_type'] === 'income' ? 'income' : 'expense'; ?>">
                                    <?php echo money($transaction['amount']); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5">
                                No transactions recorded yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </section>

        </div>

    </main>

</div>

<script src="assets/js/app.js"></script>

</body>
</html>
