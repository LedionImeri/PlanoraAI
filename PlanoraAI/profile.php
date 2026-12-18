<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$errors = [];
$section = '';

if (is_post()) {
    Csrf::verifyForm();
    $section = (string) ($_POST['section'] ?? '');

    if ($section === 'profile') {
        $in = [
            'name' => trim((string) ($_POST['name'] ?? '')), 'email' => trim((string) ($_POST['email'] ?? '')),
            'timezone' => (string) ($_POST['timezone'] ?? ''), 'work_start' => (string) ($_POST['work_start'] ?? ''),
            'work_end' => (string) ($_POST['work_end'] ?? ''), 'theme' => (string) ($_POST['theme'] ?? 'system'),
            'bio' => trim((string) ($_POST['bio'] ?? '')),
        ];
        $v = new Validator($in);
        $v->required('name')->min('name', 2)->max('name', 100)->required('email')->email('email')->max('email', 190)
          ->custom(in_array($in['timezone'], timezone_identifiers_list(), true), 'timezone', 'Choose a valid timezone.')
          ->required('work_start', 'Work start')->time('work_start')->required('work_end', 'Work end')->time('work_end')
          ->custom($in['work_start'] < $in['work_end'], 'work_end', 'Work end must be after work start.')
          ->in('theme', ['light', 'dark', 'system'])->max('bio', 255);
        if (!$v->fails() && User::emailExists($in['email'], $uid)) {
            $v->custom(false, 'email', 'This email is used by another account.');
        }
        $errors = $v->errors();
        if (!$errors) {
            User::updateProfile($uid, $in);
            flash('success', 'Profile saved.');
            redirect('profile.php');
        }
    } elseif ($section === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $v = new Validator(['current_password' => $current, 'new_password' => $new]);
        $v->required('current_password', 'Current password')->required('new_password', 'New password')
          ->min('new_password', 8, 'New password')->max('new_password', 72, 'New password')
          ->custom((bool) preg_match('/[A-Za-z]/', $new) && (bool) preg_match('/\d/', $new), 'new_password', 'Password must contain letters and numbers.')
          ->custom($new === (string) ($_POST['confirm_password'] ?? ''), 'confirm_password', 'Passwords do not match.');
        if (!$v->fails() && !User::verifyPassword($uid, $current)) {
            $v->custom(false, 'current_password', 'Your current password is incorrect.');
        }
        $errors = $v->errors();
        if (!$errors) {
            User::updatePassword($uid, $new);
            Session::regenerate();
            flash('success', 'Password changed.');
            redirect('profile.php');
        }
    } elseif ($section === 'delete') {
        if (!User::verifyPassword($uid, (string) ($_POST['confirm_delete_password'] ?? ''))) {
            $errors['confirm_delete_password'] = 'Password is incorrect.';
        } else {
            User::delete($uid);
            Auth::logout();
            Session::start();
            flash('success', 'Your account and all its data were deleted.');
            redirect('login.php');
        }
    }
}

