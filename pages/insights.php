
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$currency = 'KSh';

$formatMoney = function ($amount) use ($currency) {
    return $currency . ' ' . number_format((float)$amount, 2);
};

function calculate_growth($current, $previous) {
    if ($previous == 0) {
        return $current > 0 ? null : 0;
    }

    return (($current - $previous) / $previous) * 100;
}

function format_growth($growth) {
    if ($growth === null) {
        return 'New activity';
    }

    if ($growth > 0) {
        return '+' . number_format($growth, 1) . '%';
    }

    return number_format($growth, 1) . '%';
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

// --------------------------------------------------
// DATE PERIODS
// Compare the same elapsed number of days.
// --------------------------------------------------

$currentMonth = new DateTime('first day of this month');
$today = new DateTime('today');

$currentStart = clone $currentMonth;
$currentEnd = (clone $today)->modify('+1 day');

$previousStart = (clone $currentMonth)->modify('-1 month');

$daysElapsed = (int)$today->format('j');

$previousMonthDays = (int)$previousStart->format('t');

$comparisonDays = min($daysElapsed, $previousMonthDays);

$previousEnd = (clone $previousStart)
    ->modify('+' . $comparisonDays . ' days');

$currentMonthLabel = $currentMonth->format('F Y');
$previousMonthLabel = $previousStart->format('F Y');

// --------------------------------------------------
// LAST 12 MONTHS
// --------------------------------------------------

$months = [];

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
    GROUP BY
        DATE_FORMAT(transaction_date, '%Y-%m'),
        transaction_type
");

$query->execute([$userId, $startDate, $endDate]);

$results = $query->fetchAll(PDO::FETCH_ASSOC);

foreach ($results as $row) {
    $key = $row['month_key'];

    if (!isset($months[$key])) {
        continue;
    }

    if ($row['transaction_type'] === 'income') {
        $months[$key]['income'] = (float)$row['total'];
    } elseif ($row['transaction_type'] === 'expense') {
        $months[$key]['expenses'] = (float)$row['total'];
    }
}

foreach ($months as &$month) {
    $month['profit'] = $month['income'] - $month['expenses'];
}
unset($month);

$monthRows = array_values($months);

// --------------------------------------------------
// OVERALL FINANCIAL TOTALS
// --------------------------------------------------

$totalIncome = 0;
$totalExpenses = 0;

foreach ($monthRows as $month) {
    $totalIncome += $month['income'];
    $totalExpenses += $month['expenses'];
}

$totalProfit = $totalIncome - $totalExpenses;

$current = $monthRows[11];
$previous = $monthRows[10];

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

// --------------------------------------------------
// BEST AND WEAKEST MONTHS
// --------------------------------------------------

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

$maxMonthlyValue = 0;

foreach ($monthRows as $month) {
    $maxMonthlyValue = max(
        $maxMonthlyValue,
        $month['income'],
        $month['expenses']
    );
}

$maxMonthlyValue = max($maxMonthlyValue, 1);

// --------------------------------------------------
// SPENDING BY CATEGORY
// --------------------------------------------------

$categoryQuery = $pdo->prepare("
    SELECT
        category,
        CASE
            WHEN transaction_date >= ? AND transaction_date < ?
            THEN 'current'
            WHEN transaction_date >= ? AND transaction_date < ?
            THEN 'previous'
        END AS period,
        SUM(amount) AS total
    FROM transactions
    WHERE user_id = ?
      AND transaction_type = 'expense'
      AND (
          (transaction_date >= ? AND transaction_date < ?)
          OR
          (transaction_date >= ? AND transaction_date < ?)
      )
    GROUP BY category, period
    ORDER BY category
");

$categoryQuery->execute([
    $currentStart->format('Y-m-d'),
    $currentEnd->format('Y-m-d'),
    $previousStart->format('Y-m-d'),
    $previousEnd->format('Y-m-d'),
    $userId,
    $currentStart->format('Y-m-d'),
    $currentEnd->format('Y-m-d'),
    $previousStart->format('Y-m-d'),
    $previousEnd->format('Y-m-d')
]);

$categoryResults = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);

$categories = [];

foreach ($categoryResults as $row) {
    $category = trim((string)($row['category'] ?? ''));

    if ($category === '') {
        $category = 'Uncategorised';
    }

    if (!isset($categories[$category])) {
        $categories[$category] = [
            'current' => 0,
            'previous' => 0
        ];
    }

    $categories[$category][$row['period']] = (float)$row['total'];
}

$categoryRows = [];

foreach ($categories as $name => $amounts) {
    $growth = calculate_growth(
        $amounts['current'],
        $amounts['previous']
    );

    $increase = $amounts['current'] - $amounts['previous'];

    $status = 'stable';

    if ($growth === null && $amounts['current'] > 0) {
        $status = 'new';
    } elseif ($growth !== null && $growth >= 20 && $increase > 0) {
        $status = 'warning';
    } elseif ($growth !== null && $growth < 0) {
        $status = 'reduced';
    }

    $categoryRows[] = [
        'name' => $name,
        'current' => $amounts['current'],
        'previous' => $amounts['previous'],
        'growth' => $growth,
        'increase' => $increase,
        'status' => $status
    ];
}

usort($categoryRows, function ($a, $b) {
    return $b['current'] <=> $a['current'];
});

// --------------------------------------------------
// SPENDING ALERTS
// --------------------------------------------------

$alerts = [];

// Calculate expenses over equivalent periods in both months.
$alertExpenseQuery = $pdo->prepare("
    SELECT
        COALESCE(SUM(
            CASE
                WHEN transaction_date >= ? AND transaction_date < ?
                THEN amount ELSE 0
            END
        ), 0) AS current_expenses,
        COALESCE(SUM(
            CASE
                WHEN transaction_date >= ? AND transaction_date < ?
                THEN amount ELSE 0
            END
        ), 0) AS previous_expenses
    FROM transactions
    WHERE user_id = ?
      AND transaction_type = 'expense'
      AND (
          (transaction_date >= ? AND transaction_date < ?)
          OR
          (transaction_date >= ? AND transaction_date < ?)
      )
");

$alertExpenseQuery->execute([
    $currentStart->format('Y-m-d'),
    $currentEnd->format('Y-m-d'),
    $previousStart->format('Y-m-d'),
    $previousEnd->format('Y-m-d'),
    $userId,
    $currentStart->format('Y-m-d'),
    $currentEnd->format('Y-m-d'),
    $previousStart->format('Y-m-d'),
    $previousEnd->format('Y-m-d')
]);

$alertExpenseTotals = $alertExpenseQuery->fetch(PDO::FETCH_ASSOC);

$alertCurrentExpenses = (float)$alertExpenseTotals['current_expenses'];
$alertPreviousExpenses = (float)$alertExpenseTotals['previous_expenses'];

$alertExpenseGrowth = calculate_growth(
    $alertCurrentExpenses,
    $alertPreviousExpenses
);

$overallIncrease = $alertCurrentExpenses - $alertPreviousExpenses;

if ($alertExpenseGrowth !== null && $alertExpenseGrowth >= 20) {
    $alerts[] = [
        'type' => 'warning',
        'icon' => 'ÃƒÂ¢Ã…Â¡Ã‚Â ÃƒÂ¯Ã‚Â¸Ã‚Â',
        'title' => 'Overall spending has increased',
        'message' => 'Your recorded expenses are up by '
            . number_format($alertExpenseGrowth, 1)
            . '% compared with the same period of the previous month.',
        'amount' => $overallIncrease
    ];
} elseif ($alertExpenseGrowth !== null && $alertExpenseGrowth < 0) {
    $alerts[] = [
        'type' => 'success',
        'icon' => 'ÃƒÂ¢Ã…â€œÃ¢â‚¬Â¦',
        'title' => 'Overall spending has reduced',
        'message' => 'Your expenses have decreased compared with the same period of the previous month.',
        'amount' => $overallIncrease
    ];
} elseif ($alertExpenseGrowth !== null) {
    $alerts[] = [
        'type' => 'info',
        'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬Å“Ã…Â ',
        'title' => 'Spending is relatively stable',
        'message' => 'Your total expenses have not increased significantly compared with the previous month.',
        'amount' => $overallIncrease
    ];
} else {
    $alerts[] = [
        'type' => 'info',
        'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬Å“Ã…Â ',
        'title' => 'Spending comparison unavailable',
        'message' => 'There is no previous-month spending to use as a comparison.',
        'amount' => 0
    ];
}

foreach ($categoryRows as $category) {
    if ($category['status'] === 'warning') {
        $alerts[] = [
            'type' => 'warning',
            'icon' => 'ÃƒÂ¢Ã…Â¡Ã‚Â ÃƒÂ¯Ã‚Â¸Ã‚Â',
            'title' => $category['name'] . ' spending has increased',
            'message' => 'Spending in this category increased by '
                . number_format($category['growth'], 1)
                . '% compared with the previous period.',
            'amount' => $category['increase']
        ];
    } elseif ($category['status'] === 'new') {
        $alerts[] = [
            'type' => 'info',
            'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬Â Ã¢â‚¬Â¢',
            'title' => 'New spending category: ' . $category['name'],
            'message' => 'Spending has been recorded in this category, but there is no previous-period amount for comparison.',
            'amount' => $category['current']
        ];
    }
}

// --------------------------------------------------

// --------------------------------------------------
// CASH FLOW FORECAST DATA
// --------------------------------------------------

$forecastEnd = clone $currentMonth;
$forecastStart = (clone $currentMonth)->modify('-3 months');

$forecastQuery = $pdo->prepare("
    SELECT
        transaction_type,
        COALESCE(SUM(amount), 0) AS total
    FROM transactions
    WHERE user_id = ?
      AND transaction_date >= ?
      AND transaction_date < ?
    GROUP BY transaction_type
");

$forecastQuery->execute([
    $userId,
    $forecastStart->format('Y-m-d'),
    $forecastEnd->format('Y-m-d')
]);

$forecastResults = $forecastQuery->fetchAll(PDO::FETCH_ASSOC);

$forecastHistoryIncome = 0.0;
$forecastHistoryExpenses = 0.0;

foreach ($forecastResults as $forecastRow) {
    if ($forecastRow['transaction_type'] === 'income') {
        $forecastHistoryIncome = (float)$forecastRow['total'];
    } elseif ($forecastRow['transaction_type'] === 'expense') {
        $forecastHistoryExpenses = (float)$forecastRow['total'];
    }
}

$forecastIncome = $forecastHistoryIncome / 3;
$forecastExpenses = $forecastHistoryExpenses / 3;
$forecastProfit = $forecastIncome - $forecastExpenses;

$forecastHasData = !empty($forecastResults);

$forecastPeriod = (clone $currentMonth)
    ->modify('+1 month')
    ->format('F Y');

$forecastAverageStart = $forecastStart->format('F Y');

$forecastAverageEnd = (clone $currentMonth)
    ->modify('-1 month')
    ->format('F Y');

$forecastChartMax = max(
    $forecastIncome,
    $forecastExpenses,
    1
);

$forecastIncomeWidth = min(
    100,
    ($forecastIncome / $forecastChartMax) * 100
);

$forecastExpensesWidth = min(
    100,
    ($forecastExpenses / $forecastChartMax) * 100
);

if (!$forecastHasData) {
    $forecastStatus = 'insufficient';
    $forecastStatusTitle = 'Not enough financial records';
    $forecastStatusMessage = 'Record income and expenses in the previous three completed months to generate a meaningful forecast.';
} elseif ($forecastExpenses >= $forecastIncome) {
    $forecastStatus = 'warning';
    $forecastStatusTitle = 'Cash flow warning';
    $forecastStatusMessage = 'Your projected expenses are equal to or greater than your projected income. Consider reviewing your spending and planning ways to increase income.';
} else {
    $forecastStatus = 'positive';
    $forecastStatusTitle = 'Positive projected cash flow';
    $forecastStatusMessage = 'Your projected income is higher than your projected expenses. Continue monitoring your spending to maintain this position.';
}

// BUSINESS RECOMMENDATIONS
// --------------------------------------------------

$insights = [];

if ($totalIncome == 0 && $totalExpenses == 0) {
    $insights[] = [
        'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬Å“Ã…Â ',
        'title' => 'No financial activity yet',
        'message' => 'Record income and expenses to start receiving business insights.'
    ];
} else {
    if ($current['income'] > $previous['income']) {
        $insights[] = [
            'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬Å“Ã‹â€ ',
            'title' => 'Income is increasing',
            'message' => 'Your income is higher than the previous month. Continue monitoring the activities contributing to this growth.'
        ];
    } elseif ($current['income'] < $previous['income']) {
        $insights[] = [
            'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬Å“Ã¢â‚¬Â°',
            'title' => 'Income has decreased',
            'message' => 'Review your sales, customer activity and business operations to identify possible reasons for the decrease.'
        ];
    } else {
        $insights[] = [
            'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬â„¢Ã‚Â°',
            'title' => 'Income is unchanged',
            'message' => 'Your income is similar to the previous month.'
        ];
    }

    if ($current['profit'] > 0) {
        $insights[] = [
            'icon' => 'ÃƒÂ°Ã…Â¸Ã…â€™Ã…Â¸',
            'title' => 'Current month surplus',
            'message' => 'Your recorded income is currently greater than your expenses.'
        ];
    } elseif ($current['profit'] < 0) {
        $insights[] = [
            'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬ÂÃ‚Â',
            'title' => 'Current month deficit',
            'message' => 'Your recorded expenses are currently greater than your income. Review your costs and income sources.'
        ];
    } else {
        $insights[] = [
            'icon' => 'ÃƒÂ¢Ã…Â¡Ã¢â‚¬â€œÃƒÂ¯Ã‚Â¸Ã‚Â',
            'title' => 'Financial balance',
            'message' => 'Your current income and expenses are equal.'
        ];
    }

    $warningCount = 0;

    foreach ($categoryRows as $category) {
        if ($category['status'] === 'warning') {
            $warningCount++;
        }
    }

    if ($warningCount > 0) {
        $insights[] = [
            'icon' => 'ÃƒÂ°Ã…Â¸Ã¢â‚¬â„¢Ã‚Â¡',
            'title' => 'Review increasing costs',
            'message' => $warningCount . ' spending category or categories have increased by at least 20%. Check whether these costs are necessary and whether better prices are available.'
        ];
    } else {
        $insights[] = [
            'icon' => 'ÃƒÂ¢Ã…â€œÃ¢â‚¬Â¦',
            'title' => 'Monitor spending regularly',
            'message' => 'Keep recording expenses consistently so that changes in your business costs can be identified early.'
        ];
    }
}

$warningCount = 0;

foreach ($categoryRows as $category) {
    if ($category['status'] === 'warning') {
        $warningCount++;
    }
}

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

.biz-insights-page .insights-heading p,
.biz-insights-page .panel-heading p {
    color: var(--muted-text, #7b8495);
    margin: 0;
}

.biz-insights-page .insights-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.biz-insights-page .insight-card,
.biz-insights-page .insights-panel,
.biz-insights-page .performance-card {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e7eaf0);
    border-radius: 15px;
    padding: 20px;
}

.biz-insights-page .insight-card small,
.biz-insights-page .performance-card small {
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
    font-size: 13px;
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

.biz-insights-page .performance-card h3 {
    font-size: 18px;
    margin: 0 0 8px;
}

.biz-insights-page .performance-card strong {
    font-size: 17px;
}

.biz-insights-page .best-value {
    color: #16834b;
}

.biz-insights-page .weak-value {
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

.biz-insights-page .insight-icon {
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

.biz-insights-page .alert-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.biz-insights-page .spending-alert {
    display: flex;
    gap: 14px;
    align-items: flex-start;
    padding: 16px;
    border-radius: 12px;
    border: 1px solid var(--border-color, #e7eaf0);
    background: var(--page-bg, #f8f9fc);
}

.biz-insights-page .spending-alert.warning {
    border-left: 4px solid #df8b2f;
}

.biz-insights-page .spending-alert.success {
    border-left: 4px solid #279b68;
}

.biz-insights-page .spending-alert.info {
    border-left: 4px solid #5186cf;
}

.biz-insights-page .alert-icon {
    font-size: 22px;
}

.biz-insights-page .alert-content {
    flex: 1;
    min-width: 0;
}

.biz-insights-page .alert-content h3 {
    font-size: 14px;
    margin: 0 0 6px;
}

.biz-insights-page .alert-content p {
    font-size: 13px;
    line-height: 1.6;
    color: var(--muted-text, #7b8495);
    margin: 0;
}

.biz-insights-page .alert-amount {
    font-size: 12px;
    font-weight: 700;
    margin-top: 7px;
}

.biz-insights-page .status-label {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    border-radius: 20px;
    padding: 5px 9px;
}

.biz-insights-page .status-warning {
    color: #a45b12;
    background: #fff0d9;
}

.biz-insights-page .status-new {
    color: #315f9e;
    background: #e7f0ff;
}

.biz-insights-page .status-reduced {
    color: #16834b;
    background: #e5f7ed;
}

.biz-insights-page .status-stable {
    color: #687386;
    background: #edf0f5;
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

/* CASH FLOW FORECAST */

.biz-insights-page .forecast-panel {
    margin-top: 22px;
}

.biz-insights-page .forecast-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-top: 20px;
}

.biz-insights-page .forecast-card {
    padding: 20px;
    border: 1px solid var(--border-color, #e5e9f0);
    border-radius: 14px;
    background: var(--card-bg, #ffffff);
}

.biz-insights-page .forecast-card small {
    display: block;
    color: var(--muted-text, #7b8495);
    margin-bottom: 9px;
}

.biz-insights-page .forecast-card h3 {
    margin: 0;
    font-size: 23px;
    font-weight: 750;
}

.biz-insights-page .forecast-status {
    margin-top: 20px;
    padding: 17px 19px;
    border-radius: 12px;
    border: 1px solid var(--border-color, #e5e9f0);
}

.biz-insights-page .forecast-status.warning {
    background: rgba(211, 59, 59, 0.08);
    border-color: rgba(211, 59, 59, 0.25);
}

.biz-insights-page .forecast-status.positive {
    background: rgba(34, 160, 100, 0.08);
    border-color: rgba(34, 160, 100, 0.25);
}

.biz-insights-page .forecast-status.insufficient {
    background: rgba(120, 130, 150, 0.08);
}

.biz-insights-page .forecast-status h3 {
    margin: 0 0 7px;
    font-size: 16px;
}

.biz-insights-page .forecast-status p {
    margin: 0;
    line-height: 1.6;
}

.biz-insights-page .forecast-chart {
    margin-top: 22px;
}

.biz-insights-page .forecast-chart h3 {
    margin-bottom: 17px;
}

.biz-insights-page .forecast-bar-row {
    margin-bottom: 17px;
}

.biz-insights-page .forecast-bar-heading {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 7px;
    font-size: 13px;
    font-weight: 650;
}

.biz-insights-page .forecast-bar-track {
    height: 13px;
    overflow: hidden;
    border-radius: 20px;
    background: var(--border-color, #e5e9f0);
}

.biz-insights-page .forecast-bar {
    height: 100%;
    border-radius: 20px;
    min-width: 0;
}

.biz-insights-page .forecast-income-bar {
    background: #299b70;
}

.biz-insights-page .forecast-expense-bar {
    background: #e39a35;
}

.biz-insights-page .forecast-note {
    margin-top: 18px;
    color: var(--muted-text, #7b8495);
    font-size: 12px;
    line-height: 1.6;
}

@media (max-width: 600px) {
    .biz-insights-page .forecast-grid {
        grid-template-columns: 1fr;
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
        <h3><?= htmlspecialchars($bestMonth['label']) ?></h3>
        <strong class="best-value">
            <?= htmlspecialchars($formatMoney($bestMonth['profit'])) ?>
        </strong>
        <p>Highest monthly net result in the 12-month period.</p>
    </div>

    <div class="performance-card">
        <small>Weakest Performing Month</small>
        <h3><?= htmlspecialchars($weakestMonth['label']) ?></h3>
        <strong class="weak-value">
            <?= htmlspecialchars($formatMoney($weakestMonth['profit'])) ?>
        </strong>
        <p>Lowest monthly net result in the 12-month period.</p>
    </div>

</section>

<!-- SPENDING ALERTS -->

<section class="insights-panel">

    <div class="panel-heading">
        <h2>Spending Alerts</h2>
        <p>
            Spending comparison for <?= htmlspecialchars($currentMonthLabel) ?>
            and <?= htmlspecialchars($previousMonthLabel) ?>,
            using the first <?= $comparisonDays ?> days of each month.
        </p>
    </div>

    <div class="alert-list">

        <?php foreach ($alerts as $alert): ?>

            <div class="spending-alert <?= htmlspecialchars($alert['type']) ?>">

                <div class="alert-icon">
                    <?= $alert['icon'] ?>
                </div>

                <div class="alert-content">
                    <h3><?= htmlspecialchars($alert['title']) ?></h3>

                    <p><?= htmlspecialchars($alert['message']) ?></p>

                    <?php if ($alert['amount'] != 0): ?>
                        <div class="alert-amount">
                            Difference: <?= htmlspecialchars($formatMoney($alert['amount'])) ?>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<!-- CATEGORY SPENDING ANALYSIS -->

<section class="insights-panel">

    <div class="panel-heading">
        <h2>Spending by Category</h2>
        <p>
            Compare expenses by category over equivalent periods of the current
            and previous months.
        </p>
    </div>

    <?php if (empty($categoryRows)): ?>

        <div class="empty-insights">
            No expense records are available for this comparison period.
        </div>

    <?php else: ?>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Previous Period</th>
                        <th>Current Period</th>
                        <th>Change</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($categoryRows as $category): ?>

                        <tr>
                            <td><?= htmlspecialchars($category['name']) ?></td>

                            <td>
                                <?= htmlspecialchars($formatMoney($category['previous'])) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($formatMoney($category['current'])) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(format_growth($category['growth'])) ?>
                            </td>

                            <td>
                                <?php if ($category['status'] === 'warning'): ?>
                                    <span class="status-label status-warning">Increased</span>
                                <?php elseif ($category['status'] === 'new'): ?>
                                    <span class="status-label status-new">New spending</span>
                                <?php elseif ($category['status'] === 'reduced'): ?>
                                    <span class="status-label status-reduced">Reduced</span>
                                <?php else: ?>
                                    <span class="status-label status-stable">Stable</span>
                                <?php endif; ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    <?php endif; ?>

</section>

<!-- BUSINESS RECOMMENDATIONS -->

<section class="insights-panel">

    <div class="panel-heading">
        <h2>Business Recommendations</h2>
        <p>Observations based on your recorded transactions.</p>
    </div>

    <div class="insights-list">

        <?php foreach ($insights as $insight): ?>

            <div class="business-insight">
                <div class="insight-icon"><?= $insight['icon'] ?></div>

                <h3><?= htmlspecialchars($insight['title']) ?></h3>

                <p><?= htmlspecialchars($insight['message']) ?></p>
            </div>

        <?php endforeach; ?>

    </div>

</section>

<!-- CASH FLOW FORECAST DISPLAY -->

<section class="insights-panel forecast-panel">

    <div class="panel-heading">
        <h2>Cash Flow Forecast</h2>
        <p>Estimated financial performance for <?= htmlspecialchars($forecastPeriod) ?>.</p>
    </div>

    <div class="forecast-grid">

        <div class="forecast-card">
            <small>Projected Income</small>
            <h3><?= htmlspecialchars($formatMoney($forecastIncome)) ?></h3>
        </div>

        <div class="forecast-card">
            <small>Projected Expenses</small>
            <h3><?= htmlspecialchars($formatMoney($forecastExpenses)) ?></h3>
        </div>

        <div class="forecast-card">
            <small>Projected Profit</small>
            <h3 class="<?= $forecastProfit >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                <?= htmlspecialchars($formatMoney($forecastProfit)) ?>
            </h3>
        </div>

    </div>

    <div class="forecast-status <?= htmlspecialchars($forecastStatus) ?>">
        <h3><?= htmlspecialchars($forecastStatusTitle) ?></h3>
        <p><?= htmlspecialchars($forecastStatusMessage) ?></p>
    </div>

    <?php if ($forecastHasData): ?>

        <div class="forecast-chart">

            <h3>Projected Income vs Expenses</h3>

            <div class="forecast-bar-row">
                <div class="forecast-bar-heading">
                    <span>Income</span>
                    <span><?= htmlspecialchars($formatMoney($forecastIncome)) ?></span>
                </div>
                <div class="forecast-bar-track">
                    <div class="forecast-bar forecast-income-bar"
                         style="width: <?= round($forecastIncomeWidth, 1) ?>%;">
                    </div>
                </div>
            </div>

            <div class="forecast-bar-row">
                <div class="forecast-bar-heading">
                    <span>Expenses</span>
                    <span><?= htmlspecialchars($formatMoney($forecastExpenses)) ?></span>
                </div>
                <div class="forecast-bar-track">
                    <div class="forecast-bar forecast-expense-bar"
                         style="width: <?= round($forecastExpensesWidth, 1) ?>%;">
                    </div>
                </div>
            </div>

        </div>

    <?php endif; ?>

    <p class="forecast-note">
        Forecast method: Uses the average monthly income and expenses
        recorded during <?= htmlspecialchars($forecastAverageStart) ?>
        to <?= htmlspecialchars($forecastAverageEnd) ?>.
        Months without transactions are included as zero.
        This is an estimate based on past records, not a guarantee of future results.
    </p>

</section>

<!-- 12-MONTH PERFORMANCE TABLE -->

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
                        <td><?= htmlspecialchars($month['label']) ?></td>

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
