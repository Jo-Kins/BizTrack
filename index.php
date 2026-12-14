
<?php
require_once __DIR__ . '/config/auth.php';
require_login();

require_once __DIR__ . '/config/database.php';

$userId = current_user_id();

// Calculate total income for the logged-in user
$incomeQuery = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM transactions
    WHERE transaction_type = 'income'
    AND user_id = ?
");
$incomeQuery->execute([$userId]);
$totalIncome = $incomeQuery->fetchColumn();

// Calculate total expenses for the logged-in user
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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Dashboard</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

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

    <main class="main-content">

        <header class="header">

            <div>
                <h1>Dashboard</h1>
                <p>Welcome to your business financial overview.</p>
            </div>

            <div>
                <strong>
                    <?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?>
                </strong>
            </div>

        </header>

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
                        <td colspan="5">No transactions recorded yet.</td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </section>

    </main>

</div>

<script src="assets/js/app.js"></script>

</body>
</html>
