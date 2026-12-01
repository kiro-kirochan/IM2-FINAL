<?php
function service_validate(array $in, bool $isNew): array
{
    $err = [];
    $code = strtoupper(trim($in['service_code'] ?? ''));
    if ($isNew) {
        if (!preg_match('/^[A-Z0-9\-]{2,20}$/', $code)) $err['service_code'] = 'Use 2–20 letters, numbers or dashes (e.g. SLM-RF).';
        elseif (q_val('SELECT 1 FROM services WHERE service_code = ?', [$code])) $err['service_code'] = 'That service code is already used.';
    }
    $name = trim($in['service_name'] ?? '');
    if ($name === '') $err['service_name'] = 'Service name is required.';
    if (!in_array($in['container_type'] ?? '', CONTAINER_TYPES, true)) $err['container_type'] = 'Choose a container type.';
    if (!in_array($in['service_type'] ?? '', SERVICE_TYPES, true)) $err['service_type'] = 'Choose a service type.';
    $price = $in['unit_price'] ?? '';
    if (!is_numeric($price) || (float)$price < 0) $err['unit_price'] = 'Enter a price of 0 or more.';
    return [[
        'service_code'   => $code,
        'service_name'   => $name,
        'container_type' => $in['container_type'] ?? '',
        'service_type'   => $in['service_type'] ?? '',
        'unit_price'     => is_numeric($price) ? (float)$price : 0,
    ], $err];
}

function render_service_fields(array $v, array $err, bool $isNew): void
{ ?>
  <div class="grid">
    <label>
      <span class="req">Service code</span>
      <input name="service_code" maxlength="20" value="<?= e($v['service_code'] ?? '') ?>" <?= $isNew ? 'required autofocus' : 'readonly' ?> <?= isset($err['service_code']) ? 'aria-invalid="true"' : '' ?> style="text-transform:uppercase">
      <?php if (!$isNew): ?><small class="muted">The code cannot change because past orders reference it.</small><?php endif; ?>
      <?php if (isset($err['service_code'])): ?><small class="field-error"><?= e($err['service_code']) ?></small><?php endif; ?>
    </label>
    <label>
      <span class="req">Unit price (₱)</span>
      <input type="number" step="0.01" min="0" name="unit_price" value="<?= e($v['unit_price'] ?? '') ?>" <?= isset($err['unit_price']) ? 'aria-invalid="true"' : '' ?> required>
      <?php if (isset($err['unit_price'])): ?><small class="field-error"><?= e($err['unit_price']) ?></small><?php endif; ?>
    </label>
  </div>

  <label>
    <span class="req">Service name</span>
    <input name="service_name" maxlength="100" value="<?= e($v['service_name'] ?? '') ?>" <?= isset($err['service_name']) ? 'aria-invalid="true"' : '' ?> required <?= $isNew ? '' : 'autofocus' ?>>
    <?php if (isset($err['service_name'])): ?><small class="field-error"><?= e($err['service_name']) ?></small><?php endif; ?>
  </label>

  <div class="grid">
    <label>
      <span class="req">Container type</span>
      <select name="container_type">
        <?php foreach (CONTAINER_TYPES as $t): ?>
          <option <?= ($v['container_type'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>
      <span class="req">Service type</span>
      <select name="service_type">
        <?php foreach (SERVICE_TYPES as $t): ?>
          <option <?= ($v['service_type'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
<?php }
