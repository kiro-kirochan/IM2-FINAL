<?php
require_once __DIR__ . '/../includes/helpers.php';
require_post();

$orderNo = (int)post('order_no');
if (!$orderNo) {
    flash('error', 'Missing order number.');
} else {
    try {
        // 1:0..1 relationship on delivery(order_no): insert or re-dispatch failed delivery
        q("INSERT INTO delivery (order_no, delivery_status) VALUES (?, 'Dispatched')
           ON DUPLICATE KEY UPDATE delivery_status = 'Dispatched'", [$orderNo]);
        flash('ok', order_label($orderNo) . ' is now out for delivery.');
    } catch (PDOException $e) {
        flash('error', db_message($e));
    }
}
redirect('deliveries/');
