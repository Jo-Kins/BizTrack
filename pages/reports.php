
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$today = date('Y-m-d');
$currentMonth = date('Y-m');

$reportType = $_GET['report_type'] ?? 'monthly';
$message = '';

/*
|--------------------------------------------------------------------------
| User details and theme
|--------------------------------------------------------------------------
*/

$userQuery = $pdo->prepare("
    SELECT name, theme
    FROM users
    WHERE id = ?
");
$userQuery->execute([$userId]);
$user = $userQuery->fetch(PDO::FETCH_ASSOC);

$userName = $user['name'] ?? 'BizTrack User';
$theme = $user['theme'] ?? 'light';

if (!in_array($theme, ['light', 'dark'], true)) {
    $theme = 'light';
}

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function biztrack_valid_date($date): bool
{
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $parts = explode('-', $date);

    return checkdate(
        (int) $parts[1],
        (int) $parts[2],
        (int) $parts[0]
    );
}

function report_money($amount): string
{
    return 'KSh ' . number_format((float) $amount, 2);
}

function report_percentage($part, $total): float
{
    if ((float) $total <= 0) {
        return 0;
    }

    return ((float) $part / (float) $total) * 100;
}

/*
|--------------------------------------------------------------------------
| Reporting period
|--------------------------------------------------------------------------
*/

$startDate = date('Y-m-01');
$endDate = $today;

$selectedMonth = $_GET['month'] ?? $currentMonth;
$customStart = $_GET['start_date'] ?? $startDate;
$customEnd = $_GET['end_date'] ?? $today;

if (!in_array($reportType, ['monthly', 'custom'], true)) {
    $reportType = 'monthly';
}

if ($reportType === 'monthly') {

    if (preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {

        $monthParts = explode('-', $selectedMonth);

        if (
            checkdate(1, 1, (int) $monthParts[0]) &&
            (int) $monthParts[1] >= 1 &&
            (int) $monthParts[1] <= 12
        ) {
            $startDate = $selectedMonth . '-01';
            $endDate = date('Y-m-t', strtotime($startDate));
        } else {
            $message = 'Please select a valid month.';
        }

    } else {
        $message = 'Please select a valid month.';
    }

} else {

    if (
        biztrack_valid_date($customStart) &&
        biztrack_valid_date($customEnd) &&
        $customStart <= $customEnd
    ) {
        $startDate = $customStart;
        $endDate = $customEnd;
    } else {
        $message = 'Please enter valid dates. The start date must not be after the end date.';
    }
}

/*
|--------------------------------------------------------------------------
| Financial summary
|--------------------------------------------------------------------------
*/

$summaryQuery = $pdo->prepare("
    SELECT
        COALESCE(SUM(
            CASE WHEN transaction_type = 'income'
            THEN amount ELSE 0 END
        ), 0) AS total_income,

        COALESCE(SUM(
            CASE WHEN transaction_type = 'expense'
            THEN amount ELSE 0 END
        ), 0) AS total_expenses,

        COUNT(*) AS transaction_count

    FROM transactions
    WHERE user_id = ?
    AND transaction_date BETWEEN ? AND ?
");

$summaryQuery->execute([$userId, $startDate, $endDate]);

$summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);

$totalIncome = (float) $summary['total_income'];
$totalExpenses = (float) $summary['total_expenses'];
$balance = $totalIncome - $totalExpenses;
$transactionCount = (int) $summary['transaction_count'];

$profitMargin = $totalIncome > 0
    ? ($balance / $totalIncome) * 100
    : 0;

$expenseRatio = $totalIncome > 0
    ? ($totalExpenses / $totalIncome) * 100
    : 0;

/*
|--------------------------------------------------------------------------
| Income categories
|--------------------------------------------------------------------------
*/

$incomeCategoryQuery = $pdo->prepare("
    SELECT category, SUM(amount) AS category_total
    FROM transactions
    WHERE user_id = ?
    AND transaction_type = 'income'
    AND transaction_date BETWEEN ? AND ?
    GROUP BY category
    ORDER BY category_total DESC
");

$incomeCategoryQuery->execute([$userId, $startDate, $endDate]);

$incomeCategories = $incomeCategoryQuery->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Expense categories
|--------------------------------------------------------------------------
*/

$categoryQuery = $pdo->prepare("
    SELECT category, SUM(amount) AS category_total
    FROM transactions
    WHERE user_id = ?
    AND transaction_type = 'expense'
    AND transaction_date BETWEEN ? AND ?
    GROUP BY category
    ORDER BY category_total DESC
");

$categoryQuery->execute([$userId, $startDate, $endDate]);

$expenseCategories = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);

$topIncomeCategory = $incomeCategories[0] ?? null;
$topExpenseCategory = $expenseCategories[0] ?? null;

/*
|--------------------------------------------------------------------------
| Monthly performance: last six months
|--------------------------------------------------------------------------
*/

$monthlyQuery = $pdo->prepare("
    SELECT
        DATE_FORMAT(transaction_date, '%Y-%m') AS report_month,

        SUM(
            CASE WHEN transaction_type = 'income'
            THEN amount ELSE 0 END
        ) AS monthly_income,

        SUM(
            CASE WHEN transaction_type = 'expense'
            THEN amount ELSE 0 END
        ) AS monthly_expenses

    FROM transactions

    WHERE user_id = ?
    AND transaction_date >= DATE_SUB(
        DATE_FORMAT(CURDATE(), '%Y-%m-01'),
        INTERVAL 5 MONTH
    )
    AND transaction_date < DATE_ADD(
        DATE_FORMAT(CURDATE(), '%Y-%m-01'),
        INTERVAL 1 MONTH
    )

    GROUP BY DATE_FORMAT(transaction_date, '%Y-%m')
    ORDER BY report_month ASC
");

$monthlyQuery->execute([$userId]);

$monthlyResults = $monthlyQuery->fetchAll(PDO::FETCH_ASSOC);

$monthlyLabels = [];
$monthlyIncome = [];
$monthlyExpenses = [];
$monthlyProfit = [];

for ($i = 5; $i >= 0; $i--) {

    $monthDate = new DateTime('first day of this month');
    $monthDate->modify("-$i months");

    $monthKey = $monthDate->format('Y-m');

    $monthlyLabels[$monthKey] = $monthDate->format('M Y');
    $monthlyIncome[$monthKey] = 0;
    $monthlyExpenses[$monthKey] = 0;
    $monthlyProfit[$monthKey] = 0;
}

foreach ($monthlyResults as $row) {

    $monthKey = $row['report_month'];

    if (isset($monthlyIncome[$monthKey])) {

        $monthlyIncome[$monthKey] = (float) $row['monthly_income'];
        $monthlyExpenses[$monthKey] = (float) $row['monthly_expenses'];

        $monthlyProfit[$monthKey] =
            $monthlyIncome[$monthKey] - $monthlyExpenses[$monthKey];
    }
}

/*
|--------------------------------------------------------------------------
| Monthly totals and best/worst performance
|--------------------------------------------------------------------------
*/

$monthlyIncomeTotal = array_sum($monthlyIncome);
$monthlyExpenseTotal = array_sum($monthlyExpenses);
$monthlyProfitTotal = $monthlyIncomeTotal - $monthlyExpenseTotal;

$bestMonth = null;
$worstMonth = null;

foreach ($monthlyProfit as $month => $profit) {

    if ($bestMonth === null || $profit > $monthlyProfit[$bestMonth]) {
        $bestMonth = $month;
    }

    if ($worstMonth === null || $profit < $monthlyProfit[$worstMonth]) {
        $worstMonth = $month;
    }
}

/*
|--------------------------------------------------------------------------
| Financial insights
|--------------------------------------------------------------------------
*/

$insights = [];

if ($transactionCount === 0) {

    $insights[] = [
        'type' => 'info',
        'title' => 'No transactions yet',
        'description' => 'Add income and expenses to begin analysing your business performance.'
    ];

} else {

    if ($balance > 0) {

        $insights[] = [
            'type' => 'success',
            'title' => 'Positive financial result',
            'description' => 'Your business recorded a surplus of ' . report_money($balance) . ' during this reporting period.'
        ];

    } elseif ($balance < 0) {

        $insights[] = [
            'type' => 'warning',
            'title' => 'Expenses exceed income',
            'description' => 'Your business recorded a deficit of ' . report_money(abs($balance)) . '. Review spending and income sources.'
        ];

    } else {

        $insights[] = [
            'type' => 'info',
            'title' => 'Income equals expenses',
            'description' => 'Your income and expenses are currently equal for this reporting period.'
        ];
    }

    if ($totalIncome > 0 && $profitMargin > 0) {

        $insights[] = [
            'type' => 'success',
            'title' => 'Profit margin',
            'description' => 'Your net profit margin is ' . number_format($profitMargin, 1) . '%.'
        ];

    } elseif ($totalIncome > 0 && $profitMargin <= 0) {

        $insights[] = [
            'type' => 'warning',
            'title' => 'Review profitability',
            'description' => 'Your business has no positive profit margin in the selected period.'
        ];
    }

    if ($topIncomeCategory) {

        $insights[] = [
            'type' => 'info',
            'title' => 'Leading income category',
            'description' => $topIncomeCategory['category'] . ' generated ' .
                report_money($topIncomeCategory['category_total']) . '.'
        ];
    }

    if ($topExpenseCategory) {

        $insights[] = [
            'type' => 'warning',
            'title' => 'Highest expense category',
            'description' => $topExpenseCategory['category'] . ' accounted for ' .
                report_money($topExpenseCategory['category_total']) . ' in expenses.'
        ];
    }
}

/*
|--------------------------------------------------------------------------
| Chart data - preserve existing app.js data structure
|--------------------------------------------------------------------------
*/

$incomeExpenseLabels = ['Income', 'Expenses'];
$incomeExpenseData = [$totalIncome, $totalExpenses];

$categoryLabels = [];
$categoryData = [];

foreach ($expenseCategories as $category) {
    $categoryLabels[] = $category['category'];
    $categoryData[] = (float) $category['category_total'];
}

$monthlyChartLabels = array_values($monthlyLabels);
$monthlyIncomeData = array_values($monthlyIncome);
$monthlyExpenseData = array_values($monthlyExpenses);

$reportTitle = $reportType === 'monthly'
    ? 'Monthly Financial Report'
    : 'Custom Date-Range Financial Report';

$chartData = [
    'incomeExpenseLabels' => $incomeExpenseLabels,
    'incomeExpenseData' => $incomeExpenseData,
    'categoryLabels' => $categoryLabels,
    'categoryData' => $categoryData,
    'monthlyLabels' => $monthlyChartLabels,
    'monthlyIncome' => $monthlyIncomeData,
    'monthlyExpenses' => $monthlyExpenseData
];

?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Business Analytics</title>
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
        <a href="reports.php" class="active">Reports</a>
        <a href="settings.php">Settings</a>
        <a href="../logout.php">Logout</a>
    </nav>

</aside>
<?php endif; ?>

<main class="main-content" data-report-page data-theme="<?php echo e($theme); ?>">

<style>
/* REPORT PAGE DESIGN */

.report-page {
    color: var(--text);
}

.report-section,
.analytics-card,
.insight-card {
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
    padding: 22px;
    border-radius: 16px;
    margin-bottom: 22px;
    box-shadow: var(--shadow);
}

.report-section h2,
.analytics-card h2 {
    margin: 0 0 18px;
    color: var(--text);
    font-size: 18px;
}

.report-form {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: end;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
    flex: 1;
    min-width: 180px;
}

.form-group label {
    font-weight: 600;
    color: var(--text);
}

.form-group input {
    padding: 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface-alt);
    color: var(--text);
}

.report-form button,
.pdf-button {
    padding: 12px 20px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.report-form button:hover,
.pdf-button:hover {
    background: var(--primary-dark);
}

.report-message {
    color: #e05252;
    margin-bottom: 18px;
}

.period-label {
    color: var(--muted);
    margin-bottom: 18px;
}

.report-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 17px;
    margin-bottom: 24px;
}

.report-card {
    background: var(--surface);
    border: 1px solid var(--border);
    padding: 21px;
    border-radius: 15px;
    box-shadow: var(--shadow);
    min-width: 0;
}

.report-card p {
    color: var(--muted);
    margin-bottom: 10px;
    font-size: 13px;
}

.report-card h2 {
    font-size: 21px;
    color: var(--text);
    overflow-wrap: anywhere;
}

.income-value {
    color: #16a36a !important;
}

.expense-value {
    color: #e05252 !important;
}

.profit-value {
    color: var(--primary) !important;
}

.margin-value {
    color: #8b65d6 !important;
}

.analytics-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.analytics-category {
    margin-bottom: 19px;
}

.analytics-category:last-child {
    margin-bottom: 0;
}

.analytics-category-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
    font-size: 13px;
}

.analytics-category-heading strong {
    color: var(--text);
}

.analytics-category-heading span {
    color: var(--muted);
    text-align: right;
}

.analytics-progress {
    height: 10px;
    background: var(--surface-alt);
    border-radius: 20px;
    overflow: hidden;
}

.analytics-progress-fill {
    height: 100%;
    border-radius: 20px;
    background: linear-gradient(90deg, #2368c4, #65a5ff);
}

.analytics-progress-fill.expense-fill {
    background: linear-gradient(90deg, #d84b5b, #f38a94);
}

.empty-report {
    color: var(--muted);
    padding: 15px 0;
    line-height: 1.6;
}

.charts-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.chart-card {
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
    padding: 22px;
    border-radius: 16px;
    min-width: 0;
    box-shadow: var(--shadow);
}

.chart-card h2 {
    font-size: 17px;
    margin-bottom: 20px;
    color: var(--text);
}

.chart-container {
    position: relative;
    height: 290px;
    width: 100%;
}

.insights-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.insight-card {
    margin: 0;
    padding: 18px;
    border-left: 4px solid var(--primary);
    box-shadow: none;
}

.insight-card.success {
    border-left-color: #16a36a;
}

.insight-card.warning {
    border-left-color: #e05252;
}

.insight-card.info {
    border-left-color: #3989e8;
}

.insight-card h3 {
    color: var(--text);
    font-size: 14px;
    margin: 0 0 8px;
}

.insight-card p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.6;
    margin: 0;
}

.performance-table-wrapper {
    overflow-x: auto;
}

.performance-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 560px;
}

.performance-table th,
.performance-table td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
}

.performance-table th {
    color: var(--muted);
    font-weight: 700;
}

.performance-table td {
    color: var(--text);
}

.performance-table tr:last-child td {
    border-bottom: none;
}

.report-heading {
    display: none;
}

@media(max-width: 750px) {
    .analytics-grid,
    .charts-grid,
    .insights-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 600px) {
    .report-form {
        flex-direction: column;
        align-items: stretch;
    }

    .form-group {
        width: 100%;
    }

    .chart-container {
        height: 250px;
    }

    .report-section,
    .analytics-card,
    .chart-card {
        padding: 16px;
    }
}

/* PRINT / PDF */

@media print {

    @page {
        size: A4;
        margin: 15mm;
    }

    body {
        background: white !important;
        color: #222 !important;
        font-size: 12px;
    }

    .sidebar,
    .header,
    .report-form,
    .pdf-button,
    .report-message {
        display: none !important;
    }

    .container,
    .main-content {
        display: block !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .report-heading {
        display: block !important;
        text-align: center;
        margin-bottom: 25px;
    }

    .report-heading h1 {
        color: #2368c4;
        font-size: 25px;
    }

    .report-section,
    .report-card,
    .analytics-card,
    .chart-card,
    .insight-card {
        background: white !important;
        color: #222 !important;
        box-shadow: none !important;
        border: 1px solid #ddd;
        break-inside: avoid;
    }

    .report-cards {
        grid-template-columns: repeat(2, 1fr) !important;
    }

    .charts-grid,
    .analytics-grid,
    .insights-grid {
        grid-template-columns: 1fr 1fr !important;
    }

    .chart-container {
        height: 220px !important;
    }

    .performance-table td,
    .performance-table th {
        color: #222 !important;
    }
}

/* REPORT VISUAL UPGRADE */

.report-page {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
}

.report-page > .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    padding: 22px 25px;
    margin-bottom: 25px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow);
}

