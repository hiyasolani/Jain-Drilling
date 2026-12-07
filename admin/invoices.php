<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

// ---- One-time DB upgrade: bore-type specific bill details ----
$hasDet = $conn->query("SHOW COLUMNS FROM invoices LIKE 'details_json'");
if ($hasDet && $hasDet->num_rows === 0) {
    $conn->query("ALTER TABLE invoices ADD details_json TEXT NULL AFTER pump_type");
}

// Service types for the bill (the fields shown in the form change with the type)
$SERVICE_TYPES = ['Water Tubewell', 'Borewell - Solar', 'Borewell - Wind Mill', 'Earthing', 'Mining', 'Rent Borewell Machine', 'Company Work', 'Other'];
// Extra detail fields saved in details_json
$DETAIL_KEYS = ['bore_size','drill_rate','pipe_length','pipe_rate','pump_hp','pump_price',
                'solar_panel','windmill','earthing_type','earthing_points','earthing_depth','earthing_rate',
                'machine','rent_days','rent_rate','hole_size'];

$msg = $err = '';
$action = $_GET['action'] ?? 'list';
$edit_id = intval($_GET['id'] ?? 0);

// Generate invoice number - plain running number matching the paper bill book
function genInvoiceNo($conn) {
    $res = $conn->query("SELECT MAX(CAST(invoice_no AS UNSIGNED)) as maxno FROM invoices")->fetch_assoc();
    $next = ($res && $res['maxno']) ? intval($res['maxno']) + 1 : 202;
    return (string)$next;
}

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inv_submit'])) {
    $inv_no   = trim($_POST['invoice_no'] ?? '');
    $inv_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['invoice_date'] ?? '') ? $_POST['invoice_date'] : date('Y-m-d');
    $cname    = trim($_POST['customer_name'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $address  = trim($_POST['address'] ?? '');
    $stype    = in_array($_POST['service_type'] ?? '', $SERVICE_TYPES) ? $_POST['service_type'] : 'Other';
    $depth    = intval($_POST['depth_feet'] ?? 0);
    $pipe     = trim($_POST['pipe_size'] ?? '');
    $pump     = trim($_POST['pump_type'] ?? '');

    // Type-specific details (fields hidden for this type are not sent)
    $details = [];
    foreach ((array)($_POST['d'] ?? []) as $k => $v) {
        if (in_array($k, $DETAIL_KEYS, true) && trim((string)$v) !== '') $details[$k] = trim((string)$v);
    }
    $details_json = $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;

    // Bill items: keep only valid rows
    $items = [];
    foreach ((json_decode($_POST['items_json'] ?? '[]', true) ?: []) as $it) {
        if (!is_array($it)) continue;
        $desc = trim((string)($it['desc'] ?? ''));
        $qty  = floatval($it['qty'] ?? 0);
        $rate = floatval($it['rate'] ?? 0);
        if ($desc === '' && $rate == 0) continue;
        $items[] = ['desc' => $desc, 'qty' => $qty, 'rate' => $rate, 'auto' => !empty($it['auto'])];
    }
    $items_json = json_encode($items, JSON_UNESCAPED_UNICODE);

    $subtotal = 0;
    foreach ($items as $it) $subtotal += $it['qty'] * $it['rate'];
    $discount = floatval($_POST['discount'] ?? 0);
    $total    = $subtotal - $discount;
    $paid     = floatval($_POST['paid_amount'] ?? 0);
    $balance  = $total - $paid;
    $notes    = trim($_POST['notes'] ?? '');
    $allowed_status = ['unpaid','partial','paid','discount'];
    $status   = in_array($_POST['status'] ?? '', $allowed_status) ? $_POST['status'] : ($paid >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));
    $allowed_modes = ['Online','Cash','RTGS'];
    $pay_mode = in_array($_POST['payment_mode'] ?? '', $allowed_modes) ? $_POST['payment_mode'] : 'Cash';
    $post_id  = intval($_POST['edit_id'] ?? 0);

    if (!$cname || !$inv_no) { $err = 'Customer name and invoice number are required.'; $action = $post_id ? 'edit' : 'add'; $edit_id = $post_id; }
    else {
        $fields = "invoice_no=?, invoice_date=?, customer_name=?, phone=?, address=?, service_type=?, depth_feet=?, pipe_size=?, pump_type=?, details_json=?, items_json=?, subtotal=?, discount=?, total=?, paid_amount=?, balance=?, status=?, payment_mode=?, notes=?";
        $types  = 'ssssssissssdddddsss';
        $vals   = [$inv_no, $inv_date, $cname, $phone, $address, $stype, $depth, $pipe, $pump, $details_json, $items_json, $subtotal, $discount, $total, $paid, $balance, $status, $pay_mode, $notes];
        if ($post_id > 0) {
            $stmt = $conn->prepare("UPDATE invoices SET $fields WHERE id=?");
            $types .= 'i'; $vals[] = $post_id;
            $okMsg = 'Invoice updated.';
        } else {
            $stmt = $conn->prepare("INSERT INTO invoices SET $fields");
            $okMsg = 'Invoice created.';
        }
        if ($stmt && $stmt->bind_param($types, ...$vals) && $stmt->execute()) {
            $msg = $okMsg; $action = 'list';
        } else {
            $err = 'Could not save invoice: ' . htmlspecialchars($conn->error);
            $action = $post_id ? 'edit' : 'add'; $edit_id = $post_id;
        }
    }
}

