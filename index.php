
<?php
require_once __DIR__ . '/config/auth.php';
require_login();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/categories.php';

$userId = current_user_id();

/*
|--------------------------------------------------------------------------
| User and business information
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Financial totals
|--------------------------------------------------------------------------
*/

$incomeQuery = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM transactions
    WHERE transaction_type = 'income'
    AND user_id = ?
");
$incomeQuery->execute([$userId]);
$totalIncome = (float) $incomeQuery->fetchColumn();

$expenseQuery = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM transactions
    WHERE transaction_type = 'expense'
    AND user_id = ?
");
$expenseQuery->execute([$userId]);
$totalExpenses = (float) $expenseQuery->fetchColumn();

$balance = $totalIncome - $totalExpenses;

/*
|--------------------------------------------------------------------------
| Monthly financial summaries for the current year
|--------------------------------------------------------------------------
*/

$currentYear = (int) date('Y');

$monthNames = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December'
];

$monthlyIncome = array_fill(1, 12, 0);
$monthlyExpenses = array_fill(1, 12, 0);

$monthlyQuery = $pdo->prepare("
    SELECT
        MONTH(transaction_date) AS month_number,
        transaction_type,
        SUM(amount) AS total
    FROM transactions
    WHERE user_id = ?
    AND YEAR(transaction_date) = ?
    GROUP BY MONTH(transaction_date), transaction_type
    ORDER BY month_number
");

$monthlyQuery->execute([$userId, $currentYear]);
$monthlyResults = $monthlyQuery->fetchAll(PDO::FETCH_ASSOC);

foreach ($monthlyResults as $row) {
    $monthNumber = (int) $row['month_number'];
    $amount = (float) $row['total'];

    if ($monthNumber >= 1 && $monthNumber <= 12) {
        if ($row['transaction_type'] === 'income') {
            $monthlyIncome[$monthNumber] = $amount;
        } elseif ($row['transaction_type'] === 'expense') {
            $monthlyExpenses[$monthNumber] = $amount;
        }
    }
}

$chartMaximum = max(
    1,
    max($monthlyIncome),
    max($monthlyExpenses)
);

/*
|--------------------------------------------------------------------------
| Recent transactions
|--------------------------------------------------------------------------
*/

$transactionQuery = $pdo->prepare("
    SELECT *
    FROM transactions
    WHERE user_id = ?
    ORDER BY transaction_date DESC, id DESC
    LIMIT 10
");

$transactionQuery->execute([$userId]);
$transactions = $transactionQuery->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Display helpers
|--------------------------------------------------------------------------
*/

function dashboard_money($amount): string
{
    return 'KSh ' . number_format((float) $amount, 2);
}

/*
|--------------------------------------------------------------------------
| Custom dashboard background
|--------------------------------------------------------------------------
*/

$backgroundStyle = '';

if (!empty($dashboardBackground)) {
    if ($theme === 'dark') {
        $overlay = 'linear-gradient(rgba(16, 24, 39, 0.88), rgba(16, 24, 39, 0.88))';
    } else {
        $overlay = 'linear-gradient(rgba(255, 255, 255, 0.88), rgba(255, 255, 255, 0.88))';
    }

    $backgroundStyle = 'background-image: ' . $overlay .
        ', url("' . e($dashboardBackground) . '");' .
        'background-size: cover;' .
        'background-position: center;' .
        'background-attachment: fixed;';
}

$coverStyle = '';

if (!empty($coverImage)) {
    $coverStyle = "background-image: linear-gradient(90deg, rgba(0,0,0,.72), rgba(0,0,0,.12)), url('" .
        e($coverImage) . "');";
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
/* =========================================================
   DASHBOARD PREMIUM DESIGN
========================================================= */

.dashboard-background-content {
    min-height: 100%;
    padding-bottom: 35px;
}

.dashboard-welcome {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}

.dashboard-user {
    display: flex;
    align-items: center;
    gap: 12px;
}

.dashboard-user img,
.dashboard-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid var(--primary);
}

.dashboard-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--primary);
    color: white;
    font-weight: 700;
    font-size: 20px;
}

.dashboard-user-name {
    color: var(--text);
    font-weight: 700;
}

