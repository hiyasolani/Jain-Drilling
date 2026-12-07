<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

// ---- One-time DB upgrade: "Rate per Feet" column ----
$hasRate = $conn->query("SHOW COLUMNS FROM borewell_work LIKE 'rate_per_feet'");
if ($hasRate && $hasRate->num_rows === 0) {
    $conn->query("ALTER TABLE borewell_work ADD rate_per_feet DECIMAL(10,2) DEFAULT 0 AFTER depth_feet");
}
$hasQty = $conn->query("SHOW COLUMNS FROM borewell_work LIKE 'bore_qty'");
if ($hasQty && $hasQty->num_rows === 0) {
    $conn->query("ALTER TABLE borewell_work ADD bore_qty INT DEFAULT 1 AFTER service_type");
}
$hasPipe = $conn->query("SHOW COLUMNS FROM borewell_work LIKE 'pipe_rate'");
if ($hasPipe && $hasPipe->num_rows === 0) {
    $conn->query("ALTER TABLE borewell_work ADD pipe_feet INT DEFAULT 0 AFTER pipe_size, ADD pipe_rate DECIMAL(10,2) DEFAULT 0 AFTER pipe_feet");
}

$msg = $err = '';
$action = $_GET['action'] ?? 'list';
$edit_id = intval($_GET['id'] ?? 0);

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $work_date    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['work_date'] ?? '') ? $_POST['work_date'] : date('Y-m-d');
    $cname        = trim($_POST['customer_name'] ?? '');
    $phone        = trim($_POST['phone'] ?? '');
    $location     = trim($_POST['location'] ?? '');
    $service_type = $_POST['service_type'] ?? '';
    $bore_qty     = max(1, intval($_POST['bore_qty'] ?? 1));   // no. of borewells in this job
    $depth        = intval($_POST['depth_feet'] ?? 0);
    $pipe_size    = $_POST['pipe_size'] ?? '';
    $notes        = $_POST['notes'] ?? '';

    $rate_per_feet = floatval($_POST['rate_per_feet'] ?? 0);

    $pipe_rate     = floatval($_POST['pipe_rate'] ?? 0);
    $pipe_feet     = trim($_POST['pipe_feet'] ?? '') === '' ? $depth : intval($_POST['pipe_feet']);   // empty = same as depth
    if ($pipe_rate <= 0) $pipe_feet = 0;

    // Total = No. of Borewells x [(Depth x Rate per Feet) + (Pipe feet x Pipe Rate per Feet)]
    // Depth and pipe length are per borewell. If no rates are entered, use the typed total.
    $drill_amt    = ($rate_per_feet > 0 && $depth > 0) ? $depth * $rate_per_feet * $bore_qty : 0;
    $pipe_amt     = $pipe_feet * $pipe_rate * $bore_qty;
    $total        = ($drill_amt + $pipe_amt) > 0 ? $drill_amt + $pipe_amt : floatval($_POST['total_amount'] ?? 0);
    $paid         = floatval($_POST['paid_amount'] ?? 0);
    $balance      = $total - $paid;
    $allowed_status = ['unpaid','paid','discount'];
    $status       = in_array($_POST['status'] ?? '', $allowed_status) ? $_POST['status'] : 'unpaid';
    $allowed_modes = ['Online','Cash','RTGS'];
    $pay_mode     = in_array($_POST['payment_mode'] ?? '', $allowed_modes) ? $_POST['payment_mode'] : 'Cash';
    $post_id      = intval($_POST['edit_id'] ?? 0);

    if (!$cname) { $err = 'Customer name is required.'; }
    else {
        $fields = "work_date=?, customer_name=?, phone=?, location=?, service_type=?, bore_qty=?, depth_feet=?, rate_per_feet=?, pipe_size=?, pipe_feet=?, pipe_rate=?, total_amount=?, paid_amount=?, balance=?, status=?, payment_mode=?, notes=?";
        $types  = 'sssssiidsiddddsss';
        $vals   = [$work_date, $cname, $phone, $location, $service_type, $bore_qty, $depth, $rate_per_feet, $pipe_size, $pipe_feet, $pipe_rate, $total, $paid, $balance, $status, $pay_mode, $notes];
        if ($post_id > 0) {
            $stmt = $conn->prepare("UPDATE borewell_work SET $fields WHERE id=?");
            $types .= 'i'; $vals[] = $post_id;
            $okMsg = 'Record updated successfully.';
        } else {
            $stmt = $conn->prepare("INSERT INTO borewell_work SET $fields");
            $okMsg = 'Borewell work added successfully.';
        }
        if ($stmt && $stmt->bind_param($types, ...$vals) && $stmt->execute()) {
            $msg = $okMsg;
            $action = 'list';
        } else {
            $err = 'Could not save: ' . htmlspecialchars($conn->error);
            $action = $post_id > 0 ? 'edit' : 'add';
            $edit_id = $post_id;
        }
    }
}