.report-page > .header h1 {
    margin: 0 0 6px;
    font-size: 25px;
    color: var(--text);
}

.report-page > .header p {
    margin: 0;
    color: var(--muted);
    font-size: 14px;
}

.report-page > h2 {
    margin: 28px 0 15px;
    color: var(--text);
    font-size: 21px;
    font-weight: 700;
}

.report-section {
    padding: 25px;
    margin-bottom: 22px;
    border-radius: 17px;
}

.report-section h2,
.analytics-card h2,
.chart-card h2 {
    font-weight: 700;
    letter-spacing: -0.2px;
}

.report-form {
    gap: 16px;
}

.form-group input {
    min-height: 45px;
    font-size: 14px;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.form-group input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(56, 103, 214, 0.12);
}

.report-form button,
.pdf-button {
    min-height: 45px;
    transition: transform 0.2s, background 0.2s;
}

.report-form button:hover,
.pdf-button:hover {
    transform: translateY(-2px);
}

.pdf-button {
    margin-bottom: 22px;
}

.report-cards {
    gap: 18px;
}

.report-card {
    position: relative;
    overflow: hidden;
    border-radius: 16px;
    padding: 23px;
    transition: transform 0.2s, box-shadow 0.2s;
}

.report-card:hover {
    transform: translateY(-3px);
}

