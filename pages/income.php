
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
            $message = 'Please enter valid income details.';
            $messageType = 'error';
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

            if (!$isAjax) {
                header('Location: income.php?success=1');
                exit;
            }

            $message = 'Income recorded successfully!';
            $messageType = 'success';
        }
    }
}

if (isset($_GET['success'])) {
    $message = 'Income recorded successfully!';
    $messageType = 'success';
}

$stmt = $pdo->prepare("
    SELECT *
    FROM transactions
    WHERE transaction_type = 'income'
    AND user_id = ?
    ORDER BY transaction_date DESC, id DESC
");
$stmt->execute([$userId]);
$incomes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Income summary calculations
$totalIncome = 0;

foreach ($incomes as $income) {
    $totalIncome += (float)$income['amount'];
}

$incomeCount = count($incomes);

$latestIncome = $incomeCount > 0
    ? (float)$incomes[0]['amount']
    : 0;
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizTrack | Income</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
    background: var(--primary);
    color: white;
    border: none;
    padding: 13px 25px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.submit-btn:hover {
    background: var(--primary-dark);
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

/* INCOME SUMMARY CARDS */

.income-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    margin: 25px 0;
}

.income-summary-card {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
    padding: 24px;
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.income-summary-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(32, 55, 100, 0.12);
}

.income-summary-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 55px;
    height: 55px;
    border-radius: 14px;
    background: rgba(56, 103, 214, 0.12);
    color: var(--primary);
    font-size: 27px;
}

.income-summary-card:nth-child(2) .income-summary-icon {
    background: rgba(22, 163, 106, 0.12);
}

.income-summary-card:nth-child(3) .income-summary-icon {
    background: rgba(139, 92, 246, 0.12);
}

.income-summary-card p {
    margin: 0 0 7px;
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
}

.income-summary-card h2 {
    margin: 0 0 6px;
    color: var(--text);
    font-size: 23px;
    overflow-wrap: anywhere;
}

.income-summary-card span {
    color: var(--muted);
    font-size: 12px;
}

@media (max-width: 900px) {
    .income-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .income-summary {
        grid-template-columns: 1fr;
        gap: 13px;
    }

    .income-summary-card {
        padding: 19px;
    }
}

/* END INCOME SUMMARY CARDS */


/* INCOME PAGE VISUAL UPGRADE */

.main-content > .header {
    margin-bottom: 25px;
}

.form-card,
.transactions {
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow);
}

.form-card {
    padding: 28px;
    margin-bottom: 25px;
}

.form-card h2,
.transactions h2 {
    font-size: 20px;
    font-weight: 700;
    margin-bottom: 22px;
}

.form-card .form-group {
    margin-bottom: 22px;
}

.form-card .form-group label {
    font-size: 14px;
    font-weight: 650;
}

.form-card .form-group input:not([type="radio"]) {
    box-sizing: border-box;
    min-height: 47px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-card .form-group input:not([type="radio"]):focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(56, 103, 214, 0.12);
}

.category-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.category-card {
    min-height: 105px;
    border: 1px solid var(--border);
    border-radius: 14px;
}

.category-option input:checked + .category-card {
    border: 2px solid var(--primary);
}

.submit-btn {
    min-height: 47px;
    padding: 13px 30px;
    border-radius: 10px;
    font-size: 14px;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.submit-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 16px rgba(56, 103, 214, 0.2);
}

.success-message,
.error-message {
    padding: 12px 15px;
    border-radius: 9px;
    font-size: 14px;
}

.success-message {
    background: rgba(22, 163, 106, 0.10);
}

.error-message {
    background: rgba(224, 82, 82, 0.10);
}

.transactions {
    padding: 26px;
}

.transactions table {
    border-collapse: separate;
    border-spacing: 0;
}

.transactions th {
    padding: 16px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    font-size: 12px;
}

.transactions td {
    padding: 17px 16px;
}

.transactions tbody tr:hover {
    background: var(--surface-alt);
}

.transactions td.income {
    font-weight: 700;
    white-space: nowrap;
}

@media (max-width: 650px) {
    .form-card,
    .transactions {
        padding: 18px;
    }

    .category-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .submit-btn {
        width: 100%;
    }
}

/* END INCOME PAGE VISUAL UPGRADE */

</style>

<header class="header">
    <div>
        <h1>Income Management</h1>
        <p>Record and manage your business income.</p>
    </div>
    <div>
        <strong><?php echo e($_SESSION['user_name'] ?? 'BizTrack User'); ?></strong>
    </div>
</header>

<section class="income-summary">
    <div class="income-summary-card">
        <div class="income-summary-icon">💰</div>
        <div>
            <p>Total Income</p>
            <h2>KSh <?php echo number_format($totalIncome, 2); ?></h2>
            <span>All recorded income</span>
        </div>
    </div>

    <div class="income-summary-card">
        <div class="income-summary-icon">📊</div>
        <div>
            <p>Income Records</p>
            <h2><?php echo number_format($incomeCount); ?></h2>
            <span>Total transactions recorded</span>
        </div>
    </div>

    <div class="income-summary-card">
        <div class="income-summary-icon">🪙</div>
        <div>
            <p>Latest Income</p>
            <h2>KSh <?php echo number_format($latestIncome, 2); ?></h2>
            <span>Most recent income entry</span>
        </div>
    </div>
</section>

<section class="form-card">
    <h2>Add New Income</h2>

    <?php if ($message): ?>
        <p class="<?php echo $messageType === 'error' ? 'error-message' : 'success-message'; ?>">
            <?php echo e($message); ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="income.php" data-spa-form>
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

        <div class="form-group">
            <label for="description">Description</label>
            <input type="text" id="description" name="description" required>
        </div>

        <div class="form-group">
    <label>Choose Income Category</label>
    <div class="category-grid">
        <label class="category-option">
            <input type="radio" name="category" value="Sales" required>
            <span class="category-card">
                <span class="category-card-icon">🛍️</span>
                <span>Sales</span>
            </span>
        </label>
        <label class="category-option">
            <input type="radio" name="category" value="Services" required>
            <span class="category-card">
                <span class="category-card-icon">🛠️</span>
                <span>Services</span>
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

        <button type="submit" class="submit-btn">Save Income</button>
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
                    <td><?php echo category_badge($income['category']); ?></td>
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

<?php if (!$isAjax): ?>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
<?php endif; ?>
