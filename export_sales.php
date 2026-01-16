<?php
require 'config.php';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=sales_records.csv');

$output = fopen('php://output', 'w');

// column headers
fputcsv($output, ['Order Ref', 'Subtotal', 'Tax', 'Total', 'Cash', 'Change', 'Date']);

// fetch data
$res = $mysqli->query("SELECT * FROM orders ORDER BY id DESC");
while ($row = $res->fetch_assoc()) {
    fputcsv($output, [
        $row['order_ref'],
        number_format($row['subtotal'],2),
        number_format($row['tax'],2),
        number_format($row['total'],2),
        number_format($row['paid_cash'],2),
        number_format($row['change_due'],2),
        date('Y-m-d H:i', strtotime($row['created_at']))
    ]);
}
fclose($output);
exit;
?>