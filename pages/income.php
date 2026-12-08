
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';

$message = '';
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token()) {
        $message = 'Invalid form submission. Please try again.';
    } else {
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $amount = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_FLOAT);
        $date = $_POST['transaction_date'] ?? '';

        if (
            $description === '' ||
            $category === '' ||
            $amount === false ||
            $amount <= 0 ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        ) {
            $message = 'Please enter valid income details.';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO transactions
                (user_id, transaction_type, category, description, amount, transaction_date)
                VALUES (?, 'income', ?, ?, ?, ?)
            ");

            $stmt->execute([
                $userId,
                $category,
                $description,
                $amount,
                $date
            ]);

            header('Location: income.php?success=1');
            exit;
        }
    }
}

if (isset($_GET['success'])) {
    $message = 'Income recorded successfully!';
}

// Fetch only the logged-in user's income
$stmt = $pdo->prepare("
    SELECT * FROM transactions
    WHERE transaction_type = 'income'
    AND user_id = ?
    ORDER BY transaction_date DESC, id DESC
");

$stmt->execute([$userId]);

$incomes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Income</title>
    <link rel="stylesheet" href="../assets/css/style.css">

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
            background: #2368c4;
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
    </style>
</head>

<body>

<div class="container">

    <aside class="sidebar">
        <div class="logo">Biz<span>Track</span></div>

        <nav>
            <a href="../index.php">Dashboard</a>
            <a href="income.php" class="active">Income</a>
            <a href="expenses.php">Expenses</a>
            <a href="transactions.php">Transactions</a>
            <a href="#">Reports</a>
            <a href="#">Settings</a>
            <a href="../logout.php">Logout</a>
        </nav>
    </aside>

    <main class="main-content">

        <header class="header">
            <div>
                <h1>Income Management</h1>
                <p>Record and manage your business income.</p>
            </div>

            <div>
                <strong><?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?></strong>
            </div>
        </header>

        <section class="form-card">

            <h2>Add New Income</h2>
            <br>

            <?php if ($message): ?>
                <p class="success-message">
                    <?php echo e($message); ?>
                </p>
            <?php endif; ?>

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?php echo e(csrf_token()); ?>">

                <div class="form-group">
                    <label>Description</label>
                    <input type="text" name="description" required>
                </div>

                <div class="form-group">
                    <label>Category</label>

                    <select name="category" required>
                        <option value="">Select category</option>
                        <option value="Sales">Sales</option>
                        <option value="Services">Services</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Amount (KSh)</label>
                    <input type="number" name="amount"
                           min="0.01" step="0.01" required>
                </div>

                <div class="form-group">
                    <label>Transaction Date</label>
                    <input type="date" name="transaction_date"
                           value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <button type="submit" class="submit-btn">
                    Save Income
                </button>

            </form>

        </section>

        <section class="transactions">

            <h2>Income Records</h2>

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

                    <?php if (count($incomes) > 0): ?>

                        <?php foreach ($incomes as $income): ?>

                            <tr>
                                <td><?php echo e($income['transaction_date']); ?></td>

                                <td><?php echo e($income['description'] ?? ''); ?></td>

                                <td><?php echo e($income['category']); ?></td>

                                <td class="income">
                                    KSh <?php echo number_format((float)$income['amount'], 2); ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4">No income records found.</td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </section>

    </main>

</div>

</body>
</html>
