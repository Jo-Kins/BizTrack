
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
.filter-card {
    background: var(--surface);
    color: var(--text);
    padding: 22px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    margin-bottom: 25px;
    box-shadow: var(--shadow);
}

.filter-card input,
.filter-card select {
    padding: 11px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface-alt);
    color: var(--text);
}

.filter-card button {
    padding: 11px 20px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
}

.filter-card button:hover {
    background: var(--primary-dark);
}

.delete-btn {
    background: #dc4c4c;
    color: white;
    border: none;
    padding: 7px 12px;
    border-radius: 6px;
    cursor: pointer;
}

.delete-btn:hover {
    background: #b93636;
}

.category-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 11px;
    border-radius: 20px;
    background: var(--surface-alt);
    border: 1px solid var(--border);
    color: var(--text);
    font-size: 13px;
    white-space: nowrap;
}

.category-icon {
    font-size: 15px;
}

.transaction-type {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.transaction-type.income-type {
    background: rgba(22, 163, 106, 0.12);
    color: #16a36a;
}

.transaction-type.expense-type {
    background: rgba(220, 76, 76, 0.12);
    color: #dc4c4c;
}

.transaction-message {
    color: var(--text);
    margin-bottom: 15px;
}
</style>

<header class="header">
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

<section class="filter-card">
    <h2>Search Transactions</h2>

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
    </form>
</section>

<section class="transactions">
    <h2>Transaction Records</h2>

    <table>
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
        <?php if (count($transactions) > 0): ?>

            <?php foreach ($transactions as $transaction): ?>
                <tr>
                    <td><?php echo e($transaction['transaction_date']); ?></td>

                    <td><?php echo e($transaction['description'] ?? ''); ?></td>

                    <td><?php echo category_badge($transaction['category']); ?></td>

                    <td>
                        <?php if ($transaction['transaction_type'] === 'income'): ?>
                            <span class="transaction-type income-type">Income</span>
                        <?php else: ?>
                            <span class="transaction-type expense-type">Expense</span>
                        <?php endif; ?>
                    </td>

                    <td class="<?php echo $transaction['transaction_type'] === 'income' ? 'income' : 'expense'; ?>">
                        KSh <?php echo number_format((float)$transaction['amount'], 2); ?>
                    </td>

                    <td>
                        <form
                            method="POST"
                            action="transactions.php"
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
                                value="<?php echo (int)$transaction['id']; ?>"
                            >

                            <button type="submit" class="delete-btn">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>

        <?php else: ?>
            <tr>
                <td colspan="6">No transactions found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</section>

</main>

<?php if (!$isAjax): ?>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
<?php endif; ?>