.report-card:nth-child(1) {
    border-top: 4px solid #16a36a;
}

.report-card:nth-child(2) {
    border-top: 4px solid #e05252;
}

.report-card:nth-child(3) {
    border-top: 4px solid var(--primary);
}

.report-card:nth-child(4) {
    border-top: 4px solid #8b65d6;
}

.report-card:nth-child(5) {
    border-top: 4px solid #3989e8;
}

.report-card p {
    font-weight: 600;
    font-size: 13px;
    margin-bottom: 13px;
}

.report-card h2 {
    margin: 0;
    font-size: clamp(19px, 2vw, 25px);
    font-weight: 750;
}

.analytics-card,
.chart-card {
    border-radius: 17px;
    padding: 24px;
}

.analytics-card h2,
.chart-card h2 {
    padding-bottom: 13px;
    border-bottom: 1px solid var(--border);
}

.analytics-category {
    margin-bottom: 22px;
}

.analytics-category-heading {
    font-size: 14px;
}

.analytics-progress {
    height: 11px;
}

.insights-grid {
    gap: 17px;
}

.insight-card {
    border-radius: 13px;
    padding: 21px;
}

.insight-card h3 {
    font-size: 15px;
}

.insight-card p {
    font-size: 14px;
}

.charts-grid {
    align-items: stretch;
    gap: 20px;
}

