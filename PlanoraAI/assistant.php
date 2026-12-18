<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$configured = GrokClient::isConfigured();
$model = (new GrokClient())->model();
$tab = in_array($_GET['tab'] ?? '', ['chat', 'planner', 'insights'], true) ? $_GET['tab'] : 'chat';
$openCount = count(Task::openForPlanning($uid, 200));

$pageTitle = 'AI Assistant';
$active = 'assistant';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="ai-hero">
  <h2>Grok AI Assistant</h2>
  <p>Planora sends your real tasks, deadlines, calendar and working hours to xAI Grok to build schedules, analyse priorities and answer your questions.</p>
  <div class="ai-status">
    <?php if ($configured): ?>
      <span class="live"></span> Connected · model <span class="mono"><?= e($model) ?></span> · <?= $openCount ?> open task<?= $openCount === 1 ? '' : 's' ?> in context
      · <button class="link-btn" data-ai-test>Test connection</button>
    <?php else: ?>
      <span class="off"></span> Not configured
    <?php endif; ?>
  </div>
</div>

<?php if (!$configured): ?>
  <div class="alert alert-warning">
    <strong>The Grok API key is missing.</strong> Copy <span class="mono">app/config/config.local.example.php</span> to
    <span class="mono">app/config/config.local.php</span> and paste your key from <a href="https://console.x.ai" target="_blank" rel="noopener">console.x.ai</a>.
    The AI features stay disabled until a key is configured. Planora never shows simulated answers.
  </div>
<?php endif; ?>

<div class="tabs" role="tablist">
  <button class="tab<?= $tab === 'chat' ? ' active' : '' ?>" data-tab="chat" role="tab"><?= icon('message', 16) ?> Chat</button>
  <button class="tab<?= $tab === 'planner' ? ' active' : '' ?>" data-tab="planner" role="tab"><?= icon('calendar', 16) ?> AI Planner</button>
  <button class="tab<?= $tab === 'insights' ? ' active' : '' ?>" data-tab="insights" role="tab"><?= icon('chart', 16) ?> Insights</button>
</div>

<!-- ============ CHAT ============ -->
<section data-panel="chat"<?= $tab === 'chat' ? '' : ' hidden' ?>>
  <div class="chat-layout">
    <div class="card conv-list">
      <div class="card-head" style="padding-bottom:10px"><h2>Conversations</h2><span class="spacer"></span>
        <button class="icon-btn icon-btn-sm" data-conv-new title="New conversation" aria-label="New conversation"><?= icon('plus', 16) ?></button>
      </div>
      <div class="conv-items" data-conv-items><div class="empty-sm">Loading…</div></div>
    </div>
    <div class="card chat">
      <div class="chat-messages" data-messages>
        <div class="chat-welcome" data-welcome>
          <div class="empty-icon"><?= icon('sparkles', 26) ?></div>
          <h3 style="font-size:18px">How can I help you plan?</h3>
          <p class="muted">Ask about your tasks, deadlines or schedule. I can see your open tasks and the next 7 days of your calendar.</p>
          <div class="suggestions">
            <button class="suggestion" data-suggest>What should I focus on today?</button>
            <button class="suggestion" data-suggest>Which deadlines are at risk this week?</button>
            <button class="suggestion" data-suggest>How can I fit all my tasks into this week?</button>
            <button class="suggestion" data-suggest>Break my biggest task into smaller steps.</button>
          </div>
        </div>
      </div>
      <form class="chat-input" data-chat-form>
        <textarea class="input" name="message" rows="1" maxlength="4000" placeholder="<?= $configured ? 'Message Planora AI… (Enter to send, Shift+Enter for a new line)' : 'Configure the Grok API key to chat' ?>" <?= $configured ? '' : 'disabled' ?> aria-label="Message"></textarea>
        <button class="btn btn-primary" style="height:42px" <?= $configured ? '' : 'disabled' ?> aria-label="Send"><?= icon('send', 16) ?></button>
      </form>
    </div>
  </div>
