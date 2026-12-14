
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();

$today = date('Y-m-d');
$currentMonth = date('Y-m');

$reportType = $_GET['report_type'] ?? 'monthly';
$message = '';

function biztrack_valid_date($date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $parts = explode('-', $date);

    return checkdate(
        (int)$parts[1],
        (int)$parts[2],
        (int)$parts[0]
    );
}

function report_money($amount)
{
    return 'KSh ' . number_format((float)$amount, 2);
}

// Default reporting period
$startDate = date('Y-m-01');
$endDate = $today;

$selectedMonth = $_GET['month'] ?? $currentMonth;
$customStart = $_GET['start_date'] ?? $startDate;
$customEnd = $_GET['end_date'] ?? $today;

if (!in_array($reportType, ['monthly', 'custom'], true)) {
    $reportType = 'monthly';
}

// Validate monthly report
if ($reportType === 'monthly') {

    if (preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {

        $monthParts = explode('-', $selectedMonth);

        if (
            checkdate(1, 1, (int)$monthParts[0]) &&
            (int)$monthParts[1] >= 1 &&
            (int)$monthParts[1] <= 12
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

// Financial summary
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

$totalIncome = (float)$summary['total_income'];
$totalExpenses = (float)$summary['total_expenses'];
$balance = $totalIncome - $totalExpenses;
$transactionCount = (int)$summary['transaction_count'];

// Expenses by category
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

// Monthly performance: last six months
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

for ($i = 5; $i >= 0; $i--) {

    $monthDate = new DateTime('first day of this month');
    $monthDate->modify("-$i months");

    $monthKey = $monthDate->format('Y-m');

    $monthlyLabels[$monthKey] = $monthDate->format('M Y');
    $monthlyIncome[$monthKey] = 0;
    $monthlyExpenses[$monthKey] = 0;
}

foreach ($monthlyResults as $row) {

    $monthKey = $row['report_month'];

    if (isset($monthlyIncome[$monthKey])) {
        $monthlyIncome[$monthKey] = (float)$row['monthly_income'];
        $monthlyExpenses[$monthKey] = (float)$row['monthly_expenses'];
    }
}

// Chart data
$incomeExpenseLabels = ['Income', 'Expenses'];
$incomeExpenseData = [$totalIncome, $totalExpenses];

$categoryLabels = [];
$categoryData = [];

foreach ($expenseCategories as $category) {
    $categoryLabels[] = $category['category'];
    $categoryData[] = (float)$category['category_total'];
}

$monthlyChartLabels = array_values($monthlyLabels);
$monthlyIncomeData = array_values($monthlyIncome);
$monthlyExpenseData = array_values($monthlyExpenses);

$reportTitle = $reportType === 'monthly'
    ? 'Monthly Financial Report'
    : 'Custom Date-Range Financial Report';

$userName = $_SESSION['user_name'] ?? 'BizTrack User';

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>BizTrack | Financial Reports</title>

<link rel="stylesheet" href="../assets/css/style.css">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

.report-section {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 25px;
}

.report-section h2 {
    margin-bottom: 18px;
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
}

.form-group input {
    padding: 12px;
    border: 1px solid #dce3ed;
    border-radius: 7px;
}

.report-form button {
    padding: 12px 22px;
    background: #2368c4;
    color: white;
    border: none;
    border-radius: 7px;
    cursor: pointer;
}

.report-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.report-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
}

.report-card p {
    color: #64748b;
    margin-bottom: 10px;
}

.report-card h2 {
    font-size: 21px;
}

.income-value {
    color: #16a36a;
}

.expense-value {
    color: #e05252;
}

.profit-value {
    color: #2368c4;
}

.report-message {
    color: #e05252;
    margin-bottom: 18px;
}

.period-label {
    color: #64748b;
    margin-bottom: 20px;
}

.category-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 14px 0;
    border-bottom: 1px solid #edf0f5;
}

.empty-report {
    color: #64748b;
    padding: 15px 0;
}

.charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.chart-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    min-width: 0;
}

.chart-card h2 {
    font-size: 18px;
    margin-bottom: 20px;
}

.chart-container {
    position: relative;
    height: 300px;
    width: 100%;
}

.pdf-button {
    background: #2368c4;
    color: white;
    border: none;
    padding: 13px 22px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 15px;
    margin-bottom: 25px;
}

.pdf-button:hover {
    background: #174f9b;
}

.report-heading {
    display: none;
}

@media(max-width: 600px) {

    .report-form {
        flex-direction: column;
        align-items: stretch;
    }

    .form-group {
        width: 100%;
    }

    .charts-grid {
        grid-template-columns: 1fr;
    }

    .chart-container {
        height: 260px;
    }
}

/* PDF / PRINT STYLING */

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
        margin-bottom: 8px;
    }

    .report-section,
    .report-card,
    .chart-card {
        box-shadow: none !important;
        border: 1px solid #ddd;
        break-inside: avoid;
    }

    .report-cards {
        grid-template-columns: repeat(2, 1fr) !important;
    }

    .charts-grid {
        grid-template-columns: 1fr 1fr !important;
    }

    .chart-card {
        break-inside: avoid;
    }

    .chart-container {
        height: 230px !important;
    }

    a {
        text-decoration: none;
        color: black;
    }

}

