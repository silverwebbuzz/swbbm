<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/header.php';

// Total income
$totals = $pdo->query("
    SELECT
        COALESCE(SUM(total_amount), 0) AS total_income,
        COALESCE(SUM(expense_amount), 0) AS total_expense,
        COALESCE(SUM(total_amount - expense_amount), 0) AS net_income
    FROM transactions
")->fetch();

// SWB & Vihang shares from profit_splits
$shares = $pdo->query("
    SELECT
        COALESCE(SUM(swb_share), 0) AS total_swb,
        COALESCE(SUM(vihang_share), 0) AS total_vihang
    FROM profit_splits
")->fetch();

// Settlements balance
// Positive = SWB owes Vihang, Negative = Vihang owes SWB
$settlements = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN from_user = 1 THEN amount ELSE -amount END), 0) AS swb_paid
    FROM settlements
")->fetch();

// Recent 5 transactions
$recent = $pdo->query("
    SELECT t.*, c.name AS client_name, ps.swb_share, ps.vihang_share, ps.split_ratio
    FROM transactions t
    LEFT JOIN clients c ON c.id = t.client_id
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
    ORDER BY t.transaction_date DESC, t.created_at DESC
    LIMIT 5
")->fetchAll();

// Month-wise summary (last 6 months)
$monthly = $pdo->query("
    SELECT
        DATE_FORMAT(transaction_date, '%b %Y') AS month,
        SUM(total_amount) AS income,
        SUM(ps.swb_share) AS swb,
        SUM(ps.vihang_share) AS vihang
    FROM transactions t
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
    WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(transaction_date, '%Y-%m')
    ORDER BY MIN(transaction_date) ASC
")->fetchAll();

$swbUserId    = 1;
$vihangUserId = 2;

// Net balance: how much does SWB owe Vihang (or vice versa)
// Money received in SWB account → Vihang's share is pending for Vihang
// Money received in Vihang account → SWB's share is pending for SWB
$balance = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN received_in = 'swb' THEN ps.vihang_share ELSE -ps.swb_share END), 0) AS raw_balance
    FROM transactions t
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
")->fetch();

$settledAmount = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN from_user = 1 THEN amount ELSE -amount END), 0) AS settled
    FROM settlements
")->fetch();

// raw_balance > 0: SWB must pay Vihang | < 0: Vihang must pay SWB
$netBalance = $balance['raw_balance'] - $settledAmount['settled'];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-speedometer2"></i> Dashboard</h4>
    <a href="<?= BASE_URL ?>pages/add_transaction.php" class="btn btn-dark btn-sm">
        <i class="bi bi-plus-circle"></i> Add Income
    </a>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="card stat-card total h-100">
            <div class="stat-label"><i class="bi bi-cash"></i> Total Income</div>
            <div class="stat-value text-warning">₹<?= number_format($totals['total_income'], 2) ?></div>
            <div class="small text-muted mt-1">Net: ₹<?= number_format($totals['net_income'], 2) ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card stat-card swb h-100">
            <div class="stat-label"><i class="bi bi-building"></i> SWB Share</div>
            <div class="stat-value text-primary">₹<?= number_format($shares['total_swb'], 2) ?></div>
            <div class="small text-muted mt-1">Bhavik / Silverwebbuzz</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card stat-card vihang h-100">
            <div class="stat-label"><i class="bi bi-person"></i> Vihang Share</div>
            <div class="stat-value text-success">₹<?= number_format($shares['total_vihang'], 2) ?></div>
            <div class="small text-muted mt-1">Bird Morning</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card stat-card pending h-100">
            <div class="stat-label"><i class="bi bi-arrow-left-right"></i> Net Balance Due</div>
            <?php if ($netBalance > 0): ?>
                <div class="stat-value text-danger">₹<?= number_format(abs($netBalance), 2) ?></div>
                <div class="small text-muted mt-1">SWB to pay Vihang</div>
            <?php elseif ($netBalance < 0): ?>
                <div class="stat-value text-danger">₹<?= number_format(abs($netBalance), 2) ?></div>
                <div class="small text-muted mt-1">Vihang to pay SWB</div>
            <?php else: ?>
                <div class="stat-value text-success">₹0.00</div>
                <div class="small text-muted mt-1">All Settled</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Monthly Summary Table -->
<?php if (!empty($monthly)): ?>
<div class="card mb-4">
    <div class="card-header bg-dark text-white">
        <i class="bi bi-bar-chart"></i> Last 6 Months Summary
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Total Income</th>
                        <th>SWB Share</th>
                        <th>Vihang Share</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($monthly as $m): ?>
                    <tr>
                        <td><?= htmlspecialchars($m['month']) ?></td>
                        <td>₹<?= number_format($m['income'], 2) ?></td>
                        <td class="text-primary">₹<?= number_format($m['swb'], 2) ?></td>
                        <td class="text-success">₹<?= number_format($m['vihang'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Recent Transactions -->
<div class="card">
    <div class="card-header bg-dark text-white d-flex justify-content-between">
        <span><i class="bi bi-clock-history"></i> Recent Transactions</span>
        <a href="<?= BASE_URL ?>pages/transactions.php" class="btn btn-sm btn-outline-light">View All</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Client</th>
                        <th>Description</th>
                        <th>Amount</th>
                        <th>Type</th>
                        <th>Received In</th>
                        <th>SWB</th>
                        <th>Vihang</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No transactions yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($recent as $t): ?>
                    <tr>
                        <td><?= date('d M Y', strtotime($t['transaction_date'])) ?></td>
                        <td><?= htmlspecialchars($t['client_name'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($t['description'] ?? '—') ?></td>
                        <td class="fw-semibold">₹<?= number_format($t['total_amount'], 2) ?></td>
                        <td>
                            <span class="badge <?= $t['type'] === 'outsourced' ? 'badge-outsourced' : 'badge-internal' ?>">
                                <?= ucfirst($t['type']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-secondary"><?= strtoupper($t['received_in']) ?></span>
                        </td>
                        <td class="text-primary">₹<?= number_format($t['swb_share'] ?? 0, 2) ?></td>
                        <td class="text-success">₹<?= number_format($t['vihang_share'] ?? 0, 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
