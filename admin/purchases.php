<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

$msg = $err = '';
$action = $_GET['action'] ?? 'list';
$edit_id = intval($_GET['id'] ?? 0);

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdate    = $_POST['purchase_date'] ?? date('Y-m-d');
    $item     = $conn->real_escape_string(trim($_POST['item_name'] ?? ''));
    $category = $conn->real_escape_string($_POST['category'] ?? 'Other');
    $qty      = floatval($_POST['quantity'] ?? 1);
    $unit     = $conn->real_escape_string($_POST['unit'] ?? '');
    $rate     = floatval($_POST['rate'] ?? 0);
    $amount   = floatval($_POST['amount'] ?? 0);
    $notes    = $conn->real_escape_string($_POST['notes'] ?? '');
    $post_id  = intval($_POST['edit_id'] ?? 0);

    if (!$item) { $err = 'Item name is required.'; }
    elseif ($amount <= 0) { $err = 'Amount must be greater than 0.'; }
    else {
        if ($post_id > 0) {
            $conn->query("UPDATE purchases SET purchase_date='$pdate', item_name='$item', category='$category', quantity=$qty, unit='$unit', rate=$rate, amount=$amount, notes='$notes' WHERE id=$post_id");
            $msg = 'Purchase updated.';
        } else {
            $conn->query("INSERT INTO purchases (purchase_date,item_name,category,quantity,unit,rate,amount,notes) VALUES ('$pdate','$item','$category',$qty,'$unit',$rate,$amount,'$notes')");
            $msg = 'Purchase added.';
        }
        $action = 'list';
    }
}

if (isset($_GET['del'])) {
    $conn->query("DELETE FROM purchases WHERE id=" . intval($_GET['del']));
    header('Location: purchases.php?msg=deleted');
    exit;
}

$filter_date = $_GET['date'] ?? '';
$cat_filter  = $_GET['cat'] ?? '';
$where_parts = [];
if ($filter_date) $where_parts[] = "purchase_date='$filter_date'";
if ($cat_filter)  $where_parts[] = "category='" . $conn->real_escape_string($cat_filter) . "'";
$where = $where_parts ? 'WHERE ' . implode(' AND ', $where_parts) : '';
$records = $conn->query("SELECT * FROM purchases $where ORDER BY purchase_date DESC, created_at DESC");

$edit = null;
if ($action === 'edit' && $edit_id) {
    $edit = $conn->query("SELECT * FROM purchases WHERE id=$edit_id")->fetch_assoc();
}

// Day summary
$summary = ['items'=>0,'total'=>0];
if ($filter_date) {
    $s = $conn->query("SELECT COUNT(*) as c, COALESCE(SUM(amount),0) as t FROM purchases WHERE purchase_date='$filter_date'")->fetch_assoc();
    $summary = ['items'=>$s['c'], 'total'=>$s['t']];
}