</style>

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
<a href="reports.php" class="active">Reports</a>
<a href="#">Settings</a>
</nav>

</aside>

<main class="main-content">

<header class="header">

<div>
<h1>Financial Reports</h1>
<p>Analyze your business financial performance.</p>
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

<!-- PDF REPORT HEADING -->

<div class="report-heading">

<h1>BizTrack</h1>

<h2><?php echo e($reportTitle); ?></h2>

<p>Business Financial Management System</p>

<p>Prepared for: <?php echo e($userName); ?></p>

<p>
Reporting period:
<?php echo e($startDate); ?>
to
<?php echo e($endDate); ?>
</p>

<p>Generated on: <?php echo date('d M Y'); ?></p>

</div>

<!-- PDF DOWNLOAD BUTTON -->

<button type="button" class="pdf-button" onclick="downloadPDF()">
Download PDF Report
</button>

<!-- MONTHLY REPORT -->

<section class="report-section">

<h2>Monthly Report</h2>

<form method="GET" class="report-form">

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

<!-- CUSTOM DATE RANGE -->

<section class="report-section">

<h2>Custom Date-Range Report</h2>

<form method="GET" class="report-form">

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

<section>

<h2>Report Summary</h2>

<p class="period-label">
Reporting period:
<?php echo e($startDate); ?>
to
<?php echo e($endDate); ?>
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
<p>Number of Transactions</p>
<h2><?php echo number_format($transactionCount); ?></h2>
</div>

</div>

</section>

<!-- FINANCIAL CHARTS -->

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

<!-- EXPENSE BREAKDOWN -->

<section class="report-section">

<h2>Expenses by Category</h2>

<?php if (count($expenseCategories) > 0): ?>

<?php foreach ($expenseCategories as $category): ?>

<div class="category-row">

<strong><?php echo e($category['category']); ?></strong>

<span class="expense-value">
<?php echo report_money($category['category_total']); ?>
</span>

</div>

<?php endforeach; ?>

<?php else: ?>

<p class="empty-report">
No expenses recorded during this reporting period.
</p>

<?php endif; ?>

</section>

</main>

</div>

<script>

// Chart data from PHP

const incomeExpenseLabels = <?php echo json_encode($incomeExpenseLabels); ?>;
const incomeExpenseData = <?php echo json_encode($incomeExpenseData); ?>;

const categoryLabels = <?php echo json_encode($categoryLabels); ?>;
const categoryData = <?php echo json_encode($categoryData); ?>;

const monthlyLabels = <?php echo json_encode($monthlyChartLabels); ?>;
const monthlyIncome = <?php echo json_encode($monthlyIncomeData); ?>;
const monthlyExpenses = <?php echo json_encode($monthlyExpenseData); ?>;

// Income vs Expenses Chart

const incomeExpenseChart = new Chart(
    document.getElementById('incomeExpenseChart'),
    {
        type: 'bar',

        data: {
            labels: incomeExpenseLabels,

            datasets: [{
                label: 'Amount (KSh)',
                data: incomeExpenseData,
                backgroundColor: ['#16a36a', '#e05252'],
                borderRadius: 6
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            scales: {
                y: {
                    beginAtZero: true
                }
            },

            plugins: {
                legend: {
                    display: false
                }
            }
        }
    }
);

// Expenses by Category Chart

const expenseCategoryChart = new Chart(
    document.getElementById('expenseCategoryChart'),
    {
        type: 'doughnut',

        data: {
            labels: categoryLabels,

            datasets: [{
                data: categoryData,
                backgroundColor: [
                    '#2368c4',
                    '#16a36a',
                    '#e05252',
                    '#f0a43c',
                    '#8b5cf6',
                    '#06b6d4',
                    '#ec4899',
                    '#64748b'
                ]
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    }
);

// Monthly Performance Chart

const monthlyPerformanceChart = new Chart(
    document.getElementById('monthlyPerformanceChart'),
    {
        type: 'line',

        data: {
            labels: monthlyLabels,

            datasets: [
                {
                    label: 'Income',
                    data: monthlyIncome,
                    borderColor: '#16a36a',
                    backgroundColor: 'rgba(22, 163, 106, 0.1)',
                    tension: 0.3,
                    fill: false
                },

                {
                    label: 'Expenses',
                    data: monthlyExpenses,
                    borderColor: '#e05252',
                    backgroundColor: 'rgba(224, 82, 82, 0.1)',
                    tension: 0.3,
                    fill: false
                }
            ]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    }
);

// Download PDF using the browser print function

function downloadPDF() {

    // Ensure charts are resized before printing
    incomeExpenseChart.resize();
    expenseCategoryChart.resize();
    monthlyPerformanceChart.resize();

    window.print();
}

</script>

</body>
</html>
