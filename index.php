<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/header.php';

// Total income & shares
$totals = $pdo->query("
    SELECT
        COALESCE(SUM(t.total_amount), 0)              AS total_income,
        COALESCE(SUM(ps.swb_share), 0)                AS total_swb,
        COALESCE(SUM(ps.vihang_share), 0)             AS total_vihang
    FROM transactions t
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
")->fetch();

// ---------------------------------------------------------------
// BALANCE LOGIC (simple and correct):
// Each transaction: money came into one account.
// The OTHER partner's share is OWED to them.
//   → received_in = swb  : Vihang's share is sitting with SWB  → SWB owes Vihang
//   → received_in = vihang: SWB's share is sitting with Vihang → Vihang owes SWB
//
// gross_swb_owes_vihang  = SUM(vihang_share) where received_in = swb
// gross_vihang_owes_swb  = SUM(swb_share)   where received_in = vihang
// raw = gross_swb_owes_vihang - gross_vihang_owes_swb
//   raw > 0 → SWB owes Vihang
//   raw < 0 → Vihang owes SWB
//
// Settlements: from_user=1(SWB) paid TO Vihang → reduces SWB debt
//              from_user=2(Vihang) paid TO SWB → reduces Vihang debt
// settled_net = SWB_paid_to_Vihang - Vihang_paid_to_SWB
// netBalance = raw - settled_net
// ---------------------------------------------------------------
$raw = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN t.received_in = 'swb'    THEN ps.vihang_share ELSE 0 END), 0) AS swb_owes_vihang,
        COALESCE(SUM(CASE WHEN t.received_in = 'vihang' THEN ps.swb_share    ELSE 0 END), 0) AS vihang_owes_swb
    FROM transactions t
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
")->fetch();

$settled = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN from_user = 1 THEN amount ELSE 0 END), 0) AS swb_paid,
        COALESCE(SUM(CASE WHEN from_user = 2 THEN amount ELSE 0 END), 0) AS vihang_paid
    FROM settlements
")->fetch();

// raw: positive = SWB owes Vihang, negative = Vihang owes SWB
$rawBalance   = $raw['swb_owes_vihang'] - $raw['vihang_owes_swb'];
$settledNet   = $settled['swb_paid'] - $settled['vihang_paid']; // SWB paid more = positive
$netBalance   = $rawBalance - $settledNet;
// netBalance > 0: SWB still owes Vihang | netBalance < 0: Vihang still owes SWB