</section>

<!-- ============ PLANNER ============ -->
<section data-panel="planner"<?= $tab === 'planner' ? '' : ' hidden' ?>>
  <div class="planner-layout">
    <div class="dash-col">
      <form class="card card-pad" data-plan-form>
        <h2 style="font-size:15px;margin-bottom:4px">Generate a plan</h2>
        <p class="muted small">Grok schedules your open tasks around existing events, inside your working hours (<?= e(substr($user['work_start'], 0, 5)) ?>–<?= e(substr($user['work_end'], 0, 5)) ?>).</p>
        <div class="segmented" style="margin-bottom:14px;width:100%">
          <button type="button" class="active" data-plan-type="daily" style="flex:1">Daily schedule</button>
          <button type="button" data-plan-type="weekly" style="flex:1">Weekly plan</button>
        </div>
        <input type="hidden" name="type" value="daily">
        <label class="field"><span data-plan-date-label>Day</span>
          <input class="input" type="date" name="date" value="<?= e(today()) ?>" min="<?= e(today()) ?>" required>
        </label>
        <label class="field"><span>Extra instructions (optional)</span>
          <textarea class="input" name="notes" rows="3" maxlength="1000" placeholder="e.g. Gym at 18:00, keep mornings for deep work, finish the report first."></textarea>
        </label>
        <button class="btn btn-ai btn-block btn-lg" <?= $configured && $openCount ? '' : 'disabled' ?>><?= icon('sparkles', 16) ?> Generate with Grok</button>
        <?php if (!$openCount): ?><p class="hint mt-1" style="margin-bottom:0">You have no open tasks. <a href="#" data-task-new>Create a task</a> first.</p><?php endif; ?>
      </form>
      <section class="card">
        <div class="card-head" style="padding-bottom:6px"><h2>Saved plans</h2></div>
        <div class="card-body" style="padding:6px 8px 10px" data-plan-history><div class="empty-sm">Loading…</div></div>
      </section>
    </div>
    <section class="card" data-plan-view>
      <div class="empty">
        <div class="empty-icon"><?= icon('calendar', 22) ?></div>
        <h3>No plan selected</h3>
        <p>Generate a daily schedule or weekly plan, review it, then add it to your calendar with one click.</p>
      </div>
    </section>
  </div>
</section>

<!-- ============ INSIGHTS ============ -->
<section data-panel="insights"<?= $tab === 'insights' ? '' : ' hidden' ?>>
  <div class="insight-grid">
    <button class="insight-card" data-insight="priorities" <?= $configured ? '' : 'disabled' ?>>
      <span class="stat-icon tone-danger"><?= icon('flag', 16) ?></span>
      <strong>Analyse priorities</strong><small>Rank open tasks and fix wrong priorities.</small>
    </button>
    <button class="insight-card" data-insight="time" <?= $configured ? '' : 'disabled' ?>>
      <span class="stat-icon tone-info"><?= icon('clock', 16) ?></span>
      <strong>Time allocation</strong><small>How to split the next 7 days across tasks.</small>
    </button>
    <button class="insight-card" data-insight="conflicts" <?= $configured ? '' : 'disabled' ?>>
      <span class="stat-icon tone-warning"><?= icon('alert', 16) ?></span>
      <strong>Scheduling conflicts</strong><small>Overlaps, overloaded days and deadline risks.</small>
    </button>
    <button class="insight-card" data-insight="productivity" <?= $configured ? '' : 'disabled' ?>>
      <span class="stat-icon tone-success"><?= icon('zap', 16) ?></span>
      <strong>Productivity tips</strong><small>Score and improvements from your stats.</small>
    </button>
  </div>
  <section class="card card-pad insight-result" data-insight-result>
    <p class="muted" style="margin:0">Choose an analysis above. Results are generated live by Grok from your current data.</p>
  </section>
</section>
<?php
$pageScripts = ['assistant.js'];
require APP_ROOT . '/app/views/layout/footer.php';
