<?php
require_once __DIR__ . '/../includes/layout.php';

$v = ['rider_name' => '', 'vehicle' => '', 'rider_contact_number' => ''];
$err = [];

if (is_post()) {
    $v = [
        'rider_name'           => post('rider_name'),
        'vehicle'              => post('vehicle'),
        'rider_contact_number' => post('rider_contact_number'),
    ];
    $phoneErr = null;
    $cleanPhone = clean_phone($v['rider_contact_number'], $phoneErr);

    if ($v['rider_name'] === '') $err['rider_name'] = 'Rider name is required.';
    if ($v['vehicle'] === '')    $err['vehicle'] = 'Vehicle description is required.';
    if ($cleanPhone === null)    $err['rider_contact_number'] = $phoneErr ?: 'Contact number is required.';

    if (!$err) {
        try {
            q('INSERT INTO riders (rider_name, vehicle, rider_contact_number) VALUES (?, ?, ?)',
              [$v['rider_name'], $v['vehicle'], $cleanPhone]);
            flash('ok', $v['rider_name'] . ' added to Delivery Riders.');
            redirect('riders/');
        } catch (PDOException $e) {
            $err['rider_name'] = db_message($e);
        }
    }
}

page_start('Add Rider', 'riders', [
    'actions' => head_link('riders/', '← All riders', 'secondary outline btn-sm'),
]); ?>
<article class="card-narrow">
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <label>
      <span class="req">Rider full name</span>
      <input name="rider_name" maxlength="100" value="<?= e($v['rider_name']) ?>" <?= isset($err['rider_name']) ? 'aria-invalid="true"' : '' ?> autofocus>
      <?php if (isset($err['rider_name'])): ?><small class="field-error"><?= e($err['rider_name']) ?></small><?php endif; ?>
    </label>
    <label>
      <span class="req">Vehicle</span>
      <input name="vehicle" maxlength="50" list="vehicleTypes" placeholder="e.g. Tricycle (Sidecar)" value="<?= e($v['vehicle']) ?>" <?= isset($err['vehicle']) ? 'aria-invalid="true"' : '' ?>>
      <datalist id="vehicleTypes">
        <option value="Tricycle (Sidecar)">
        <option value="Kolong-Kolong 150cc">
        <option value="Motorcycle w/ Rack">
        <option value="Multicab Van">
        <option value="L300 Van">
      </datalist>
      <?php if (isset($err['vehicle'])): ?><small class="field-error"><?= e($err['vehicle']) ?></small><?php endif; ?>
    </label>
    <label>
      <span class="req">Contact number</span>
      <input name="rider_contact_number" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($v['rider_contact_number']) ?>" <?= isset($err['rider_contact_number']) ? 'aria-invalid="true"' : '' ?>>
      <?php if (isset($err['rider_contact_number'])): ?><small class="field-error"><?= e($err['rider_contact_number']) ?></small><?php endif; ?>
    </label>
    <div class="form-actions">
      <button type="submit">Save rider</button>
      <a role="button" class="secondary outline" href="<?= e(url('riders/')) ?>">Cancel</a>
    </div>
  </form>
</article>
<?php page_end();
