<?php
$current = basename($_SERVER['PHP_SELF']);
function navActive($page) {
    global $current;
    return $current === $page ? 'active' : '';
}
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-logo">
    <span class="r">JAIN</span><span class="w"> DRILLING</span>
    <small>Admin Panel</small>
  </div>
  <nav class="sidebar-nav">
    <a href="dashboard.php" class="nav-item <?= navActive('dashboard.php') ?>">
      <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
    </a>
    <div class="nav-section">WORK</div>
    <a href="borewell.php" class="nav-item <?= navActive('borewell.php') ?>">
      <i class="fas fa-water"></i> <span>Borewell Work</span>
    </a>
    <a href="purchases.php" class="nav-item <?= navActive('purchases.php') ?>">
      <i class="fas fa-shopping-cart"></i> <span>Daily Purchases</span>
    </a>
    <div class="nav-section">BILLING</div>
    <a href="invoices.php" class="nav-item <?= navActive('invoices.php') ?>">
      <i class="fas fa-file-invoice-dollar"></i> <span>Invoices</span>
    </a>
    <div class="nav-section">ENQUIRIES</div>
    <a href="contacts.php" class="nav-item <?= navActive('contacts.php') ?>">
      <i class="fas fa-envelope"></i> <span>Contact Enquiries</span>
      <?php
      if (isset($conn)) {
          $unread = $conn->query("SELECT COUNT(*) as c FROM contacts WHERE is_read=0")->fetch_assoc()['c'] ?? 0;
          if ($unread > 0) echo "<span class='badge'>$unread</span>";
      }
      ?>
    </a>
  </nav>
  <div class="sidebar-footer">
    <a href="../index.php" target="_blank"><i class="fas fa-external-link-alt"></i> View Website</a>
    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
  </div>
</aside>
