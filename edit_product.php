<?php
require 'config.php';
session_start();

/* =======================================
   🔹 Helpers
   ======================================= */
function get_flash($key) {
    $val = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $val;
}

/* =======================================
   🔹 Validate Product ID
   ======================================= */
$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    header("Location: products.php");
    exit;
}

$stmt = $mysqli->prepare("SELECT * FROM products WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$p = $res->fetch_assoc();

if (!$p) {
    header("Location: products.php");
    exit;
}

/* =======================================
   🔹 Flash Messages
   ======================================= */
$err = get_flash('error');
$ok  = get_flash('success');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Product</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="topbar">
    <h2>Edit Product</h2>
    <div class="nav">
      <a href="products.php" class="btn brand small">← Back</a>
    </div>
  </div>

  <div class="container">
    <!-- Flash Messages -->
    <?php if ($err): ?>
      <div class="card narrow">
        <div class="msg error">❌ <?= h($err) ?></div>
      </div>
    <?php endif; ?>

    <?php if ($ok): ?>
      <div class="card narrow">
        <div class="msg ok">✅ <?= h($ok) ?></div>
      </div>
    <?php endif; ?>

    <!-- Edit Product Form -->
    <div class="card narrow">
      <h3>Edit Product Details</h3>
      <form method="post" action="product_actions.php" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" value="<?= $p['id'] ?>">

        <label for="name">Product Name</label>
        <input id="name" type="text" name="name" value="<?= h($p['name']) ?>" required>

        <label for="price">Price (Short)</label>
        <input id="price" type="number" step="0.01" name="price" value="<?= number_format($p['price'], 2, '.', '') ?>" required>

        <label>Current Image</label>
        <div class="current-img">
          <?php if (!empty($p['image'])): ?>
            <img src="uploads/<?= h($p['image']) ?>" alt="<?= h($p['name']) ?>" width="120">
          <?php else: ?>
            <img src="assets/noimg.png" alt="No image available" width="120">
          <?php endif; ?>
        </div>

        <label for="image">Replace Image (optional)</label>
        <input id="image" type="file" name="image" accept="image/*">

        <div class="form-actions">
          <button class="btn primary" type="submit">💾 Update Product</button>
        </div>
      </form>
    </div>
  </div>
</body>
</html>
