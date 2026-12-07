<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/db.php';
requireLogin();

// Mark as read
if (isset($_GET['read'])) {
    $conn->query("UPDATE contacts SET is_read=1 WHERE id=" . intval($_GET['read']));
    header('Location: contacts.php');
    exit;
}
// Mark all read
if (isset($_GET['readall'])) {
    $conn->query("UPDATE contacts SET is_read=1");
    header('Location: contacts.php');
    exit;
}
// Delete
if (isset($_GET['del'])) {
    $conn->query("DELETE FROM contacts WHERE id=" . intval($_GET['del']));
    header('Location: contacts.php?msg=deleted');
    exit;
}

$records = $conn->query("SELECT * FROM contacts ORDER BY created_at DESC");
$unread  = $conn->query("SELECT COUNT(*) as c FROM contacts WHERE is_read=0")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Contact Enquiries – Jain Drilling Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<?php include '_nav.php'; ?>
<div class="admin-main">
  <div class="admin-header">
    <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
    <div class="ah-title"><h1>Contact Enquiries</h1><span><?= $unread ?> unread</span></div>
    <?php if ($unread > 0): ?>
    <a href="contacts.php?readall=1" class="btn-primary"><i class="fas fa-check-double"></i> Mark All Read</a>
    <?php endif; ?>
  </div>
  <div class="admin-content">
    <?php if (isset($_GET['msg']) && $_GET['msg']==='deleted'): ?>
    <div class="alert-success">Enquiry deleted.</div>
    <?php endif; ?>
    <div class="table-card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>#</th><th>Name</th><th>Phone</th><th>Email</th><th>Address</th><th>Service</th><th>Message</th><th>Date</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody>
          <?php if ($records->num_rows === 0): ?>
            <tr><td colspan="11" class="no-data">No enquiries yet.</td></tr>
          <?php else: $i=1; while($r = $records->fetch_assoc()): ?>
            <tr class="<?= !$r['is_read'] ? 'unread-row' : '' ?>">
              <td><?= $i++ ?></td>
              <td><strong><?= htmlspecialchars($r['name']) ?></strong></td>
              <td><a href="tel:<?= $r['phone'] ?>"><?= htmlspecialchars($r['phone']) ?></a></td>
              <td><?php if (!empty($r['email'])): ?><a href="mailto:<?= htmlspecialchars($r['email']) ?>"><?= htmlspecialchars($r['email']) ?></a><?php else: ?>-<?php endif; ?></td>
              <td style="max-width:180px"><?= htmlspecialchars($r['address'] ?? '') ?: '-' ?></td>
              <td><span class="tag"><?= htmlspecialchars($r['service_type']) ?: '-' ?></span></td>
              <td style="max-width:200px"><?= nl2br(htmlspecialchars($r['message'])) ?: '-' ?></td>
              <td><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
              <td>
                <?php if (!$r['is_read']): ?>
                <span class="badge new-badge">New</span>
                <?php else: ?>
                <span class="badge read-badge">Read</span>
                <?php endif; ?>
              </td>
              <td class="actions">
                <?php if (!$r['is_read']): ?>
                <a href="contacts.php?read=<?= $r['id'] ?>" class="act-btn edit" title="Mark Read"><i class="fas fa-check"></i></a>
                <?php endif; ?>
                <a href="https://wa.me/91<?= preg_replace('/\D/', '', $r['phone']) ?>" target="_blank" class="act-btn wa" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                <a href="contacts.php?del=<?= $r['id'] ?>" class="act-btn delete" title="Delete" onclick="return confirm('Delete enquiry?')"><i class="fas fa-trash"></i></a>
              </td>
            </tr>
          <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
</body>
</html>
