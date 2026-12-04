<?php
// eckose_pos/includes/header.php
// Opens: doctype, head, body. Closes: NOTHING — footer.php handles closes.
if (session_status() === PHP_SESSION_NONE) { session_start(); }

$current_page = basename($_SERVER['PHP_SELF']);
$role         = $_SESSION['role']     ?? 'User';
$username     = $_SESSION['username'] ?? 'User';

// Human-readable page title
$page_titles = [
    'dashboard.php'  => 'Dashboard',
    'pos.php'        => 'Point of sale',
    'orders.php'     => 'Online orders',
    'inventory.php'  => 'Inventory',
    'suppliers.php'  => 'Suppliers',
    'branches.php'   => 'Branches',
    'customers.php'  => 'Customers',
    'reports.php'    => 'Reports',
    'alerts.php'     => 'Alerts',
    'users.php'      => 'System users',
];
$page_title = $page_titles[$current_page] ?? ucfirst(str_replace(['.php', '_'], ['', ' '], $current_page));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Eckose POS — <?= htmlspecialchars($page_title) ?></title>

    <!-- Square design system (single source of truth for all pages) -->
    <link rel="stylesheet" href="../assets/css/square.css">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600&family=Inter:wght@400;500;600&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">

    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <meta name="theme-color" content="#006aff">
    <link rel="icon" href="../assets/images/favicon.svg">

    <style>
        /* Base page scaffold — every page wraps content in .sq-page */
        html { height: 100%; }
        body {
            margin: 0;
            padding: 0;
            display: flex;
            height: 100vh;
            overflow: hidden;
            background: var(--sq-cloud);
            color: var(--sq-carbon);
            font-family: var(--sq-font-text);
            font-size: var(--sq-text-body);
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        *::-webkit-scrollbar { width: 8px; height: 8px; }
        *::-webkit-scrollbar-track { background: transparent; }
        *::-webkit-scrollbar-thumb {
            background: var(--sq-platinum-soft);
            border-radius: var(--sq-radius-md);
        }
        *::-webkit-scrollbar-thumb:hover { background: var(--sq-slate-soft); }
    </style>
</head>
<body class="sq-page">