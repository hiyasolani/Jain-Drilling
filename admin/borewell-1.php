<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

// ---- One-time DB upgrade: columns for depth-wise (per feet) pricing ----
$bwCols = [];
$colRes = $conn->query("SHOW COLUMNS FROM borewell_work");
while ($c = $colRes->fetch_assoc()) $bwCols[] = $c['Field'];
if (!in_array('rate_slabs', $bwCols))      $conn->query("ALTER TABLE borewell_work ADD rate_slabs TEXT NULL AFTER pipe_size");
if (!in_array('drilling_amount', $bwCols)) $conn->query("ALTER TABLE borewell_work ADD drilling_amount DECIMAL(10,2) DEFAULT 0 AFTER rate_slabs");
if (!in_array('other_charges', $bwCols))   $conn->query("ALTER TABLE borewell_work ADD other_charges DECIMAL(10,2) DEFAULT 0 AFTER drilling_amount");

/**
 * Depth-wise rate calculation.
 * $slabs = [['from'=>0,'to'=>300,'rate'=>90], ['from'=>300,'to'=>400,'rate'=>110], ['from'=>600,'to'=>null,'rate'=>150]]
 * 'to' = null means "and above". Feet charged in a range = min(depth, to) - from.
 */
function calc_slabs(array $slabs, int $depth): array {
    $rows = []; $sum = 0;
    foreach ($slabs as $s) {
        $to   = $s['to'] === null ? PHP_INT_MAX : $s['to'];
        $feet = max(0, min($depth, $to) - $s['from']);
        $amt  = $feet * $s['rate'];
        $sum += $amt;
        $rows[] = $s + ['feet' => $feet, 'amount' => $amt];
    }
    return ['rows' => $rows, 'total' => $sum];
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
    $depth        = intval($_POST['depth_feet'] ?? 0);
    $pipe_size    = $_POST['pipe_size'] ?? '';
    $notes        = $_POST['notes'] ?? '';

    // Depth-wise rate ranges from the form
    $slabs = [];
    $fromArr = $_POST['slab_from'] ?? []; $toArr = $_POST['slab_to'] ?? []; $rateArr = $_POST['slab_rate'] ?? [];
    foreach ($fromArr as $k => $f) {
        $rate = floatval($rateArr[$k] ?? 0);
        if ($rate <= 0 || $f === '') continue;              // skip empty rows
        $to = trim($toArr[$k] ?? '');
        $slabs[] = ['from' => intval($f), 'to' => $to === '' ? null : intval($to), 'rate' => $rate];
    }
    usort($slabs, fn($a, $b) => $a['from'] <=> $b['from']);
    $rate_slabs      = $slabs ? json_encode($slabs) : null;
    $drilling_amount = calc_slabs($slabs, $depth)['total'];
    $other_charges   = floatval($_POST['other_charges'] ?? 0);

    // Total = drilling (by depth) + other charges; if no rates entered, use the typed total
    $total        = $drilling_amount > 0 ? $drilling_amount + $other_charges : floatval($_POST['total_amount'] ?? 0);
    $paid         = floatval($_POST['paid_amount'] ?? 0);
    $balance      = $total - $paid;
    $allowed_status = ['unpaid','paid','discount'];
    $status       = in_array($_POST['status'] ?? '', $allowed_status) ? $_POST['status'] : 'unpaid';
    $allowed_modes = ['Online','Cash','RTGS'];
    $pay_mode     = in_array($_POST['payment_mode'] ?? '', $allowed_modes) ? $_POST['payment_mode'] : 'Cash';
    $post_id      = intval($_POST['edit_id'] ?? 0);

    if (!$cname) { $err = 'Customer name is required.'; }
    else {
        $fields = "work_date=?, customer_name=?, phone=?, location=?, service_type=?, depth_feet=?, pipe_size=?, rate_slabs=?, drilling_amount=?, other_charges=?, total_amount=?, paid_amount=?, balance=?, status=?, payment_mode=?, notes=?";
        $types  = 'sssssissdddddsss';
        $vals   = [$work_date, $cname, $phone, $location, $service_type, $depth, $pipe_size, $rate_slabs, $drilling_amount, $other_charges, $total, $paid, $balance, $status, $pay_mode, $notes];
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

// Rate ranges shown in the form: saved ones when editing; for new work, copy the
// ranges & rates from the last job that had them (you can change them per job)
$form_slabs = [];
if ($edit && !empty($edit['rate_slabs'])) {
    $form_slabs = json_decode($edit['rate_slabs'], true) ?: [];
} elseif ($action === 'add') {
    $last = $conn->query("SELECT rate_slabs FROM borewell_work WHERE rate_slabs IS NOT NULL AND rate_slabs<>'' ORDER BY id DESC LIMIT 1");
    if ($last && ($lr = $last->fetch_assoc())) $form_slabs = json_decode($lr['rate_slabs'], true) ?: [];
}
if (!$form_slabs) {
    $form_slabs = [
        ['from'=>0,   'to'=>300,  'rate'=>''],
        ['from'=>300, 'to'=>400,  'rate'=>''],
        ['from'=>400, 'to'=>500,  'rate'=>''],
        ['from'=>500, 'to'=>600,  'rate'=>''],
        ['from'=>600, 'to'=>null, 'rate'=>''],
    ];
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
              <option value="Other" <?= $sv==='Other'?'selected':'' ?>>Other</option>
            </select>
          </div>
          <div class="fg">
            <label>Depth (feet)</label>
            <input type="number" placeholder="0" name="depth_feet" id="depthFt" value="<?= $edit['depth_feet'] ?? '' ?>" min="0" oninput="calcSlabs()">
          </div>
          <div class="fg">
            <label>Pipe Size</label>
            <input type="text" name="pipe_size" value="<?= htmlspecialchars($edit['pipe_size'] ?? '') ?>" placeholder='e.g. 4.5"'>
          </div>
          <!-- DEPTH-WISE RATE (PER FEET) -->
          <div class="fg full-3">
            <div class="slab-box">
              <div class="slab-head">
                <label><i class="fas fa-ruler-vertical"></i> Depth-wise Rate (per feet)</label>
                <small>Enter the rate for each depth range. Feet, amount and total are calculated from the Depth above. Leave "To" empty on the last row for "and above".</small>
              </div>
              <div class="slab-table-wrap">
              <table class="slab-table" id="slabTable">
                <thead>
                  <tr><th>From (ft)</th><th>To (ft)</th><th>Rate / ft (₹)</th><th>Feet</th><th>Amount (₹)</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($form_slabs as $sl): ?>
                  <tr>
                    <td><input type="number" name="slab_from[]" value="<?= htmlspecialchars((string)$sl['from']) ?>" min="0" oninput="calcSlabs()"></td>
                    <td><input type="number" name="slab_to[]" value="<?= $sl['to'] === null ? '' : htmlspecialchars((string)$sl['to']) ?>" min="0" placeholder="& above" oninput="calcSlabs()"></td>
                    <td><input type="number" name="slab_rate[]" value="<?= htmlspecialchars((string)$sl['rate']) ?>" min="0" step="0.5" placeholder="0" oninput="calcSlabs()"></td>
                    <td class="slab-feet">0</td>
                    <td class="slab-amt">0.00</td>
                    <td><button type="button" class="act-btn delete" title="Remove range" onclick="removeSlab(this)"><i class="fas fa-times"></i></button></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              </div>
              <div class="slab-foot">
                <button type="button" class="btn-cancel sm" onclick="addSlab()"><i class="fas fa-plus"></i> Add Range</button>
                <span class="slab-warn" id="slabWarn" hidden></span>
              </div>
            </div>
          </div>
          <div class="fg">
            <label>Drilling Amount (₹) <small class="muted">auto</small></label>
            <input type="number" placeholder="0" id="drillAmt" value="<?= $edit['drilling_amount'] ?? '' ?>" readonly style="background:#f5f5f5">
          </div>
          <div class="fg">
            <label>Other Charges (₹) <small class="muted">casing, pump, etc.</small></label>
            <input type="number" placeholder="0" name="other_charges" id="otherAmt" value="<?= $edit['other_charges'] ?? '' ?>" min="0" step="10" oninput="calcSlabs()">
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
              <td><?= $r['depth_feet'] > 0 ? $r['depth_feet'].' ft' : '-' ?></td>
              <td>₹<?= number_format($r['total_amount'],2) ?>
                <?php if (($r['drilling_amount'] ?? 0) > 0): ?>
                <span class="amt-split">Drilling ₹<?= number_format($r['drilling_amount'],0) ?><?= $r['other_charges'] > 0 ? ' + Other ₹'.number_format($r['other_charges'],0) : '' ?></span>
                <?php endif; ?>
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
.slab-box { border: 1px solid var(--border); border-radius: 12px; padding: 16px; background: #fafbff; }
.slab-head label { font-size: 0.85rem; font-weight: 700; color: var(--navy); }
.slab-head label i { color: var(--red); margin-right: 5px; }
.slab-head small { display: block; color: var(--gray); font-size: 0.75rem; margin: 3px 0 12px; }
.slab-table-wrap { overflow-x: auto; }
.slab-table { width: 100%; border-collapse: collapse; min-width: 520px; }
.slab-table th { text-align: left; font-size: 0.75rem; font-weight: 600; color: var(--gray); padding: 6px 8px; border-bottom: 1px solid var(--border); }
.slab-table td { padding: 6px 8px; font-size: 0.9rem; font-weight: 600; }
.slab-table input { width: 100%; max-width: 130px; padding: 8px 10px; border: 2px solid var(--border); border-radius: 8px; font-family: 'Poppins', sans-serif; font-size: 0.9rem; outline: none; }
.slab-table input:focus { border-color: var(--red); }
.slab-table button.act-btn { border: none; cursor: pointer; }
.slab-foot { display: flex; align-items: center; gap: 14px; margin-top: 10px; flex-wrap: wrap; }
.slab-foot .btn-cancel { border: none; cursor: pointer; font-family: 'Poppins', sans-serif; }
.slab-warn { color: #c62828; font-size: 0.8rem; font-weight: 600; }
.fg small.muted { font-weight: 400; color: var(--gray); font-size: 0.72rem; }
.amt-split { display: block; font-size: 0.72rem; color: var(--gray); font-weight: 400; }
</style>
<script>
function num(v) { return parseFloat(v) || 0; }

// Depth-wise rate: feet in a range = min(depth, To) - From
function calcSlabs() {
  const table = document.getElementById('slabTable');
  if (!table) return;
  const depth = num(document.getElementById('depthFt').value);
  let drilling = 0, maxTo = 0, openEnded = false;
  table.querySelectorAll('tbody tr').forEach(tr => {
    const [fromI, toI, rateI] = tr.querySelectorAll('input');
    const from = num(fromI.value), rate = num(rateI.value);
    const to = toI.value === '' ? Infinity : num(toI.value);
    if (toI.value === '') openEnded = true; else maxTo = Math.max(maxTo, to);
    const feet = Math.max(0, Math.min(depth, to) - from);
    const amt = rate > 0 ? feet * rate : 0;
    tr.querySelector('.slab-feet').textContent = feet;
    tr.querySelector('.slab-amt').textContent = amt.toFixed(2);
    drilling += amt;
  });
  const warn = document.getElementById('slabWarn');
  if (!openEnded && depth > maxTo && maxTo > 0) {
    warn.textContent = 'Depth ' + depth + ' ft is more than your last range (' + maxTo + ' ft). Add a range for the extra feet.';
    warn.hidden = false;
  } else warn.hidden = true;

  document.getElementById('drillAmt').value = drilling ? drilling.toFixed(2) : '';
  const hint = document.getElementById('totalHint');
  if (drilling > 0) {
    // Total is calculated: drilling + other charges
    document.getElementById('totalAmt').value = (drilling + num(document.getElementById('otherAmt').value)).toFixed(2);
    document.getElementById('totalAmt').readOnly = true;
    document.getElementById('totalAmt').style.background = '#f5f5f5';
    hint.textContent = 'auto = drilling + other';
  } else {
    // No rates entered (e.g. Earthing / Pump Repair): type the total yourself
    document.getElementById('totalAmt').readOnly = false;
    document.getElementById('totalAmt').style.background = '';
    hint.textContent = '';
  }
  calcBalance();
}
function addSlab() {
  const tbody = document.querySelector('#slabTable tbody');
  const rows = tbody.querySelectorAll('tr');
  const tpl = rows[rows.length - 1];
  const tr = tpl.cloneNode(true);
  const lastTo = tpl.querySelectorAll('input')[1].value;
  tr.querySelectorAll('input').forEach(i => i.value = '');
  tr.querySelectorAll('input')[0].value = lastTo;   // new range starts where the last one ends
  tr.querySelectorAll('input')[1].placeholder = '& above';
  tbody.appendChild(tr);
  calcSlabs();
}
function removeSlab(btn) {
  const tbody = document.querySelector('#slabTable tbody');
  if (tbody.querySelectorAll('tr').length > 1) btn.closest('tr').remove();
  else btn.closest('tr').querySelectorAll('input').forEach(i => i.value = '');
  calcSlabs();
}
document.addEventListener('DOMContentLoaded', calcSlabs);

function calcBalance() {
  if (!document.getElementById('totalAmt')) return;
  const t = parseFloat(document.getElementById('totalAmt').value) || 0;
  const p = parseFloat(document.getElementById('paidAmt').value) || 0;
  document.getElementById('balAmt').value = (t - p).toFixed(2);
}
</script>
</body>
</html>
