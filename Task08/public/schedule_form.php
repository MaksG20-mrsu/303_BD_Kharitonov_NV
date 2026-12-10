<?php

declare(strict_types=1);

require __DIR__ . '/../src/forms.php';
require __DIR__ . '/../src/database.php';

startSession();
$pdo = connectToDatabase();
$today = substr(currentDateTime($pdo), 0, 10);
$masters = loadActiveMasters($pdo, $today);

$selectedMasterId = null;
$shiftDate = $today;
$startTime = '09:00';
$endTime = '18:00';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrfToken();
    $selectedMasterId = parseId($_POST['master_id'] ?? null);
    $shiftDate = postedText($_POST, 'shift_date');
    $startTime = postedText($_POST, 'start_time');
    $endTime = postedText($_POST, 'end_time');

    try {
        if ($selectedMasterId === null || !isset($masters[$selectedMasterId])) {
            throw new InvalidArgumentException('Выберите мастера из списка.');
        }
        $master = $masters[$selectedMasterId];
        if (!isValidDate($shiftDate) || $shiftDate < $master['hired_on']
            || ($master['fired_on'] !== null && $shiftDate > $master['fired_on'])) {
            throw new InvalidArgumentException('Дата смены должна попадать в период работы мастера.');
        }
        if (!isValidTime($startTime) || !isValidTime($endTime) || $startTime >= $endTime) {
            throw new InvalidArgumentException('Начало смены должно быть раньше её окончания.');
        }

        insertShift($pdo, $selectedMasterId, $shiftDate, $startTime, $endTime);
        redirectWithFlash('schedule_form.php', 'Смена добавлена в график.');
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        $error = 'Не удалось сохранить смену. Попробуйте ещё раз.';
    }
}

$title = 'График работы мастеров';
$flash = pullFlash();
require __DIR__ . '/../templates/header.php';
?>
        <form method="post" action="schedule_form.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <div class="fields">
                <label for="master_id">Мастер
                    <select id="master_id" name="master_id" required>
                        <option value="">Выберите мастера</option>
                        <?php foreach ($masters as $id => $master): ?>
                            <option value="<?= $id ?>"<?= $id === $selectedMasterId ? ' selected' : '' ?>><?= e(buildFullName($master)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label for="shift_date">Дата смены
                    <input type="date" id="shift_date" name="shift_date" required value="<?= e($shiftDate) ?>">
                </label>
                <label for="start_time">Начало
                    <input type="time" id="start_time" name="start_time" required value="<?= e($startTime) ?>">
                </label>
                <label for="end_time">Окончание
                    <input type="time" id="end_time" name="end_time" required value="<?= e($endTime) ?>">
                </label>
            </div>
            <button type="submit">Сохранить смену</button>
        </form>
<?php require __DIR__ . '/../templates/footer.php'; ?>