.dashboard-user-role {
    color: var(--muted);
    font-size: 12px;
    margin-top: 3px;
}

.dashboard-cover {
    width: 100%;
    min-height: 180px;
    margin: 25px 0;
    border-radius: 18px;
    overflow: hidden;
    display: flex;
    align-items: flex-end;
    background: linear-gradient(120deg, #164e91, #3989d8, #72b7ed);
    background-size: cover;
    background-position: center;
    box-shadow: 0 10px 28px rgba(0,0,0,.13);
}

.dashboard-cover-content {
    width: 100%;
    padding: 25px;
    color: white;
    background: linear-gradient(transparent, rgba(0,0,0,.7));
}

.dashboard-cover-content h2 {
    color: white;
    font-size: 26px;
    margin: 0 0 7px;
}

.dashboard-cover-content p {
    color: white;
    margin: 0;
    opacity: .95;
}

/* =========================================================
   FINANCIAL SUMMARY CARDS
========================================================= */

.dashboard-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    margin: 25px 0;
}

.dashboard-stat-card {
    position: relative;
    overflow: hidden;
    padding: 23px;
    border-radius: 18px;
    background: var(--surface);
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    min-height: 155px;
}

.dashboard-stat-card::after {
    content: "";
    position: absolute;
    width: 120px;
    height: 120px;
    right: -35px;
    bottom: -50px;
    border-radius: 50%;
    background: var(--stat-glow);
    opacity: .12;
}

.dashboard-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.dashboard-stat-label {
    color: var(--muted);
    font-size: 14px;
    font-weight: 600;
}

.dashboard-stat-icon {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    font-size: 21px;
    background: var(--stat-glow);
}

.dashboard-stat-value {
    font-size: clamp(20px, 2.3vw, 27px);
    font-weight: 800;
    margin-top: 19px;
    color: var(--text);
    overflow-wrap: anywhere;
}

.dashboard-stat-note {
    font-size: 12px;
    color: var(--muted);
    margin-top: 7px;
}

.stat-income {
    --stat-glow: #16a36a;
}

.stat-expense {
    --stat-glow: #e45b67;
}

.stat-balance {
    --stat-glow: #3989e8;
}

.stat-income .dashboard-stat-value {
    color: #16a36a;
}

.stat-expense .dashboard-stat-value {
    color: #e45b67;
}

.stat-balance .dashboard-stat-value {
    color: var(--primary);
}

/* =========================================================
   MONTHLY CHART
========================================================= */

.dashboard-panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 18px;
    padding: 23px;
    box-shadow: var(--shadow);
    margin: 25px 0;
}

.dashboard-panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.dashboard-panel-heading h2 {
    color: var(--text);
    font-size: 19px;
    margin: 0;
}

.dashboard-panel-heading p {
    color: var(--muted);
    font-size: 12px;
    margin: 5px 0 0;
}

.dashboard-chart-legend {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    font-size: 12px;
    color: var(--muted);
}

.chart-legend-item {
    display: flex;
    align-items: center;
    gap: 6px;
}

.chart-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    display: inline-block;
}

.chart-income-dot {
    background: #16a36a;
}

.chart-expense-dot {
    background: #e45b67;
}

