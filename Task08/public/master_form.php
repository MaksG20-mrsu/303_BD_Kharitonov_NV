<?php

declare(strict_types=1);

require __DIR__ . '/../src/forms.php';
require __DIR__ . '/../src/database.php';

startSession();
$pdo = connectToDatabase();
$services = loadServices($pdo);

$form = [
    'last_name'      => '',
    'first_name'     => '',
    'middle_name'    => '',
    'hired_on'       => substr(currentDateTime($pdo), 0, 10),
    'salary_percent' => '30',
];
$chosenServices = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrfToken();
    foreach (array_keys($form) as $field) {
        $form[$field] = postedText($_POST, $field);
    }

    try {
        $rawServices = $_POST['service_ids'] ?? [];
        if (!is_array($rawServices) || $rawServices === []) {
            throw new InvalidArgumentException('Отметьте хотя бы одну услугу, которую выполняет мастер.');
        }
        foreach ($rawServices as $rawId) {
            $serviceId = parseId($rawId);
            if ($serviceId === null || !isset($services[$serviceId])) {
                throw new InvalidArgumentException('Выбирайте услуги только из списка.');
            }
            $chosenServices[$serviceId] = $serviceId;
        }

        if (!isValidText($form['last_name'], 80) || !isValidText($form['first_name'], 80)
            || ($form['middle_name'] !== '' && !isValidText($form['middle_name'], 80))) {
            throw new InvalidArgumentException('Укажите фамилию и имя (до 80 символов), отчество необязательно.');
        }
        if (!isValidDate($form['hired_on'])) {
            throw new InvalidArgumentException('Укажите корректную дату приёма на работу.');
        }
        $percent = str_replace(',', '.', $form['salary_percent']);
        if (!is_numeric($percent) || (float) $percent < 0 || (float) $percent > 100) {
            throw new InvalidArgumentException('Процент от выручки должен быть числом от 0 до 100.');
        }

        insertMaster($pdo, [
            ':last_name'      => $form['last_name'],
            ':first_name'     => $form['first_name'],
            ':middle_name'    => $form['middle_name'] === '' ? null : $form['middle_name'],
            ':hired_on'       => $form['hired_on'],
            ':salary_percent' => (float) $percent,
        ], array_values($chosenServices));
        redirectWithFlash('master_form.php', 'Мастер добавлен.');
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        $error = 'Не удалось сохранить мастера. Попробуйте ещё раз.';
    }
}

$title = 'Новый мастер';
$flash = pullFlash();
require __DIR__ . '/../templates/header.php';
?>
        <form method="post" action="master_form.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <div class="fields">
                <label for="last_name">Фамилия
                    <input id="last_name" name="last_name" maxlength="80" required value="<?= e($form['last_name']) ?>">
                </label>
                <label for="first_name">Имя
                    <input id="first_name" name="first_name" maxlength="80" required value="<?= e($form['first_name']) ?>">
                </label>
                <label for="middle_name">Отчество
                    <input id="middle_name" name="middle_name" maxlength="80" value="<?= e($form['middle_name']) ?>">
                </label>
                <label for="hired_on">Принят на работу
                    <input id="hired_on" name="hired_on" type="date" required value="<?= e($form['hired_on']) ?>">
                </label>
                <label for="salary_percent">Процент от выручки, %
                    <input id="salary_percent" name="salary_percent" type="number" min="0" max="100" step="any" required
                           value="<?= e(str_replace(',', '.', $form['salary_percent'])) ?>">
                </label>
            </div>
            <fieldset>
                <legend>Какие услуги выполняет мастер</legend>
                <?php foreach ($services as $id => $service): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="service_ids[]" value="<?= $id ?>"<?= isset($chosenServices[$id]) ? ' checked' : '' ?>>
                        <?= e($service['name']) ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <button type="submit">Сохранить мастера</button>
        </form>
<?php require __DIR__ . '/../templates/footer.php'; ?>
