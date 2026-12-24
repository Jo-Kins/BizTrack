
<?php
require_once __DIR__ . '/../config/auth.php';
require_login();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/categories.php';

$userId = current_user_id();

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $message = 'Invalid form submission. Please refresh and try again.';
        $messageType = 'error';
    } else {
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $amount = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_FLOAT);
        $date = $_POST['transaction_date'] ?? '';

        $validDate = false;

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $dateParts = explode('-', $date);
            $validDate = checkdate(
                (int)$dateParts[1],
                (int)$dateParts[2],
                (int)$dateParts[0]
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
            $messageType = 'success';
        }
    }
}

if (isset($_GET['success'])) {
    $message = 'Expense recorded successfully!';
    $messageType = 'success';
}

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
    background: var(--surface);
    color: var(--text);
    padding: 25px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    margin-bottom: 25px;
    box-shadow: var(--shadow);
}

.form-card .form-group {
    margin-bottom: 18px;
}

.form-card .form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: var(--text);
}

.form-card .form-group input,
.form-card .form-group select {
    width: 100%;
    padding: 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface-alt);
    color: var(--text);
}

.submit-btn {
    background: #dc4c4c;
    color: white;
    border: none;
    padding: 13px 25px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.submit-btn:hover {
    background: #b93636;
}

.success-message {
    color: #16a36a;
    margin-bottom: 15px;
}

.error-message {
    color: #e05252;
    margin-bottom: 15px;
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
/* Category selection cards */
.category-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 12px;
    margin-top: 10px;
}

.category-option {
    position: relative;
    display: block;
    margin: 0;
    cursor: pointer;
}

.category-option input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.category-card {
    min-height: 90px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 15px 10px;
    border: 2px solid transparent;
    border-radius: 12px;
    background: var(--surface-alt);
    color: var(--text);
    text-align: center;
    font-weight: 600;
    transition: all 0.2s ease;
}

.category-card-icon {
    font-size: 27px;
}

.category-option:hover .category-card {
    border-color: var(--primary);
    transform: translateY(-2px);
}

.category-option input:checked + .category-card {
    background: var(--primary);
    color: #ffffff;
    border-color: var(--primary);
    box-shadow: 0 4px 12px rgba(56, 103, 214, 0.25);
}

.category-option input:focus-visible + .category-card {
    outline: 3px solid var(--primary);
    outline-offset: 3px;
}
</style>

<header class="header">
    <div>
        <h1>Expense Management</h1>
        <p>Record and manage your business expenses.</p>
    </div>

    <div>
        <strong><?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?></strong>
    </div>
</header>

<section class="form-card">
    <h2>Add New Expense</h2>

    <?php if ($message): ?>
        <p class="<?php echo $messageType === 'error' ? 'error-message' : 'success-message'; ?>">
            <?php echo e($message); ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="expenses.php" data-spa-form>
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

        <div class="form-group">
            <label for="description">Description</label>
            <input type="text" id="description" name="description" required>
        </div>

        <div class="form-group">
    <label>Choose Expense Category</label>
    <div class="category-grid">
        <label class="category-option">
            <input type="radio" name="category" value="Stock" required>
            <span class="category-card">
                <span class="category-card-icon">📦</span>
                <span>Stock</span>
            </span>
        </label>
        <label class="category-option">
            <input type="radio" name="category" value="Transport" required>
            <span class="category-card">
                <span class="category-card-icon">🚚</span>
                <span>Transport</span>
            </span>
        </label>
        <label class="category-option">
            <input type="radio" name="category" value="Utilities" required>
            <span class="category-card">
                <span class="category-card-icon">⚡</span>
                <span>Utilities</span>
            </span>
        </label>
        <label class="category-option">
            <input type="radio" name="category" value="Rent" required>
            <span class="category-card">
                <span class="category-card-icon">🏠</span>
                <span>Rent</span>
            </span>
        </label>
        <label class="category-option">
            <input type="radio" name="category" value="Salaries" required>
            <span class="category-card">
                <span class="category-card-icon">👥</span>
                <span>Salaries</span>
            </span>
        </label>
        <label class="category-option">
            <input type="radio" name="category" value="Other" required>
            <span class="category-card">
                <span class="category-card-icon">📁</span>
                <span>Other</span>
            </span>
        </label>
    </div>
</div>

        <div class="form-group">
            <label for="amount">Amount (KSh)</label>
            <input type="number" id="amount" name="amount" min="0.01" step="0.01" required>
        </div>

        <div class="form-group">
            <label for="transaction_date">Transaction Date</label>
            <input type="date" id="transaction_date" name="transaction_date"
                value="<?php echo date('Y-m-d'); ?>" required>
        </div>

        <button type="submit" class="submit-btn">Save Expense</button>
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
                    <td><?php echo category_badge($expense['category']); ?></td>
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
