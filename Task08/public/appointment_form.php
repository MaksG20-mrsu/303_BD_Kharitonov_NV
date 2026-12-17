<?php

declare(strict_types=1);

require __DIR__ . '/../src/forms.php';
require __DIR__ . '/../src/database.php';
require __DIR__ . '/../src/booking.php';

startSession();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) {
    checkCsrfToken();
}

$pdo = connectToDatabase();
$today = substr(currentDateTime($pdo), 0, 10);

// Steps of the choice: service -> master -> date -> start time.
// Every step is read from the request and checked against the data of the previous steps.
$request = $isPost ? $_POST : $_GET;
$serviceId = parseId($request['service_id'] ?? null);
$masterId = parseId($request['master_id'] ?? null);
$date = postedText($request, 'work_date');
$startTime = postedText($_POST, 'start_time');

$client = [];
foreach (['client_name', 'phone', 'plate', 'make', 'model'] as $field) {
    $client[$field] = postedText($_POST, $field);
}

$services = loadServices($pdo);
$service = $serviceId === null ? null : ($services[$serviceId] ?? null);
$masters = $service === null ? [] : loadActiveMasters($pdo, $today, $serviceId);
$master = $masterId === null ? null : ($masters[$masterId] ?? null);
$shifts = $master === null ? [] : loadBookableShifts($pdo, $masterId, $today);
$shift = $shifts[$date] ?? null;

if ($isPost) {
    try {
        if ($service === null || $master === null || $shift === null || !isValidTime($startTime)) {
            throw new InvalidArgumentException('Выберите услугу, мастера, дату и время из списков.');
        }
        if (!isValidText($client['client_name'], 80) || !isValidText($client['plate'], 20)
            || !isValidText($client['make'], 40) || !isValidText($client['model'], 40)) {
            throw new InvalidArgumentException('Заполните ФИО клиента, госномер, марку и модель автомобиля.');
        }
        $digits = preg_replace('/\D/', '', $client['phone']);
        if (preg_match('/\A\+?[0-9() -]{7,25}\z/', $client['phone']) !== 1 || strlen($digits) < 7 || strlen($digits) > 15) {
            throw new InvalidArgumentException('Телефон должен содержать от 7 до 15 цифр.');
        }

        createBooking($pdo, $serviceId, $masterId, $date, $startTime, $client);

        $query = http_build_query(['service_id' => $serviceId, 'master_id' => $masterId, 'work_date' => $date]);
        redirectWithFlash('appointment_form.php?' . $query, "Запись на $date в $startTime сохранена.");
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        $error = 'Не удалось сохранить запись. Попробуйте ещё раз.';
    }

    // The data may have changed while the error was produced, so the shift is read again.
    $shifts = $master === null ? [] : loadBookableShifts($pdo, $masterId, $today);
    $shift = $shifts[$date] ?? null;
}

$slots = $shift === null ? [] : findFreeSlots($pdo, $date, $shift, (int) $service['duration_minutes']);

$title = 'Запись на обслуживание';
$flash = pullFlash();
require __DIR__ . '/../templates/header.php';
?>
        <form method="get" action="appointment_form.php">
            <div class="fields">
                <label for="service_id">Услуга
                    <select id="service_id" name="service_id" onchange="this.form.submit()">
                        <option value="">Выберите услугу</option>
                        <?php foreach ($services as $id => $item): ?>
                            <option value="<?= $id ?>"<?= $id === $serviceId ? ' selected' : '' ?>>
                                <?= e($item['name']) ?> (<?= (int) $item['duration_minutes'] ?> мин.)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label for="master_id">Мастер
                    <select id="master_id" name="master_id" onchange="this.form.submit()"<?= $masters === [] ? ' disabled' : '' ?>>
                        <option value="">Выберите мастера</option>
                        <?php foreach ($masters as $id => $item): ?>
                            <option value="<?= $id ?>"<?= $id === $masterId ? ' selected' : '' ?>><?= e(buildFullName($item)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label for="work_date">Дата
                    <select id="work_date" name="work_date" onchange="this.form.submit()"<?= $shifts === [] ? ' disabled' : '' ?>>
                        <option value="">Выберите дату</option>
                        <?php foreach (array_keys($shifts) as $shiftDate): ?>
                            <option value="<?= e($shiftDate) ?>"<?= $shiftDate === $date ? ' selected' : '' ?>><?= e($shiftDate) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <noscript><button type="submit">Показать свободное время</button></noscript>
        </form>

        <?php if ($service !== null && $masters === []): ?>
            <p>Эту услугу сейчас не выполняет ни один мастер.</p>
        <?php elseif ($master !== null && $shifts === []): ?>
            <p>У мастера нет будущих смен. <a href="schedule_form.php">Добавить смену</a></p>
        <?php elseif ($shift !== null && $slots === []): ?>
            <p>На выбранную дату свободного времени нет.</p>
        <?php endif; ?>

        <?php if ($slots !== []): ?>
            <form method="post" action="appointment_form.php">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="service_id" value="<?= $serviceId ?>">
                <input type="hidden" name="master_id" value="<?= $masterId ?>">
                <input type="hidden" name="work_date" value="<?= e($date) ?>">
                <div class="fields">
                    <label for="start_time">Свободное время
                        <select id="start_time" name="start_time" required>
                            <option value="">Выберите время</option>
                            <?php foreach ($slots as $slotStart => $slotEnd): ?>
                                <option value="<?= e($slotStart) ?>"<?= $slotStart === $startTime ? ' selected' : '' ?>>
                                    <?= e($slotStart . ' – ' . $slotEnd) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <fieldset>
                    <legend>Клиент и автомобиль</legend>
                    <div class="fields">
                        <label for="client_name">ФИО клиента
                            <input id="client_name" name="client_name" maxlength="80" required value="<?= e($client['client_name']) ?>">
                        </label>
                        <label for="phone">Телефон
                            <input id="phone" name="phone" type="tel" maxlength="26" required value="<?= e($client['phone']) ?>">
                        </label>
                        <label for="plate">Госномер
                            <input id="plate" name="plate" maxlength="20" required value="<?= e($client['plate']) ?>">
                        </label>
                        <label for="make">Марка
                            <input id="make" name="make" maxlength="40" required value="<?= e($client['make']) ?>">
                        </label>
                        <label for="model">Модель
                            <input id="model" name="model" maxlength="40" required value="<?= e($client['model']) ?>">
                        </label>
                    </div>
                </fieldset>
                <button type="submit">Записаться</button>
            </form>
        <?php endif; ?>
<?php require __DIR__ . '/../templates/footer.php'; ?>
