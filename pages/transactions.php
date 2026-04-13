<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

$success = '';
$error   = '';

// Delete transaction
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM profit_splits WHERE transaction_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM transactions WHERE id = ?")->execute([$id]);
        $pdo->commit();
        $success = 'Transaction deleted.';
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = 'Delete failed: ' . $e->getMessage();
    }
}

// Filters
$filterType    = $_GET['type'] ?? '';
$filterAccount = $_GET['account'] ?? '';
$filterMonth   = $_GET['month'] ?? '';

$where  = ['1=1'];
$params = [];

if ($filterType && in_array($filterType, ['internal', 'outsourced'])) {
    $where[]  = 't.type = ?';
    $params[] = $filterType;
}
if ($filterAccount && in_array($filterAccount, ['swb', 'vihang'])) {
    $where[]  = 't.received_in = ?';
    $params[] = $filterAccount;
}
if ($filterMonth) {
    $where[]  = "DATE_FORMAT(t.transaction_date, '%Y-%m') = ?";
    $params[] = $filterMonth;
}

$whereSQL = implode(' AND ', $where);

$transactions = $pdo->prepare("
    SELECT t.*, c.name AS client_name, ps.swb_share, ps.vihang_share, ps.net_amount, ps.split_ratio
    FROM transactions t
    LEFT JOIN clients c ON c.id = t.client_id
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
    WHERE $whereSQL
    ORDER BY t.transaction_date DESC, t.created_at DESC
");
$transactions->execute($params);
$transactions = $transactions->fetchAll();

// Totals for filtered result
$totalIncome = array_sum(array_column($transactions, 'total_amount'));
$totalSwb    = array_sum(array_column($transactions, 'swb_share'));
$totalVihang = array_sum(array_column($transactions, 'vihang_share'));
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-cash-stack"></i> Transactions</h4>
    <a href="<?= BASE_URL ?>pages/add_transaction.php" class="btn btn-dark btn-sm">
        <i class="bi bi-plus-circle"></i> Add Income
    </a>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label small mb-1">Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <option value="internal" <?= $filterType === 'internal' ? 'selected' : '' ?>>Internal</option>
                    <option value="outsourced" <?= $filterType === 'outsourced' ? 'selected' : '' ?>>Outsourced</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-1">Account</label>
                <select name="account" class="form-select form-select-sm">
                    <option value="">All Accounts</option>
                    <option value="swb" <?= $filterAccount === 'swb' ? 'selected' : '' ?>>SWB</option>
                    <option value="vihang" <?= $filterAccount === 'vihang' ? 'selected' : '' ?>>Vihang</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-1">Month</label>
                <input type="month" name="month" class="form-control form-control-sm" value="<?= htmlspecialchars($filterMonth) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                <a href="?" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary row -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card bg-warning bg-opacity-10 border-warning text-center py-2">
            <div class="small text-muted">Total Income</div>
            <div class="fw-bold fs-5">₹<?= number_format($totalIncome, 2) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card bg-primary bg-opacity-10 border-primary text-center py-2">
            <div class="small text-muted">SWB Share</div>
            <div class="fw-bold fs-5 text-primary">₹<?= number_format($totalSwb, 2) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card bg-success bg-opacity-10 border-success text-center py-2">
            <div class="small text-muted">Vihang Share</div>
            <div class="fw-bold fs-5 text-success">₹<?= number_format($totalVihang, 2) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Client</th>
                        <th>Description</th>
                        <th>Total</th>
                        <th>Expense</th>
                        <th>Net</th>
                        <th>Type</th>
                        <th>Account</th>
                        <th>Ratio</th>
                        <th>SWB</th>
                        <th>Vihang</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                    <tr><td colspan="13" class="text-center text-muted py-4">No transactions found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($transactions as $i => $t): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= date('d M Y', strtotime($t['transaction_date'])) ?></td>
                        <td><?= htmlspecialchars($t['client_name'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($t['description'] ?? '—') ?></td>
                        <td class="fw-semibold">₹<?= number_format($t['total_amount'], 2) ?></td>
                        <td class="text-danger"><?= $t['expense_amount'] > 0 ? '₹' . number_format($t['expense_amount'], 2) : '—' ?></td>
                        <td>₹<?= number_format($t['net_amount'] ?? $t['total_amount'], 2) ?></td>
                        <td>
                            <span class="badge <?= $t['type'] === 'outsourced' ? 'badge-outsourced' : 'badge-internal' ?>">
                                <?= ucfirst($t['type']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $t['received_in'] === 'swb' ? 'bg-primary' : 'bg-success' ?>">
                                <?= strtoupper($t['received_in']) ?>
                            </span>
                        </td>
                        <td class="text-muted small"><?= $t['split_ratio'] ?? '—' ?></td>
                        <td class="text-primary fw-semibold">₹<?= number_format($t['swb_share'] ?? 0, 2) ?></td>
                        <td class="text-success fw-semibold">₹<?= number_format($t['vihang_share'] ?? 0, 2) ?></td>
                        <td>
                            <a href="?delete=<?= $t['id'] ?><?= $filterType ? '&type='.$filterType : '' ?><?= $filterAccount ? '&account='.$filterAccount : '' ?>"
                               class="btn btn-sm btn-outline-danger"
                               onclick="return confirm('Delete this transaction? This cannot be undone.')">
                                <i class="bi bi-trash"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
