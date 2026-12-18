<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

Auth::requireGuest();
$error = null;
$email = '';

if (is_post()) {
    Csrf::verifyForm();
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $result = Auth::attempt($email, $password);
        if ($result['ok']) {
            redirect('dashboard.php');
        }
        $error = $result['error'];
    }
}

$pageTitle = 'Sign in';
require APP_ROOT . '/app/views/layout/auth_top.php';
?>
      <h1>Welcome back</h1>
      <p class="lead">Sign in to continue planning with Planora AI.</p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <label class="field"><span>Email</span>
          <input class="input" type="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
        </label>
        <label class="field"><span>Password</span>
          <input class="input" type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="btn btn-primary btn-lg btn-block mt-1">Sign in</button>
      </form>
      <p class="auth-alt">New to Planora? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
<?php require APP_ROOT . '/app/views/layout/auth_bottom.php';
