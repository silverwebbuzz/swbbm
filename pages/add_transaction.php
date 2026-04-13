<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

$success = '';
$error   = '';

$clients = $pdo->query("SELECT id, name FROM clients ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId    = (int)($_POST['client_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $total       = (float)($_POST['total_amount'] ?? 0);
    $expense     = (float)($_POST['expense_amount'] ?? 0);
    $type        = $_POST['type'] ?? 'internal';
    $receivedIn  = $_POST['received_in'] ?? '';
    $txnDate     = $_POST['transaction_date'] ?? '';
    $createdBy   = $user['id'];

    if ($total > 0 && in_array($type, ['internal', 'outsourced']) && in_array($receivedIn, ['swb', 'vihang']) && $txnDate) {
        $net = $total - $expense;
        if ($net < 0) $net = 0;

        if ($type === 'outsourced') {
            $swbShare    = $net * 0.50;
            $vihangShare = $net * 0.50;
            $ratio       = '50/50';
        } else {
            $swbShare    = $net * 0.60;
            $vihangShare = $net * 0.40;
            $ratio       = '60/40';
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO transactions (client_id, description, total_amount, expense_amount, type, received_in, transaction_date, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $clientId ?: null,
                $description,
                $total,
                $expense,
                $type,
                $receivedIn,
                $txnDate,
                $createdBy
            ]);

            $txnId = $pdo->lastInsertId();

            $splitStmt = $pdo->prepare("
                INSERT INTO profit_splits (transaction_id, net_amount, swb_share, vihang_share, split_ratio)
                VALUES (?, ?, ?, ?, ?)
            ");
            $splitStmt->execute([$txnId, $net, $swbShare, $vihangShare, $ratio]);

            $pdo->commit();
            $success = 'Transaction added successfully! SWB: ₹' . number_format($swbShare, 2) . ' | Vihang: ₹' . number_format($vihangShare, 2);
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Something went wrong: ' . $e->getMessage();
        }
    } else {
        $error = 'Please fill in all required fields correctly.';
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-plus-circle"></i> Add Income / Transaction</h4>
    <a href="<?= BASE_URL ?>pages/transactions.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-list"></i> View All
    </a>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header bg-dark text-white">Transaction Details</div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Client</label>
                        <select name="client_id" class="form-select">
                            <option value="">-- No specific client --</option>
                            <?php foreach ($clients as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <input type="text" name="description" class="form-control" placeholder="e.g. Website design for XYZ">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Transaction Date <span class="text-danger">*</span></label>
                        <input type="date" name="transaction_date" id="transaction_date" class="form-control"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Project Type <span class="text-danger">*</span></label>
                        <select name="type" id="type" class="form-select" required>
                            <option value="internal">Internal (SWB 60% / Vihang 40%)</option>
                            <option value="outsourced">Outsourced (50% / 50% after expenses)</option>
                        </select>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Total Amount (₹) <span class="text-danger">*</span></label>
                            <input type="number" name="total_amount" id="total_amount" class="form-control"
                                   step="0.01" min="0" placeholder="0.00" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Expenses (₹) <small class="text-muted">(outsourced)</small></label>
                            <input type="number" name="expense_amount" id="expense_amount" class="form-control"
                                   step="0.01" min="0" placeholder="0.00" value="0">
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold">Payment Received In <span class="text-danger">*</span></label>
                        <div class="d-flex gap-3">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="received_in" id="ri_swb" value="swb" required>
                                <label class="form-check-label" for="ri_swb">
                                    <span class="badge bg-primary fs-6">SWB Account</span>
                                </label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="received_in" id="ri_vihang" value="vihang">
                                <label class="form-check-label" for="ri_vihang">
                                    <span class="badge bg-success fs-6">Vihang Account</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-dark w-100 fw-semibold">
                        <i class="bi bi-save"></i> Save Transaction
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header bg-dark text-white">Live Split Preview</div>
            <div class="card-body">
                <div id="split-preview" class="split-preview d-none"></div>
                <div class="text-muted text-center py-4 small" id="preview-placeholder">
                    Enter amount above to see split calculation
                </div>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header bg-secondary text-white">Split Rules</div>
            <div class="card-body small">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Type</th><th>SWB</th><th>Vihang</th></tr></thead>
                    <tbody>
                        <tr>
                            <td>Internal</td>
                            <td class="text-primary fw-bold">60%</td>
                            <td class="text-success fw-bold">40%</td>
                        </tr>
                        <tr>
                            <td>Outsourced<br><small class="text-muted">(after expenses)</small></td>
                            <td class="text-primary fw-bold">50%</td>
                            <td class="text-success fw-bold">50%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const placeholder = document.getElementById('preview-placeholder');
    const totalInput  = document.getElementById('total_amount');

    totalInput && totalInput.addEventListener('input', function () {
        if (placeholder) placeholder.style.display = 'none';
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
