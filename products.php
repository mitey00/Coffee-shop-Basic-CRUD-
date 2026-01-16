<?php
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

/* 🔹 Flash Messages */
function get_flash($k) {
  $v = $_SESSION['flash'][$k] ?? null;
  unset($_SESSION['flash'][$k]);
  return $v;
}
$err = get_flash('error');
$ok  = get_flash('success');

/* 🔹 Search & Fetch Products */
$query = trim($_GET['q'] ?? '');
$is_ajax = isset($_GET['ajax']);

if (!isset($mysqli)) {
  die('❌ Database not initialized.');
}

if ($query !== '') {
  $stmt = $mysqli->prepare("SELECT * FROM products WHERE name LIKE ? ORDER BY id DESC");
  $search = "%{$query}%";
  $stmt->bind_param("s", $search);
  $stmt->execute();
  $res = $stmt->get_result();
  $stmt->close();
} else {
  $res = $mysqli->query("SELECT * FROM products ORDER BY id DESC");
}

/* 🔹 AJAX Mode (return only rows) */
if ($is_ajax) {
  ob_start();
  if ($res && $res->num_rows > 0):
    while ($p = $res->fetch_assoc()): ?>
      <tr>
        <td>
          <img src="<?= $p['image'] ? 'uploads/' . h($p['image']) : 'assets/noimg.png' ?>"
               width="60" height="60" alt="<?= h($p['name']) ?>" class="product-thumb" loading="lazy">
        </td>
        <td><?= h($p['name']) ?></td>
        <td>₱<?= number_format((float)$p['price'], 2) ?></td>
        <td>
          <span class="status <?= $p['is_active'] ? 'active' : 'inactive' ?>">
            <?= $p['is_active'] ? 'Active' : 'Inactive' ?>
          </span>
        </td>
        <td>
          <div class="action-row">
            <a href="edit_product.php?id=<?= h($p['id']) ?>" class="btn small primary">✏ Edit</a>
            <form method="post" action="product_actions.php" class="inline-form">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <button class="btn ghost small" type="submit">
                <?= $p['is_active'] ? '🚫 Deactivate' : '✅ Activate' ?>
              </button>
            </form>
            <form method="post" action="product_actions.php" class="inline-form"
                  onsubmit="return confirm('Delete this product? This action cannot be undone.')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <button class="btn small danger" type="submit">🗑 Delete</button>
            </form>
          </div>
        </td>
      </tr>
    <?php endwhile;
  else: ?>
    <tr>
      <td colspan="5" class="cart-empty">☕ No products found.</td>
    </tr>
  <?php endif;
  echo ob_get_clean();
  exit;
}
?>
<!DOCTYPE html>
<html lang="en" data-page="products">
<head>
  <meta charset="UTF-8">
  <title>📦 Manage Products | Coffee POS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="assets/favicon.png">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>

  <!-- 🔹 Top Navigation -->
  <header class="topbar" role="banner">
    <div class="brand">
      ☕ <span>Coffee POS</span>
    </div>
    <nav class="nav" role="navigation">
      <a href="index.php" class="btn ghost">🏠 POS</a>
      <a href="products.php" class="btn ghost active" aria-current="page">📦 Products</a>
      <a href="sales.php" class="btn ghost">📊 Sales</a>
    </nav>
  </header>

  <main class="container">
    <?php if ($err): ?>
      <div class="msg error" role="alert">❌ <?= h($err) ?></div>
    <?php endif; ?>
    <?php if ($ok): ?>
      <div class="msg ok" role="status">✅ <?= h($ok) ?></div>
    <?php endif; ?>

    <!-- 🔹 Add Product -->
    <section class="card form-card">
      <div class="card-header">
        <h3>➕ Add New Product</h3>
      </div>

      <form method="post" action="product_actions.php" enctype="multipart/form-data" class="form-grid" novalidate>
        <input type="hidden" name="action" value="create">

        <div class="form-group">
          <label>Product Name</label>
          <input type="text" name="name" placeholder="Enter product name..." maxlength="100" required>
        </div>

        <div class="form-group">
          <label>Price (Short)</label>
          <input type="number" step="0.01" min="0" name="price" placeholder="₱0.00" required>
        </div>

        <div class="form-group full">
          <label>Image (JPG/PNG)</label>
          <input type="file" name="image" accept=".jpg,.jpeg,.png">
        </div>

        <div class="form-actions full">
          <button class="btn brand wide" type="submit">💾 Add Product</button>
        </div>
      </form>
    </section>

    <!-- 🔹 Product List -->
    <section class="card">
      <div class="card-header between">
        <h3>📋 Product List</h3>
        <form id="product-search-form" class="search-form" role="search" onsubmit="return false;">
          <label for="product-search" class="sr-only">Search products</label>
          <input type="search" id="product-search" placeholder="🔍 Search products..." autocomplete="off">
        </form>
      </div>

      <div class="table-wrapper">
        <table class="table" aria-describedby="product list">
          <thead>
            <tr>
              <th>Image</th>
              <th>Name</th>
              <th>Price</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="product-body">
            <?php if ($res && $res->num_rows > 0): ?>
              <?php while ($p = $res->fetch_assoc()): ?>
                <tr>
                  <td>
                    <img src="<?= $p['image'] ? 'uploads/' . h($p['image']) : 'assets/noimg.png' ?>"
                         width="60" height="60" alt="<?= h($p['name']) ?>" class="product-thumb" loading="lazy">
                  </td>
                  <td><?= h($p['name']) ?></td>
                  <td>₱<?= number_format((float)$p['price'], 2) ?></td>
                  <td>
                    <span class="status <?= $p['is_active'] ? 'active' : 'inactive' ?>">
                      <?= $p['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                  </td>
                  <td>
                    <div class="action-row">
                      <a href="edit_product.php?id=<?= h($p['id']) ?>" class="btn small primary">✏ Edit</a>
                      <form method="post" action="product_actions.php" class="inline-form">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= h($p['id']) ?>">
                        <button class="btn ghost small" type="submit">
                          <?= $p['is_active'] ? '🚫 Deactivate' : '✅ Activate' ?>
                        </button>
                      </form>
                      <form method="post" action="product_actions.php" class="inline-form"
                            onsubmit="return confirm('Delete this product? This action cannot be undone.')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= h($p['id']) ?>">
                        <button class="btn small danger" type="submit">🗑 Delete</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" class="cart-empty">☕ No products found.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>

  <script src="assets/app.js"></script>
</body>
</html>
