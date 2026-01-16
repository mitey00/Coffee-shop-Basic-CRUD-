<?php
require 'config.php';

/* ----------------------------------------
   🔹 Fetch Latest 200 Orders
---------------------------------------- */
$res = $mysqli->query("SELECT * FROM orders ORDER BY id DESC LIMIT 200");

$rows = [];
$sum_sub = $sum_tax = $sum_tot = 0;

while ($r = $res->fetch_assoc()) {
  $rows[] = $r;
  $sum_sub += (float)$r['subtotal'];
  $sum_tax += (float)$r['tax'];
  $sum_tot += (float)$r['total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>📊 Sales Records | Coffee POS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>

  <!-- 🔹 Unified Header -->
  <header class="topbar">
    <div class="brand-area">
      <a href="index.php" class="brand">☕ Coffee POS</a>
    </div>
    <nav class="nav-links">
      <a href="index.php" class="btn ghost small">🏠 POS</a>
      <a href="products.php" class="btn ghost small">📦 Products</a>
      <a href="sales.php" class="btn ghost small active">📊 Sales</a>
    </nav>
  </header>

  <main class="container">
    <section class="card">
      <div class="card-header between">
        <h3>📊 Sales Records (<?= count($rows) ?>)</h3>
        <div class="card-actions">
          <form method="post" action="export_sales.php" class="inline-form">
            <button type="submit" class="btn primary small">⬇ Export CSV</button>
          </form>
          <button onclick="window.print()" class="btn ghost small">🖨 Print</button>
        </div>
      </div>

      <!-- 🔍 Search & Filter -->
      <div class="search-filter-bar">
        <input 
          type="search" 
          id="sales-search" 
          placeholder="🔍 Search by Ref, Total, or Date..." 
          autocomplete="off"
        >
        <select id="date-filter">
          <option value="all">All Dates</option>
          <option value="today">Today</option>
          <option value="week">This Week</option>
          <option value="month">This Month</option>
        </select>
      </div>

      <!-- 🧾 Sales Table -->
      <div class="table-wrapper">
        <table class="table sales-table">
          <thead>
            <tr>
              <th data-sort="ref">Order Ref ⬍</th>
              <th class="right" data-sort="subtotal">Subtotal ⬍</th>
              <th class="right" data-sort="tax">Tax ⬍</th>
              <th class="right" data-sort="total">Total ⬍</th>
              <th class="right">Cash</th>
              <th class="right">Change</th>
              <th data-sort="date">Date ⬍</th>
            </tr>
          </thead>
          <tbody id="sales-body">
            <?php if (!empty($rows)): ?>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td><?= h($r['order_ref']) ?></td>
                  <td class="right">₱<?= number_format($r['subtotal'], 2) ?></td>
                  <td class="right">₱<?= number_format($r['tax'], 2) ?></td>
                  <td class="right">₱<?= number_format($r['total'], 2) ?></td>
                  <td class="right">₱<?= number_format($r['paid_cash'], 2) ?></td>
                  <td class="right">₱<?= number_format($r['change_due'], 2) ?></td>
                  <td><?= date('M d, Y h:i A', strtotime($r['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="7" class="cart-empty">☕ No sales records found.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- 💰 Totals Summary -->
      <div class="totals-summary">
        <div><strong>Subtotal:</strong> ₱<?= number_format($sum_sub, 2) ?></div>
        <div><strong>Tax:</strong> ₱<?= number_format($sum_tax, 2) ?></div>
        <div class="grand"><strong>Total:</strong> ₱<?= number_format($sum_tot, 2) ?></div>
      </div>
    </section>
  </main>

  <script src="assets/app.js"></script>
</body>
</html>
