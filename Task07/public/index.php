<?php

declare(strict_types=1);

require dirname(__DIR__) . '/repository.php';

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$masters = [];
$works = [];
$selectedMasterId = null;
$errorMessage = null;

try {
    $pdo = openDatabase();
    $masters = fetchMasters($pdo);
    $selectedMasterId = selectedMasterId($_GET['master_id'] ?? '', $masters);
    $works = fetchWorks($pdo, $selectedMasterId);
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $errorMessage = $exception->getMessage();
} catch (PDOException $exception) {
    http_response_code(500);
    $errorMessage = 'Ошибка чтения базы данных.';
} catch (RuntimeException $exception) {
    http_response_code(500);
    $errorMessage = $exception->getMessage();
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Выполненные работы СТО</title>
    <style>
        body { margin: 0; background: #f4f6f4; color: #1f2d2b; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 960px; margin: 2rem auto; padding: 0 1rem; }
        form { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; margin-bottom: 1.25rem; }
        select, button { padding: .45rem .7rem; font: inherit; max-width: 100%; box-sizing: border-box; }
        button { border: 1px solid #1f6f78; border-radius: 4px; background: #1f6f78; color: #fff; cursor: pointer; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { padding: .6rem .75rem; border: 1px solid #cfdad8; text-align: left; }
        th { background: #e0eeee; }
        td.nowrap { white-space: nowrap; }
        td.price { text-align: right; white-space: nowrap; }
        .error { color: #a22222; }
    </style>
</head>
<body>
<main>
    <h1>Выполненные работы станции техобслуживания</h1>

    <form method="get" action="index.php">
        <label for="master_id">Мастер:</label>
        <select name="master_id" id="master_id">
            <option value=""<?= $selectedMasterId === null ? ' selected' : '' ?>>Все мастера</option>
            <?php foreach ($masters as $id => $name): ?>
                <option value="<?= $id ?>"<?= $selectedMasterId === $id ? ' selected' : '' ?>>
                    <?= $id ?> - <?= e($name) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Показать</button>
    </form>

    <?php if ($errorMessage !== null): ?>
        <p class="error" role="alert"><?= e($errorMessage) ?></p>
    <?php elseif ($works === []): ?>
        <p>Оказанных услуг нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">№ мастера</th>
                        <th scope="col">ФИО</th>
                        <th scope="col">Дата работы</th>
                        <th scope="col">Услуга</th>
                        <th scope="col">Стоимость, руб.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($works as $work): ?>
                        <tr>
                            <td><?= $work['master_id'] ?></td>
                            <td><?= e($work['master_name']) ?></td>
                            <td class="nowrap"><?= e($work['work_date']) ?></td>
                            <td><?= e($work['service_name']) ?></td>
                            <td class="price"><?= e($work['price']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