.chart-card {
    transition: transform 0.2s, box-shadow 0.2s;
}

.chart-card:hover {
    transform: translateY(-2px);
}

.chart-container {
    height: 300px;
}

.performance-table-wrapper {
    border: 1px solid var(--border);
    border-radius: 12px;
}

.performance-table {
    border-collapse: separate;
    border-spacing: 0;
}

.performance-table th {
    background: var(--surface-alt);
    padding: 16px 14px;
}

.performance-table td {
    padding: 15px 14px;
}

.performance-table tbody tr:hover {
    background: var(--surface-alt);
}

.performance-table tfoot {
    background: var(--surface-alt);
}

.performance-table tfoot th {
    font-weight: 750;
}

.report-page .analytics-card > h3 {
    font-size: 22px;
    margin: 15px 0 10px;
}

.report-page .analytics-card > p {
    color: var(--muted);
    line-height: 1.6;
}

@media (max-width: 900px) {
    .report-cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .charts-grid {
        grid-template-columns: 1fr 1fr;
    }

    .charts-grid .chart-card:last-child {
        grid-column: 1 / -1;
    }
}

@media (max-width: 600px) {
    .report-page > .header {
        padding: 18px;
    }

    .report-page > .header h1 {
        font-size: 21px;
    }

    .report-section,
    .analytics-card,
    .chart-card {
        padding: 17px;
    }

    .report-cards {
        grid-template-columns: 1fr 1fr;
        gap: 11px;
    }

    .report-card {
        padding: 16px;
    }

    .report-card p {
        font-size: 12px;
    }

    .report-card h2 {
        font-size: 17px;
    }

    .chart-container {
        height: 240px;
    }

    .charts-grid {
        grid-template-columns: 1fr;
    }

    .charts-grid .chart-card:last-child {
        grid-column: auto;
    }

    .performance-table th,
    .performance-table td {
        padding: 11px;
        font-size: 12px;
    }
}

