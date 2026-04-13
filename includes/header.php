<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
requireLogin();
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= SITE_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark px-3">
    <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>index.php">
        <i class="bi bi-graph-up-arrow"></i> <?= SITE_NAME ?>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMenu">
        <ul class="navbar-nav me-auto">
            <li class="nav-item">
                <a class="nav-link" href="<?= BASE_URL ?>index.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?= BASE_URL ?>pages/clients.php"><i class="bi bi-people"></i> Clients</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?= BASE_URL ?>pages/transactions.php"><i class="bi bi-cash-stack"></i> Transactions</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?= BASE_URL ?>pages/add_transaction.php"><i class="bi bi-plus-circle"></i> Add Income</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?= BASE_URL ?>pages/settlements.php"><i class="bi bi-arrow-left-right"></i> Settlements</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?= BASE_URL ?>pages/report.php"><i class="bi bi-file-earmark-spreadsheet"></i> XLS Report</a>
            </li>
        </ul>
        <ul class="navbar-nav ms-auto">
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                    <i class="bi bi-person-circle"></i> <?= htmlspecialchars($user['name']) ?>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item text-danger" href="<?= BASE_URL ?>logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
                </ul>
            </li>
        </ul>
    </div>
</nav>

<div class="container-fluid py-4 px-4">
