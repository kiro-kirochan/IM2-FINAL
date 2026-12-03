<?php
require_once __DIR__ . '/../includes/helpers.php';
require_post();

$orderNo = (int)post('order_no');
$riderId = (int)post('rider_id');

if (!$orderNo) {
    flash('error', 'Missing order number.');
} elseif (!$riderId || !q_val('SELECT 1 FROM riders WHERE rider_id = ?', [$riderId])) {
    flash('error', 'Choose a valid rider before dispatching.');
} else {
    try {
        // 1:0..1 on delivery(order_no), mandatory 1 on riders(rider_id)
        q("INSERT INTO delivery (rider_id, order_no, delivery_status) VALUES (?, ?, 'Dispatched')
           ON DUPLICATE KEY UPDATE rider_id = VALUES(rider_id), delivery_status = 'Dispatched'",
          [$riderId, $orderNo]);
        $riderName = (string)q_val('SELECT rider_name FROM riders WHERE rider_id = ?', [$riderId]);
        flash('ok', order_label($orderNo) . ' dispatched with ' . $riderName . '.');
    } catch (PDOException $e) {
        flash('error', db_message($e));
    }
}
redirect('deliveries/');
