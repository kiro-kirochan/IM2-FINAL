<?php
require_once __DIR__ . '/../includes/helpers.php';
require_post();

$entity = post('entity');
$id     = post('id');
$return = post('return', 'index.php');

try {
    switch ($entity) {
        case 'customers':
            q('DELETE FROM customers WHERE customer_id = ?', [(int)$id]);
            flash('ok', 'Customer removed.');
            break;
        case 'register_customer':
            $cid = (int)$id;
            q('UPDATE customers SET is_registered = 1 WHERE customer_id = ?', [$cid]);
            flash('ok', 'Customer added to the Registered Directory.');
            break;
        case 'archive_customer':
            $cid = (int)$id;
            if (is_walkin_customer($cid)) {
                flash('error', 'The built-in Walk-in Customer cannot be moved to archive.');
            } else {
                q('UPDATE customers SET is_registered = 0 WHERE customer_id = ?', [$cid]);
                flash('ok', 'Customer moved to One-time / Archive.');
            }
            break;
        case 'services':
            q('DELETE FROM services WHERE service_code = ?', [$id]);
            flash('ok', 'Service removed.');
            break;
        case 'zones':
            q('DELETE FROM delivery_zones WHERE zone_id = ?', [(int)$id]);
            flash('ok', 'Barangay removed.');
            break;
        case 'riders':
            q('DELETE FROM riders WHERE rider_id = ?', [(int)$id]);
            flash('ok', 'Rider removed.');
            break;
        case 'cancel_order':
            $orderNo = (int)$id;
            $cur = q_val('SELECT order_status FROM orders WHERE order_no = ?', [$orderNo]);
            if (!in_array($cur, ['Received', 'Preparing', 'Ready for Pickup', 'To be Delivered', 'Delivery Unsuccessful'], true)) {
                flash('error', order_label($orderNo) . ' cannot be cancelled in its current status.');
            } else {
                q("UPDATE orders SET order_status = 'Cancelled' WHERE order_no = ?", [$orderNo]);
                flash('ok', order_label($orderNo) . ' has been cancelled.');
            }
            break;
        default:
            flash('error', 'Unknown action.');
    }
} catch (PDOException $e) {
    flash('error', db_message($e));
}

redirect($return);
