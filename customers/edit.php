<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/customer_form.php';

$id = (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
$c = q_one('SELECT * FROM customers WHERE customer_id = ?', [$id]);
if (!$c) { flash('error', 'Customer not found.'); redirect('customers/'); }
if (is_walkin_customer($id)) { flash('error', 'The built-in Walk-in Customer cannot be edited.'); redirect('customers/'); }

$v = $c;
$err = [];
if (is_post()) {
    $v = customer_input();
    $v['is_registered'] = isset($_POST['is_registered']) ? 1 : 0;
    [$clean, $err] = customer_validate($v);
    if (!$err) {
        try {
            q('UPDATE customers SET full_name = :full_name, contact_number = :contact_number, street = :street, zone_id = :zone_id, is_registered = :is_registered WHERE customer_id = :id',
              $clean + ['is_registered' => $v['is_registered'], 'id' => $id]);
            flash('ok', 'Customer updated.');
            redirect('customers/view.php?customer_id=' . $id);
        } catch (PDOException $e) { flash('error', db_message($e)); }
    }
}

page_start('Edit Customer', 'customers', [
    'sub' => $c['full_name'],
    'actions' => head_link('customers/', '← All customers', 'secondary outline btn-sm'),
]); ?>
<article class="card-medium">
  <form method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= $id ?>">
    <?php render_customer_fields($v, $err, zones()); ?>
    <label class="register-switch-card">
      <input type="checkbox" role="switch" name="is_registered" value="1" <?= !empty($v['is_registered']) ? 'checked' : '' ?>>
      <span>
        <strong>Listed in Registered Customer Directory</strong>
        <small class="muted">Turn off to move this record to One-time / Archive.</small>
      </span>
    </label>
    <div class="callout">
      Changing the barangay only affects <b>new</b> delivery orders — past orders retain <code>delivery_fee_charged</code>.
    </div>
    <div class="form-actions">
      <button type="submit">Save changes</button>
      <a role="button" class="secondary outline" href="<?= e(url('customers/')) ?>">Cancel</a>
    </div>
  </form>
</article>
<?php page_end();
