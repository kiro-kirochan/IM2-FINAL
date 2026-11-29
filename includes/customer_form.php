<?php
// Fields + validation shared by customers/add.php and customers/edit.php

function customer_input(): array
{
    return ['full_name' => post('full_name'), 'contact_number' => post('contact_number'),
            'street' => post('street'), 'zone_id' => post('zone_id')];
}

// returns [cleanValues, errors]
function customer_validate(array $in): array
{
    $err = [];
    if ($in['full_name'] === '') $err['full_name'] = 'Name is required.';
    $phoneErr = null;
    $phone = clean_phone($in['contact_number'], $phoneErr);
    if ($phoneErr) $err['contact_number'] = $phoneErr;
    $zone = $in['zone_id'] !== '' ? (int)$in['zone_id'] : null;
    if ($zone !== null && !q_val('SELECT 1 FROM delivery_zones WHERE zone_id = ?', [$zone])) $err['zone_id'] = 'Unknown barangay.';
    return [[
        'full_name' => $in['full_name'], 'contact_number' => $phone,
        'street' => $in['street'] !== '' ? $in['street'] : null, 'zone_id' => $zone,
    ], $err];
}

function render_customer_fields(array $v, array $err, array $zones): void
{ ?>
  <div class="frow"><label class="b req" for="full_name">Customer name</label>
    <input name="full_name" id="full_name" maxlength="100" value="<?= e($v['full_name'] ?? '') ?>" required autofocus>
    <span><?php if (isset($err['full_name'])): ?><span class="err"><?= e($err['full_name']) ?></span><?php endif; ?></span></div>
  <div class="frow"><label for="contact_number">Contact number</label>
    <input name="contact_number" id="contact_number" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($v['contact_number'] ?? '') ?>">
    <span><?php if (isset($err['contact_number'])): ?><span class="err"><?= e($err['contact_number']) ?></span><?php else: ?><span class="hint">Needed for delivery</span><?php endif; ?></span></div>
  <div class="frow"><label for="street">House no. / Street / Purok</label>
    <input name="street" id="street" maxlength="100" placeholder="Purok 3, Rizal St." value="<?= e($v['street'] ?? '') ?>"><span class="hint">Needed for delivery</span></div>
  <div class="frow"><label for="zone_id">Barangay</label>
    <select name="zone_id" id="zone_id">
      <option value="">— none (walk-in only) —</option>
      <?php foreach ($zones as $z): ?>
        <option value="<?= (int)$z['zone_id'] ?>" <?= (string)($v['zone_id'] ?? '') === (string)$z['zone_id'] ? 'selected' : '' ?>><?= e($z['barangay']) ?> (+<?= peso($z['delivery_fee']) ?>)</option>
      <?php endforeach; ?>
    </select>
    <span><?php if (isset($err['zone_id'])): ?><span class="err"><?= e($err['zone_id']) ?></span><?php else: ?><span class="hint">Sets the delivery fee</span><?php endif; ?></span></div>
<?php }
