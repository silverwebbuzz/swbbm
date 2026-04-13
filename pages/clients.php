<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

$success = '';
$error   = '';

// Add client
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $account = $_POST['payment_account'] ?? '';
    $addedBy = $user['id'];

    if ($name && in_array($account, ['swb', 'vihang'])) {
        $stmt = $pdo->prepare("INSERT INTO clients (name, email, phone, payment_account, added_by) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$name, $email, $phone, $account, $addedBy]);
        $success = 'Client added successfully.';
    } else {
        $error = 'Please fill in required fields.';
    }
}

// Delete client
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    // Check no transactions attached
    $check = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE client_id = ?");
    $check->execute([$id]);
    if ($check->fetchColumn() > 0) {
        $error = 'Cannot delete client with existing transactions.';
    } else {
        $pdo->prepare("DELETE FROM clients WHERE id = ?")->execute([$id]);
        $success = 'Client deleted.';
    }
}

$clients = $pdo->query("
    SELECT c.*, u.name AS added_by_name,
        (SELECT COUNT(*) FROM transactions t WHERE t.client_id = c.id) AS txn_count
    FROM clients c
    LEFT JOIN users u ON u.id = c.added_by
    ORDER BY c.created_at DESC
")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><i class="bi bi-people"></i> Clients</h4>
    <button class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addClientModal">
        <i class="bi bi-plus-circle"></i> Add Client
    </button>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Payment Account</th>
                        <th>Transactions</th>
                        <th>Added By</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clients)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No clients yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($clients as $i => $c): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($c['name']) ?></td>
                        <td><?= htmlspecialchars($c['email'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['phone'] ?: '—') ?></td>
                        <td>
                            <span class="badge <?= $c['payment_account'] === 'swb' ? 'bg-primary' : 'bg-success' ?>">
                                <?= strtoupper($c['payment_account']) ?>
                            </span>
                        </td>
                        <td><?= $c['txn_count'] ?></td>
                        <td><?= htmlspecialchars($c['added_by_name'] ?? '—') ?></td>
                        <td>
                            <?php if ($c['txn_count'] == 0): ?>
                            <a href="?delete=<?= $c['id'] ?>" class="btn btn-sm btn-outline-danger"
                               onclick="return confirm('Delete this client?')">
                                <i class="bi bi-trash"></i>
                            </a>
                            <?php else: ?>
                            <span class="text-muted small">Has transactions</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Client Modal -->
<div class="modal fade" id="addClientModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Client</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Client Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required placeholder="Enter client name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control" placeholder="client@email.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control" placeholder="+91 XXXXX XXXXX">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Payment Received In <span class="text-danger">*</span></label>
                        <select name="payment_account" class="form-select" required>
                            <option value="">-- Select Account --</option>
                            <option value="swb">SWB (Silverwebbuzz)</option>
                            <option value="vihang">Vihang (Bird Morning)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark">Add Client</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