.dashboard-month-list {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.dashboard-month-row {
    display: grid;
    grid-template-columns: 85px minmax(0, 1fr);
    gap: 14px;
    align-items: center;
}

.dashboard-month-name {
    color: var(--muted);
    font-size: 12px;
    font-weight: 600;
}

.dashboard-month-bars {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.dashboard-bar-track {
    width: 100%;
    height: 9px;
    background: var(--surface-alt);
    border-radius: 20px;
    overflow: hidden;
}

.dashboard-bar {
    height: 100%;
    min-width: 0;
    border-radius: 20px;
    transition: width .4s ease;
}

.dashboard-bar-income {
    background: linear-gradient(90deg, #0d9660, #37c98b);
}

.dashboard-bar-expense {
    background: linear-gradient(90deg, #dc4656, #fa8290);
}

.dashboard-month-values {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    font-size: 11px;
    color: var(--muted);
    margin-top: 3px;
}

.dashboard-empty-chart {
    padding: 30px;
    text-align: center;
    color: var(--muted);
    background: var(--surface-alt);
    border-radius: 12px;
}

/* =========================================================
   RECENT TRANSACTIONS
========================================================= */

.dashboard-transactions {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 18px;
    padding: 23px;
    box-shadow: var(--shadow);
    margin: 25px 0;
}

.dashboard-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.dashboard-transactions table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

.dashboard-transactions th {
    text-align: left;
    padding: 14px 12px;
    color: var(--muted);
    font-size: 12px;
    border-bottom: 1px solid var(--border);
}

.dashboard-transactions td {
    padding: 14px 12px;
    border-bottom: 1px solid var(--border);
    color: var(--text);
    font-size: 13px;
}

.dashboard-transactions tbody tr:last-child td {
    border-bottom: none;
}

.dashboard-transactions tbody tr:hover {
    background: var(--surface-alt);
}

.dashboard-type {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.dashboard-type-income {
    color: #0d9660;
    background: rgba(22,163,106,.12);
}

.dashboard-type-expense {
    color: #dc4656;
    background: rgba(228,91,103,.12);
}

.dashboard-amount-income {
    color: #16a36a !important;
    font-weight: 700;
}

.dashboard-amount-expense {
    color: #e45b67 !important;
    font-weight: 700;
}

.dashboard-empty-transactions {
    padding: 30px;
    text-align: center;
    color: var(--muted);
}

.dashboard-empty-transactions p {
    margin: 8px 0;
}

.dashboard-quick-link {
    color: var(--primary);
    font-weight: 700;
    text-decoration: none;
    font-size: 13px;
}

.dashboard-quick-link:hover {
    text-decoration: underline;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media (max-width: 900px) {
    .dashboard-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .dashboard-summary {
        grid-template-columns: 1fr;
        gap: 13px;
    }

    .dashboard-stat-card {
        min-height: 130px;
    }

    .dashboard-cover {
        min-height: 140px;
    }

    .dashboard-cover-content {
        padding: 18px;
    }

    .dashboard-cover-content h2 {
        font-size: 21px;
    }

    .dashboard-panel,
    .dashboard-transactions {
        padding: 16px;
    }

    .dashboard-month-row {
        grid-template-columns: 65px minmax(0, 1fr);
        gap: 8px;
    }

    .dashboard-month-name {
        font-size: 11px;
    }

    .dashboard-month-values {
        font-size: 10px;
    }
}

/* =========================================================
   BIZTRACK DASHBOARD VISUAL REFINEMENT
========================================================= */

.dashboard-background-content {
    padding: 10px 5px 45px;
}

.dashboard-welcome {
    padding: 12px 5px;
    margin-bottom: 8px;
}

.dashboard-cover {
    min-height: 205px;
    border-radius: 20px;
    margin: 20px 0 28px;
    box-shadow: 0 12px 30px rgba(25, 75, 140, .16);
}

.dashboard-cover-content {
    padding: 30px;
}

.dashboard-cover-content h2 {
    font-size: clamp(23px, 3vw, 30px);
    font-weight: 800;
    letter-spacing: -.5px;
}

.dashboard-summary {
    gap: 22px;
    margin: 28px 0;
}

.dashboard-stat-card {
    min-height: 165px;
    padding: 25px;
    border-radius: 20px;
    transition: transform .2s ease, box-shadow .2s ease;
}

.dashboard-stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 14px 30px rgba(0, 0, 0, .09);
}

.dashboard-stat-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 5px;
    height: 100%;
    background: var(--stat-glow);
}

.dashboard-stat-icon {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    font-size: 20px;
}

.dashboard-stat-value {
    margin-top: 22px;
    letter-spacing: -.6px;
}

.dashboard-panel,
.dashboard-transactions {
    border-radius: 20px;
    padding: 26px;
    margin: 28px 0;
    box-shadow: 0 5px 20px rgba(25, 45, 75, .055);
    transition: box-shadow .2s ease;
}

.dashboard-panel-heading {
    margin-bottom: 25px;
}

.dashboard-panel-heading h2 {
    font-size: 20px;
    font-weight: 750;
    letter-spacing: -.3px;
}

.dashboard-month-list {
    gap: 19px;
}

.dashboard-month-row {
    grid-template-columns: 75px minmax(0, 1fr);
    gap: 18px;
}

.dashboard-month-name {
    font-size: 13px;
    font-weight: 700;
}

.dashboard-bar-track {
    height: 11px;
    background: var(--surface-alt);
    border-radius: 20px;
}

.dashboard-bar {
    border-radius: 20px;
}

.dashboard-month-values {
    font-size: 11px;
    margin-top: 5px;
}

.dashboard-transactions th {
    padding: 16px 14px;
    font-size: 11px;
    font-weight: 750;
    text-transform: uppercase;
    letter-spacing: .45px;
}

.dashboard-transactions td {
    padding: 16px 14px;
    font-size: 13px;
}

.dashboard-transactions tbody tr {
    transition: background .2s ease;
}

.dashboard-type {
    padding: 6px 11px;
    font-size: 11px;
    letter-spacing: .2px;
}

.dashboard-quick-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 9px 13px;
    border-radius: 9px;
    background: var(--surface-alt);
    transition: background .2s ease, color .2s ease;
}

.dashboard-quick-link:hover {
    background: var(--primary);
    color: #fff;
    text-decoration: none;
}

.dashboard-empty-chart,
.dashboard-empty-transactions {
    border-radius: 14px;
    padding: 35px 20px;
}

@media (max-width: 900px) {
    .dashboard-summary {
        gap: 15px;
    }
}

@media (max-width: 600px) {
    .dashboard-background-content {
        padding: 5px 0 30px;
    }

    .dashboard-cover {
        min-height: 155px;
        margin: 18px 0 22px;
    }

    .dashboard-cover-content {
        padding: 20px;
    }

    .dashboard-summary {
        gap: 13px;
        margin: 20px 0;
    }

    .dashboard-stat-card {
        min-height: 135px;
        padding: 20px;
    }

    .dashboard-panel,
    .dashboard-transactions {
        padding: 17px;
        margin: 20px 0;
        border-radius: 16px;
    }

    .dashboard-month-row {
        grid-template-columns: 55px minmax(0, 1fr);
        gap: 9px;
    }

    .dashboard-month-values {
        font-size: 10px;
    }
}

</style>
</head>

<body data-theme="<?php echo e($theme); ?>">

<div class="container">
<!-- SIDEBAR TOGGLE BUTTON -->
    <button
        type="button"
        class="sidebar-toggle"
        id="sidebarToggle"
        aria-label="Open navigation"
        aria-controls="mainSidebar"
        aria-expanded="false"
    >
        <span>&#9776;</span>
    </button>

    <!-- SIDEBAR BACKDROP -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- SIDEBAR -->
    <aside class="sidebar" id="mainSidebar" aria-hidden="true">

        <!-- OWNER PROFILE -->
        <div class="sidebar-owner-profile">

            <?php if (!empty($profilePicture)): ?>
                <img
                    src="<?php echo e($profilePicture); ?>"
                    alt="Owner Profile Picture"
                    class="sidebar-owner-picture"
                >
            <?php else: ?>
                <div class="sidebar-owner-placeholder">
                    <?php echo e(strtoupper(substr($userName, 0, 1))); ?>
                </div>
            <?php endif; ?>

            <div class="sidebar-owner-details">
                <strong><?php echo e($userName); ?></strong>
                <span>Business Owner</span>
            </div>

        </div>

        <!-- NAVIGATION -->
        <nav class="sidebar-navigation" aria-label="Main navigation">

            <a href="index.php" class="active">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="2"/><rect x="13" y="3" width="8" height="5" rx="2"/><rect x="13" y="10" width="8" height="11" rx="2"/><rect x="3" y="13" width="8" height="8" rx="2"/></svg>
                <span>Dashboard</span>
            </a>

            <a href="pages/income.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17l6-6 4 4 8-9"/><path d="M15 6h6v6"/></svg>
                <span>Income</span>
            </a>

            <a href="pages/expenses.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 10h18M16 15h2"/></svg>
                <span>Expenses</span>
            </a>

            <a href="pages/transactions.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h7"/></svg>
                <span>Transactions</span>
            </a>

            <a href="pages/reports.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
                <span>Reports</span>
            </a>

            <a href="pages/insights.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18h6M10 22h4M8 14a7 7 0 1 1 8 0c-1 .8-1 2-1 2h-6s0-1.2-1-2z"/></svg>
                <span>Business Insights</span>
            </a>

            <a href="pages/settings.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-1.8 1.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5v.1h-2.6v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1-1.8-1.8.1-.1A1.7 1.7 0 0 0 8 15a1.7 1.7 0 0 0-1.5-1H6.4v-2.6h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1 1.8-1.8.1.1a1.7 1.7 0 0 0 1.9.3 1.7 1.7 0 0 0 1-1.5v-.1H15v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1 1.8 1.8-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.5 1h.1V14h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
                <span>Settings</span>
            </a>

            <a href="logout.php" class="sidebar-logout">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
                <span>Logout</span>
            </a>

        </nav>

    </aside>

    <!-- MAIN CONTENT -->
    <main
        class="main-content"
        data-theme="<?php echo e($theme); ?>"
        style="<?php echo $backgroundStyle; ?>"
    >

        <div class="dashboard-background-content">

            <!-- HEADER -->
            <header class="header dashboard-welcome">

                <div style="display:flex;align-items:center;gap:15px;">

                    <?php if (!empty($businessLogo)): ?>
                        <img
                            src="<?php echo e($businessLogo); ?>"
                            alt="Business Logo"
                            style="width:60px;height:60px;object-fit:cover;border-radius:12px;background:white;padding:4px;"
                        >
                    <?php endif; ?>

                    <div>
                        <h1>Dashboard</h1>
                        <p><?php echo e($businessName); ?></p>
                    </div>

                </div>

                <div class="dashboard-user">

                    <?php if (!empty($profilePicture)): ?>

                        <img
                            src="<?php echo e($profilePicture); ?>"
                            alt="Profile Picture"
                        >

                    <?php else: ?>

                        <div class="dashboard-avatar">
                            <?php echo e(strtoupper(substr($userName, 0, 1))); ?>
                        </div>

                    <?php endif; ?>

                    <div>
                        <div class="dashboard-user-name">
                            <?php echo e($userName); ?>
                        </div>

                        <div class="dashboard-user-role">
                            Business Owner
                        </div>
                    </div>

                </div>

            </header>

            <!-- BUSINESS COVER -->
            <section
                class="dashboard-cover"
                style="<?php echo $coverStyle; ?>"
            >

                <div class="dashboard-cover-content">

                    <h2><?php echo e($businessName); ?></h2>

                    <p>
                        Welcome to your business financial dashboard.
                    </p>

                </div>

            </section>

            <!-- FINANCIAL SUMMARY -->
            <section class="dashboard-summary">

                <div class="dashboard-stat-card stat-income">

                    <div class="dashboard-stat-top">
                        <span class="dashboard-stat-label">
                            Total Income
                        </span>

                        <span class="dashboard-stat-icon">
                            &#128176;
                        </span>
                    </div>

                    <div class="dashboard-stat-value">
                        <?php echo dashboard_money($totalIncome); ?>
                    </div>

                    <div class="dashboard-stat-note">
                        All recorded business income
                    </div>

                </div>

                <div class="dashboard-stat-card stat-expense">

                    <div class="dashboard-stat-top">
                        <span class="dashboard-stat-label">
                            Total Expenses
                        </span>

                        <span class="dashboard-stat-icon">
                            &#128176;
                        </span>
                    </div>

                    <div class="dashboard-stat-value">
                        <?php echo dashboard_money($totalExpenses); ?>
                    </div>

                    <div class="dashboard-stat-note">
                        All recorded business expenses
                    </div>

                </div>

                <div class="dashboard-stat-card stat-balance">

                    <div class="dashboard-stat-top">
                        <span class="dashboard-stat-label">
                            Available Balance
                        </span>

                        <span class="dashboard-stat-icon">
                            KSh
                        </span>
                    </div>

                    <div class="dashboard-stat-value">
                        <?php echo dashboard_money($balance); ?>
                    </div>

                    <div class="dashboard-stat-note">
                        Income minus expenses
                    </div>

                </div>

            </section>

            <!-- MONTHLY FINANCIAL CHART -->
            <section class="dashboard-panel">

                <div class="dashboard-panel-heading">

                    <div>
                        <h2>Financial Overview</h2>

                        <p>
                            Monthly income and expenses for <?php echo $currentYear; ?>
                        </p>
                    </div>

                    <div class="dashboard-chart-legend">

                        <span class="chart-legend-item">
                            <span class="chart-dot chart-income-dot"></span>
                            Income
                        </span>

                        <span class="chart-legend-item">
                            <span class="chart-dot chart-expense-dot"></span>
                            Expenses
                        </span>

                    </div>

                </div>

                <?php if (count($monthlyResults) > 0): ?>

                    <div class="dashboard-month-list">

                        <?php foreach ($monthNames as $monthNumber => $monthName): ?>

                            <?php
                            $incomeValue = $monthlyIncome[$monthNumber];
                            $expenseValue = $monthlyExpenses[$monthNumber];

                            $incomeWidth = ($incomeValue / $chartMaximum) * 100;
                            $expenseWidth = ($expenseValue / $chartMaximum) * 100;
                            ?>

                            <div class="dashboard-month-row">

                                <div class="dashboard-month-name">
                                    <?php echo e(substr($monthName, 0, 3)); ?>
                                </div>

                                <div class="dashboard-month-bars">

                                    <div class="dashboard-bar-track">
                                        <div
                                            class="dashboard-bar dashboard-bar-income"
                                            style="width:<?php echo $incomeWidth; ?>%;"
                                        ></div>
                                    </div>

                                    <div class="dashboard-bar-track">
                                        <div
                                            class="dashboard-bar dashboard-bar-expense"
                                            style="width:<?php echo $expenseWidth; ?>%;"
                                        ></div>
                                    </div>

                                    <div class="dashboard-month-values">
                                        <span>
                                            Income: <?php echo dashboard_money($incomeValue); ?>
                                        </span>

                                        <span>
                                            Expenses: <?php echo dashboard_money($expenseValue); ?>
                                        </span>
                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="dashboard-empty-chart">
                        <p>No financial records found for <?php echo $currentYear; ?>.</p>
                        <p>Start recording income and expenses to see your monthly chart.</p>
                    </div>

                <?php endif; ?>

            </section>

            <!-- RECENT TRANSACTIONS -->
            <section class="dashboard-transactions">

                <div class="dashboard-panel-heading">

                    <div>
                        <h2>Recent Transactions</h2>

                        <p>Your latest 10 financial records</p>
                    </div>

                    <a
                        href="pages/transactions.php"
                        class="dashboard-quick-link"
                    >
                        View All &#8594;
                    </a>

                </div>

                <?php if (count($transactions) > 0): ?>

                    <div class="dashboard-table-wrapper">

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

                                <?php foreach ($transactions as $transaction): ?>

                                    <?php
                                    $isIncome = $transaction['transaction_type'] === 'income';
                                    ?>

                                    <tr>

                                        <td>
                                            <?php echo e($transaction['transaction_date']); ?>
                                        </td>

                                        <td>
                                            <?php echo e($transaction['description'] ?? ''); ?>
                                        </td>

                                        <td>
                                            <?php echo category_badge($transaction['category']); ?>
                                        </td>

                                        <td>

                                            <?php if ($isIncome): ?>

                                                <span class="dashboard-type dashboard-type-income">
                                                    Income
                                                </span>

                                            <?php else: ?>

                                                <span class="dashboard-type dashboard-type-expense">
                                                    Expense
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="<?php echo $isIncome ? 'dashboard-amount-income' : 'dashboard-amount-expense'; ?>">

                                            <?php echo dashboard_money($transaction['amount']); ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="dashboard-empty-transactions">

                        <p>No transactions recorded yet.</p>

                        <p>
                            Start by adding your first income or expense.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

        </div>

    </main>

</div>

<script src="assets/js/app.js"></script>

</body>
</html>



