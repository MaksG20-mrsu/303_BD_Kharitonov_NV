<?php header('Content-Type: text/html; charset=UTF-8'); ?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Станция техобслуживания</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="site-header">
        <nav aria-label="Разделы сайта">
            <a href="index.php">Главная</a>
            <a href="master_form.php">Новый мастер</a>
            <a href="schedule_form.php">График работы</a>
            <a href="appointment_form.php">Запись на обслуживание</a>
        </nav>
    </header>
    <main>
        <h1><?= e($title) ?></h1>
        <?php if (($flash ?? '') !== ''): ?>
            <p class="notice" role="status"><?= e($flash) ?></p>
        <?php endif; ?>
        <?php if (($error ?? '') !== ''): ?>
            <p class="error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
