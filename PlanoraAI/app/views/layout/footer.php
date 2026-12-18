<?php
/** App shell (bottom). Includes the global task modal used by every page. */
$__cats = Category::allForUser((int) Auth::id());
?>
    </main>
  </div>
</div>

<!-- Global task modal -->
<div class="modal" id="taskModal" role="dialog" aria-modal="true" aria-labelledby="taskModalTitle" hidden>
  <div class="modal-card">
    <form id="taskForm" novalidate>
      <div class="modal-head">
        <h2 id="taskModalTitle">New task</h2>
        <button type="button" class="icon-btn" data-modal-close aria-label="Close"><?= icon('x') ?></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id">
        <div class="field">
          <input class="input input-lg" name="title" placeholder="Task title" maxlength="160" required autocomplete="off">
        </div>
        <div class="field">
          <textarea class="input" name="description" rows="3" placeholder="Add a description…" maxlength="5000"></textarea>
        </div>
        <div class="grid-2">
          <label class="field"><span>Priority</span>
            <select class="input" name="priority">
              <?php foreach (Task::PRIORITIES as $p): ?><option value="<?= $p ?>"<?= $p === 'medium' ? ' selected' : '' ?>><?= priority_label($p) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="field"><span>Status</span>
            <select class="input" name="status">
              <?php foreach (Task::STATUSES as $s): ?><option value="<?= $s ?>"><?= status_label($s) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="field"><span>Category</span>
            <select class="input" name="category_id">
              <option value="">No category</option>
              <?php foreach ($__cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="field"><span>Estimate (minutes)</span>
            <input class="input" type="number" name="estimated_minutes" min="5" max="1440" step="5" placeholder="e.g. 60">
          </label>
          <label class="field"><span>Start date</span>
            <input class="input" type="datetime-local" name="start_date">
          </label>
          <label class="field"><span>Deadline</span>
            <input class="input" type="datetime-local" name="due_date">
          </label>
        </div>
        <div class="form-error" data-form-error hidden></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-danger-ghost" data-task-delete hidden><?= icon('trash', 16) ?> Delete</button>
        <a class="btn btn-ghost" data-task-schedule hidden href="#"><?= icon('calendar', 16) ?> Schedule</a>
        <span class="spacer"></span>
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary">Save task</button>
      </div>
    </form>
  </div>
</div>

<!-- Confirm dialog -->
<div class="modal" id="confirmModal" role="alertdialog" aria-modal="true" hidden>
  <div class="modal-card modal-sm">
    <div class="modal-body">
      <h2 data-confirm-title>Are you sure?</h2>
      <p class="muted" data-confirm-text></p>
    </div>
    <div class="modal-foot">
      <span class="spacer"></span>
      <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
      <button type="button" class="btn btn-danger" data-confirm-ok>Delete</button>
    </div>
  </div>
</div>

<div class="toasts" id="toasts" aria-live="polite"></div>

<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach (($pageScripts ?? []) as $s): ?>
<script src="<?= e(asset('js/' . $s)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
