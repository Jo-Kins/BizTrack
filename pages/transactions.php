
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();
$message = '';

// Delete only the logged-in user's transaction
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {

    if (!verify_csrf_token()) {
        die('Invalid request. Please refresh the page and try again.');
    }

    $id = filter_var($_POST['delete_id'], FILTER_VALIDATE_INT);

    if ($id && $id > 0) {
        $stmt = $pdo->prepare("
            DELETE FROM transactions
            WHERE id = ? AND user_id = ?
        ");

        $stmt->execute([$id, $userId]);

        if ($stmt->rowCount() > 0) {
            header('Location: transactions.php?deleted=1');
            exit;
        } else {
            $message = 'Transaction not found or you are not authorized to delete it.';
        }
    }
}

if (isset($_GET['deleted'])) {
    $message = 'Transaction deleted successfully!';
}

// Search and filter
$search = trim($_GET['search'] ?? '');
$type = $_GET['type'] ?? 'all';

// Always restrict transactions to the logged-in user
$sql = "SELECT * FROM transactions WHERE user_id = ?";
$params = [$userId];

if ($search !== '') {
    $sql .= " AND (description LIKE ? OR category LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (in_array($type, ['income', 'expense'], true)) {
    $sql .= " AND transaction_type = ?";
    $params[] = $type;
}

$sql .= " ORDER BY transaction_date DESC, id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Transactions</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .filter-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .filter-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            padding: 12px;
            border: 1px solid #dce3ed;
            border-radius: 7px;
        }

        .filter-form input {
            flex: 1;
            min-width: 180px;
        }

        .filter-form button {
            padding: 12px 22px;
            background: #2368c4;
            color: white;
            border: none;
            border-radius: 7px;
            cursor: pointer;
        }

        .delete-btn {
            background: #e05252;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
        }

        .success-message {
            color: #16a36a;
            margin-bottom: 15px;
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
            <a href="transactions.php" class="active">Transactions</a>
            <a href="#">Reports</a>
            <a href="#">Settings</a>
        </nav>
    </aside>

    <main class="main-content">

        <header class="header">
            <div>
                <h1>Transactions</h1>
                <p>View and manage all business transactions.</p>
            </div>

            <div>
                <span>
                    Welcome, <?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?>
                </span>
                |
                <a href="../logout.php">Logout</a>
            </div>
        </header>

        <?php if ($message): ?>
            <p class="success-message">
                <?php echo e($message); ?>
            </p>
        <?php endif; ?>

        <section class="filter-card">

            <h2>Search and Filter</h2>
            <br>

            <form method="GET" class="filter-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search description or category"
                    value="<?php echo e($search); ?>"
                >

                <select name="type">
                    <option value="all">All Transactions</option>

                    <option value="income"
                        <?php echo $type === 'income' ? 'selected' : ''; ?>>
                        Income
                    </option>

                    <option value="expense"
                        <?php echo $type === 'expense' ? 'selected' : ''; ?>>
                        Expenses
                    </option>
                </select>

                <button type="submit">Apply Filter</button>

            </form>

        </section>

        <section class="transactions">

            <h2>All Transactions</h2>
            <br>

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
                                    KSh <?php echo number_format((float)$transaction['amount'], 2); ?>
                                </td>

                                <td>
                                    <form method="POST"
                                          onsubmit="return confirm('Are you sure you want to delete this transaction?');">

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

                                        <button type="submit" class="delete-btn">
                                            Delete
                                        </button>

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

</div>

</body>
</html>
