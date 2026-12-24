
$content = @'
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/categories.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {

    if (!verify_csrf_token()) {
        $message = 'Invalid form submission. Please refresh and try again.';
    } else {
        $deleteId = filter_var($_POST['delete_id'], FILTER_VALIDATE_INT);

        if ($deleteId !== false && $deleteId > 0) {
            $stmt = $pdo->prepare("
                DELETE FROM transactions
                WHERE id = ? AND user_id = ?
            ");

            $stmt->execute([$deleteId, $userId]);

            $message = $stmt->rowCount() > 0
                ? 'Transaction deleted successfully.'
                : 'Transaction could not be found.';
        }
    }
}

$search = trim($_GET['search'] ?? '');
$type = $_GET['type'] ?? 'all';

if (!in_array($type, ['all', 'income', 'expense'], true)) {
    $type = 'all';
}

$sql = "
    SELECT *
    FROM transactions
    WHERE user_id = ?
";

$params = [$userId];

if ($search !== '') {
    $sql .= " AND (description LIKE ? OR category LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($type !== 'all') {
    $sql .= " AND transaction_type = ?";
    $params[] = $type;
}

$sql .= " ORDER BY transaction_date DESC, id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Calculate summary figures from the displayed transactions. */
$totalIncome = 0;
$totalExpenses = 0;

foreach ($transactions as $transaction) {
    $amount = (float) $transaction['amount'];

    if ($transaction['transaction_type'] === 'income') {
        $totalIncome += $amount;
    } elseif ($transaction['transaction_type'] === 'expense') {
        $totalExpenses += $amount;
    }
}

$transactionCount = count($transactions);
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Transactions</title>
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
            <a href="transactions.php" class="active">Transactions</a>
            <a href="reports.php">Reports</a>
            <a href="settings.php">Settings</a>
            <a href="../logout.php">Logout</a>
        </nav>
    </aside>
<?php endif; ?>

<main class="main-content">

<style>
.transaction-page {
    width: 100%;
    color: var(--text);
}

.transaction-page * {
    box-sizing: border-box;
}

.transaction-page .transaction-intro {
    margin-bottom: 24px;
}

.transaction-page .transaction-intro h1 {
    margin-bottom: 7px;
    font-size: 27px;
    color: var(--text);
}

.transaction-page .transaction-intro p {
    color: var(--muted);
    margin: 0;
}

/* Summary cards */

.transaction-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 24px;
}

.transaction-summary-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 21px;
    box-shadow: var(--shadow);
    min-width: 0;
}

.transaction-summary-card .summary-label {
    display: block;
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 12px;
}

.transaction-summary-card .summary-value {
    display: block;
    font-size: 25px;
    font-weight: 750;
    color: var(--text);
    overflow-wrap: anywhere;
}

.transaction-summary-card .summary-note {
    display: block;
    color: var(--muted);
    font-size: 12px;
    margin-top: 8px;
}

.transaction-summary-card.income-summary {
    border-top: 3px solid #16a36a;
}

.transaction-summary-card.expense-summary {
    border-top: 3px solid #dc4c4c;
}

.transaction-summary-card.income-summary .summary-value {
    color: #16a36a;
}

.transaction-summary-card.expense-summary .summary-value {
    color: #dc4c4c;
}

/* Search and filter panel */

.transaction-filter {
    background: var(--surface);
    color: var(--text);
    padding: 22px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    margin-bottom: 24px;
    box-shadow: var(--shadow);
}

.transaction-filter h2 {
    font-size: 17px;
    margin: 0 0 16px;
}

.transaction-filter form {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.transaction-filter input,
.transaction-filter select {
    min-height: 44px;
    padding: 10px 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-alt);
    color: var(--text);
    font-size: 14px;
    outline: none;
}

.transaction-filter input {
    flex: 1;
    min-width: 200px;
}

.transaction-filter select {
    min-width: 170px;
}

.transaction-filter input:focus,
.transaction-filter select:focus {
    border-color: var(--primary);
}