@media print {
    .report-page {
        max-width: none;
    }

    .report-card,
    .chart-card {
        transform: none !important;
    }

    .report-page > .header {
        display: none !important;
    }

    .performance-table-wrapper {
        overflow: visible;
    }
}

/* END REPORT VISUAL UPGRADE */

</style>

<div class="report-page">

<header class="header">
    <div>
        <h1>Business Analytics</h1>
        <p>Understand your business financial performance.</p>
    </div>

    <div>
        <strong><?php echo e($userName); ?></strong>
        |
        <a href="../logout.php">Logout</a>
    </div>
</header>

<?php if ($message): ?>
    <p class="report-message"><?php echo e($message); ?></p>
<?php endif; ?>

<div class="report-heading">
    <h1>BizTrack</h1>
    <h2><?php echo e($reportTitle); ?></h2>
    <p>Business Financial Management System</p>
    <p>Prepared for: <?php echo e($userName); ?></p>
    <p>
        Reporting period:
        <?php echo e($startDate); ?> to <?php echo e($endDate); ?>
    </p>
    <p>Generated on: <?php echo date('d M Y'); ?></p>
</div>

<button
    type="button"
    class="pdf-button"
    id="downloadReportPdf"
>
    Download PDF Report
</button>

<!-- REPORT FILTERS -->