// Recent 5 transactions
$recent = $pdo->query("
    SELECT t.*, c.name AS client_name, ps.swb_share, ps.vihang_share, ps.split_ratio
    FROM transactions t
    LEFT JOIN clients c ON c.id = t.client_id
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
    ORDER BY t.transaction_date DESC, t.created_at DESC
    LIMIT 5
")->fetchAll();

// Last 6 months summary
$monthly = $pdo->query("
    SELECT
        DATE_FORMAT(transaction_date, '%b %Y') AS month,
        DATE_FORMAT(transaction_date, '%Y-%m') AS month_sort,
        SUM(t.total_amount)  AS income,
        SUM(ps.swb_share)    AS swb,
        SUM(ps.vihang_share) AS vihang
    FROM transactions t
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
    WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY month_sort, month
    ORDER BY month_sort ASC
")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-speedometer2"></i> Dashboard</h4>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>pages/report.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-file-earmark-spreadsheet"></i> XLS Report
        </a>
        <a href="<?= BASE_URL ?>pages/add_transaction.php" class="btn btn-dark btn-sm">
            <i class="bi bi-plus-circle"></i> Add Income
        </a>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="card stat-card total h-100">
            <div class="stat-label"><i class="bi bi-cash"></i> Total Income</div>
            <div class="stat-value text-warning">₹<?= number_format($totals['total_income'], 2) ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card stat-card swb h-100">
            <div class="stat-label"><i class="bi bi-building"></i> SWB Total Share</div>
            <div class="stat-value text-primary">₹<?= number_format($totals['total_swb'], 2) ?></div>
            <div class="small text-muted mt-1">Bhavik / Silverwebbuzz</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card stat-card vihang h-100">
            <div class="stat-label"><i class="bi bi-person"></i> Vihang Total Share</div>
            <div class="stat-value text-success">₹<?= number_format($totals['total_vihang'], 2) ?></div>
            <div class="small text-muted mt-1">Bird Morning</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card stat-card pending h-100">
            <div class="stat-label"><i class="bi bi-arrow-left-right"></i> Balance Due</div>
            <?php if (abs($netBalance) < 1): ?>
                <div class="stat-value text-success">₹0.00</div>
                <div class="small text-success mt-1"><i class="bi bi-check-circle"></i> All Settled</div>
            <?php elseif ($netBalance > 0): ?>
                <div class="stat-value text-danger">₹<?= number_format($netBalance, 2) ?></div>
                <div class="small text-muted mt-1">SWB to pay Vihang</div>
            <?php else: ?>
                <div class="stat-value text-danger">₹<?= number_format(abs($netBalance), 2) ?></div>
                <div class="small text-muted mt-1">Vihang to pay SWB</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Balance Breakdown -->
<div class="card mb-4">
    <div class="card-header bg-dark text-white"><i class="bi bi-calculator"></i> Balance Breakdown</div>
    <div class="card-body">
        <div class="row text-center g-3">
            <div class="col-md-3">
                <div class="small text-muted">Money in SWB acct → owed to Vihang</div>
                <div class="fw-bold text-danger">₹<?= number_format($raw['swb_owes_vihang'], 2) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Money in Vihang acct → owed to SWB</div>
                <div class="fw-bold text-danger">₹<?= number_format($raw['vihang_owes_swb'], 2) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Total Settled (net SWB→Vihang)</div>
                <div class="fw-bold text-success">₹<?= number_format($settledNet, 2) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted fw-bold">Final Balance</div>
                <?php if (abs($netBalance) < 1): ?>
                    <div class="fw-bold text-success">Settled ✓</div>
                <?php elseif ($netBalance > 0): ?>
                    <div class="fw-bold text-danger">SWB owes Vihang ₹<?= number_format($netBalance, 2) ?></div>
                <?php else: ?>
                    <div class="fw-bold text-danger">Vihang owes SWB ₹<?= number_format(abs($netBalance), 2) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Monthly Summary -->
<?php if (!empty($monthly)): ?>
<div class="card mb-4">
    <div class="card-header bg-dark text-white"><i class="bi bi-bar-chart"></i> Last 6 Months</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Month</th><th>Income</th><th>SWB</th><th>Vihang</th></tr></thead>
                <tbody>
                    <?php foreach ($monthly as $m): ?>
                    <tr>
                        <td><?= htmlspecialchars($m['month']) ?></td>
                        <td>₹<?= number_format($m['income'], 2) ?></td>
                        <td class="text-primary fw-semibold">₹<?= number_format($m['swb'], 2) ?></td>
                        <td class="text-success fw-semibold">₹<?= number_format($m['vihang'], 2) ?></td>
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
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clock-history"></i> Recent Transactions</span>
        <a href="<?= BASE_URL ?>pages/transactions.php" class="btn btn-sm btn-outline-light">View All</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Date</th><th>Client</th><th>Description</th>
                        <th>Amount</th><th>Type</th><th>In Account</th><th>SWB</th><th>Vihang</th>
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
                        <td><span class="badge <?= $t['type'] === 'outsourced' ? 'badge-outsourced' : 'badge-internal' ?>"><?= ucfirst($t['type']) ?></span></td>
                        <td><span class="badge <?= $t['received_in'] === 'swb' ? 'bg-primary' : 'bg-success' ?>"><?= strtoupper($t['received_in']) ?></span></td>
                        <td class="text-primary fw-semibold">₹<?= number_format($t['swb_share'] ?? 0, 2) ?></td>
                        <td class="text-success fw-semibold">₹<?= number_format($t['vihang_share'] ?? 0, 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
