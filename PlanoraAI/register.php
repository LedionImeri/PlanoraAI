<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

Auth::requireGuest();
$errors = [];
$in = ['name' => '', 'email' => '', 'timezone' => config('app.timezone')];

if (is_post()) {
    Csrf::verifyForm();
    $in = [
        'name'     => trim((string) ($_POST['name'] ?? '')),
        'email'    => trim((string) ($_POST['email'] ?? '')),
        'timezone' => (string) ($_POST['timezone'] ?? config('app.timezone')),
        'password' => (string) ($_POST['password'] ?? ''),
        'password_confirm' => (string) ($_POST['password_confirm'] ?? ''),
    ];
    $v = new Validator($in);
    $v->required('name')->min('name', 2)->max('name', 100)
      ->required('email')->email('email')->max('email', 190)
      ->required('password')->min('password', 8)->max('password', 72)
      ->custom((bool) preg_match('/[A-Za-z]/', $in['password']) && (bool) preg_match('/\d/', $in['password']), 'password', 'Password must contain letters and numbers.')
      ->custom($in['password'] === $in['password_confirm'], 'password_confirm', 'Passwords do not match.')
      ->custom(in_array($in['timezone'], timezone_identifiers_list(), true), 'timezone', 'Choose a valid timezone.');
    if (!$v->fails() && User::emailExists($in['email'])) {
        $v->custom(false, 'email', 'An account with this email already exists.');
    }
    $errors = $v->errors();

    if (!$errors) {
        $id = User::create($in['name'], $in['email'], $in['password'], $in['timezone']);
        Auth::login($id);
        flash('success', 'Welcome to Planora AI, ' . $in['name'] . '! Create your first task to get started.');
        redirect('dashboard.php');
    }
}

$pageTitle = 'Create account';
require APP_ROOT . '/app/views/layout/auth_top.php';
?>
      <h1>Create your account</h1>
      <p class="lead">Start organising your tasks and schedule with AI.</p>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <label class="field"><span>Full name</span>
          <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" name="name" value="<?= e($in['name']) ?>" autocomplete="name" maxlength="100" required autofocus>
          <?php if (isset($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
        </label>
        <label class="field"><span>Email</span>
          <input class="input<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" name="email" value="<?= e($in['email']) ?>" autocomplete="email" maxlength="190" required>
          <?php if (isset($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?>
        </label>
        <label class="field"><span>Password</span>
          <input class="input<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required data-pw-meter>
          <div class="pw-meter"><span></span></div>
          <?php if (isset($errors['password'])): ?><small class="field-error"><?= e($errors['password']) ?></small><?php else: ?><small class="hint">At least 8 characters, with letters and numbers.</small><?php endif; ?>
        </label>
        <label class="field"><span>Confirm password</span>
          <input class="input<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>" type="password" name="password_confirm" autocomplete="new-password" required>
          <?php if (isset($errors['password_confirm'])): ?><small class="field-error"><?= e($errors['password_confirm']) ?></small><?php endif; ?>
        </label>
        <input type="hidden" name="timezone" value="<?= e($in['timezone']) ?>" data-tz>
        <button class="btn btn-primary btn-lg btn-block mt-1">Create account</button>
      </form>
      <p class="auth-alt">Already have an account? <a href="<?= e(url('login.php')) ?>">Sign in</a></p>
<?php require APP_ROOT . '/app/views/layout/auth_bottom.php';
