<?php if (!defined('SCRIPTLOG')) { exit(); } ?>
<?php if (!isset($checklistItems) || !is_array($checklistItems) || count($checklistItems) === 0) { return; } ?>
<div class="box box-primary">
  <div class="box-header with-border">
    <h3 class="box-title">First-run checklist</h3>
  </div>
  <div class="box-body">
    <ul class="list-unstyled">
      <?php foreach ($checklistItems as $item) : ?>
      <li>
        <strong><?= safe_html($item['label']); ?></strong>
        <div><?= safe_html($item['description']); ?></div>
        <div>
          <?php if (!empty($item['url'])) : ?>
          <a href="<?= safe_html($item['url']); ?>" class="btn btn-xs btn-primary">Open</a>
          <?php else : ?>
          <span class="text-muted">CLI command: db:backup</span>
          <?php endif; ?>
          <a href="index.php?load=dashboard&amp;dismiss=<?= safe_html($item['key']); ?>" class="btn btn-xs btn-default">Dismiss</a>
        </div>
        <div class="text-<?= $item['done'] ? 'success' : 'secondary'; ?>">
          <?= $item['done'] ? 'Done' : 'Not done yet'; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
