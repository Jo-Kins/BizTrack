
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token()) {
        $message = 'Invalid form submission. Please try again.';
        $messageType = 'error';
    } else {
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $amount = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_FLOAT);
        $date = $_POST['transaction_date'] ?? '';

        $validDate = false;

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches)) {
            $validDate = checkdate(
                (int)$matches[2],
                (int)$matches[3],
                (int)$matches[1]
            );
        }

        if (
            $description === '' ||
            $category === '' ||
            $amount === false ||
            $amount <= 0 ||
            !$validDate
        ) {
            $message = 'Please enter valid expense details.';
            $messageType = 'error';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO transactions
                (user_id, transaction_type, category, description, amount, transaction_date)
                VALUES (?, 'expense', ?, ?, ?, ?)
            ");

            $stmt->execute([
                $userId,
                $category,
                $description,
                $amount,
                $date
            ]);

            if (!$isAjax) {
                header('Location: expenses.php?success=1');
                exit;
            }

            $message = 'Expense recorded successfully!';
        }
    }
}

if (isset($_GET['success'])) {
    $message = 'Expense recorded successfully!';
}

// Fetch only the logged-in user's expenses
$stmt = $pdo->prepare("
    SELECT *
    FROM transactions
    WHERE transaction_type = 'expense'
    AND user_id = ?
    ORDER BY transaction_date DESC, id DESC
");

$stmt->execute([$userId]);
$expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Expenses</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <aside class="sidebar">
        <div class="logo">Biz<span>Track</span></div>
        <nav>
            <a href="../index.php">Dashboard</a>
            <a href="income.php">Income</a>
            <a href="expenses.php" class="active">Expenses</a>
            <a href="transactions.php">Transactions</a>
            <a href="reports.php">Reports</a>
            <a href="settings.php">Settings</a>
            <a href="../logout.php">Logout</a>
        </nav>
    </aside>
<?php endif; ?>

<main class="main-content">

    <style>
    .form-card {
        background: white;
        padding: 25px;
        border-radius: 12px;
        margin-bottom: 25px;
    }

    .form-group {
        margin-bottom: 18px;
    }

    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: bold;
    }

    .form-group input,
    .form-group select {
        width: 100%;
        padding: 12px;
        border: 1px solid #dce3ed;
        border-radius: 7px;
    }

    .submit-btn {
        background: #e05252;
        color: white;
        border: none;
        padding: 13px 25px;
        border-radius: 7px;
        cursor: pointer;
    }

    .success-message {
        color: #16a36a;
        margin-bottom: 15px;
    }

    .error-message {
        color: #e05252;
        margin-bottom: 15px;
    }
    </style>

    <header class="header">
        <div>
            <h1>Expense Management</h1>
            <p>Record and monitor your business expenses.</p>
        </div>

        <div>
            <strong><?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?></strong>
        </div>
    </header>

    <section class="form-card">

        <h2>Add New Expense</h2>
        <br>

        <?php if ($message): ?>
            <p class="<?php echo $messageType === 'error' ? 'error-message' : 'success-message'; ?>">
                <?php echo e($message); ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="expenses.php" data-spa-form>

            <input type="hidden" name="csrf_token"
                   value="<?php echo e(csrf_token()); ?>">

            <div class="form-group">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" required>
            </div>

            <div class="form-group">
                <label for="category">Category</label>

                <select id="category" name="category" required>
                    <option value="">Select category</option>
                    <option value="Stock">Stock</option>
                    <option value="Transport">Transport</option>
                    <option value="Utilities">Utilities</option>
                    <option value="Rent">Rent</option>
                    <option value="Salaries">Salaries</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label for="amount">Amount (KSh)</label>
                <input type="number" id="amount" name="amount"
                       min="0.01" step="0.01" required>
            </div>

            <div class="form-group">
                <label for="transaction_date">Transaction Date</label>
                <input type="date" id="transaction_date"
                       name="transaction_date"
                       value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <button type="submit" class="submit-btn">
                Save Expense
            </button>

        </form>

    </section>

    <section class="transactions">

        <h2>Expense Records</h2>

        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Category</th>
                    <th>Amount</th>
                </tr>
            </thead>

            <tbody>

                <?php if (count($expenses) > 0): ?>

                    <?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td><?php echo e($expense['transaction_date']); ?></td>
                            <td><?php echo e($expense['description'] ?? ''); ?></td>
                            <td><?php echo e($expense['category']); ?></td>
                            <td class="expense">
                                KSh <?php echo number_format((float)$expense['amount'], 2); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4">No expense records found.</td>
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
