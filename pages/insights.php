
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Generate the last 12 months, including the current month.
$months = [];

$currentMonth = new DateTime('first day of this month');

for ($i = 11; $i >= 0; $i--) {
    $month = (clone $currentMonth)->modify("-{$i} months");
    $key = $month->format('Y-m');

    $months[$key] = [
        'label' => $month->format('M Y'),
        'income' => 0,
        'expenses' => 0,
        'profit' => 0
    ];
}

// Retrieve this user's monthly transactions.
$startDate = (clone $currentMonth)
    ->modify('-11 months')
    ->format('Y-m-d');

$endDate = (clone $currentMonth)
    ->modify('+1 month')
    ->format('Y-m-d');

$query = $pdo->prepare("
    SELECT
        DATE_FORMAT(transaction_date, '%Y-%m') AS month_key,
        transaction_type,
        SUM(amount) AS total
    FROM transactions
    WHERE user_id = ?
      AND transaction_date >= ?
      AND transaction_date < ?
    GROUP BY DATE_FORMAT(transaction_date, '%Y-%m'), transaction_type
");

$query->execute([$userId, $startDate, $endDate]);

$results = $query->fetchAll(PDO::FETCH_ASSOC);

foreach ($results as $row) {
    $key = $row['month_key'];

    if (!isset($months[$key])) {
        continue;
    }

    if ($row['transaction_type'] === 'income') {
        $months[$key]['income'] = (float) $row['total'];
    } elseif ($row['transaction_type'] === 'expense') {
        $months[$key]['expenses'] = (float) $row['total'];
    }
}

// Calculate monthly profit or loss.
foreach ($months as &$month) {
    $month['profit'] = $month['income'] - $month['expenses'];
}
unset($month);

$monthRows = array_values($months);

// Calculate overall totals.
$totalIncome = 0;
$totalExpenses = 0;

foreach ($monthRows as $month) {
    $totalIncome += $month['income'];
    $totalExpenses += $month['expenses'];
}

$totalProfit = $totalIncome - $totalExpenses;

// Current and previous month performance.
$current = $monthRows[11];
$previous = $monthRows[10];

function calculate_growth($current, $previous) {
    if ($previous == 0) {
        if ($current > 0) {
            return null;
        }

        return 0;
    }

    return (($current - $previous) / $previous) * 100;
}

$incomeGrowth = calculate_growth(
    $current['income'],
    $previous['income']
);

$expenseGrowth = calculate_growth(
    $current['expenses'],
    $previous['expenses']
);

$profitGrowth = calculate_growth(
    $current['profit'],
    $previous['profit']
);

// Find the best and weakest performing months.
$bestMonth = null;
$weakestMonth = null;

foreach ($monthRows as $month) {
    if ($bestMonth === null || $month['profit'] > $bestMonth['profit']) {
        $bestMonth = $month;
    }

    if ($weakestMonth === null || $month['profit'] < $weakestMonth['profit']) {
        $weakestMonth = $month;
    }
}

// Find the maximum value for the monthly comparison bars.
$maxMonthlyValue = 0;

foreach ($monthRows as $month) {
    $maxMonthlyValue = max(
        $maxMonthlyValue,
        $month['income'],
        $month['expenses']
    );
}

$maxMonthlyValue = max($maxMonthlyValue, 1);

function format_growth($growth) {
    if ($growth === null) {
        return 'New activity';
    }

    if ($growth > 0) {
        return '+' . number_format($growth, 1) . '%';
    }

    if ($growth < 0) {
        return number_format($growth, 1) . '%';
    }

    return '0.0%';
}

function growth_class($growth, $positiveIsGood = true) {
    if ($growth === null || $growth == 0) {
        return 'neutral';
    }

    $isPositive = $growth > 0;

    if (!$positiveIsGood) {
        $isPositive = !$isPositive;
    }

    return $isPositive ? 'positive' : 'negative';
}

// Generate simple business insights.
$insights = [];

if ($totalIncome == 0 && $totalExpenses == 0) {
    $insights[] = [
        'icon' => '📊',
        'title' => 'No financial activity yet',
        'message' => 'Record income and expenses to start receiving business insights.'
    ];
} else {
    if ($current['income'] > $previous['income']) {
        $insights[] = [
            'icon' => '📈',
            'title' => 'Income is increasing',
            'message' => 'Your income is higher than the previous month.'
        ];
    } elseif ($current['income'] < $previous['income']) {
        $insights[] = [
            'icon' => '📉',
            'title' => 'Income has decreased',
            'message' => 'Your income is lower than the previous month. Review your sales and business activities.'
        ];
    } else {
        $insights[] = [
            'icon' => '💰',
            'title' => 'Income is unchanged',
            'message' => 'Your income is the same as the previous month.'
        ];
    }

    if ($current['expenses'] > $previous['expenses']) {
        $insights[] = [
            'icon' => '⚠️',
            'title' => 'Expenses have increased',
            'message' => 'Your expenses are higher than the previous month. Review your spending.'
        ];
    } elseif ($current['expenses'] < $previous['expenses']) {
        $insights[] = [
            'icon' => '✅',
            'title' => 'Spending has reduced',
            'message' => 'Your expenses are lower than the previous month.'
        ];
    } else {
        $insights[] = [
            'icon' => '📋',
            'title' => 'Expenses are unchanged',
            'message' => 'Your expenses are the same as the previous month.'
        ];
    }

    if ($current['profit'] > 0) {
        $insights[] = [
            'icon' => '🌟',
            'title' => 'Current month surplus',
            'message' => 'Your income is currently greater than your expenses this month.'
        ];
    } elseif ($current['profit'] < 0) {
        $insights[] = [
            'icon' => '🔍',
            'title' => 'Current month deficit',
            'message' => 'Your expenses are currently greater than your income this month.'
        ];
    } else {
        $insights[] = [
            'icon' => '⚖️',
            'title' => 'Financial balance',
            'message' => 'Your current income and expenses are equal.'
        ];
    }
}

$currency = 'KSh';

$formatMoney = function ($amount) use ($currency) {
    return $currency . ' ' . number_format($amount, 2);
};
?>

<main class="biz-insights-page" data-insights-page>

<style>
.biz-insights-page {
    color: var(--text-color, inherit);
    padding-bottom: 30px;
}

.biz-insights-page .insights-heading {
    margin-bottom: 24px;
}

.biz-insights-page .insights-heading h1 {
    font-size: 26px;
    margin: 0 0 7px;
}

.biz-insights-page .insights-heading p {
    margin: 0;
    color: var(--muted-text, #7b8495);
}

.biz-insights-page .insights-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.biz-insights-page .insight-card,
.biz-insights-page .insights-panel {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e7eaf0);
    border-radius: 15px;
    padding: 20px;
}

.biz-insights-page .insight-card small {
    display: block;
    color: var(--muted-text, #7b8495);
    margin-bottom: 12px;
}

.biz-insights-page .insight-card h2 {
    font-size: 21px;
    margin: 0 0 12px;
    overflow-wrap: anywhere;
}

.biz-insights-page .growth {
    display: inline-block;
    font-size: 12px;
    font-weight: 700;
    padding: 5px 9px;
    border-radius: 20px;
}

.biz-insights-page .growth.positive {
    color: #16834b;
    background: #e5f7ed;
}

.biz-insights-page .growth.negative {
    color: #d33b3b;
    background: #fdeaea;
}

.biz-insights-page .growth.neutral {
    color: #687386;
    background: #edf0f5;
}

.biz-insights-page .insights-panel {
    margin-bottom: 22px;
}

.biz-insights-page .panel-heading {
    margin-bottom: 20px;
}

.biz-insights-page .panel-heading h2 {
    font-size: 18px;
    margin: 0 0 6px;
}

.biz-insights-page .panel-heading p {
    color: var(--muted-text, #7b8495);
    font-size: 13px;
    margin: 0;
}

.biz-insights-page .monthly-chart {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.biz-insights-page .monthly-row {
    display: grid;
    grid-template-columns: 75px minmax(0, 1fr);
    gap: 12px;
    align-items: center;
}

.biz-insights-page .month-label {
    font-size: 12px;
    color: var(--muted-text, #7b8495);
}

.biz-insights-page .bar-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.biz-insights-page .bar-track {
    height: 12px;
    width: 100%;
    background: var(--page-bg, #f1f3f7);
    border-radius: 10px;
    overflow: hidden;
}

.biz-insights-page .bar {
    height: 100%;
    border-radius: 10px;
    min-width: 0;
}

.biz-insights-page .income-bar {
    background: #279b68;
}

.biz-insights-page .expense-bar {
    background: #e58b45;
}

.biz-insights-page .chart-legend {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
    margin-top: 20px;
    font-size: 12px;
    color: var(--muted-text, #7b8495);
}

.biz-insights-page .legend-dot {
    display: inline-block;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    margin-right: 6px;
}

.biz-insights-page .income-dot {
    background: #279b68;
}

.biz-insights-page .expense-dot {
    background: #e58b45;
}

.biz-insights-page .performance-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}

.biz-insights-page .performance-card {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e7eaf0);
    border-radius: 15px;
    padding: 20px;
}

.biz-insights-page .performance-card small {
    display: block;
    color: var(--muted-text, #7b8495);
    margin-bottom: 10px;
}

.biz-insights-page .performance-card h3 {
    font-size: 18px;
    margin: 0 0 8px;
}

.biz-insights-page .performance-card strong {
    font-size: 17px;
}

.biz-insights-page .performance-card .best-value {
    color: #16834b;
}

.biz-insights-page .performance-card .weak-value {
    color: #d33b3b;
}

.biz-insights-page .insights-list {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.biz-insights-page .business-insight {
    border: 1px solid var(--border-color, #e7eaf0);
    border-radius: 12px;
    padding: 16px;
    background: var(--page-bg, #f8f9fc);
}

.biz-insights-page .business-insight .insight-icon {
    font-size: 23px;
    margin-bottom: 10px;
}

.biz-insights-page .business-insight h3 {
    font-size: 14px;
    margin: 0 0 8px;
}

.biz-insights-page .business-insight p {
    font-size: 13px;
    line-height: 1.6;
    color: var(--muted-text, #7b8495);
    margin: 0;
}

.biz-insights-page .table-wrap {
    width: 100%;
    overflow-x: auto;
}

.biz-insights-page table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.biz-insights-page th,
.biz-insights-page td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid var(--border-color, #e7eaf0);
    font-size: 13px;
}

.biz-insights-page th {
    color: var(--muted-text, #7b8495);
    font-weight: 600;
}

.biz-insights-page .profit-positive {
    color: #16834b;
    font-weight: 700;
}

.biz-insights-page .profit-negative {
    color: #d33b3b;
    font-weight: 700;
}

.biz-insights-page .empty-insights {
    padding: 25px;
    text-align: center;
    color: var(--muted-text, #7b8495);
}

@media (max-width: 1000px) {
    .biz-insights-page .insights-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .biz-insights-page .insights-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .biz-insights-page .insights-grid,
    .biz-insights-page .performance-grid,
    .biz-insights-page .insights-list {
        grid-template-columns: 1fr;
    }

    .biz-insights-page .monthly-row {
        grid-template-columns: 60px minmax(0, 1fr);
    }

    .biz-insights-page .insight-card h2 {
        font-size: 19px;
    }
}

@media print {
    .biz-insights-page .insight-card,
    .biz-insights-page .insights-panel,
    .biz-insights-page .performance-card {
        break-inside: avoid;
    }
}
</style>

<div class="insights-heading">
    <h1>Business Insights</h1>
    <p>Understand your business performance using your financial records.</p>
</div>

<section class="insights-grid">

    <div class="insight-card">
        <small>12-Month Income</small>
        <h2><?= htmlspecialchars($formatMoney($totalIncome)) ?></h2>
        <span class="growth <?= growth_class($incomeGrowth) ?>">
            <?= htmlspecialchars(format_growth($incomeGrowth)) ?> this month
        </span>
    </div>

    <div class="insight-card">
        <small>12-Month Expenses</small>
        <h2><?= htmlspecialchars($formatMoney($totalExpenses)) ?></h2>
        <span class="growth <?= growth_class($expenseGrowth, false) ?>">
            <?= htmlspecialchars(format_growth($expenseGrowth)) ?> this month
        </span>
    </div>

    <div class="insight-card">
        <small>12-Month Net Profit / Loss</small>
        <h2><?= htmlspecialchars($formatMoney($totalProfit)) ?></h2>
        <span class="growth <?= $totalProfit >= 0 ? 'positive' : 'negative' ?>">
            <?= $totalProfit >= 0 ? 'Surplus' : 'Deficit' ?>
        </span>
    </div>

    <div class="insight-card">
        <small>Current Month Net Result</small>
        <h2><?= htmlspecialchars($formatMoney($current['profit'])) ?></h2>
        <span class="growth <?= growth_class($profitGrowth) ?>">
            <?= htmlspecialchars(format_growth($profitGrowth)) ?> vs previous month
        </span>
    </div>

</section>

<section class="insights-panel">

    <div class="panel-heading">
        <h2>Monthly Income vs Expenses</h2>
        <p>Comparison of your financial activity over the last 12 months.</p>
    </div>

    <div class="monthly-chart">

        <?php foreach ($monthRows as $month): ?>

            <div class="monthly-row">

                <div class="month-label">
                    <?= htmlspecialchars($month['label']) ?>
                </div>

                <div class="bar-group">

                    <div class="bar-track"
                         title="Income: <?= htmlspecialchars($formatMoney($month['income'])) ?>">
                        <div class="bar income-bar"
                             style="width: <?= ($month['income'] / $maxMonthlyValue) * 100 ?>%">
                        </div>
                    </div>

                    <div class="bar-track"
                         title="Expenses: <?= htmlspecialchars($formatMoney($month['expenses'])) ?>">
                        <div class="bar expense-bar"
                             style="width: <?= ($month['expenses'] / $maxMonthlyValue) * 100 ?>%">
                        </div>
                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <div class="chart-legend">
        <span><span class="legend-dot income-dot"></span>Income</span>
        <span><span class="legend-dot expense-dot"></span>Expenses</span>
    </div>

</section>

<section class="performance-grid">

    <div class="performance-card">
        <small>Best Performing Month</small>

        <h3>
            <?= htmlspecialchars($bestMonth['label']) ?>
        </h3>

        <strong class="best-value">
            <?= htmlspecialchars($formatMoney($bestMonth['profit'])) ?>
        </strong>

        <p>Highest monthly net result in the 12-month period.</p>
    </div>

    <div class="performance-card">
        <small>Weakest Performing Month</small>

        <h3>
            <?= htmlspecialchars($weakestMonth['label']) ?>
        </h3>

        <strong class="weak-value">
            <?= htmlspecialchars($formatMoney($weakestMonth['profit'])) ?>
        </strong>

        <p>Lowest monthly net result in the 12-month period.</p>
    </div>

</section>

<section class="insights-panel">

    <div class="panel-heading">
        <h2>Business Recommendations</h2>
        <p>Observations based on your recorded transactions.</p>
    </div>

    <div class="insights-list">

        <?php foreach ($insights as $insight): ?>

            <div class="business-insight">

                <div class="insight-icon">
                    <?= $insight['icon'] ?>
                </div>

                <h3>
                    <?= htmlspecialchars($insight['title']) ?>
                </h3>

                <p>
                    <?= htmlspecialchars($insight['message']) ?>
                </p>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<section class="insights-panel">

    <div class="panel-heading">
        <h2>12-Month Financial Performance</h2>
        <p>Detailed monthly income, expenses and net results.</p>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Month</th>
                    <th>Income</th>
                    <th>Expenses</th>
                    <th>Net Profit / Loss</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($monthRows as $month): ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars($month['label']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($formatMoney($month['income'])) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($formatMoney($month['expenses'])) ?>
                        </td>

                        <td class="<?= $month['profit'] >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                            <?= htmlspecialchars($formatMoney($month['profit'])) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

</main>
