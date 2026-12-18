<?php /** Guest layout (login/register). Expects $pageTitle. */ ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · Planora AI</title>
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="auth">
  <section class="auth-panel">
    <div class="auth-form">
      <a class="brand" href="<?= e(url('')) ?>" style="padding-left:0">
        <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="30" height="30"><span>Planora <b>AI</b></span>
      </a>
<?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> mt-2"><?= e($f['message']) ?></div>
<?php endforeach; ?>