$user = Auth::user();
$stats = StatsService::overview($uid);
$usage = AiService::usage($uid);
$val = static fn(string $k) => e($section === 'profile' && isset($_POST[$k]) ? $_POST[$k] : ($user[$k] ?? ''));
$err = static fn(string $k) => isset($errors[$k]) ? '<small class="field-error">' . e($errors[$k]) . '</small>' : '';
$inv = static fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$pageTitle = 'Profile & settings';
$active = 'profile';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="settings-grid">
  <div class="dash-col">
    <section class="card card-pad profile-card">
      <div class="avatar avatar-lg"><?= e(initials($user['name'])) ?></div>
      <h2><?= e($user['name']) ?></h2>
      <p class="muted"><?= e($user['email']) ?></p>
      <?php if ($user['bio']): ?><p class="small"><?= e($user['bio']) ?></p><?php endif; ?>
      <div style="text-align:left" class="mt-2">
        <div class="kv"><span>Member since</span><strong><?= e(date('j M Y', strtotime($user['created_at']))) ?></strong></div>
        <div class="kv"><span>Last sign-in</span><strong><?= e($user['last_login_at'] ? fmt_datetime($user['last_login_at']) : '—') ?></strong></div>
        <div class="kv"><span>Tasks</span><strong><?= $stats['total'] ?> (<?= $stats['completion_rate'] ?>% done)</strong></div>
        <div class="kv"><span>AI requests</span><strong><?= (int) ($usage['requests'] ?? 0) ?></strong></div>
        <div class="kv"><span>AI tokens used</span><strong><?= number_format((int) ($usage['tokens'] ?? 0)) ?></strong></div>
        <div class="kv"><span>Avg. AI response</span><strong><?= $usage['avg_ms'] ? round($usage['avg_ms'] / 1000, 1) . ' s' : '—' ?></strong></div>
      </div>
    </section>
  </div>

  <div class="dash-col">
    <form class="card" method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="section" value="profile">
      <div class="card-head"><h2>Profile</h2></div>
      <div class="card-body">
        <div class="grid-2">
          <label class="field"><span>Full name</span><input class="input<?= $inv('name') ?>" name="name" value="<?= $val('name') ?>" maxlength="100" required><?= $err('name') ?></label>
          <label class="field"><span>Email</span><input class="input<?= $inv('email') ?>" type="email" name="email" value="<?= $val('email') ?>" maxlength="190" required><?= $err('email') ?></label>
        </div>
        <label class="field"><span>Short bio</span><input class="input<?= $inv('bio') ?>" name="bio" value="<?= $val('bio') ?>" maxlength="255" placeholder="e.g. 3rd-year Software Engineering student"><?= $err('bio') ?></label>
        <div class="grid-3">
          <label class="field"><span>Working day starts</span><input class="input<?= $inv('work_start') ?>" type="time" name="work_start" value="<?= e(substr((string) $val('work_start'), 0, 5)) ?>" required><?= $err('work_start') ?></label>
          <label class="field"><span>Working day ends</span><input class="input<?= $inv('work_end') ?>" type="time" name="work_end" value="<?= e(substr((string) $val('work_end'), 0, 5)) ?>" required><?= $err('work_end') ?></label>
          <label class="field"><span>Theme</span>
            <select class="input" name="theme">
              <?php foreach (['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'] as $k => $l): ?><option value="<?= $k ?>"<?= $user['theme'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
            </select>
          </label>
        </div>
        <label class="field"><span>Timezone</span>
          <select class="input<?= $inv('timezone') ?>" name="timezone">
            <?php foreach (timezone_identifiers_list() as $tz): ?><option value="<?= e($tz) ?>"<?= $user['timezone'] === $tz ? ' selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?>
          </select><?= $err('timezone') ?>
        </label>
        <p class="hint">Grok only schedules work inside your working hours.</p>
        <button class="btn btn-primary">Save profile</button>
      </div>
    </form>

    <form class="card" method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="section" value="password">
      <div class="card-head"><h2>Change password</h2></div>
      <div class="card-body">
        <label class="field"><span>Current password</span><input class="input<?= $inv('current_password') ?>" type="password" name="current_password" autocomplete="current-password"><?= $err('current_password') ?></label>
        <div class="grid-2">
          <label class="field"><span>New password</span><input class="input<?= $inv('new_password') ?>" type="password" name="new_password" autocomplete="new-password"><?= $err('new_password') ?></label>
          <label class="field"><span>Confirm new password</span><input class="input<?= $inv('confirm_password') ?>" type="password" name="confirm_password" autocomplete="new-password"><?= $err('confirm_password') ?></label>
        </div>
        <button class="btn btn-secondary">Update password</button>
      </div>
    </form>

    <form class="card danger-zone" method="post" novalidate data-delete-account>
      <?= csrf_field() ?><input type="hidden" name="section" value="delete">
      <div class="card-head"><h2 style="color:var(--danger)">Delete account</h2></div>
      <div class="card-body">
        <p class="muted">Permanently deletes your account, tasks, events, plans and AI conversations. This cannot be undone.</p>
        <label class="field" style="max-width:320px"><span>Confirm with your password</span><input class="input<?= $inv('confirm_delete_password') ?>" type="password" name="confirm_delete_password" autocomplete="current-password"><?= $err('confirm_delete_password') ?></label>
        <button class="btn btn-danger">Delete my account</button>
      </div>
    </form>
  </div>
</div>
<?php
$pageScripts = ['profile.js'];
require APP_ROOT . '/app/views/layout/footer.php';
