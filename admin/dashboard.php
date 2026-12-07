<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

$today = date('Y-m-d');

// Today's stats
$borewell_today = $conn->query("SELECT COUNT(*) as c, COALESCE(SUM(total_amount),0) as amt FROM borewell_work WHERE work_date='$today'")->fetch_assoc();
$purchases_today = $conn->query("SELECT COUNT(*) as c, COALESCE(SUM(amount),0) as amt FROM purchases WHERE purchase_date='$today'")->fetch_assoc();
$invoices_total = $conn->query("SELECT COUNT(*) as c, COALESCE(SUM(total),0) as amt FROM invoices")->fetch_assoc();
$invoices_pending = $conn->query("SELECT COUNT(*) as c, COALESCE(SUM(balance),0) as amt FROM invoices WHERE status!='paid'")->fetch_assoc();
$contacts_unread = $conn->query("SELECT COUNT(*) as c FROM contacts WHERE is_read=0")->fetch_assoc()['c'];

// Monthly income
$month_income = $conn->query("SELECT COALESCE(SUM(paid_amount),0) as amt FROM invoices WHERE MONTH(invoice_date)=MONTH(NOW()) AND YEAR(invoice_date)=YEAR(NOW())")->fetch_assoc()['amt'];
$month_expense = $conn->query("SELECT COALESCE(SUM(amount),0) as amt FROM purchases WHERE MONTH(purchase_date)=MONTH(NOW()) AND YEAR(purchase_date)=YEAR(NOW())")->fetch_assoc()['amt'];

// Recent activities
$recent_borewell = $conn->query("SELECT * FROM borewell_work ORDER BY created_at DESC LIMIT 5");
$recent_invoices = $conn->query("SELECT * FROM invoices ORDER BY created_at DESC LIMIT 5");
$recent_contacts = $conn->query("SELECT * FROM contacts ORDER BY created_at DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard – Jain Drilling Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<?php include '_nav.php'; ?>
<div class="admin-main">
  <div class="admin-header">
    <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
    <div class="ah-title"><h1>Dashboard</h1><span><?= date('l, d M Y') ?></span></div>
    <div class="ah-user"><i class="fas fa-user-circle"></i> <?= htmlspecialchars($_SESSION['admin_user']) ?></div>
  </div>
  <div class="admin-content">

    <!-- STAT CARDS -->
    <div class="stat-cards">
      <div class="stat-card blue">
        <div class="sc-icon"><i class="fas fa-water"></i></div>
        <div class="sc-info">
          <h3><?= $borewell_today['c'] ?></h3>
          <p>Today's Borewell Jobs</p>
          <small>₹<?= number_format($borewell_today['amt'],2) ?> collected</small>
        </div>
      </div>
      <div class="stat-card red">
        <div class="sc-icon"><i class="fas fa-shopping-cart"></i></div>
        <div class="sc-info">
          <h3>₹<?= number_format($purchases_today['amt'],2) ?></h3>
          <p>Today's Purchases</p>
          <small><?= $purchases_today['c'] ?> items bought</small>
        </div>
      </div>
      <div class="stat-card green">
        <div class="sc-icon"><i class="fas fa-file-invoice-dollar"></i></div>
        <div class="sc-info">
          <h3><?= $invoices_total['c'] ?></h3>
          <p>Total Invoices</p>
          <small>₹<?= number_format($invoices_total['amt'],2) ?> total billed</small>
        </div>
      </div>
      <div class="stat-card yellow">
        <div class="sc-icon"><i class="fas fa-exclamation-circle"></i></div>
        <div class="sc-info">
          <h3>₹<?= number_format($invoices_pending['amt'],2) ?></h3>
          <p>Pending Balance</p>
          <small><?= $invoices_pending['c'] ?> invoices unpaid/partial</small>
        </div>
      </div>
    </div>

    <!-- MONTHLY SUMMARY -->
    <div class="monthly-row">
      <div class="monthly-card income">
        <i class="fas fa-arrow-up"></i>
        <div>
          <h4>This Month Income</h4>
          <h2>₹<?= number_format($month_income, 2) ?></h2>
        </div>
      </div>
      <div class="monthly-card expense">
        <i class="fas fa-arrow-down"></i>
        <div>
          <h4>This Month Expenses</h4>
          <h2>₹<?= number_format($month_expense, 2) ?></h2>
        </div>
      </div>
      <div class="monthly-card profit <?= ($month_income - $month_expense) >= 0 ? 'pos' : 'neg' ?>">
        <i class="fas fa-chart-line"></i>
        <div>
          <h4>Net Profit</h4>
          <h2>₹<?= number_format($month_income - $month_expense, 2) ?></h2>
        </div>
      </div>
      <?php if ($contacts_unread > 0): ?>
      <a href="contacts.php" class="monthly-card notif">
        <i class="fas fa-envelope"></i>
        <div>
          <h4>New Enquiries</h4>
          <h2><?= $contacts_unread ?></h2>
        </div>
      </a>
      <?php endif; ?>
    </div>

    <!-- QUICK ACTIONS -->
    <div class="quick-actions">
      <h3>Quick Actions</h3>
      <div class="qa-grid">
        <a href="borewell.php?action=add" class="qa-btn qa-blue"><i class="fas fa-plus"></i> Add Borewell Work</a>
        <a href="purchases.php?action=add" class="qa-btn qa-red"><i class="fas fa-plus"></i> Add Purchase</a>
        <a href="invoices.php?action=add" class="qa-btn qa-green"><i class="fas fa-plus"></i> Create Invoice</a>
        <a href="contacts.php" class="qa-btn qa-yellow"><i class="fas fa-eye"></i> View Enquiries</a>
      </div>
    </div>

    <!-- RECENT TABLES -->
    <div class="recent-grid">
      <div class="recent-card">
        <div class="rc-head">
          <h3><i class="fas fa-water"></i> Recent Borewell Work</h3>
          <a href="borewell.php">View All</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Customer</th><th>Location</th><th>Depth</th><th>Amount</th></tr></thead>
            <tbody>
            <?php if ($recent_borewell->num_rows === 0): ?>
              <tr><td colspan="5" class="no-data">No records yet</td></tr>
            <?php else: while($r = $recent_borewell->fetch_assoc()): ?>
              <tr>
                <td><?= date('d/m/Y', strtotime($r['work_date'])) ?></td>
                <td><?= htmlspecialchars($r['customer_name']) ?></td>
                <td><?= htmlspecialchars($r['location']) ?></td>
                <td><?= $r['depth_feet'] ?> ft</td>
                <td>₹<?= number_format($r['total_amount'],2) ?></td>
              </tr>
            <?php endwhile; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="recent-card">
        <div class="rc-head">
          <h3><i class="fas fa-file-invoice"></i> Recent Invoices</h3>
          <a href="invoices.php">View All</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Invoice#</th><th>Customer</th><th>Total</th><th>Status</th></tr></thead>
            <tbody>
            <?php if ($recent_invoices->num_rows === 0): ?>
              <tr><td colspan="4" class="no-data">No invoices yet</td></tr>
            <?php else: while($r = $recent_invoices->fetch_assoc()): ?>
              <tr>
                <td><?= htmlspecialchars($r['invoice_no']) ?></td>
                <td><?= htmlspecialchars($r['customer_name']) ?></td>
                <td>₹<?= number_format($r['total'],2) ?></td>
                <td><span class="badge-status <?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
              </tr>
            <?php endwhile; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </div>
</div>
</body>
</html>