// Delete
if (isset($_GET['del'])) {
    $conn->query("DELETE FROM invoices WHERE id=" . intval($_GET['del']));
    header('Location: invoices.php?msg=deleted');
    exit;
}

$filter_status = in_array($_GET['status'] ?? '', ['unpaid','partial','paid','discount']) ? $_GET['status'] : '';
$where = $filter_status ? "WHERE status='$filter_status'" : '';
$records = $conn->query("SELECT * FROM invoices $where ORDER BY invoice_date DESC, created_at DESC");

$edit = null;
if ($action === 'edit' && $edit_id) {
    $edit = $conn->query("SELECT * FROM invoices WHERE id=$edit_id")->fetch_assoc();
}
$det = json_decode($edit['details_json'] ?? '', true) ?: [];
function dv($k) { global $det; return htmlspecialchars($det[$k] ?? ''); }   // detail value for the form
$new_inv_no = genInvoiceNo($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoices – Jain Drilling Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<?php include '_nav.php'; ?>
<div class="admin-main">
  <div class="admin-header">
    <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
    <div class="ah-title"><h1>Invoices</h1><span>Manage all billing</span></div>
    <a href="invoices.php?action=add" class="btn-primary"><i class="fas fa-plus"></i> Create Invoice</a>
  </div>
  <div class="admin-content">

    <?php if ($msg): ?><div class="alert-success"><?= $msg ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= $err ?></div><?php endif; ?>
    <?php if (isset($_GET['msg']) && $_GET['msg']==='deleted'): ?><div class="alert-success">Invoice deleted.</div><?php endif; ?>

    <?php if ($action === 'add' || $action === 'edit'): ?>
    <div class="form-card">
      <h3><?= $action==='edit' ? 'Edit Invoice' : 'Create New Invoice' ?></h3>
      <form method="POST" id="invForm">
        <input type="hidden" name="inv_submit" value="1">
        <input type="hidden" name="edit_id" value="<?= $edit['id'] ?? 0 ?>">
        <input type="hidden" name="items_json" id="itemsJson" value='<?= htmlspecialchars($edit['items_json'] ?? '[]') ?>'>
        <input type="hidden" name="subtotal" id="fSubtotal" value="<?= $edit['subtotal'] ?? 0 ?>">
        <input type="hidden" name="total" id="fTotal" value="<?= $edit['total'] ?? 0 ?>">

        <div class="inv-section-title">Invoice Details</div>
        <div class="form-grid-3">
          <div class="fg">
            <label>Invoice No *</label>
            <input type="text" name="invoice_no" value="<?= htmlspecialchars($edit['invoice_no'] ?? $new_inv_no) ?>" required>
          </div>
          <div class="fg">
            <label>Invoice Date *</label>
            <input type="date" name="invoice_date" value="<?= $edit['invoice_date'] ?? date('Y-m-d') ?>" required>
          </div>
          <div class="fg">
            <label>Service / Bore Type</label>
            <select name="service_type" id="serviceType" onchange="applyType(true)">
              <?php $sv = $edit['service_type'] ?? 'Water Tubewell'; if ($sv === 'Earthing Specialist') $sv = 'Earthing'; ?>
              <?php foreach ($SERVICE_TYPES as $t): ?>
              <option value="<?= $t ?>" <?= $sv === $t ? 'selected' : '' ?>><?= $t ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="inv-section-title">Customer Details</div>
        <div class="form-grid-3">
          <div class="fg">
            <label>Customer Name *</label>
            <input type="text" name="customer_name" value="<?= htmlspecialchars($edit['customer_name'] ?? '') ?>" required>
          </div>
          <div class="fg">
            <label>Phone</label>
            <input type="tel" name="phone" value="<?= htmlspecialchars($edit['phone'] ?? '') ?>"
                   inputmode="numeric" maxlength="10" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
          </div>
          <div class="fg">
            <label>Address / Site</label>
            <input type="text" name="address" value="<?= htmlspecialchars($edit['address'] ?? '') ?>" placeholder="Village, taluka, district">
          </div>
        </div>

        <div class="inv-section-title" id="workTitle">Bore Details</div>
        <p class="type-hint" id="typeHint"></p>
        <div class="form-grid-3" id="workFields">
          <!-- BORE: Water Tubewell, Solar, Wind Mill, Mining, Company Work -->
          <div class="fg" data-group="bore">
            <label>Depth (feet)</label>
            <input type="number" placeholder="0" name="depth_feet" value="<?= ($edit['depth_feet'] ?? 0) > 0 ? $edit['depth_feet'] : '' ?>" min="0" data-auto>
          </div>
          <div class="fg" data-group="bore">
            <label>Bore Size</label>
            <select name="d[bore_size]" data-auto>
              <?php $bs = $det['bore_size'] ?? ''; ?>
              <option value="">-- Select --</option>
              <?php foreach (['4"','4.5"','5"','6"','6.5"','8"'] as $o): ?>
              <option value='<?= $o ?>' <?= $bs === $o ? 'selected' : '' ?>><?= $o ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg" data-group="bore">
            <label>Drilling Rate per Feet (₹)</label>
            <input type="number" placeholder="0" name="d[drill_rate]" value="<?= dv('drill_rate') ?>" min="0" step="0.5" data-auto>
          </div>

          <!-- PIPE -->
          <div class="fg" data-group="pipe">
            <label>Casing Pipe Size</label>
            <input type="text" name="pipe_size" value="<?= htmlspecialchars($edit['pipe_size'] ?? '') ?>" placeholder='e.g. 4.5" PVC' list="pipeSizes" data-auto>
            <datalist id="pipeSizes"><option value='4.5" PVC'><option value='5" PVC'><option value='6" PVC'><option value='6" MS'><option value='7" MS'></datalist>
          </div>
          <div class="fg" data-group="pipe">
            <label>Pipe Length (feet) <small class="muted">empty = depth</small></label>
            <input type="number" placeholder="Same as depth" name="d[pipe_length]" value="<?= dv('pipe_length') ?>" min="0" data-auto>
          </div>
          <div class="fg" data-group="pipe">
            <label>Pipe Rate per Feet (₹)</label>
            <input type="number" placeholder="0" name="d[pipe_rate]" value="<?= dv('pipe_rate') ?>" min="0" step="0.5" data-auto>
          </div>

          <!-- PUMP -->
          <div class="fg" data-group="pump">
            <label>Pump Type</label>
            <input type="text" name="pump_type" value="<?= htmlspecialchars($edit['pump_type'] ?? '') ?>" placeholder="e.g. Submersible" list="pumpTypes" data-auto>
            <datalist id="pumpTypes"><option value="Submersible"><option value="Solar Submersible"><option value="Monoblock"><option value="Jet Pump"></datalist>
          </div>
          <div class="fg" data-group="pump">
            <label>Pump HP</label>
            <input type="text" name="d[pump_hp]" value="<?= dv('pump_hp') ?>" placeholder="e.g. 1.5 HP" data-auto>
          </div>
          <div class="fg" data-group="pump">
            <label>Pump Price (₹) <small class="muted">optional</small></label>
            <input type="number" placeholder="0" name="d[pump_price]" value="<?= dv('pump_price') ?>" min="0" step="10" data-auto>
          </div>

          <!-- SOLAR / WIND MILL -->
          <div class="fg full-3" data-group="solar">
            <label>Solar Panel Details</label>
            <input type="text" name="d[solar_panel]" value="<?= dv('solar_panel') ?>" placeholder="e.g. 6 panels × 540W, 3 kW structure">
          </div>
          <div class="fg full-3" data-group="wind">
            <label>Wind Mill Details</label>
            <input type="text" name="d[windmill]" value="<?= dv('windmill') ?>" placeholder="e.g. 20 ft tower, 8 blades">
          </div>

          <!-- MINING -->
          <div class="fg" data-group="mining">
            <label>Hole Size / Core Size</label>
            <input type="text" name="d[hole_size]" value="<?= dv('hole_size') ?>" placeholder="e.g. NX / 76 mm" data-auto>
          </div>

          <!-- EARTHING -->
          <div class="fg" data-group="earthing">
            <label>Earthing Type</label>
            <select name="d[earthing_type]" data-auto>
              <?php $et = $det['earthing_type'] ?? 'Pipe'; ?>
              <?php foreach (['Pipe','Plate','Chemical'] as $o): ?>
              <option value="<?= $o ?>" <?= $et === $o ? 'selected' : '' ?>><?= $o ?> Earthing</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg" data-group="earthing">
            <label>No. of Earthing Points</label>
            <input type="number" placeholder="0" name="d[earthing_points]" value="<?= dv('earthing_points') ?>" min="0" data-auto>
          </div>
          <div class="fg" data-group="earthing">
            <label>Depth per Point (feet)</label>
            <input type="number" placeholder="0" name="d[earthing_depth]" value="<?= dv('earthing_depth') ?>" min="0" data-auto>
          </div>
          <div class="fg" data-group="earthing">
            <label>Rate per Point (₹)</label>
            <input type="number" placeholder="0" name="d[earthing_rate]" value="<?= dv('earthing_rate') ?>" min="0" step="10" data-auto>
          </div>

          <!-- RENT MACHINE -->
          <div class="fg" data-group="rent">
            <label>Machine</label>
            <input type="text" name="d[machine]" value="<?= dv('machine') ?>" placeholder="e.g. Rotary + DTH Rig" data-auto>
          </div>
          <div class="fg" data-group="rent">
            <label>No. of Days</label>
            <input type="number" placeholder="0" name="d[rent_days]" value="<?= dv('rent_days') ?>" min="0" step="0.5" data-auto>
          </div>
          <div class="fg" data-group="rent">
            <label>Rent per Day (₹)</label>
            <input type="number" placeholder="0" name="d[rent_rate]" value="<?= dv('rent_rate') ?>" min="0" step="10" data-auto>
          </div>
        </div>

        <div class="inv-section-title">Items</div>
        <div class="items-table-wrap">
          <table class="items-table" id="itemsTable">
            <thead><tr><th>Description</th><th>Qty / Feet</th><th>Rate (₹)</th><th>Amount (₹)</th><th></th></tr></thead>
            <tbody id="itemsBody"></tbody>
          </table>
          <button type="button" class="btn-add-item" onclick="addRow()"><i class="fas fa-plus"></i> Add Item</button>
          <small class="muted auto-note"><span class="auto-badge">AUTO</span> rows are filled from the details above. Edit a row to change it by hand.</small>
        </div>

        <div class="inv-totals">
          <div class="fg">
            <label>Discount (₹)</label>
            <input type="number" placeholder="0" name="discount" id="discountField" value="<?= $edit['discount'] ?? '' ?>" min="0" step="0.01" oninput="calcTotals()">
          </div>
          <div class="inv-total-display">
            <div><span>Subtotal:</span> <strong id="showSubtotal">₹0.00</strong></div>
            <div><span>Discount:</span> <strong id="showDiscount">₹0.00</strong></div>
            <div class="grand"><span>TOTAL:</span> <strong id="showTotal">₹0.00</strong></div>
          </div>
        </div>

        <div class="inv-section-title">Payment</div>
        <div class="form-grid-3">
          <div class="fg">
            <label>Amount Paid (₹)</label>
            <input type="number" placeholder="0" name="paid_amount" id="paidField" value="<?= $edit['paid_amount'] ?? '' ?>" min="0" step="0.01" oninput="calcTotals()">
          </div>
          <div class="fg">
            <label>Balance (₹)</label>
            <input type="number" placeholder="0" id="balField" value="<?= $edit['balance'] ?? '' ?>" readonly style="background:#f5f5f5">
          </div>
          <div class="fg">
            <label>Status</label>
            <?php $stv = $edit['status'] ?? 'unpaid'; ?>
            <select name="status">
              <option value="unpaid" <?= $stv==='unpaid'?'selected':'' ?>>Unpaid</option>
              <option value="partial" <?= $stv==='partial'?'selected':'' ?>>Partial</option>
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
            <textarea name="notes" rows="2"><?= htmlspecialchars($edit['notes'] ?? '') ?></textarea>
          </div>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $action==='edit' ? 'Update' : 'Create Invoice' ?></button>
          <a href="invoices.php" class="btn-cancel">Cancel</a>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <!-- FILTER -->
    <div class="filter-bar">
      <form method="GET" class="filter-form">
        <label>Status:</label>
        <select name="status">
          <option value="">All Invoices</option>
          <option value="unpaid" <?= $filter_status==='unpaid'?'selected':'' ?>>Unpaid</option>
          <option value="partial" <?= $filter_status==='partial'?'selected':'' ?>>Partial</option>
          <option value="paid" <?= $filter_status==='paid'?'selected':'' ?>>Paid</option>
          <option value="discount" <?= $filter_status==='discount'?'selected':'' ?>>Discount</option>
        </select>
        <button type="submit" class="btn-primary sm"><i class="fas fa-filter"></i> Filter</button>
        <a href="invoices.php" class="btn-cancel sm">Clear</a>
      </form>
    </div>

    <!-- TABLE -->
    <div class="table-card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>#</th><th>Invoice No</th><th>Date</th><th>Customer</th><th>Service</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th>Payment Mode</th><th>Actions</th></tr>
          </thead>
          <tbody>
          <?php if ($records->num_rows === 0): ?>
            <tr><td colspan="11" class="no-data">No invoices found.</td></tr>
          <?php else: $i=1; while($r = $records->fetch_assoc()): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><strong><?= htmlspecialchars($r['invoice_no']) ?></strong></td>
              <td><?= date('d/m/Y', strtotime($r['invoice_date'])) ?></td>
              <td><?= htmlspecialchars($r['customer_name']) ?></td>
              <td><span class="tag"><?= htmlspecialchars($r['service_type']) ?></span></td>
              <td>₹<?= number_format($r['total'],2) ?></td>
              <td class="green">₹<?= number_format($r['paid_amount'],2) ?></td>
              <td class="<?= $r['balance'] > 0 ? 'red' : 'green' ?>">₹<?= number_format($r['balance'],2) ?></td>
              <td><span class="badge-status <?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
              <td><span class="tag"><?= htmlspecialchars($r['payment_mode'] ?? 'Cash') ?></span></td>
              <td class="actions">
                <a href="invoice_print.php?id=<?= $r['id'] ?>" class="act-btn print" title="Print" target="_blank"><i class="fas fa-print"></i></a>
                <a href="invoices.php?action=edit&id=<?= $r['id'] ?>" class="act-btn edit" title="Edit"><i class="fas fa-edit"></i></a>
                <a href="invoices.php?del=<?= $r['id'] ?>" class="act-btn delete" title="Delete" onclick="return confirm('Delete invoice?')"><i class="fas fa-trash"></i></a>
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
.fg[hidden] { display: none; }
.type-hint { font-size: 0.8rem; color: var(--gray); margin: -6px 0 12px; }
small.muted { font-weight: 400; color: var(--gray); font-size: 0.72rem; }
.auto-note { display: inline-block; margin-left: 12px; }
.auto-badge { display: inline-block; background: #e3f2fd; color: var(--blue); font-size: 0.62rem; font-weight: 700; padding: 1px 6px; border-radius: 4px; letter-spacing: 0.5px; vertical-align: middle; }
#itemsBody tr.auto-row td:first-child { position: relative; }
#itemsBody tr.auto-row .auto-badge { position: absolute; top: 2px; right: 12px; }
</style>
<script>
<?php if ($action === 'add' || $action === 'edit'): ?>
// Which field groups each service / bore type shows
const TYPE_GROUPS = {
  'Water Tubewell':        ['bore', 'pipe', 'pump'],
  'Borewell - Solar':      ['bore', 'pipe', 'pump', 'solar'],
  'Borewell - Wind Mill':  ['bore', 'pipe', 'pump', 'wind'],
  'Mining':                ['bore', 'mining'],
  'Company Work':          ['bore', 'pipe'],
  'Earthing':              ['earthing'],
  'Rent Borewell Machine': ['rent'],
  'Other':                 []
};
const TYPE_TITLES = {
  'Earthing': 'Earthing Details', 'Rent Borewell Machine': 'Machine Rent Details',
  'Mining': 'Mining Bore Details', 'Other': 'Work Details'
};

const form = document.getElementById('invForm');
const f = name => form.querySelector('[name="' + name + '"]');
const val = name => { const el = f(name); return el && !el.disabled ? el.value.trim() : ''; };
const num = name => parseFloat(val(name)) || 0;

// Show only the fields for the selected type. Hidden fields are disabled so they are not saved.
function applyType(changed) {
  const type = document.getElementById('serviceType').value;
  const groups = TYPE_GROUPS[type] || [];
  document.querySelectorAll('#workFields [data-group]').forEach(box => {
    const on = groups.includes(box.dataset.group);
    box.hidden = !on;
    box.querySelectorAll('input, select, textarea').forEach(i => i.disabled = !on);
  });
  document.getElementById('workTitle').textContent = TYPE_TITLES[type] || 'Bore Details';
  document.getElementById('workTitle').hidden = groups.length === 0;
  document.getElementById('typeHint').textContent = groups.length
    ? 'Fill these details — the bill rows below are filled automatically.'
    : '';
  if (changed) buildAutoRows();
}

// Bill rows made from the details above
function autoRowsFor(type) {
  const r = [];
  const depth = num('depth_feet');
  if (TYPE_GROUPS[type].includes('bore') && depth > 0 && num('d[drill_rate]') > 0) {
    const size = val('d[bore_size]'), hole = val('d[hole_size]');
    let desc = (type === 'Mining' ? 'Mining / Exploration Bore Drilling' : 'Bore Drilling');
    if (size) desc += ' (' + size + ')';
    if (hole) desc += ' – ' + hole;
    r.push({desc, qty: depth, rate: num('d[drill_rate]')});
  }
  if (TYPE_GROUPS[type].includes('pipe') && num('d[pipe_rate]') > 0) {
    const len = val('d[pipe_length]') !== '' ? num('d[pipe_length]') : depth;
    if (len > 0) r.push({desc: 'Casing Pipe' + (val('pipe_size') ? ' ' + val('pipe_size') : ''), qty: len, rate: num('d[pipe_rate]')});
  }
  if (TYPE_GROUPS[type].includes('pump') && num('d[pump_price]') > 0) {
    const d = [val('pump_type') || 'Pump', val('d[pump_hp]')].filter(Boolean).join(' ');
    r.push({desc: d + ' – Supply & Fitting', qty: 1, rate: num('d[pump_price]')});
  }
  if (type === 'Earthing' && num('d[earthing_points]') > 0 && num('d[earthing_rate]') > 0) {
    const dep = num('d[earthing_depth]');
    r.push({desc: val('d[earthing_type]') + ' Earthing' + (dep ? ' – ' + dep + ' ft deep' : '') + ' (per point)',
            qty: num('d[earthing_points]'), rate: num('d[earthing_rate]')});
  }
  if (type === 'Rent Borewell Machine' && num('d[rent_days]') > 0 && num('d[rent_rate]') > 0) {
    r.push({desc: 'Borewell Machine Rent' + (val('d[machine]') ? ' (' + val('d[machine]') + ')' : '') + ' – per day',
            qty: num('d[rent_days]'), rate: num('d[rent_rate]')});
  }
  return r.map(x => ({...x, auto: true}));
}

// ---------- Items table ----------
let rows = <?= json_encode(json_decode($edit['items_json'] ?? '[]', true) ?: [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
rows = rows.map(r => ({desc: r.desc || '', qty: r.qty ?? 1, rate: r.rate ?? 0, auto: !!r.auto}));

function esc(v) { return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;'); }

function renderRows() {
  const tbody = document.getElementById('itemsBody');
  tbody.innerHTML = '';
  rows.forEach((r, idx) => {
    const tr = document.createElement('tr');
    if (r.auto) tr.className = 'auto-row';
    tr.innerHTML = `
      <td><input type="text" class="item-input" placeholder="Description" value="${esc(r.desc)}" data-k="desc">${r.auto ? '<span class="auto-badge">AUTO</span>' : ''}</td>
      <td><input type="number" placeholder="0" class="item-input sm" value="${esc(r.qty)}" min="0" step="any" data-k="qty"></td>
      <td><input type="number" placeholder="0" class="item-input sm" value="${esc(r.rate)}" min="0" step="0.01" data-k="rate"></td>
      <td><input class="item-input sm amt" value="${((parseFloat(r.qty)||0)*(parseFloat(r.rate)||0)).toFixed(2)}" readonly style="background:#f5f5f5"></td>
      <td><button type="button" class="rm-btn" title="Remove"><i class="fas fa-times"></i></button></td>`;
    tr.querySelectorAll('[data-k]').forEach(inp => inp.addEventListener('input', () => {
      rows[idx][inp.dataset.k] = inp.value;
      if (rows[idx].auto) { rows[idx].auto = false; tr.classList.remove('auto-row'); const b = tr.querySelector('.auto-badge'); if (b) b.remove(); }
      tr.querySelector('.amt').value = ((parseFloat(rows[idx].qty)||0)*(parseFloat(rows[idx].rate)||0)).toFixed(2);
      calcTotals();
    }));
    tr.querySelector('.rm-btn').addEventListener('click', () => { rows.splice(idx, 1); renderRows(); });
    tbody.appendChild(tr);
  });
  calcTotals();
}

function addRow(desc = '', qty = 1, rate = 0) {
  rows.push({desc, qty, rate, auto: false});
  renderRows();
  const inputs = document.querySelectorAll('#itemsBody tr:last-child input');
  if (inputs[0]) inputs[0].focus();
}

// Replace the AUTO rows (keep rows typed by hand), drop empty manual rows
function buildAutoRows() {
  const type = document.getElementById('serviceType').value;
  const manual = rows.filter(r => !r.auto && (String(r.desc).trim() !== '' || parseFloat(r.rate) > 0));
  rows = [...autoRowsFor(type), ...manual];
  if (!rows.length) rows.push({desc: '', qty: 1, rate: 0, auto: false});
  renderRows();
}

function calcTotals() {
  let subtotal = 0;
  rows.forEach(r => subtotal += (parseFloat(r.qty) || 0) * (parseFloat(r.rate) || 0));
  const discount = parseFloat(document.getElementById('discountField').value) || 0;
  const total    = subtotal - discount;
  const paid     = parseFloat(document.getElementById('paidField').value) || 0;
  const inr = n => '₹' + n.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  document.getElementById('showSubtotal').textContent = inr(subtotal);
  document.getElementById('showDiscount').textContent = inr(discount);
  document.getElementById('showTotal').textContent    = inr(total);
  document.getElementById('balField').value  = (total - paid).toFixed(2);
  document.getElementById('fSubtotal').value = subtotal.toFixed(2);
  document.getElementById('fTotal').value    = total.toFixed(2);
  document.getElementById('itemsJson').value = JSON.stringify(rows);
}

// Any change in the detail fields rebuilds the AUTO rows
document.querySelectorAll('#workFields [data-auto]').forEach(el => {
  el.addEventListener('input', buildAutoRows);
  el.addEventListener('change', buildAutoRows);
});
form.addEventListener('submit', calcTotals);

applyType(false);
if (!rows.length) rows.push({desc: '', qty: 1, rate: 0, auto: false});
renderRows();
<?php endif; ?>
</script>
</body>
</html>