.transaction-filter button {
    min-height: 44px;
    padding: 10px 23px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 9px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s ease;
}

.transaction-filter button:hover {
    background: var(--primary-dark);
}

.transaction-filter .clear-filter {
    color: var(--muted);
    text-decoration: none;
    font-size: 13px;
    padding: 8px;
}

.transaction-filter .clear-filter:hover {
    color: var(--primary);
}

/* Transaction records */

.transaction-records {
    background: var(--surface);
    padding: 23px;
    border-radius: var(--radius);
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    min-width: 0;
}

.transaction-records-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 19px;
}

.transaction-records-header h2 {
    font-size: 19px;
    margin: 0;
}

.transaction-records-header span {
    color: var(--muted);
    font-size: 13px;
}

.transaction-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.transaction-table {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
}

.transaction-table th,
.transaction-table td {
    padding: 15px 13px;
    text-align: left;
    border-bottom: 1px solid var(--border);
}

.transaction-table th {
    color: var(--muted);
    background: var(--surface-alt);
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    white-space: nowrap;
}

.transaction-table td {
    color: var(--text);
    font-size: 13px;
}

.transaction-table tbody tr {
    transition: background 0.2s ease;
}

.transaction-table tbody tr:hover {
    background: var(--surface-alt);
}

.transaction-table tbody tr:last-child td {
    border-bottom: none;
}

.transaction-description {
    font-weight: 600;
    min-width: 140px;
}

.transaction-date {
    color: var(--muted) !important;
    white-space: nowrap;
}

.transaction-amount {
    font-weight: 700;
    white-space: nowrap;
}

.transaction-amount.income {
    color: #16a36a !important;
}

.transaction-amount.expense {
    color: #dc4c4c !important;
}

/* Category and transaction type badges */

.transaction-page .category-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 11px;
    border-radius: 20px;
    background: var(--surface-alt);
    border: 1px solid var(--border);
    color: var(--text);
    font-size: 12px;
    white-space: nowrap;
}

.transaction-page .category-icon {
    font-size: 15px;
}

.transaction-type {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.transaction-type.income-type {
    background: rgba(22, 163, 106, 0.12);
    color: #16a36a;
}

.transaction-type.expense-type {
    background: rgba(220, 76, 76, 0.12);
    color: #dc4c4c;
}

/* Delete button */

.transaction-delete-form {
    margin: 0;
}

.transaction-delete-btn {
    background: rgba(220, 76, 76, 0.10);
    color: #dc4c4c;
    border: 1px solid rgba(220, 76, 76, 0.22);
    padding: 7px 12px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    transition: background 0.2s ease;
}

.transaction-delete-btn:hover {
    background: rgba(220, 76, 76, 0.20);
}

/* Messages and empty results */

.transaction-message {
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border);
    border-left: 4px solid var(--primary);
    border-radius: 9px;
    padding: 13px 16px;
    margin-bottom: 18px;
}

.transaction-empty {
    text-align: center !important;
    padding: 38px 15px !important;
    color: var(--muted) !important;
}