// Category totals
$cat_totals = $conn->query("SELECT category, COUNT(*) as c, SUM(amount) as t FROM purchases $where GROUP BY category ORDER BY t DESC");
$categories = ['Food','Fuel','Material','Tools','Labour','Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daily Purchases – Jain Drilling Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<?php include '_nav.php'; ?>
<div class="admin-main">
  <div class="admin-header">
    <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
    <div class="ah-title"><h1>Daily Purchases</h1><span>Workers expenses, food, materials</span></div>
    <a href="purchases.php?action=add" class="btn-primary"><i class="fas fa-plus"></i> Add Purchase</a>
  </div>
  <div class="admin-content">

    <?php if ($msg): ?><div class="alert-success"><?= $msg ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= $err ?></div><?php endif; ?>
    <?php if (isset($_GET['msg']) && $_GET['msg']==='deleted'): ?><div class="alert-success">Record deleted.</div><?php endif; ?>

    <?php if ($action === 'add' || $action === 'edit'): ?>
    <div class="form-card">
      <h3><?= $action==='edit' ? 'Edit Purchase' : 'Add Purchase' ?></h3>
      <form method="POST">
        <input type="hidden" name="edit_id" value="<?= $edit['id'] ?? 0 ?>">
        <div class="form-grid-3">
          <div class="fg">
            <label>Date *</label>
            <input type="date" name="purchase_date" value="<?= $edit['purchase_date'] ?? date('Y-m-d') ?>" required>
          </div>
          <div class="fg">
            <label>Item Name *</label>
            <input type="text" name="item_name" value="<?= htmlspecialchars($edit['item_name'] ?? '') ?>" placeholder="e.g. Rice, Diesel, Pipe..." required>
          </div>
          <div class="fg">
            <label>Category</label>
            <select name="category">
              <?php foreach($categories as $c): $sel = ($edit['category'] ?? 'Other') === $c ? 'selected' : ''; ?>
              <option value="<?= $c ?>" <?= $sel ?>><?= $c ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label>Quantity</label>
            <input type="number" placeholder="0" name="quantity" id="qty" value="<?= $edit['quantity'] ?? '' ?>" min="0" step="1" oninput="calcAmt()">
          </div>
          <div class="fg">
            <label>Unit</label>
            <input type="text" name="unit" value="<?= htmlspecialchars($edit['unit'] ?? '') ?>" placeholder="kg, ltr, pcs...">
          </div>
          <div class="fg">
            <label>Rate per unit (₹)</label>
            <input type="number" placeholder="0" name="rate" id="rate" value="<?= $edit['rate'] ?? '' ?>" min="0" step="0.01" oninput="calcAmt()">
          </div>
          <div class="fg">
            <label>Total Amount (₹) *</label>
            <input type="number" placeholder="0" name="amount" id="amt" value="<?= $edit['amount'] ?? '' ?>" min="0.01" step="0.01" required>
          </div>
          <div class="fg full-3">
            <label>Notes</label>
            <textarea name="notes" rows="2" placeholder="Optional notes..."><?= htmlspecialchars($edit['notes'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $action==='edit' ? 'Update' : 'Save' ?></button>
          <a href="purchases.php" class="btn-cancel">Cancel</a>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <!-- FILTER -->
    <div class="filter-bar">
      <form method="GET" class="filter-form">
        <label><i class="fas fa-calendar"></i> Date:</label>
        <input type="date" name="date" value="<?= $filter_date ?>">
        <label>Category:</label>
        <select name="cat">
          <option value="">All</option>
          <?php foreach($categories as $c): ?>
          <option value="<?= $c ?>" <?= $cat_filter===$c?'selected':'' ?>><?= $c ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-primary sm"><i class="fas fa-filter"></i> Filter</button>
        <a href="purchases.php" class="btn-cancel sm">Clear</a>
      </form>
      <?php if ($filter_date): ?>
      <div class="day-summary">
        <span><strong><?= $summary['items'] ?></strong> Items</span>
        <span>Total Spent: <strong class="red">₹<?= number_format($summary['total'],2) ?></strong></span>
      </div>
      <?php endif; ?>
    </div>

    <!-- CATEGORY SUMMARY -->
    <?php if ($cat_totals->num_rows > 0): ?>
    <div class="cat-summary">
      <?php while($ct = $cat_totals->fetch_assoc()):
        $icons = ['Food'=>'fa-utensils','Fuel'=>'fa-gas-pump','Material'=>'fa-boxes','Tools'=>'fa-tools','Labour'=>'fa-users','Other'=>'fa-tag'];
        $icon = $icons[$ct['category']] ?? 'fa-tag';
      ?>
      <div class="cat-chip">
        <i class="fas <?= $icon ?>"></i>
        <span><?= $ct['category'] ?></span>
        <strong>₹<?= number_format($ct['t'],2) ?></strong>
        <small>(<?= $ct['c'] ?> items)</small>
      </div>
      <?php endwhile; ?>
    </div>
    <?php endif; ?>

    <!-- TABLE -->
    <div class="table-card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>#</th><th>Date</th><th>Item</th><th>Category</th><th>Qty</th><th>Unit</th><th>Rate</th><th>Amount</th><th>Notes</th><th>Actions</th></tr>
          </thead>
          <tbody>
          <?php if ($records->num_rows === 0): ?>
            <tr><td colspan="10" class="no-data">No purchase records found.</td></tr>
          <?php else: $i=1; while($r = $records->fetch_assoc()): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= date('d/m/Y', strtotime($r['purchase_date'])) ?></td>
              <td><strong><?= htmlspecialchars($r['item_name']) ?></strong></td>
              <td><span class="cat-tag <?= strtolower($r['category']) ?>"><?= $r['category'] ?></span></td>
              <td><?= $r['quantity'] ?></td>
              <td><?= $r['unit'] ?></td>
              <td>₹<?= number_format($r['rate'],2) ?></td>
              <td><strong>₹<?= number_format($r['amount'],2) ?></strong></td>
              <td><?= htmlspecialchars($r['notes']) ?></td>
              <td class="actions">
                <a href="purchases.php?action=edit&id=<?= $r['id'] ?>" class="act-btn edit"><i class="fas fa-edit"></i></a>
                <a href="purchases.php?del=<?= $r['id'] ?>" class="act-btn delete" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></a>
              </td>
            </tr>
          <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<script>
function calcAmt() {
  const q = parseFloat(document.getElementById('qty').value) || 0;
  const r = parseFloat(document.getElementById('rate').value) || 0;
  if (q > 0 && r > 0) document.getElementById('amt').value = (q * r).toFixed(2);
}
</script>
</body>
</html>