<section class="report-section">
    <h2>Monthly Report</h2>

    <form
        method="GET"
        action="reports.php"
        class="report-form"
        data-spa-form
    >
        <input type="hidden" name="report_type" value="monthly">

        <div class="form-group">
            <label for="month">Select Month</label>

            <input
                type="month"
                id="month"
                name="month"
                value="<?php echo e($selectedMonth); ?>"
                required
            >
        </div>

        <button type="submit">Generate Monthly Report</button>
    </form>
</section>

<section class="report-section">
    <h2>Custom Date-Range Report</h2>

    <form
        method="GET"
        action="reports.php"
        class="report-form"
        data-spa-form
    >
        <input type="hidden" name="report_type" value="custom">

        <div class="form-group">
            <label for="start_date">Start Date</label>

            <input
                type="date"
                id="start_date"
                name="start_date"
                value="<?php echo e($customStart); ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="end_date">End Date</label>

            <input
                type="date"
                id="end_date"
                name="end_date"
                value="<?php echo e($customEnd); ?>"
                required
            >
        </div>

        <button type="submit">Generate Custom Report</button>
    </form>
</section>

<!-- FINANCIAL SUMMARY -->

<h2>Financial Summary</h2>

<p class="period-label">
    Reporting period:
    <?php echo e($startDate); ?> to <?php echo e($endDate); ?>
</p>

<div class="report-cards">

    <div class="report-card">
        <p>Total Income</p>
        <h2 class="income-value">
            <?php echo report_money($totalIncome); ?>
        </h2>
    </div>

    <div class="report-card">
        <p>Total Expenses</p>
        <h2 class="expense-value">
            <?php echo report_money($totalExpenses); ?>
        </h2>
    </div>

    <div class="report-card">
        <p>Net Profit / Loss</p>
        <h2 class="<?php echo $balance >= 0 ? 'profit-value' : 'expense-value'; ?>">
            <?php echo report_money($balance); ?>
        </h2>
    </div>

    <div class="report-card">
        <p>Profit Margin</p>
        <h2 class="margin-value">
            <?php echo number_format($profitMargin, 1); ?>%
        </h2>
    </div>

    <div class="report-card">
        <p>Number of Transactions</p>
        <h2><?php echo number_format($transactionCount); ?></h2>
    </div>

</div>

<!-- FINANCIAL INSIGHTS -->

<h2>Financial Insights</h2>

<div class="insights-grid">

    <?php foreach ($insights as $insight): ?>

        <div class="insight-card <?php echo e($insight['type']); ?>">

            <h3><?php echo e($insight['title']); ?></h3>

            <p><?php echo e($insight['description']); ?></p>

        </div>

    <?php endforeach; ?>

</div>

<!-- CATEGORY ANALYSIS -->

<h2>Category Analysis</h2>

<div class="analytics-grid">

    <section class="analytics-card">

        <h2>Income by Category</h2>

        <?php if (count($incomeCategories) > 0): ?>

            <?php foreach ($incomeCategories as $category): ?>

                <?php
                $percentage = report_percentage(
                    $category['category_total'],
                    $totalIncome
                );
                ?>

                <div class="analytics-category">

                    <div class="analytics-category-heading">
                        <strong><?php echo e($category['category']); ?></strong>

                        <span>
                            <?php echo report_money($category['category_total']); ?>
                            (<?php echo number_format($percentage, 1); ?>%)
                        </span>
                    </div>

                    <div class="analytics-progress">
                        <div
                            class="analytics-progress-fill"
                            style="width:<?php echo min(100, $percentage); ?>%;"
                        ></div>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty-report">
                No income categories recorded during this period.
            </p>

        <?php endif; ?>

    </section>

    <section class="analytics-card">

        <h2>Expenses by Category</h2>

        <?php if (count($expenseCategories) > 0): ?>

            <?php foreach ($expenseCategories as $category): ?>

                <?php
                $percentage = report_percentage(
                    $category['category_total'],
                    $totalExpenses
                );
                ?>

                <div class="analytics-category">

                    <div class="analytics-category-heading">
                        <strong><?php echo e($category['category']); ?></strong>

                        <span>
                            <?php echo report_money($category['category_total']); ?>
                            (<?php echo number_format($percentage, 1); ?>%)
                        </span>
                    </div>

                    <div class="analytics-progress">
                        <div
                            class="analytics-progress-fill expense-fill"
                            style="width:<?php echo min(100, $percentage); ?>%;"
                        ></div>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty-report">
                No expense categories recorded during this period.
            </p>

        <?php endif; ?>

    </section>

