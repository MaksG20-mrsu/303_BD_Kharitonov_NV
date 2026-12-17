<?php

declare(strict_types=1);

const SLOT_STEP_MINUTES = 15;

function timeToMinutes(string $time): int
{
    return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
}

function minutesToTime(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/**
 * Upcoming shifts of a master that lie inside his or her employment period.
 * Result: [date => ['id' => ..., 'start_time' => ..., 'end_time' => ...]].
 */
function loadBookableShifts(PDO $pdo, int $masterId, string $today): array
{
    $statement = $pdo->prepare(
        'SELECT s.shift_date, s.id, s.start_time, s.end_time
         FROM shifts AS s
         JOIN masters AS m ON m.id = s.master_id
         WHERE s.master_id = :master_id
           AND s.shift_date >= :today
           AND s.shift_date >= m.hired_on
           AND (m.fired_on IS NULL OR s.shift_date <= m.fired_on)
         ORDER BY s.shift_date'
    );
    $statement->execute([':master_id' => $masterId, ':today' => $today]);
    return $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

/**
 * Free start times inside a shift for a service of the given duration.
 * Result: ['HH:MM' start => 'HH:MM' end]. Times that are already in the past are skipped.
 */
function findFreeSlots(PDO $pdo, string $date, array $shift, int $durationMinutes): array
{
    $statement = $pdo->prepare(
        "SELECT start_time, end_time FROM bookings
         WHERE shift_id = ? AND status <> 'cancelled'"
    );
    $statement->execute([$shift['id']]);
    $busy = $statement->fetchAll();

    $now = currentDateTime($pdo);
    $shiftEnd = timeToMinutes($shift['end_time']);
    $slots = [];

    for ($from = timeToMinutes($shift['start_time']); $from + $durationMinutes <= $shiftEnd; $from += SLOT_STEP_MINUTES) {
        $startTime = minutesToTime($from);
        $endTime = minutesToTime($from + $durationMinutes);

        $isBusy = false;
        foreach ($busy as $interval) {
            if ($interval['start_time'] < $endTime && $interval['end_time'] > $startTime) {
                $isBusy = true;
                break;
            }
        }

        if (!$isBusy && $date . ' ' . $startTime > $now) {
            $slots[$startTime] = $endTime;
        }
    }

    return $slots;
}

/**
 * Finds the client by phone and the car by plate, creating missing rows.
 * Refuses to silently change data of an already known client or car.
 */
function findOrCreateCar(PDO $pdo, array $details): int
{
    $statement = $pdo->prepare('SELECT id, full_name FROM clients WHERE phone = ?');
    $statement->execute([$details['phone']]);
    $client = $statement->fetch();

    if ($client === false) {
        $pdo->prepare('INSERT INTO clients (full_name, phone) VALUES (?, ?)')
            ->execute([$details['client_name'], $details['phone']]);
        $clientId = (int) $pdo->lastInsertId();
    } elseif ($client['full_name'] !== $details['client_name']) {
        throw new InvalidArgumentException('Для этого телефона в базе записано другое ФИО клиента.');
    } else {
        $clientId = (int) $client['id'];
    }

    $statement = $pdo->prepare('SELECT id, client_id, make, model FROM cars WHERE plate = ?');
    $statement->execute([$details['plate']]);
    $car = $statement->fetch();

    if ($car === false) {
        $pdo->prepare('INSERT INTO cars (client_id, plate, make, model) VALUES (?, ?, ?, ?)')
            ->execute([$clientId, $details['plate'], $details['make'], $details['model']]);
        return (int) $pdo->lastInsertId();
    }
    if ((int) $car['client_id'] !== $clientId) {
        throw new InvalidArgumentException('Этот автомобиль уже принадлежит другому клиенту.');
    }
    if ($car['make'] !== $details['make'] || $car['model'] !== $details['model']) {
        throw new InvalidArgumentException('Марка или модель не совпадают с данными автомобиля в базе.');
    }

    return (int) $car['id'];
}

/**
 * Creates a booking for one service. All checks are repeated inside the transaction,
 * so two visitors cannot take the same time slot.
 */
function createBooking(PDO $pdo, int $serviceId, int $masterId, string $date, string $startTime, array $details): void
{
    runInTransaction($pdo, function () use ($pdo, $serviceId, $masterId, $date, $startTime, $details): void {
        $today = substr(currentDateTime($pdo), 0, 10);

        $service = loadServices($pdo)[$serviceId] ?? null;
        if ($service === null || !isset(loadActiveMasters($pdo, $today, $serviceId)[$masterId])) {
            throw new InvalidArgumentException('Выберите мастера, который выполняет эту услугу.');
        }

        $shift = loadBookableShifts($pdo, $masterId, $today)[$date] ?? null;
        $duration = (int) $service['duration_minutes'];
        $slots = $shift === null ? [] : findFreeSlots($pdo, $date, $shift, $duration);
        if (!isset($slots[$startTime])) {
            throw new InvalidArgumentException('Это время уже недоступно. Выберите другое.');
        }
        $endTime = $slots[$startTime];

        $carId = findOrCreateCar($pdo, $details);

        $statement = $pdo->prepare(
            "SELECT 1 FROM bookings AS b
             JOIN shifts AS s ON s.id = b.shift_id
             WHERE b.car_id = ? AND s.shift_date = ? AND b.status <> 'cancelled'
               AND b.start_time < ? AND b.end_time > ?
             LIMIT 1"
        );
        $statement->execute([$carId, $date, $endTime, $startTime]);
        if ($statement->fetchColumn() !== false) {
            throw new InvalidArgumentException('Этот автомобиль уже записан на пересекающееся время.');
        }

        $pdo->prepare('INSERT INTO bookings (car_id, shift_id, start_time, end_time) VALUES (?, ?, ?, ?)')
            ->execute([$carId, $shift['id'], $startTime, $endTime]);
        $bookingId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO booking_services (booking_id, service_id, duration_minutes, price_kopecks)
             SELECT ?, id, duration_minutes, price_kopecks FROM services WHERE id = ?'
        )->execute([$bookingId, $serviceId]);
    });
}