@media (max-width: 850px) {
    .transaction-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .transaction-page .transaction-intro h1 {
        font-size: 23px;
    }

    .transaction-summary {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .transaction-summary-card {
        padding: 17px;
    }

    .transaction-summary-card .summary-value {
        font-size: 22px;
    }

    .transaction-filter,
    .transaction-records {
        padding: 16px;
    }

    .transaction-filter form {
        flex-direction: column;
        align-items: stretch;
    }

    .transaction-filter input,
    .transaction-filter select {
        width: 100%;
        min-width: 0;
    }

    .transaction-filter button {
        width: 100%;
    }

    .transaction-records-header {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<div class="transaction-page">

    <header class="header transaction-intro">
        <div>
            <h1>Transaction Management</h1>
            <p>View, search and manage all your business transactions.</p>
        </div>

        <div>
            <strong><?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?></strong>
        </div>
    </header>

    <?php if ($message): ?>
        <p class="transaction-message"><?php echo e($message); ?></p>
    <?php endif; ?>

    <!-- Transaction summary -->
    <section class="transaction-summary">

        <div class="transaction-summary-card">
            <span class="summary-label">Total Transactions</span>
            <strong class="summary-value">
                <?php echo number_format($transactionCount); ?>
            </strong>
            <span class="summary-note">Matching records</span>
        </div>

        <div class="transaction-summary-card income-summary">
            <span class="summary-label">Total Income</span>
            <strong class="summary-value">
                KSh <?php echo number_format($totalIncome, 2); ?>
            </strong>
            <span class="summary-note">Income received</span>
        </div>

        <div class="transaction-summary-card expense-summary">
            <span class="summary-label">Total Expenses</span>
            <strong class="summary-value">
                KSh <?php echo number_format($totalExpenses, 2); ?>
            </strong>
            <span class="summary-note">Money spent</span>
        </div>

    </section>

    <!-- Search and filters -->
    <section class="transaction-filter">
        <h2>Find Transactions</h2>

        <form method="GET" action="transactions.php" data-spa-form>
            <input
                type="text"
                name="search"
                placeholder="Search description or category..."
                value="<?php echo e($search); ?>"
            >

            <select name="type">
                <option value="all" <?php echo $type === 'all' ? 'selected' : ''; ?>>
                    All Transactions
                </option>
                <option value="income" <?php echo $type === 'income' ? 'selected' : ''; ?>>
                    Income Only
                </option>
                <option value="expense" <?php echo $type === 'expense' ? 'selected' : ''; ?>>
                    Expenses Only
                </option>
            </select>

            <button type="submit">Search</button>

            <?php if ($search !== '' || $type !== 'all'): ?>
                <a href="transactions.php" class="clear-filter">
                    Clear filters
                </a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Transaction table -->
    <section class="transaction-records">

        <div class="transaction-records-header">
            <h2>Transaction Records</h2>
            <span>
                <?php echo number_format($transactionCount); ?> records found
            </span>
        </div>

        <div class="transaction-table-wrapper">
            <table class="transaction-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Type</th>
                        <th>Amount</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($transactionCount > 0): ?>

                    <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td class="transaction-date">
                                <?php echo e($transaction['transaction_date']); ?>
                            </td>

                            <td class="transaction-description">
                                <?php echo e($transaction['description'] ?? ''); ?>
                            </td>

                            <td>
                                <?php echo category_badge($transaction['category']); ?>
                            </td>

                            <td>
                                <?php if ($transaction['transaction_type'] === 'income'): ?>
                                    <span class="transaction-type income-type">
                                        Income
                                    </span>
                                <?php else: ?>
                                    <span class="transaction-type expense-type">
                                        Expense
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="transaction-amount <?php echo $transaction['transaction_type'] === 'income' ? 'income' : 'expense'; ?>">
                                KSh <?php echo number_format((float) $transaction['amount'], 2); ?>
                            </td>

                            <td>
                                <form
                                    method="POST"
                                    action="transactions.php"
                                    class="transaction-delete-form"
                                    data-spa-form
                                    onsubmit="return confirm('Are you sure you want to delete this transaction?');"
                                >
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo e(csrf_token()); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="delete_id"
                                        value="<?php echo (int) $transaction['id']; ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="transaction-delete-btn"
                                    >
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>
                    <tr>
                        <td colspan="6" class="transaction-empty">
                            No transactions found. Try changing your search or filters.
                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>
            </table>
        </div>

    </section>

</div>

</main>

<?php if (!$isAjax): ?>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
<?php endif; ?>
'@

[System.IO.File]::WriteAllText(
    (Join-Path (Get-Location) 'pages\transactions.php'),
    $content,
    [System.Text.UTF8Encoding]::new($false)
)

Write-Host "Transactions page redesigned successfully." -ForegroundColor Green