</div>

<!-- CHARTS -->

<h2>Financial Charts</h2>

<div class="charts-grid">

    <div class="chart-card">
        <h2>Income vs Expenses</h2>

        <div class="chart-container">
            <canvas id="incomeExpenseChart"></canvas>
        </div>
    </div>

    <div class="chart-card">
        <h2>Expenses by Category</h2>

        <div class="chart-container">
            <canvas id="expenseCategoryChart"></canvas>
        </div>

        <?php if (count($expenseCategories) === 0): ?>
            <p class="empty-report">
                No expense categories available for this period.
            </p>
        <?php endif; ?>
    </div>

    <div class="chart-card">
        <h2>Monthly Financial Performance</h2>

        <div class="chart-container">
            <canvas id="monthlyPerformanceChart"></canvas>
        </div>
    </div>

</div>

<!-- SIX-MONTH PERFORMANCE TABLE -->

<section class="report-section">

    <h2>Six-Month Performance Comparison</h2>

    <p class="period-label">
        Monthly income, expenses and net profit/loss.
    </p>

    <div class="performance-table-wrapper">

        <table class="performance-table">

            <thead>
                <tr>
                    <th>Month</th>
                    <th>Income</th>
                    <th>Expenses</th>
                    <th>Net Profit / Loss</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($monthlyLabels as $month => $label): ?>

                    <?php $profit = $monthlyProfit[$month]; ?>

                    <tr>

                        <td><?php echo e($label); ?></td>

                        <td class="income-value">
                            <?php echo report_money($monthlyIncome[$month]); ?>
                        </td>

                        <td class="expense-value">
                            <?php echo report_money($monthlyExpenses[$month]); ?>
                        </td>

                        <td class="<?php echo $profit >= 0 ? 'income-value' : 'expense-value'; ?>">
                            <?php echo report_money($profit); ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

            <tfoot>
                <tr>
                    <th>Six-Month Total</th>

                    <th class="income-value">
                        <?php echo report_money($monthlyIncomeTotal); ?>
                    </th>

                    <th class="expense-value">
                        <?php echo report_money($monthlyExpenseTotal); ?>
                    </th>

                    <th class="<?php echo $monthlyProfitTotal >= 0 ? 'income-value' : 'expense-value'; ?>">
                        <?php echo report_money($monthlyProfitTotal); ?>
                    </th>
                </tr>
            </tfoot>

        </table>

    </div>

</section>

<!-- TOP PERFORMERS -->

<div class="analytics-grid">

    <section class="analytics-card">

        <h2>Top Income Category</h2>

        <?php if ($topIncomeCategory): ?>

            <h3 class="income-value">
                <?php echo e($topIncomeCategory['category']); ?>
            </h3>

            <p>
                Generated
                <?php echo report_money($topIncomeCategory['category_total']); ?>
            </p>

        <?php else: ?>

            <p class="empty-report">No income category data available.</p>

        <?php endif; ?>

    </section>

    <section class="analytics-card">

        <h2>Highest Expense Category</h2>

        <?php if ($topExpenseCategory): ?>

            <h3 class="expense-value">
                <?php echo e($topExpenseCategory['category']); ?>
            </h3>

            <p>
                Accounted for
                <?php echo report_money($topExpenseCategory['category_total']); ?>
            </p>

        <?php else: ?>

            <p class="empty-report">No expense category data available.</p>

        <?php endif; ?>

    </section>

</div>

<!-- CHART DATA FOR EXISTING SPA JAVASCRIPT -->

<script type="application/json" id="biztrack-report-chart-data"><?php
echo json_encode(
    $chartData,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
?></script>

</div>

</main>

<?php if (!$isAjax): ?>
</div>

<script src="../assets/js/app.js"></script>

</body>
</html>
<?php endif; ?>
