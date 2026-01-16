<?php
require 'config.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || !isset($data['items']) || !is_array($data['items'])) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'message' => 'Invalid data']);
  exit;
}

$items = $data['items'];
$subtotal = (float)($data['subtotal'] ?? 0);
$tax = (float)($data['tax'] ?? 0);
$total = (float)($data['total'] ?? 0);
$cash = (float)($data['cash'] ?? 0);
$change = (float)($data['change'] ?? 0);

// Basic validation
if ($subtotal < 0 || $tax < 0 || $total < 0) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'message' => 'Negative money values not allowed']);
  exit;
}

// Verify totals roughly line up (allow small rounding differences)
if (abs(($subtotal + $tax) - $total) > 0.5) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'message' => 'Total mismatch.']);
  exit;
}

if ($cash < $total) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'message' => 'Insufficient cash']);
  exit;
}

$ref = 'OR-' . strtoupper(substr(md5(uniqid('', true)), 0, 8));

$mysqli->begin_transaction();
try {
  $stmt = $mysqli->prepare("INSERT INTO orders(order_ref,subtotal,tax,total,paid_cash,change_due) VALUES(?,?,?,?,?,?)");
  $stmt->bind_param('sddddd', $ref, $subtotal, $tax, $total, $cash, $change);
  $stmt->execute();
  $oid = $stmt->insert_id;

  $stmtI = $mysqli->prepare("INSERT INTO order_items(order_id,product_id,name,option_type,size,qty,price,line_total) VALUES(?,?,?,?,?,?,?,?)");
  if (!$stmtI) throw new Exception("Prepare order_items failed");

  foreach ($items as $it) {
    $pid = (int)($it['id'] ?? 0);
    $name = substr(trim($it['name'] ?? ''), 0, 150);
    $opt = substr(trim($it['option'] ?? 'Hot'), 0, 50);
    $size = substr(trim($it['size'] ?? 'Short'), 0, 50);
    $qty = max(1, (int)($it['qty'] ?? 1));
    $price = (float)($it['price'] ?? 0);
    $line = (float)($it['line_total'] ?? ($price * $qty));
    $stmtI->bind_param('iissiddd', $oid, $pid, $name, $opt, $size, $qty, $price, $line);
    if (!$stmtI->execute()) throw new Exception("Insert order item failed");
  }

  $mysqli->commit();
  echo json_encode(['ok' => true, 'order_ref' => $ref]);
} catch (Exception $e) {
  $mysqli->rollback();
  http_response_code(500);
  // do not expose $e->getMessage() in production, but helpful during dev
  echo json_encode(['ok' => false, 'message' => 'DB Error']);
}
