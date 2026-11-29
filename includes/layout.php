<?php
// Shared page frame: page_start() ... page content ... page_end()
require_once __DIR__ . '/helpers.php';

// Menu: label => [active-key, [ [href, label], ... ]]   (only the workflow features)
const MENU = [
    'Files' => ['files', [
        ['customers/', 'Customers'],
        ['customers/add.php', 'Register Customer'],
    ]],
    'Transactions' => ['orders', [
        ['orders/add.php', 'New Order'],
        ['orders/', 'Order List'],
    ]],
    'Archive' => ['archive', [
        ['archive/?t=orders', 'Archived Orders'],
        ['archive/?t=customers', 'Archived Customers'],
    ]],
];

function page_start(string $title, string $active = '', array $opts = []): void
{
    $cfg = config();
    $activeGroup = match ($active) {
        'customers' => 'files', 'orders' => 'orders', 'archive' => 'archive', default => '',
    };
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · ClearDrop</title>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
  <script defer src="<?= e(url('assets/js/app.js')) ?>"></script>
  <?php foreach (($opts['scripts'] ?? []) as $s): ?>
    <script defer src="<?= e(url($s)) ?>"></script>
  <?php endforeach; ?>
</head>
<body>
<div class="wrap">
  <div class="brandbar">
    <span class="company">ClearDrop Water Refilling Station · <?= e($cfg['station_addr']) ?></span>
    <a class="logo" href="<?= e(url('index.php')) ?>"><span class="logo-drop" aria-hidden="true"></span><span>ClearDrop<small>Refilling</small></span></a>
  </div>

  <div class="menubar">
    <ul>
      <li><a class="top <?= $active === 'operations' ? 'on' : '' ?>" href="<?= e(url('index.php')) ?>">Operations</a></li>
      <?php foreach (MENU as $label => [$key, $links]): ?>
        <li>
          <a class="top <?= $activeGroup === $key ? 'on' : '' ?>" href="<?= e(url($links[0][0])) ?>" aria-haspopup="true"><?= e($label) ?><span class="caret">▼</span></a>
          <div class="drop">
            <?php foreach ($links as [$href, $text]): ?><a href="<?= e(url($href)) ?>"><?= e($text) ?></a><?php endforeach; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <div class="who"><b>Welcome</b> Staff &nbsp;|&nbsp; <?= date('M j, Y') ?></div>
  </div>

  <header class="page-head">
    <div>
      <h1><?= e($title) ?></h1>
      <?php if (!empty($opts['sub'])): ?><p class="sub"><?= e($opts['sub']) ?></p><?php endif; ?>
    </div>
    <div class="head-actions"><?= $opts['actions'] ?? '' ?></div>
  </header>
  <div class="titlebar"></div>

  <main>
    <?php foreach (take_flashes() as [$type, $msg]): ?>
      <div class="flash flash-<?= e($type) ?>" role="status"><?= e($msg) ?></div>
    <?php endforeach; ?>
<?php
}

function page_end(): void
{
    echo "\n  </main>\n</div>\n</body>\n</html>\n";
}

// Header button helper
function head_link(string $path, string $label, string $class = 'btn'): string
{
    return '<a class="' . e($class) . '" href="' . e(url($path)) . '">' . e($label) . '</a>';
}