// Handle delete
if (isset($_GET['del'])) {
    $conn->query("DELETE FROM borewell_work WHERE id=" . intval($_GET['del']));
    header('Location: borewell.php?msg=deleted');
    exit;
}

// Date filter
$filter_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : '';
$where = $filter_date ? "WHERE work_date='$filter_date'" : '';
$records = $conn->query("SELECT * FROM borewell_work $where ORDER BY work_date DESC, created_at DESC");

// Edit prefill
$edit = null;
if ($action === 'edit' && $edit_id) {
    $edit = $conn->query("SELECT * FROM borewell_work WHERE id=$edit_id")->fetch_assoc();
}

// Summary for filtered date
$summary = ['jobs'=>0,'total'=>0,'paid'=>0,'balance'=>0];
if ($filter_date) {
    $s = $conn->query("SELECT COUNT(*) as jobs, COALESCE(SUM(total_amount),0) as t, COALESCE(SUM(paid_amount),0) as p, COALESCE(SUM(balance),0) as b FROM borewell_work WHERE work_date='$filter_date'")->fetch_assoc();
    $summary = ['jobs'=>$s['jobs'],'total'=>$s['t'],'paid'=>$s['p'],'balance'=>$s['b']];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Borewell Work – Jain Drilling Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<?php include '_nav.php'; ?>
<div class="admin-main">
  <div class="admin-header">
    <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
    <div class="ah-title"><h1>Borewell Work</h1><span>Daily work history</span></div>
    <a href="borewell.php?action=add" class="btn-primary"><i class="fas fa-plus"></i> Add Work</a>
  </div>
  <div class="admin-content">

    <?php if ($msg): ?><div class="alert-success"><?= $msg ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= $err ?></div><?php endif; ?>
    <?php if (isset($_GET['msg']) && $_GET['msg']==='deleted'): ?><div class="alert-success">Record deleted.</div><?php endif; ?>

    <?php if ($action === 'add' || $action === 'edit'): ?>
    <!-- ADD / EDIT FORM -->
    <div class="form-card">
      <h3><?= $action==='edit' ? 'Edit Borewell Work' : 'Add Borewell Work' ?></h3>
      <form method="POST">
        <input type="hidden" name="edit_id" value="<?= $edit['id'] ?? 0 ?>">
        <div class="form-grid-3">
          <div class="fg">
            <label>Work Date *</label>
            <input type="date" name="work_date" value="<?= $edit['work_date'] ?? date('Y-m-d') ?>" required>
          </div>
          <div class="fg">
            <label>Customer Name *</label>
            <input type="text" name="customer_name" value="<?= htmlspecialchars($edit['customer_name'] ?? '') ?>" placeholder="Customer name (letters only)" required
                   pattern="[A-Za-z .]+" title="Name can only contain letters"
                   oninput="this.value=this.value.replace(/[^A-Za-z .]/g,'')">
          </div>
          <div class="fg">
            <label>Phone</label>
            <input type="tel" name="phone" value="<?= htmlspecialchars($edit['phone'] ?? '') ?>" placeholder="Numbers only"
                   inputmode="numeric" maxlength="10" pattern="[0-9]*" title="Numbers only"
                   oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
          </div>
          <div class="fg">
            <label>Address</label>
            <input type="text" name="location" value="<?= htmlspecialchars($edit['location'] ?? '') ?>" placeholder="Full address – village, taluka, district">
          </div>
          <div class="fg">
            <label>Service Type</label>
            <select name="service_type">
              <?php $sv = $edit['service_type'] ?? ''; ?>
              <option value="Water Tubewell" <?= $sv==='Water Tubewell'?'selected':'' ?>>Water Tubewell</option>
              <option value="Earthing" <?= $sv==='Earthing'?'selected':'' ?>>Earthing</option>
              <option value="Borewell - Solar" <?= $sv==='Borewell - Solar'?'selected':'' ?>>Borewell - Solar</option>
              <option value="Borewell - Wind Mill" <?= $sv==='Borewell - Wind Mill'?'selected':'' ?>>Borewell - Wind Mill</option>
              <option value="Pump Repair" <?= $sv==='Pump Repair'?'selected':'' ?>>Pump Repair</option>
              <option value="Mining" <?= $sv==='Mining'?'selected':'' ?>>Mining</option>
              <option value="Rent Borewell Machine" <?= $sv==='Rent Borewell Machine'?'selected':'' ?>>Rent Borewell Machine</option>
              <option value="Company Work" <?= $sv==='Company Work'?'selected':'' ?>>Company Work</option>
              <option value="Other" <?= $sv==='Other'?'selected':'' ?>>Other</option>
            </select>
          </div>
          <div class="fg">
            <label>No. of Borewells</label>
            <input type="number" placeholder="1" name="bore_qty" id="boreQty" value="<?= max(1, intval($edit['bore_qty'] ?? 1)) ?>" min="1" step="1" oninput="calcTotal()">
          </div>
          <div class="fg">
            <label>Depth per Borewell (feet)</label>
            <input type="number" placeholder="0" name="depth_feet" id="depthFt" value="<?= $edit['depth_feet'] ?? '' ?>" min="0" oninput="calcTotal()">
          </div>
          <div class="fg">
            <label>Rate per Feet (₹)</label>
            <input type="number" placeholder="0" name="rate_per_feet" id="rateFt" value="<?= (isset($edit['rate_per_feet']) && $edit['rate_per_feet'] > 0) ? $edit['rate_per_feet'] : '' ?>" min="0" step="0.5" oninput="calcTotal()">
          </div>
          <div class="fg">
            <label>Pipe Size</label>
            <input type="text" name="pipe_size" value="<?= htmlspecialchars($edit['pipe_size'] ?? '') ?>" placeholder='e.g. 4.5"'>
          </div>
          <div class="fg">
            <label>Pipe Length per Borewell (feet) <small class="muted">empty = same as depth</small></label>
            <input type="number" placeholder="Same as depth" name="pipe_feet" id="pipeFt" value="<?= (isset($edit['pipe_feet']) && $edit['pipe_feet'] > 0) ? $edit['pipe_feet'] : '' ?>" min="0" oninput="calcTotal()">
          </div>
          <div class="fg">
            <label>Pipe Rate per Feet (₹)</label>
            <input type="number" placeholder="0" name="pipe_rate" id="pipeRate" value="<?= (isset($edit['pipe_rate']) && $edit['pipe_rate'] > 0) ? $edit['pipe_rate'] : '' ?>" min="0" step="0.5" oninput="calcTotal()">
          </div>
          <div class="fg">
            <label>Total Amount (₹) <small class="muted" id="totalHint"></small></label>
            <input type="number" placeholder="0" name="total_amount" id="totalAmt" value="<?= $edit['total_amount'] ?? '' ?>" min="0" step="10" oninput="calcBalance()">
          </div>
          <div class="fg">
            <label>Paid Amount (₹)</label>
            <input type="number" placeholder="0" name="paid_amount" id="paidAmt" value="<?= $edit['paid_amount'] ?? '' ?>" min="0" step="10" oninput="calcBalance()">
          </div>
          <div class="fg">
            <label>Balance (₹)</label>
            <input type="number" placeholder="0" id="balAmt" value="<?= $edit['balance'] ?? '' ?>" readonly style="background:#f5f5f5">
          </div>
          <div class="fg">
            <label>Status</label>
            <?php $stv = $edit['status'] ?? 'unpaid'; ?>
            <select name="status">
              <option value="unpaid" <?= $stv==='unpaid'?'selected':'' ?>>Unpaid</option>
              <option value="paid" <?= $stv==='paid'?'selected':'' ?>>Paid</option>
              <option value="discount" <?= $stv==='discount'?'selected':'' ?>>Discount</option>
            </select>
          </div>
          <div class="fg">
            <label>Payment Mode</label>
            <?php $pmv = $edit['payment_mode'] ?? 'Cash'; ?>
            <select name="payment_mode">
              <option value="Online" <?= $pmv==='Online'?'selected':'' ?>>Online</option>
              <option value="Cash" <?= $pmv==='Cash'?'selected':'' ?>>Cash</option>
              <option value="RTGS" <?= $pmv==='RTGS'?'selected':'' ?>>RTGS</option>
            </select>
          </div>
          <div class="fg full-3">
            <label>Notes</label>
            <textarea name="notes" rows="2" placeholder="Any additional notes..."><?= htmlspecialchars($edit['notes'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $action==='edit' ? 'Update' : 'Save' ?></button>
          <a href="borewell.php" class="btn-cancel">Cancel</a>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <!-- FILTER -->
    <div class="filter-bar">
      <form method="GET" class="filter-form">
        <label><i class="fas fa-calendar"></i> Filter by Date:</label>
        <input type="date" name="date" value="<?= $filter_date ?>">
        <button type="submit" class="btn-primary sm"><i class="fas fa-filter"></i> Filter</button>
        <?php if ($filter_date): ?><a href="borewell.php" class="btn-cancel sm">Clear</a><?php endif; ?>
      </form>
      <?php if ($filter_date): ?>
      <div class="day-summary">
        <span><strong><?= $summary['jobs'] ?></strong> Jobs</span>
        <span>Total: <strong>₹<?= number_format($summary['total'],2) ?></strong></span>
        <span>Paid: <strong class="green">₹<?= number_format($summary['paid'],2) ?></strong></span>
        <span>Balance: <strong class="red">₹<?= number_format($summary['balance'],2) ?></strong></span>
      </div>
      <?php endif; ?>
    </div>

    <!-- TABLE -->
    <div class="table-card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th><th>Date</th><th>Customer</th><th>Phone</th><th>Address</th>
              <th>Service</th><th>Depth</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th>Payment Mode</th><th>Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php if ($records->num_rows === 0): ?>
            <tr><td colspan="13" class="no-data">No records found<?= $filter_date ? " for $filter_date" : '' ?>.</td></tr>
          <?php else: $i=1; while($r = $records->fetch_assoc()): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= date('d/m/Y', strtotime($r['work_date'])) ?></td>
              <td><strong><?= htmlspecialchars($r['customer_name']) ?></strong></td>
              <td><?= htmlspecialchars($r['phone']) ?></td>
              <td><?= htmlspecialchars($r['location']) ?></td>
              <td><span class="tag"><?= htmlspecialchars($r['service_type']) ?></span></td>
              <td><?php $bq = max(1, intval($r['bore_qty'] ?? 1)); ?><?= $r['depth_feet'] > 0 ? ($bq > 1 ? $bq.' × ' : '').$r['depth_feet'].' ft' : ($bq > 1 ? $bq.' bores' : '-') ?>
                <?php if (($r['rate_per_feet'] ?? 0) > 0): ?><span class="amt-split">@ ₹<?= rtrim(rtrim(number_format($r['rate_per_feet'],2,'.',''),'0'),'.') ?>/ft</span><?php endif; ?>
              </td>
              <td>₹<?= number_format($r['total_amount'],2) ?>
                <?php if (($r['pipe_rate'] ?? 0) > 0): ?><span class="amt-split">incl. pipe <?= $r['pipe_feet'] ?> ft @ ₹<?= rtrim(rtrim(number_format($r['pipe_rate'],2,'.',''),'0'),'.') ?></span><?php endif; ?>
              </td>
              <td class="green">₹<?= number_format($r['paid_amount'],2) ?></td>
              <td class="<?= $r['balance'] > 0 ? 'red' : 'green' ?>">₹<?= number_format($r['balance'],2) ?></td>
              <td><span class="badge-status <?= $r['status'] ?? 'unpaid' ?>"><?= ucfirst($r['status'] ?? 'unpaid') ?></span></td>
              <td><span class="tag"><?= htmlspecialchars($r['payment_mode'] ?? 'Cash') ?></span></td>
              <td class="actions">
                <a href="borewell.php?action=edit&id=<?= $r['id'] ?>" class="act-btn edit" title="Edit"><i class="fas fa-edit"></i></a>
                <a href="borewell.php?del=<?= $r['id'] ?>" class="act-btn delete" title="Delete" onclick="return confirm('Delete this record?')"><i class="fas fa-trash"></i></a>
              </td>
            </tr>
          <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<style>
.fg small.muted { font-weight: 400; color: var(--gray); font-size: 0.72rem; }
.amt-split { display: block; font-size: 0.72rem; color: var(--gray); font-weight: 400; }
</style>
<script>
// Total = (Depth x Rate per Feet) + (Pipe feet x Pipe Rate per Feet)
function calcTotal() {
  const v = id => parseFloat((document.getElementById(id) || {}).value) || 0;
  const totalI = document.getElementById('totalAmt'), hint = document.getElementById('totalHint');
  if (!totalI) return;
  const depth = v('depthFt'), rate = v('rateFt'), pipeRate = v('pipeRate');
  const qty = Math.max(1, Math.floor(v('boreQty')) || 1);
  const pipeFeetI = document.getElementById('pipeFt');
  const pipeFeet = pipeFeetI && pipeFeetI.value !== '' ? v('pipeFt') : depth;
  const drill = depth > 0 && rate > 0 ? depth * rate * qty : 0;
  const pipe = pipeRate > 0 ? pipeFeet * pipeRate * qty : 0;
  if (drill + pipe > 0) {
    totalI.value = (drill + pipe).toFixed(2);
    totalI.readOnly = true; totalI.style.background = '#f5f5f5';
    const parts = [];
    if (drill) parts.push('drilling ₹' + drill.toLocaleString('en-IN'));
    if (pipe) parts.push('pipe ₹' + pipe.toLocaleString('en-IN'));
    hint.textContent = 'auto = ' + (qty > 1 ? qty + ' bores: ' : '') + parts.join(' + ');
  } else {
    totalI.readOnly = false; totalI.style.background = '';
    hint.textContent = '';
  }
  calcBalance();
}
document.addEventListener('DOMContentLoaded', calcTotal);

function calcBalance() {
  if (!document.getElementById('totalAmt')) return;
  const t = parseFloat(document.getElementById('totalAmt').value) || 0;
  const p = parseFloat(document.getElementById('paidAmt').value) || 0;
  document.getElementById('balAmt').value = (t - p).toFixed(2);
}
</script>
</body>
</html>
