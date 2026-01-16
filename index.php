<?php
require 'config.php';

/* -----------------------------------
   ✅ Fetch Active Products by Category
----------------------------------- */
$productsByCategory = [];
$query = "SELECT id, name, price, image, category FROM products WHERE is_active = ? ORDER BY category, name";

if ($stmt = $mysqli->prepare($query)) {
    $active = 1;
    $stmt->bind_param("i", $active);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $cat = $row['category'] ?: 'Other';
            $productsByCategory[$cat][] = $row;
        }
    } else {
        error_log("Database execute() failed: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Database prepare() failed: " . $mysqli->error);
}

/* -----------------------------------
   ✅ Config for JS
----------------------------------- */
$sizes = [
    'Short'  => 1,
    'Tall'   => 1.2,
    'Grande' => 1.4,
    'Venti'  => 1.6,
];

$options = [
    'Hot'  => '🔥 Hot',
    'Iced' => '🧊 Iced',
];

$config = [
    'POS_TAX'        => 0.12,
    'SAVE_ORDER_URL' => 'save_order.php',
    'SIZES'          => $sizes,
    'OPTIONS'        => $options,
];

/* -----------------------------------
   ✅ Safe Output Helper
----------------------------------- */
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Coffee POS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="assets/favicon.png">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <!-- 🔹 Top Navigation -->
  <header class="topbar" role="banner">
    <div class="brand">☕ <span>Coffee POS</span></div>
    <nav class="nav" aria-label="Main navigation">
      <a href="index.php" class="btn ghost active">🏠 POS</a>
      <a href="products.php" class="btn ghost">📦 Products</a>
      <a href="sales.php" class="btn ghost">📊 Sales</a>
    </nav>
  </header>

  <main class="container grid-responsive">
    <!-- 🔹 Product Section -->
    <section class="products-section card" aria-labelledby="products-title">
      <div class="card-header between">
        <h2 id="products-title">Products</h2>
        <form class="search-form" role="search">
          <input type="search" id="product-search" placeholder="🔍 Search products..." autocomplete="off" aria-label="Search products">
        </form>
      </div>

      <?php if (empty($productsByCategory)) : ?>
        <p class="text-muted center">
          No products available.<br>
          <a href="products.php" class="btn small brand">➕ Add Products</a>
          <button type="button" class="btn small ghost" onclick="location.reload()">🔄 Reload</button>
        </p>
      <?php else : ?>
        <!-- 🔸 Category Tabs -->
        <div class="category-header" id="category-header">
          <?php $first = true; foreach ($productsByCategory as $category => $_): ?>
            <button class="category-btn<?= $first ? ' active' : '' ?>" data-category="<?= e($category) ?>">
              <?= e($category) ?>
            </button>
          <?php $first = false; endforeach; ?>
        </div>

        <!-- 🔸 Category Sections -->
        <?php $first = true; foreach ($productsByCategory as $category => $products): ?>
          <div class="category-section<?= $first ? ' active' : '' ?>" data-category-section="<?= e($category) ?>">
            <h3 class="category-title"><?= e($category) ?></h3>
            <div class="products-grid" data-category="<?= e(strtolower($category)) ?>">
              <?php foreach ($products as $p):
                  $id   = (int)$p['id'];
                  $name = e($p['name']);
                  $price = (float)$p['price'];
                  $imgPath = !empty($p['image']) ? 'uploads/' . basename($p['image']) : '';
                  $hasImg = !empty($p['image']) && file_exists(__DIR__ . '/uploads/' . basename($p['image']));
                  $categoryName = strtolower($p['category']);
              ?>
                <article class="product"
                        data-id="<?= $id ?>"
                        data-name="<?= $name ?>"
                        data-price="<?= $price ?>"
                        data-category="<?= e($categoryName) ?>"
                        tabindex="0"
                        aria-labelledby="prod-<?= $id ?>">

                  <!-- 🖼 Product Image -->
                  <?php if ($hasImg): ?>
                    <img src="<?= e($imgPath) ?>" class="p-img" alt="<?= $name ?>" loading="lazy">
                  <?php else: ?>
                    <div class="p-img placeholder" role="img" aria-label="No image available">📦</div>
                  <?php endif; ?>

                  <!-- 🧾 Product Info -->
                  <h3 class="p-name" id="prod-<?= $id ?>"><?= $name ?></h3>
                  <p class="p-price">Base: ₱<?= number_format($price, 2) ?></p>

                  <?php if (in_array($categoryName, ['coffee', 'non-coffee'])): ?>
                    <!-- ☕ Drinks: Require Size + Option -->
                    <div class="choice-label">Choose Size</div>
                    <div class="sizes-grid-2x2">
                      <?php foreach ($sizes as $size => $mult):
                          $computed = number_format($price * $mult, 2);
                      ?>
                        <button class="size-btn" type="button"
                                data-size="<?= e($size) ?>"
                                data-price="<?= $computed ?>">
                          <span class="label"><?= e($size) ?></span>
                          <span class="price">₱<?= $computed ?></span>
                        </button>
                      <?php endforeach; ?>
                    </div>

                    <div class="choice-label">Option</div>
                    <div class="options-grid">
                      <?php foreach ($options as $opt => $label): ?>
                        <button class="option-btn" type="button" data-option="<?= e($opt) ?>">
                          <?= $label ?>
                        </button>
                      <?php endforeach; ?>
                    </div>

                    <div class="final-price muted">Select size & option</div>

                  <?php else: ?>
                    <!-- 🥐 Pastry / Fixed-price Items -->
                    <div class="choice-label text-muted">Fixed Price Item</div>
                    <div class="final-price">₱<?= number_format($price, 2) ?></div>
                  <?php endif; ?>

                  <div class="add-row">
                    <button class="btn primary add-to-cart" type="button"
                      aria-label="Add <?= $name ?> to cart">
                      ➕ Add to Cart
                    </button>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          </div>
        <?php $first = false; endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- 🔹 Cart Section -->
    <aside class="cart-section card" aria-label="Cart">
      <h2>Cart</h2>
      <div class="table-responsive">
        <table class="table" role="table">
          <thead>
            <tr>
              <th scope="col">Item</th>
              <th scope="col">Qty</th>
              <th scope="col">Price</th>
              <th scope="col">Total</th>
              <th scope="col">Action</th>
            </tr>
          </thead>
          <tbody id="cart-body">
            <tr class="cart-empty"><td colspan="5">🛒 Cart is empty.</td></tr>
          </tbody>
        </table>
      </div>

      <!-- Totals -->
      <div class="totals">
        <div><span>Subtotal:</span><span>₱<span id="subtotal">0.00</span></span></div>
        <div><span>Tax (12%):</span><span>₱<span id="tax">0.00</span></span></div>
        <div class="grand highlight"><span>Total:</span><span>₱<span id="total">0.00</span></span></div>
      </div>

      <!-- Payment -->
      <div class="pay-row">
        <input type="number" id="cash" placeholder="Cash received" min="0" step="0.01" aria-label="Cash received">
        <div class="change-display highlight">Change: ₱<span id="change">0.00</span></div>
      </div>

      <!-- Actions -->
      <div class="actions">
        <button class="btn danger small" id="clear-cart">🗑 Clear</button>
        <button class="btn brand" id="checkout">💳 Checkout</button>
      </div>

      <div class="msg" id="pos-message" role="alert"></div>
    </aside>
  </main>

  <!-- 🔹 Config Data -->
  <script id="pos-config" type="application/json">
    <?= json_encode($config, JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>
  </script>

  <script src="assets/app.js"></script>
</body>
</html>
