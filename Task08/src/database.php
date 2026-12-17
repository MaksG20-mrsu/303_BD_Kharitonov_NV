<?php

declare(strict_types=1);

function connectToDatabase(): PDO
{
    $path = dirname(__DIR__) . '/data/sto.db';
    if (!is_file($path)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Файл базы data/sto.db не найден. Создайте его командой из README.');
    }

    try {
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Не удалось открыть базу данных.');
    }
}

/** Current local date and time as "YYYY-MM-DD HH:MM". */
function currentDateTime(PDO $pdo): string
{
    return (string) $pdo->query("SELECT strftime('%Y-%m-%d %H:%M', 'now', 'localtime')")->fetchColumn();
}

function buildFullName(array $master): string
{
    return trim($master['last_name'] . ' ' . $master['first_name'] . ' ' . ($master['middle_name'] ?? ''));
}

/** Services as [id => ['name' => ..., 'duration_minutes' => ...]]. */
function loadServices(PDO $pdo): array
{
    $statement = $pdo->prepare('SELECT id, name, duration_minutes FROM services ORDER BY name');
    $statement->execute();
    return $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

/**
 * Masters who still work at the station on $today (not dismissed yet),
 * optionally only those who perform the given service.
 * Result: [id => master row].
 */
function loadActiveMasters(PDO $pdo, string $today, ?int $serviceId = null): array
{
    $sql = 'SELECT m.id, m.last_name, m.first_name, m.middle_name, m.hired_on, m.fired_on
            FROM masters AS m
            WHERE (m.fired_on IS NULL OR m.fired_on >= :today)';
    $params = [':today' => $today];

    if ($serviceId !== null) {
        $sql .= ' AND m.id IN (SELECT ms.master_id FROM master_services AS ms WHERE ms.service_id = :service_id)';
        $params[':service_id'] = $serviceId;
    }
    $sql .= ' ORDER BY m.last_name, m.first_name, m.id';

    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

/** Runs $work inside an immediate write transaction and rolls back on any error. */
function runInTransaction(PDO $pdo, callable $work): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $work();
        $pdo->exec('COMMIT');
    } catch (Throwable $exception) {
        $pdo->exec('ROLLBACK');
        throw $exception;
    }
}

/** Saves a master together with the services he or she can perform. */
function insertMaster(PDO $pdo, array $master, array $serviceIds): void
{
    runInTransaction($pdo, function () use ($pdo, $master, $serviceIds): void {
        $statement = $pdo->prepare(
            'INSERT INTO masters (last_name, first_name, middle_name, hired_on, salary_percent)
             VALUES (:last_name, :first_name, :middle_name, :hired_on, :salary_percent)'
        );
        $statement->execute($master);
        $masterId = (int) $pdo->lastInsertId();

        $link = $pdo->prepare('INSERT INTO master_services (master_id, service_id) VALUES (?, ?)');
        foreach ($serviceIds as $serviceId) {
            $link->execute([$masterId, $serviceId]);
        }
    });
}

function insertShift(PDO $pdo, int $masterId, string $date, string $startTime, string $endTime): void
{
    $statement = $pdo->prepare(
        'INSERT INTO shifts (master_id, shift_date, start_time, end_time)
         VALUES (?, ?, ?, ?)
         ON CONFLICT (master_id, shift_date) DO NOTHING'
    );
    $statement->execute([$masterId, $date, $startTime, $endTime]);

    if ($statement->rowCount() === 0) {
        throw new InvalidArgumentException('У этого мастера уже есть смена на выбранную дату.');
    }
}
