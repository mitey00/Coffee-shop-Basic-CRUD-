<?php
require 'config.php';
session_start();

/* =======================================
   🔹 Helper Functions
   ======================================= */

// Flash message helper
function flash($key, $value = null) {
    if ($value === null) {
        $v = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);
        return $v;
    }
    $_SESSION['flash'][$key] = $value;
}

// Redirect helper
function go($url = 'products.php') {
    header("Location: " . htmlspecialchars($url));
    exit;
}

// Sanitize and validate price
function val_price($v) {
    $v = trim($v);
    if ($v === '') return false;
    return filter_var($v, FILTER_VALIDATE_FLOAT);
}

// Unified image upload handler
function handle_image_upload($file, $allowed_ext, $allowed_mime, $max_size, $old_image = null) {
    if (empty($file['name']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // No new image uploaded
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed_ext)) {
        return 'Invalid file type. Allowed: ' . implode(', ', $allowed_ext);
    }

    if ($file['size'] > $max_size) {
        return 'File too large. Max size is 2MB.';
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed_mime)) {
        return 'Invalid file format (MIME mismatch).';
    }

    if (!is_dir("uploads")) {
        mkdir("uploads", 0755, true);
    }

    // Delete old image if replacing
    if ($old_image && file_exists("uploads/$old_image")) {
        @unlink("uploads/$old_image");
    }

    $newName = uniqid('p_') . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], "uploads/$newName")) {
        return 'Failed to save uploaded file.';
    }

    return $newName;
}

/* =======================================
   🔹 Main Logic
   ======================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    $allowed_ext  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowed_mime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_file_size = 2 * 1024 * 1024; // 2MB

    /* ===========================
       ➕ CREATE PRODUCT
       =========================== */
    if ($action === 'create') {
        $name  = trim($_POST['name'] ?? '');
        $price = val_price($_POST['price'] ?? '');

        if ($name === '' || $price === false || $price < 0) {
            flash('error', 'Invalid product name or price.');
            go();
        }

        $imageResult = handle_image_upload($_FILES['image'], $allowed_ext, $allowed_mime, $max_file_size);
        if (is_string($imageResult) && !file_exists("uploads/$imageResult")) {
            flash('error', $imageResult);
            go();
        }

        $imageName = $imageResult && !str_starts_with($imageResult, 'Invalid') ? $imageResult : null;

        $stmt = $mysqli->prepare("INSERT INTO products (name, price, image, is_active) VALUES (?, ?, ?, 1)");
        $stmt->bind_param("sds", $name, $price, $imageName);

        flash($stmt->execute() ? 'success' : 'error', $stmt->execute() ? 'Product added.' : 'Failed to add product.');
        go();
    }

    /* ===========================
       🔁 TOGGLE STATUS
       =========================== */
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) go();

        $stmt = $mysqli->prepare("SELECT is_active FROM products WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $newStatus = $row['is_active'] ? 0 : 1;
            $update = $mysqli->prepare("UPDATE products SET is_active=? WHERE id=?");
            $update->bind_param("ii", $newStatus, $id);
            $update->execute();
            flash('success', 'Product status updated.');
        }
        go();
    }

    /* ===========================
       ❌ DELETE PRODUCT
       =========================== */
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) go();

        $stmt = $mysqli->prepare("SELECT image FROM products WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();

        if (!empty($row['image']) && file_exists("uploads/" . $row['image'])) {
            @unlink("uploads/" . $row['image']);
        }

        $del = $mysqli->prepare("DELETE FROM products WHERE id=?");
        $del->bind_param("i", $id);
        flash($del->execute() ? 'success' : 'error', $del->execute() ? 'Product deleted.' : 'Failed to delete product.');
        go();
    }

    /* ===========================
       ✏️ EDIT PRODUCT
       =========================== */
    if ($action === 'edit') {
        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        $price = val_price($_POST['price'] ?? '');

        if (!$id || $name === '' || $price === false || $price < 0) {
            flash('error', 'Invalid input.');
            go();
        }

        // Fetch old image
        $stmt = $mysqli->prepare("SELECT image FROM products WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $oldImage = $res->fetch_assoc()['image'] ?? null;

        $imageResult = handle_image_upload($_FILES['image'], $allowed_ext, $allowed_mime, $max_file_size, $oldImage);
        if (is_string($imageResult) && !file_exists("uploads/$imageResult") && $imageResult !== null) {
            flash('error', $imageResult);
            go("edit_product.php?id=$id");
        }

        if ($imageResult && !str_starts_with($imageResult, 'Invalid')) {
            $update = $mysqli->prepare("UPDATE products SET name=?, price=?, image=? WHERE id=?");
            $update->bind_param("sdsi", $name, $price, $imageResult, $id);
        } else {
            $update = $mysqli->prepare("UPDATE products SET name=?, price=? WHERE id=?");
            $update->bind_param("sdi", $name, $price, $id);
        }

        flash($update->execute() ? 'success' : 'error', $update->execute() ? 'Product updated.' : 'Failed to update product.');
        go();
    }
}

// Default fallback
go();
