<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$categories = Category::allForUser((int) $user['id']);

$pageTitle = 'Categories';
$active = 'categories';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="section-head">
  <div><h2>Categories</h2><p>Group your tasks. Colours appear on the dashboard, task list and calendar.</p></div>
  <span class="spacer"></span>
  <button class="btn btn-primary" data-cat-new><?= icon('plus', 16) ?> New category</button>
</div>

<?php if (!$categories): ?>
  <div class="card empty">
    <div class="empty-icon"><?= icon('tag', 22) ?></div>
    <h3>No categories</h3><p>Create categories such as Work, Study or Personal.</p>
    <button class="btn btn-primary" data-cat-new><?= icon('plus', 16) ?> New category</button>
  </div>
<?php else: ?>
  <div class="cat-grid">
    <?php foreach ($categories as $c): $total = (int) $c['task_count']; $done = (int) $c['completed_count']; $pct = $total ? round($done / $total * 100) : 0; ?>
      <div class="card cat-card">
        <div class="cat-card-head">
          <span class="cat-swatch" style="background:<?= e($c['color']) ?>"><?= icon('tag', 16) ?></span>
          <div style="flex:1;min-width:0"><strong><?= e($c['name']) ?></strong><div class="muted small"><?= $total ?> task<?= $total === 1 ? '' : 's' ?> · <?= $done ?> done</div></div>
          <button class="icon-btn icon-btn-sm" data-cat-edit='<?= e(json_encode(['id' => (int) $c['id'], 'name' => $c['name'], 'color' => $c['color']])) ?>' aria-label="Edit category"><?= icon('edit', 15) ?></button>
          <button class="icon-btn icon-btn-sm" data-cat-delete="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>" aria-label="Delete category"><?= icon('trash', 15) ?></button>
        </div>
        <div class="progress"><span style="width:<?= $pct ?>%;background:<?= e($c['color']) ?>"></span></div>
        <div style="display:flex;justify-content:space-between" class="small">
          <span class="muted"><?= $pct ?>% complete</span>
          <a href="<?= e(url('tasks.php?status=all&category_id=' . (int) $c['id'])) ?>">View tasks →</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="modal" id="catModal" role="dialog" aria-modal="true" aria-labelledby="catModalTitle" hidden>
  <div class="modal-card modal-sm">
    <form id="catForm" novalidate>
      <div class="modal-head"><h2 id="catModalTitle">New category</h2>
        <button type="button" class="icon-btn" data-modal-close aria-label="Close"><?= icon('x') ?></button></div>
      <div class="modal-body">
        <input type="hidden" name="id">
        <label class="field"><span>Name</span><input class="input" name="name" maxlength="60" required></label>
        <label class="field"><span>Colour</span>
          <div style="display:flex;gap:8px;align-items:center">
            <input class="input" type="color" name="color" value="#6366F1">
            <span class="hint">Pick any colour</span>
          </div>
        </label>
        <div class="form-error" data-form-error hidden></div>
      </div>
      <div class="modal-foot"><span class="spacer"></span>
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<?php
$pageScripts = ['categories.js'];
require APP_ROOT . '/app/views/layout/footer.php';
