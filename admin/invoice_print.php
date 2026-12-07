<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

$id = intval($_GET['id'] ?? 0);
$inv = $conn->query("SELECT * FROM invoices WHERE id=$id")->fetch_assoc();
if (!$inv) { die('<h2>Invoice not found.</h2>'); }
$items = json_decode($inv['items_json'] ?? '[]', true) ?: [];
$det   = json_decode($inv['details_json'] ?? '', true) ?: [];

// Work details shown on the bill (only the ones filled for this bore type)
$work = [];
if ($inv['service_type'])    $work['Service']    = $inv['service_type'];
if ($inv['depth_feet'] > 0)  $work['Depth']      = $inv['depth_feet'] . ' feet';
$labels = [
  'bore_size'       => 'Bore Size',
  'hole_size'       => 'Hole / Core Size',
  'pipe_length'     => 'Pipe Length',
  'pump_hp'         => 'Pump HP',
  'solar_panel'     => 'Solar Panel',
  'windmill'        => 'Wind Mill',
  'earthing_type'   => 'Earthing Type',
  'earthing_points' => 'Earthing Points',
  'earthing_depth'  => 'Depth per Point',
  'machine'         => 'Machine',
  'rent_days'       => 'Rent Days',
];
if ($inv['pipe_size']) $work['Pipe Size'] = $inv['pipe_size'];
if ($inv['pump_type']) $work['Pump Type'] = $inv['pump_type'];
foreach ($labels as $k => $label) {
    if (!isset($det[$k]) || $det[$k] === '') continue;
    $v = $det[$k];
    if ($k === 'pipe_length' || $k === 'earthing_depth') $v .= ' feet';
    if ($k === 'earthing_type') $v .= ' Earthing';
    $work[$label] = $v;
}
// Show whole numbers without .00 (e.g. 350 feet, not 350.00)
function qty_fmt($q) { $q = floatval($q); return $q == floor($q) ? number_format($q, 0, '.', '') : rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice <?= htmlspecialchars($inv['invoice_no']) ?> – Jain Drilling</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Playfair+Display:wght@700;900&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Poppins', sans-serif; background: #f0f0f0; }
.invoice-wrap { max-width: 800px; margin: 20px auto; background: white; box-shadow: 0 4px 30px rgba(0,0,0,0.15); border: 2px solid #0a1628; border-radius: 14px; overflow: hidden; }

.inv-om { text-align: center; padding: 10px 20px 0; font-size: 0.8rem; font-style: italic; color: #666; }
.inv-header { padding: 10px 40px 18px; display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0a1628; }
.inv-brand h1 { font-family: 'Playfair Display', serif; font-size: 2.6rem; font-weight: 900; line-height: 1; }
.inv-brand h1 span { color: #e31e24; }
.inv-brand h1 span.blue { color: #1c6db5; }
.inv-brand .tagline { font-size: 0.78rem; font-weight: 700; color: #333; margin-top: 4px; }
.inv-mobiles { text-align: right; font-size: 0.9rem; font-weight: 700; color: #0a1628; white-space: nowrap; }
.inv-mobiles div { margin-bottom: 2px; }
.inv-address { padding: 8px 40px; font-size: 0.85rem; color: #333; border-bottom: 2px solid #0a1628; }

.inv-meta-row { display: flex; align-items: center; border-bottom: 2px solid #0a1628; }
.inv-meta-cell { padding: 10px 20px; font-size: 0.9rem; }
.inv-meta-cell.no { border-right: 2px solid #0a1628; }
.inv-meta-cell.no strong { color: #c62828; font-size: 1.2rem; }
.inv-meta-cell.type { flex: 1; text-align: center; font-weight: 800; letter-spacing: 1px; border-right: 2px solid #0a1628; }
.inv-meta-cell.type .struck { text-decoration: line-through; opacity: 0.45; }
.inv-meta-cell.date { text-align: right; }
.inv-ms { padding: 10px 20px; font-size: 0.9rem; border-bottom: 2px solid #0a1628; }
.inv-ms strong { color: #0a1628; }

.inv-body { padding: 20px 40px 30px; }
.inv-work-details { background: #f8f9ff; border: 1px solid #e0e4f0; border-radius: 10px; padding: 16px 20px; margin-bottom: 20px; display: flex; gap: 30px; flex-wrap: wrap; }
.wd-item span { font-size: 0.75rem; color: #888; display: block; }
.wd-item strong { font-size: 0.95rem; color: #0a1628; }

.items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
.items-table th { background: #0a1628; color: white; padding: 10px 14px; font-size: 0.82rem; font-weight: 600; text-align: left; }
.items-table td { padding: 10px 14px; font-size: 0.875rem; border-bottom: 1px solid #f0f0f0; }
.items-table tr:last-child td { border-bottom: none; }
.items-table tr:nth-child(even) { background: #f9f9f9; }
.items-table .right { text-align: right; }

.totals-section { border-top: 2px solid #e0e0e0; padding-top: 12px; margin-top: 10px; max-width: 320px; margin-left: auto; }
.total-row { display: flex; justify-content: space-between; padding: 4px 0; font-size: 0.85rem; color: #666; }
.total-row.paid { color: #2e7d32; }

.grand-box { max-width: 320px; margin: 10px 0 0 auto; border: 2px solid #0a1628; border-radius: 8px; overflow: hidden; }
.grand-box .gb-row { display: flex; justify-content: space-between; padding: 10px 18px; font-size: 0.95rem; font-weight: 700; }
.grand-box .gb-row.pending { color: #c62828; border-bottom: 2px solid #0a1628; }
.grand-box .gb-row.total { color: #0a1628; font-size: 1.1rem; background: #f4f6fb; }

.inv-status-bar { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; padding: 12px 18px; border-radius: 10px; }
.inv-status-bar.paid { background: #e8f5e9; }
.inv-status-bar.unpaid { background: #ffebee; }
.inv-status-bar.partial { background: #fff8e1; }
.inv-status-bar.discount { background: #e3f2fd; }
.status-badge { font-size: 1rem; font-weight: 800; padding: 6px 20px; border-radius: 50px; }
.status-badge.paid { background: #2e7d32; color: white; }
.status-badge.unpaid { background: #c62828; color: white; }
.status-badge.partial { background: #f57f17; color: white; }
.status-badge.discount { background: #1c6db5; color: white; }

.inv-notes { margin-top: 20px; padding: 15px; background: #fffde7; border-left: 4px solid #f4a015; border-radius: 6px; font-size: 0.875rem; color: #555; }

.inv-footer { display: flex; justify-content: space-between; align-items: flex-end; padding: 20px 40px 30px; }
.inv-footer .legal { font-size: 0.72rem; color: #888; line-height: 1.5; }
.inv-footer .sign { text-align: right; font-size: 0.9rem; font-weight: 700; color: #0a1628; }
.inv-footer .sign .sign-space { height: 40px; }
.inv-footer .sign small { display: block; font-weight: 400; color: #888; font-size: 0.7rem; margin-top: 4px; }

.print-btn { position: fixed; bottom: 30px; right: 30px; background: #e31e24; color: white; padding: 14px 28px; border: none; border-radius: 50px; font-size: 1rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 20px rgba(227,30,36,0.4); font-family: 'Poppins', sans-serif; }
.share-btn { position: fixed; bottom: 92px; right: 30px; background: #25d366; color: white; padding: 14px 28px; border: none; border-radius: 50px; font-size: 1rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 20px rgba(37,211,102,0.4); font-family: 'Poppins', sans-serif; }
.share-btn:disabled { opacity: 0.6; cursor: wait; }
.back-btn { position: fixed; bottom: 30px; left: 30px; background: #0a1628; color: white; padding: 14px 28px; border: none; border-radius: 50px; font-size: 1rem; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-block; }
@media print {
  .print-btn, .back-btn, .share-btn { display: none; }
  body { background: white; }
  .invoice-wrap { box-shadow: none; margin: 0; }
}
</style>
</head>
<body>
<div class="invoice-wrap">
  <p class="inv-om">|| Shree Mahaviray Namah ||</p>
  <div class="inv-header">
    <div class="inv-brand">
      <h1><span>Jain</span> <span class="blue">Drilling</span></h1>
      <p class="tagline">We Upto 4" to 6" Water Bore And Earthing Bore Specialist.</p>
    </div>
    <div class="inv-mobiles">
      <div>Mo. : 99798 56856</div>
      <div>99250 63450</div>
    </div>
  </div>
  <div class="inv-address">Vrundavan Park-1, Street No-3, Behind Patel Park, Ranjitsagar Road, Jamnagar, 361005.</div>

  <div class="inv-meta-row">
    <div class="inv-meta-cell no">No. <strong><?= htmlspecialchars($inv['invoice_no']) ?></strong></div>
    <?php $is_cash = ($inv['payment_mode'] ?? 'Cash') === 'Cash'; ?>
    <div class="inv-meta-cell type"><span class="<?= $is_cash ? '' : 'struck' ?>">CASH</span>/<span>DEBIT</span></div>
    <div class="inv-meta-cell date">Date: <strong><?= date('d/m/Y', strtotime($inv['invoice_date'])) ?></strong></div>
  </div>
  <div class="inv-ms">
    M/s. <strong><?= htmlspecialchars($inv['customer_name']) ?></strong>
    <?php if ($inv['phone']): ?>&nbsp;&nbsp; Mo. <?= htmlspecialchars($inv['phone']) ?><?php endif; ?>
    <?php if ($inv['address']): ?><br><?= nl2br(htmlspecialchars($inv['address'])) ?><?php endif; ?>
  </div>

  <div class="inv-body">
    <?php if ($work): ?>
    <div class="inv-work-details">
      <?php foreach ($work as $label => $v): ?>
      <div class="wd-item"><span><?= htmlspecialchars($label) ?></span><strong><?= htmlspecialchars($v) ?></strong></div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <table class="items-table">
      <thead>
        <tr><th>No.</th><th>Particulars</th><th class="right">Qty / Feet</th><th class="right">Rate (₹)</th><th class="right">Amount (₹)</th></tr>
      </thead>
      <tbody>
        <?php if (empty($items)): ?>
        <tr><td colspan="5" style="text-align:center;color:#888;padding:20px">No items</td></tr>
        <?php else: $i=1; foreach($items as $item): $amt = floatval($item['qty']??1) * floatval($item['rate']??0); ?>
        <tr>
          <td><?= $i++ ?></td>
          <td><?= htmlspecialchars($item['desc'] ?? '') ?></td>
          <td class="right"><?= qty_fmt($item['qty'] ?? 1) ?></td>
          <td class="right">₹<?= number_format(floatval($item['rate']??0), 2) ?></td>
          <td class="right">₹<?= number_format($amt, 2) ?></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <div class="totals-section">
      <div class="total-row"><span>Subtotal</span><span>₹<?= number_format($inv['subtotal'], 2) ?></span></div>
      <?php if ($inv['discount'] > 0): ?>
      <div class="total-row"><span>Discount</span><span>- ₹<?= number_format($inv['discount'], 2) ?></span></div>
      <?php endif; ?>
      <div class="total-row paid"><span>Amount Paid</span><span>₹<?= number_format($inv['paid_amount'], 2) ?></span></div>
      <?php if (!empty($inv['payment_mode'])): ?>
      <div class="total-row"><span>Payment Mode</span><span><?= htmlspecialchars($inv['payment_mode']) ?></span></div>
      <?php endif; ?>
    </div>

    <div class="grand-box">
      <?php if ($inv['balance'] > 0): ?>
      <div class="gb-row pending"><span>PENDING AMOUNT</span><span>₹<?= number_format($inv['balance'], 2) ?></span></div>
      <?php endif; ?>
      <div class="gb-row total"><span>G. TOTAL</span><span>₹<?= number_format($inv['total'], 2) ?></span></div>
    </div>

    <div class="inv-status-bar <?= $inv['status'] ?>">
      <p style="font-size:0.9rem;color:#555">Payment Status</p>
      <span class="status-badge <?= $inv['status'] ?>"><?= strtoupper($inv['status']) ?></span>
    </div>

    <?php if ($inv['notes']): ?>
    <div class="inv-notes"><strong>Notes:</strong> <?= nl2br(htmlspecialchars($inv['notes'])) ?></div>
    <?php endif; ?>
  </div>

  <div class="inv-footer">
    <div class="legal">Subject to Jamnagar Jurisdiction<br>E. &amp; O. E.</div>
    <div class="sign">For, Jain Drilling<div class="sign-space"></div><small>Authorized Signatory</small></div>
  </div>
</div>

<button class="share-btn" id="shareBtn" onclick="shareInvoice()"><i class="fab fa-whatsapp"></i> Share Invoice</button>
<button class="print-btn" onclick="window.print()">🖨️ Print Invoice</button>
<a href="invoices.php" class="back-btn">← Back</a>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>
async function shareInvoice() {
  const btn = document.getElementById('shareBtn');
  const original = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = 'Preparing…';
  try {
    const canvas = await html2canvas(document.querySelector('.invoice-wrap'), { scale: 2, backgroundColor: '#ffffff' });
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    const fileName = 'Invoice-<?= htmlspecialchars($inv['invoice_no']) ?>.png';
    const file = new File([blob], fileName, { type: 'image/png' });
    const shareText = 'Invoice <?= htmlspecialchars($inv['invoice_no']) ?> from Jain Drilling – Total ₹<?= number_format($inv['total'], 2) ?>';

    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({ files: [file], title: 'Jain Drilling Invoice', text: shareText });
    } else {
      const link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = fileName;
      link.click();
      alert('Direct sharing is not supported on this browser, so the invoice image was downloaded instead. You can share that image manually.');
    }
  } catch (err) {
    if (err.name !== 'AbortError') {
      alert('Could not share the invoice: ' + err.message);
    }
  } finally {
    btn.disabled = false;
    btn.innerHTML = original;
  }
}
</script>
</body>
</html>
