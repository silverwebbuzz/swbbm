<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

$success = '';
$error   = '';

$users = $pdo->query("SELECT * FROM users ORDER BY id")->fetchAll();
$swbId    = 1;
$vihangId = 2;

// Add settlement
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fromUser = (int)($_POST['from_user'] ?? 0);
    $toUser   = (int)($_POST['to_user'] ?? 0);
    $amount   = (float)($_POST['amount'] ?? 0);
    $note     = trim($_POST['note'] ?? '');
    $date     = $_POST['settlement_date'] ?? '';

    if ($fromUser && $toUser && $fromUser !== $toUser && $amount > 0 && $date) {
        $pdo->prepare("INSERT INTO settlements (from_user, to_user, amount, note, settlement_date) VALUES (?, ?, ?, ?, ?)")
            ->execute([$fromUser, $toUser, $amount, $note, $date]);
        $success = 'Settlement recorded successfully.';
    } else {
        $error = 'Please fill in all required fields correctly.';
    }
}

// Delete settlement
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM settlements WHERE id = ?")->execute([$id]);
    $success = 'Settlement deleted.';
}

// Calculate outstanding balance
// Money in SWB account → Vihang is owed his share
// Money in Vihang account → SWB is owed his share
$outstanding = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN received_in = 'swb' THEN ps.vihang_share ELSE -ps.swb_share END), 0) AS raw
    FROM transactions t
    LEFT JOIN profit_splits ps ON ps.transaction_id = t.id
")->fetch();

// Total settlements paid by SWB to Vihang (net)
$settled = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN from_user = $swbId AND to_user = $vihangId THEN amount
                          WHEN from_user = $vihangId AND to_user = $swbId THEN -amount
                          ELSE 0 END), 0) AS net_paid
    FROM settlements
")->fetch();

$netBalance = $outstanding['raw'] - $settled['net_paid'];
// > 0: SWB owes Vihang | < 0: Vihang owes SWB

// All settlements
$settlements = $pdo->query("
    SELECT s.*, u1.name AS from_name, u2.name AS to_name
    FROM settlements s
    JOIN users u1 ON u1.id = s.from_user
    JOIN users u2 ON u2.id = s.to_user
    ORDER BY s.settlement_date DESC, s.created_at DESC
")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-arrow-left-right"></i> Settlements</h4>
    <button class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addSettlementModal">
        <i class="bi bi-plus-circle"></i> Record Settlement
    </button>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Balance Card -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row text-center">
            <div class="col-md-4">
                <div class="small text-muted">Total SWB Shares Earned</div>
                <?php
                $swbTotal = $pdo->query("SELECT COALESCE(SUM(swb_share),0) AS s FROM profit_splits")->fetch();
                ?>
                <div class="fw-bold fs-4 text-primary">₹<?= number_format($swbTotal['s'], 2) ?></div>
            </div>
            <div class="col-md-4">
                <div class="small text-muted">Total Vihang Shares Earned</div>
                <?php
                $vTotal = $pdo->query("SELECT COALESCE(SUM(vihang_share),0) AS s FROM profit_splits")->fetch();
                ?>
                <div class="fw-bold fs-4 text-success">₹<?= number_format($vTotal['s'], 2) ?></div>
            </div>
            <div class="col-md-4">
                <?php if (abs($netBalance) < 0.01): ?>
                    <div class="small text-muted">Status</div>
                    <div class="fw-bold fs-4 text-success"><i class="bi bi-check-circle"></i> All Settled</div>
                <?php elseif ($netBalance > 0): ?>
                    <div class="small text-muted">SWB must pay Vihang</div>
                    <div class="fw-bold fs-4 text-danger">₹<?= number_format($netBalance, 2) ?></div>
                <?php else: ?>
                    <div class="small text-muted">Vihang must pay SWB</div>
                    <div class="fw-bold fs-4 text-danger">₹<?= number_format(abs($netBalance), 2) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Settlement History -->
<div class="card">
    <div class="card-header bg-dark text-white">Settlement History</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>From</th>
                        <th>To</th>
                        <th>Amount</th>
                        <th>Note</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($settlements)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No settlements recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($settlements as $i => $s): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= date('d M Y', strtotime($s['settlement_date'])) ?></td>
                        <td><span class="badge bg-secondary"><?= htmlspecialchars($s['from_name']) ?></span></td>
                        <td><span class="badge bg-dark"><?= htmlspecialchars($s['to_name']) ?></span></td>
                        <td class="fw-semibold text-success">₹<?= number_format($s['amount'], 2) ?></td>
                        <td><?= htmlspecialchars($s['note'] ?: '—') ?></td>
                        <td>
                            <a href="?delete=<?= $s['id'] ?>" class="btn btn-sm btn-outline-danger"
                               onclick="return confirm('Delete this settlement?')">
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

<!-- Add Settlement Modal -->
<div class="modal fade" id="addSettlementModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Record Settlement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">From (Who Paid) <span class="text-danger">*</span></label>
                        <select name="from_user" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">To (Who Received) <span class="text-danger">*</span></label>
                        <select name="to_user" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Amount (₹) <span class="text-danger">*</span></label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required placeholder="0.00">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
                        <input type="date" name="settlement_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Note</label>
                        <input type="text" name="note" class="form-control" placeholder="e.g. UPI transfer, Cash, etc.">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark">Save Settlement</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
