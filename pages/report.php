<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

// Filters
$year = isset($_GET['year']) ? (int)$_GET['year'] : 0;
$account = isset($_GET['account']) ? $_GET['account'] : '';
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';

// Available years
$years = $pdo->query("
    SELECT DISTINCT YEAR(transaction_date) AS yr
    FROM transactions
    ORDER BY yr DESC
")->fetchAll(PDO::FETCH_COLUMN);

// Build WHERE
$where = ['1=1'];
$params = [];
if ($year) {
    $where[] = 'YEAR(t.transaction_date) = ?';
    $params[] = $year;
}
if ($account) {
    $where[] = 't.received_in = ?';
    $params[] = $account;
}
if ($type_filter) {
    $where[] = 't.type = ?';
    $params[] = $type_filter;
}
$whereStr = implode(' AND ', $where);

// All transactions for report
$stmt = $pdo->prepare("
    SELECT
        t.id,
        t.transaction_date,
        c.name           AS client_name,
        t.description,
        t.total_amount,
        t.expense_amount,
        t.type,
        t.received_in,
        ps.swb_share,
        ps.vihang_share,
        ps.split_ratio
    FROM transactions t
    LEFT JOIN clients c ON c.id = t.client_id
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
    WHERE $whereStr
    ORDER BY t.transaction_date ASC, t.created_at ASC
");
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Group by financial year (Apr–Mar)
function getFinancialYear($date) {
    $y = (int)date('Y', strtotime($date));
    $m = (int)date('m', strtotime($date));
    if ($m >= 4) return $y . '-' . ($y + 1);
    return ($y - 1) . '-' . $y;
}

$grouped = [];
foreach ($transactions as $t) {
    $fy = getFinancialYear($t['transaction_date']);
    $grouped[$fy][] = $t;
}
ksort($grouped);

// Grand totals
$grand_income = $grand_swb = $grand_vihang = 0;
foreach ($transactions as $t) {
    $grand_income  += $t['total_amount'];
    $grand_swb     += $t['swb_share'] ?? 0;
    $grand_vihang  += $t['vihang_share'] ?? 0;
}

// Balance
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

$rawBalance = $raw['swb_owes_vihang'] - $raw['vihang_owes_swb'];
$settledNet = $settled['swb_paid'] - $settled['vihang_paid'];
$netBalance = $rawBalance - $settledNet;

// Settlements list
$settlements = $pdo->query("
    SELECT s.*, u.name AS from_name
    FROM settlements s
    JOIN users u ON u.id = s.from_user
    ORDER BY s.settlement_date ASC
")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet"></i> XLS-Style Report</h4>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-printer"></i> Print
        </button>
        <a href="<?= BASE_URL ?>index.php" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label small mb-1">Financial Year</label>
                <select name="year" class="form-select form-select-sm">
                    <option value="">All Years</option>
                    <?php foreach ($years as $yr): ?>
                        <option value="<?= $yr ?>" <?= $year == $yr ? 'selected' : '' ?>><?= $yr ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-1">Account</label>
                <select name="account" class="form-select form-select-sm">
                    <option value="">All Accounts</option>
                    <option value="swb" <?= $account === 'swb' ? 'selected' : '' ?>>SWB</option>
                    <option value="vihang" <?= $account === 'vihang' ? 'selected' : '' ?>>Vihang</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-1">Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <option value="internal" <?= $type_filter === 'internal' ? 'selected' : '' ?>>Internal (60/40)</option>
                    <option value="outsourced" <?= $type_filter === 'outsourced' ? 'selected' : '' ?>>Outsourced (50/50)</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-dark btn-sm">Filter</button>
                <a href="?" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 border-warning">
            <div class="card-body py-3">
                <div class="small text-muted">Total Income</div>
                <div class="fs-5 fw-bold text-warning">₹<?= number_format($grand_income, 2) ?></div>
                <div class="small text-muted"><?= count($transactions) ?> transactions</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 border-primary">
            <div class="card-body py-3">
                <div class="small text-muted">SWB Total</div>
                <div class="fs-5 fw-bold text-primary">₹<?= number_format($grand_swb, 2) ?></div>
                <div class="small text-muted">Bhavik / Silverwebbuzz</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 border-success">
            <div class="card-body py-3">
                <div class="small text-muted">Vihang Total</div>
                <div class="fs-5 fw-bold text-success">₹<?= number_format($grand_vihang, 2) ?></div>
                <div class="small text-muted">Bird Morning</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 <?= abs($netBalance) < 1 ? 'border-success' : 'border-danger' ?>">
            <div class="card-body py-3">
                <div class="small text-muted">Balance Due</div>
                <?php if (abs($netBalance) < 1): ?>
                    <div class="fs-5 fw-bold text-success">All Settled</div>
                <?php elseif ($netBalance > 0): ?>
                    <div class="fs-5 fw-bold text-danger">₹<?= number_format($netBalance, 2) ?></div>
                    <div class="small text-danger">SWB owes Vihang</div>
                <?php else: ?>
                    <div class="fs-5 fw-bold text-danger">₹<?= number_format(abs($netBalance), 2) ?></div>
                    <div class="small text-danger">Vihang owes SWB</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (empty($transactions)): ?>
<div class="alert alert-info">No transactions found for the selected filters.</div>
<?php endif; ?>

<!-- Per Financial Year Tables -->
<?php foreach ($grouped as $fy => $rows):
    $fy_income = $fy_swb = $fy_vihang = 0;
    foreach ($rows as $r) {
        $fy_income += $r['total_amount'];
        $fy_swb    += $r['swb_share'] ?? 0;
        $fy_vihang += $r['vihang_share'] ?? 0;
    }
?>
<div class="card mb-4 report-section">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar3"></i> FY <?= htmlspecialchars($fy) ?></span>
        <span class="small">
            <?= count($rows) ?> entries &nbsp;|&nbsp;
            Income: ₹<?= number_format($fy_income, 2) ?> &nbsp;|&nbsp;
            SWB: <span class="text-info">₹<?= number_format($fy_swb, 2) ?></span> &nbsp;|&nbsp;
            Vihang: <span class="text-warning">₹<?= number_format($fy_vihang, 2) ?></span>
        </span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 report-table">
                <thead class="table-light">
                    <tr>
                        <th style="width:35px">#</th>
                        <th>Date</th>
                        <th>Client</th>
                        <th>Description / Project</th>
                        <th class="text-end">Amount (₹)</th>
                        <th class="text-end">Expense (₹)</th>
                        <th>Type</th>
                        <th>Split</th>
                        <th>In Acct</th>
                        <th class="text-end text-primary">SWB Share (₹)</th>
                        <th class="text-end text-success">Vihang Share (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $sr = 1; foreach ($rows as $r): ?>
                    <tr>
                        <td class="text-muted small"><?= $sr++ ?></td>
                        <td class="text-nowrap small"><?= date('d M Y', strtotime($r['transaction_date'])) ?></td>
                        <td class="small"><?= htmlspecialchars($r['client_name'] ?? '—') ?></td>
                        <td class="small"><?= htmlspecialchars($r['description'] ?? '—') ?></td>
                        <td class="text-end fw-semibold">₹<?= number_format($r['total_amount'], 2) ?></td>
                        <td class="text-end text-muted small">
                            <?= $r['expense_amount'] > 0 ? '₹' . number_format($r['expense_amount'], 2) : '—' ?>
                        </td>
                        <td>
                            <span class="badge <?= $r['type'] === 'outsourced' ? 'bg-warning text-dark' : 'bg-secondary' ?> small">
                                <?= $r['type'] === 'outsourced' ? 'Out' : 'In' ?>
                            </span>
                        </td>
                        <td class="small text-muted"><?= htmlspecialchars($r['split_ratio'] ?? '') ?></td>
                        <td>
                            <span class="badge <?= $r['received_in'] === 'swb' ? 'bg-primary' : 'bg-success' ?> small">
                                <?= strtoupper($r['received_in']) ?>
                            </span>
                        </td>
                        <td class="text-end text-primary fw-semibold">₹<?= number_format($r['swb_share'] ?? 0, 2) ?></td>
                        <td class="text-end text-success fw-semibold">₹<?= number_format($r['vihang_share'] ?? 0, 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-secondary fw-bold">
                    <tr>
                        <td colspan="4" class="text-end">FY <?= htmlspecialchars($fy) ?> Total:</td>
                        <td class="text-end">₹<?= number_format($fy_income, 2) ?></td>
                        <td></td>
                        <td colspan="3"></td>
                        <td class="text-end text-primary">₹<?= number_format($fy_swb, 2) ?></td>
                        <td class="text-end text-success">₹<?= number_format($fy_vihang, 2) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Grand Total -->
<?php if (!empty($transactions)): ?>
<div class="card mb-4 border-dark">
    <div class="card-header bg-dark text-white"><i class="bi bi-sigma"></i> Grand Total (All Years)</div>
    <div class="card-body">
        <div class="row text-center g-3">
            <div class="col-md-3">
                <div class="small text-muted">Total Transactions</div>
                <div class="fs-5 fw-bold"><?= count($transactions) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Total Income</div>
                <div class="fs-5 fw-bold text-warning">₹<?= number_format($grand_income, 2) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">SWB (Bhavik) Share</div>
                <div class="fs-5 fw-bold text-primary">₹<?= number_format($grand_swb, 2) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Vihang Share</div>
                <div class="fs-5 fw-bold text-success">₹<?= number_format($grand_vihang, 2) ?></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Settlements Table -->
<?php if (!empty($settlements)): ?>
<div class="card mb-4">
    <div class="card-header bg-secondary text-white"><i class="bi bi-arrow-left-right"></i> Settlements / Adjustments</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Paid By</th>
                        <th>Note</th>
                        <th class="text-end">Amount (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $sr = 1; foreach ($settlements as $s): ?>
                    <tr>
                        <td><?= $sr++ ?></td>
                        <td><?= date('d M Y', strtotime($s['settlement_date'])) ?></td>
                        <td><?= htmlspecialchars($s['from_name']) ?></td>
                        <td><?= htmlspecialchars($s['note'] ?? '—') ?></td>
                        <td class="text-end fw-semibold">₹<?= number_format($s['amount'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Balance Breakdown -->
<div class="card mb-4 border-dark">
    <div class="card-header bg-dark text-white"><i class="bi bi-calculator"></i> Balance Calculation (as per DB)</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <table class="table table-sm table-bordered">
                    <tbody>
                        <tr>
                            <td class="text-muted">Money received in SWB → Vihang's share sitting with SWB</td>
                            <td class="text-end fw-bold text-danger">₹<?= number_format($raw['swb_owes_vihang'], 2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Money received in Vihang → SWB's share sitting with Vihang</td>
                            <td class="text-end fw-bold text-danger">₹<?= number_format($raw['vihang_owes_swb'], 2) ?></td>
                        </tr>
                        <tr class="table-light">
                            <td><strong>Raw balance (SWB owes Vihang side)</strong></td>
                            <td class="text-end fw-bold">₹<?= number_format($rawBalance, 2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">SWB paid to Vihang (settlements)</td>
                            <td class="text-end">₹<?= number_format($settled['swb_paid'], 2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Vihang paid to SWB (settlements)</td>
                            <td class="text-end">₹<?= number_format($settled['vihang_paid'], 2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Net settled (SWB→Vihang direction)</td>
                            <td class="text-end">₹<?= number_format($settledNet, 2) ?></td>
                        </tr>
                        <tr class="<?= abs($netBalance) < 1 ? 'table-success' : 'table-danger' ?>">
                            <td><strong>Final Balance</strong></td>
                            <td class="text-end fw-bold">
                                <?php if (abs($netBalance) < 1): ?>
                                    ✓ Settled
                                <?php elseif ($netBalance > 0): ?>
                                    SWB owes Vihang ₹<?= number_format($netBalance, 2) ?>
                                <?php else: ?>
                                    Vihang owes SWB ₹<?= number_format(abs($netBalance), 2) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="col-md-6 d-flex align-items-center justify-content-center">
                <div class="text-center p-4 rounded <?= abs($netBalance) < 1 ? 'bg-success' : 'bg-danger' ?> text-white">
                    <?php if (abs($netBalance) < 1): ?>
                        <div class="display-6 fw-bold">✓</div>
                        <div class="fs-5">All Settled</div>
                    <?php elseif ($netBalance > 0): ?>
                        <div class="small">SWB (Bhavik) must pay Vihang</div>
                        <div class="display-6 fw-bold">₹<?= number_format($netBalance, 2) ?></div>
                    <?php else: ?>
                        <div class="small">Vihang must pay SWB (Bhavik)</div>
                        <div class="display-6 fw-bold">₹<?= number_format(abs($netBalance), 2) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    nav, .btn, form, .d-flex.gap-2 { display: none !important; }
    .card { break-inside: avoid; }
    .report-table { font-size: 10px; }
}
.report-table th, .report-table td { vertical-align: middle; }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
