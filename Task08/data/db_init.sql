-- Лабораторные работы 6 и 8. База данных станции технического обслуживания автомобилей.
PRAGMA foreign_keys = ON;

BEGIN IMMEDIATE;

DROP VIEW IF EXISTS master_month_report;
DROP VIEW IF EXISTS work_details;
DROP TABLE IF EXISTS work_records;
DROP TABLE IF EXISTS booking_services;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS shifts;
DROP TABLE IF EXISTS master_services;
DROP TABLE IF EXISTS cars;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS masters;

-- ---------------------------------------------------------------------------
-- Таблицы
-- ---------------------------------------------------------------------------

-- Кадровый учёт. Уволенные мастера не удаляются: у них заполняется fired_on.
CREATE TABLE masters (
    id             INTEGER PRIMARY KEY,
    last_name      TEXT NOT NULL CHECK (trim(last_name) <> ''),
    first_name     TEXT NOT NULL CHECK (trim(first_name) <> ''),
    middle_name    TEXT CHECK (middle_name IS NULL OR trim(middle_name) <> ''),
    hired_on       TEXT NOT NULL DEFAULT (date('now', 'localtime'))
                   CHECK (date(hired_on, '+0 days') IS hired_on),
    fired_on       TEXT CHECK (fired_on IS NULL
                               OR (date(fired_on, '+0 days') IS fired_on AND fired_on >= hired_on)),
    salary_percent REAL NOT NULL DEFAULT 30 CHECK (salary_percent BETWEEN 0 AND 100)
) STRICT;

-- Справочник услуг. Цена хранится в копейках.
CREATE TABLE services (
    id               INTEGER PRIMARY KEY,
    name             TEXT NOT NULL UNIQUE CHECK (trim(name) <> ''),
    duration_minutes INTEGER NOT NULL CHECK (duration_minutes BETWEEN 1 AND 1439),
    price_kopecks    INTEGER NOT NULL CHECK (price_kopecks >= 0)
) STRICT;

-- Какие услуги мастер умеет выполнять.
CREATE TABLE master_services (
    master_id  INTEGER NOT NULL REFERENCES masters (id)  ON DELETE RESTRICT,
    service_id INTEGER NOT NULL REFERENCES services (id) ON DELETE RESTRICT,
    PRIMARY KEY (master_id, service_id)
) STRICT;

-- Индивидуальный график: одна смена мастера на дату.
CREATE TABLE shifts (
    id         INTEGER PRIMARY KEY,
    master_id  INTEGER NOT NULL REFERENCES masters (id) ON DELETE RESTRICT,
    shift_date TEXT NOT NULL CHECK (date(shift_date, '+0 days') IS shift_date),
    start_time TEXT NOT NULL CHECK (strftime('%H:%M', start_time) IS start_time),
    end_time   TEXT NOT NULL CHECK (strftime('%H:%M', end_time) IS end_time),
    UNIQUE (master_id, shift_date),
    CHECK (start_time < end_time)
) STRICT;

CREATE TABLE clients (
    id        INTEGER PRIMARY KEY,
    full_name TEXT NOT NULL CHECK (trim(full_name) <> ''),
    phone     TEXT NOT NULL UNIQUE CHECK (trim(phone) <> '')
) STRICT;

CREATE TABLE cars (
    id        INTEGER PRIMARY KEY,
    client_id INTEGER NOT NULL REFERENCES clients (id) ON DELETE RESTRICT,
    plate     TEXT NOT NULL UNIQUE CHECK (trim(plate) <> ''),
    make      TEXT NOT NULL CHECK (trim(make) <> ''),
    model     TEXT NOT NULL CHECK (trim(model) <> '')
) STRICT;

-- Предварительная запись. Мастер и дата определяются сменой (shift_id).
CREATE TABLE bookings (
    id         INTEGER PRIMARY KEY,
    car_id     INTEGER NOT NULL REFERENCES cars (id)   ON DELETE RESTRICT,
    shift_id   INTEGER NOT NULL REFERENCES shifts (id) ON DELETE RESTRICT,
    start_time TEXT NOT NULL CHECK (strftime('%H:%M', start_time) IS start_time),
    end_time   TEXT NOT NULL CHECK (strftime('%H:%M', end_time) IS end_time),
    status     TEXT NOT NULL DEFAULT 'booked' CHECK (status IN ('booked', 'done', 'cancelled')),
    CHECK (start_time < end_time)
) STRICT;

-- Услуги, выбранные при записи. Длительность и цена фиксируются на момент записи.
CREATE TABLE booking_services (
    booking_id       INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    service_id       INTEGER NOT NULL REFERENCES services (id) ON DELETE RESTRICT,
    duration_minutes INTEGER NOT NULL CHECK (duration_minutes BETWEEN 1 AND 1439),
    price_kopecks    INTEGER NOT NULL CHECK (price_kopecks >= 0),
    PRIMARY KEY (booking_id, service_id)
) STRICT;

-- Фактически выполненные работы. Процент мастера фиксируется на момент выполнения,
-- поэтому последующее изменение masters.salary_percent не меняет старые расчёты.
CREATE TABLE work_records (
    booking_id      INTEGER NOT NULL,
    service_id      INTEGER NOT NULL,
    master_id       INTEGER NOT NULL REFERENCES masters (id) ON DELETE RESTRICT,
    done_at         TEXT NOT NULL DEFAULT (strftime('%Y-%m-%d %H:%M', 'now', 'localtime'))
                    CHECK (strftime('%Y-%m-%d %H:%M', done_at, '+0 minutes') IS done_at),
    revenue_kopecks INTEGER NOT NULL CHECK (revenue_kopecks >= 0),
    master_percent  REAL NOT NULL CHECK (master_percent BETWEEN 0 AND 100),
    PRIMARY KEY (booking_id, service_id),
    FOREIGN KEY (booking_id, service_id)
        REFERENCES booking_services (booking_id, service_id) ON DELETE RESTRICT
) STRICT;

-- ---------------------------------------------------------------------------
-- Индексы
-- ---------------------------------------------------------------------------
CREATE INDEX idx_master_services_service ON master_services (service_id);
CREATE INDEX idx_shifts_date             ON shifts (shift_date);
CREATE INDEX idx_cars_client             ON cars (client_id);
CREATE INDEX idx_bookings_shift          ON bookings (shift_id, start_time);
CREATE INDEX idx_bookings_car            ON bookings (car_id);
CREATE INDEX idx_booking_services_service ON booking_services (service_id);
CREATE INDEX idx_work_records_master     ON work_records (master_id, done_at);
CREATE INDEX idx_work_records_done_at    ON work_records (done_at);

-- ---------------------------------------------------------------------------
-- Триггеры
-- ---------------------------------------------------------------------------

-- Мастеров не удаляют: при увольнении заполняется fired_on, вся история остаётся.
CREATE TRIGGER masters_no_delete
BEFORE DELETE ON masters
BEGIN
    SELECT RAISE(ABORT, 'Мастера нельзя удалить: укажите дату увольнения (fired_on)');
END;

-- Нельзя менять период работы так, чтобы существующие работы и записи оказались вне него.
CREATE TRIGGER masters_keep_period
BEFORE UPDATE OF hired_on, fired_on ON masters
BEGIN
    SELECT RAISE(ABORT, 'Есть активные записи или выполненные работы вне периода работы мастера')
    WHERE EXISTS (
        SELECT 1
        FROM bookings b JOIN shifts s ON s.id = b.shift_id
        WHERE s.master_id = OLD.id AND b.status <> 'cancelled'
          AND (s.shift_date < NEW.hired_on OR s.shift_date > COALESCE(NEW.fired_on, '9999-12-31'))
    ) OR EXISTS (
        SELECT 1 FROM work_records w
        WHERE w.master_id = OLD.id
          AND (date(w.done_at) < NEW.hired_on OR date(w.done_at) > COALESCE(NEW.fired_on, '9999-12-31'))
    );
END;

-- Смена возможна только в период работы мастера.
CREATE TRIGGER shifts_check_insert
BEFORE INSERT ON shifts
BEGIN
    SELECT RAISE(ABORT, 'Дата смены вне периода работы мастера')
    WHERE NOT EXISTS (
        SELECT 1 FROM masters m
        WHERE m.id = NEW.master_id AND NEW.shift_date >= m.hired_on
          AND (m.fired_on IS NULL OR NEW.shift_date <= m.fired_on)
    );
END;

CREATE TRIGGER shifts_check_update
BEFORE UPDATE OF master_id, shift_date, start_time, end_time ON shifts
BEGIN
    SELECT RAISE(ABORT, 'Дата смены вне периода работы мастера')
    WHERE NOT EXISTS (
        SELECT 1 FROM masters m
        WHERE m.id = NEW.master_id AND NEW.shift_date >= m.hired_on
          AND (m.fired_on IS NULL OR NEW.shift_date <= m.fired_on)
    );

    SELECT RAISE(ABORT, 'Новая смена должна вмещать все действующие записи')
    WHERE EXISTS (
        SELECT 1 FROM bookings b
        WHERE b.shift_id = OLD.id AND b.status <> 'cancelled'
          AND (NEW.master_id <> OLD.master_id OR NEW.shift_date <> OLD.shift_date
               OR b.start_time < NEW.start_time OR b.end_time > NEW.end_time)
    );
END;

-- Запись: внутри смены, без пересечений по мастеру и по автомобилю.
CREATE TRIGGER bookings_check_insert
BEFORE INSERT ON bookings
WHEN NEW.status <> 'cancelled'
BEGIN
    SELECT RAISE(ABORT, 'Запись должна лежать внутри смены мастера')
    WHERE NOT EXISTS (
        SELECT 1 FROM shifts s
        WHERE s.id = NEW.shift_id AND NEW.start_time >= s.start_time AND NEW.end_time <= s.end_time
    );

    SELECT RAISE(ABORT, 'Мастер уже занят в это время')
    WHERE EXISTS (
        SELECT 1 FROM bookings o
        WHERE o.shift_id = NEW.shift_id AND o.status <> 'cancelled'
          AND o.start_time < NEW.end_time AND o.end_time > NEW.start_time
    );

    SELECT RAISE(ABORT, 'Автомобиль уже записан на это время')
    WHERE EXISTS (
        SELECT 1 FROM bookings o
        JOIN shifts os ON os.id = o.shift_id
        JOIN shifts ns ON ns.id = NEW.shift_id
        WHERE o.car_id = NEW.car_id AND o.status <> 'cancelled' AND os.shift_date = ns.shift_date
          AND o.start_time < NEW.end_time AND o.end_time > NEW.start_time
    );
END;

CREATE TRIGGER bookings_check_update
BEFORE UPDATE OF car_id, shift_id, start_time, end_time, status ON bookings
WHEN NEW.status <> 'cancelled'
BEGIN
    SELECT RAISE(ABORT, 'Запись должна лежать внутри смены мастера')
    WHERE NOT EXISTS (
        SELECT 1 FROM shifts s
        WHERE s.id = NEW.shift_id AND NEW.start_time >= s.start_time AND NEW.end_time <= s.end_time
    );

    SELECT RAISE(ABORT, 'Мастер уже занят в это время')
    WHERE EXISTS (
        SELECT 1 FROM bookings o
        WHERE o.id <> OLD.id AND o.shift_id = NEW.shift_id AND o.status <> 'cancelled'
          AND o.start_time < NEW.end_time AND o.end_time > NEW.start_time
    );

    SELECT RAISE(ABORT, 'Автомобиль уже записан на это время')
    WHERE EXISTS (
        SELECT 1 FROM bookings o
        JOIN shifts os ON os.id = o.shift_id
        JOIN shifts ns ON ns.id = NEW.shift_id
        WHERE o.id <> OLD.id AND o.car_id = NEW.car_id AND o.status <> 'cancelled'
          AND os.shift_date = ns.shift_date
          AND o.start_time < NEW.end_time AND o.end_time > NEW.start_time
    );

    SELECT RAISE(ABORT, 'Выбранные услуги не помещаются в окно записи')
    WHERE (SELECT COALESCE(SUM(duration_minutes), 0) FROM booking_services WHERE booking_id = OLD.id)
          > (CAST(substr(NEW.end_time, 1, 2) AS INTEGER) * 60 + CAST(substr(NEW.end_time, 4, 2) AS INTEGER))
          - (CAST(substr(NEW.start_time, 1, 2) AS INTEGER) * 60 + CAST(substr(NEW.start_time, 4, 2) AS INTEGER));

    SELECT RAISE(ABORT, 'Мастер смены не выполняет одну из выбранных услуг')
    WHERE EXISTS (
        SELECT 1 FROM booking_services bs
        WHERE bs.booking_id = OLD.id
          AND NOT EXISTS (
              SELECT 1 FROM shifts s JOIN master_services ms ON ms.master_id = s.master_id
              WHERE s.id = NEW.shift_id AND ms.service_id = bs.service_id
          )
    );
END;

-- Выполненную запись нельзя отменить.
CREATE TRIGGER bookings_keep_done
BEFORE UPDATE OF status ON bookings
WHEN NEW.status = 'cancelled' AND EXISTS (SELECT 1 FROM work_records WHERE booking_id = OLD.id)
BEGIN
    SELECT RAISE(ABORT, 'По записи уже есть выполненные работы, отменить её нельзя');
END;

-- Услуги записи: мастер допущен к услуге, суммарная длительность помещается в окно записи.
CREATE TRIGGER booking_services_check_insert
BEFORE INSERT ON booking_services
BEGIN
    SELECT RAISE(ABORT, 'Услуги можно добавлять только в действующую запись')
    WHERE NOT EXISTS (SELECT 1 FROM bookings WHERE id = NEW.booking_id AND status = 'booked');

    SELECT RAISE(ABORT, 'Мастер смены не выполняет эту услугу')
    WHERE NOT EXISTS (
        SELECT 1
        FROM bookings b
        JOIN shifts s ON s.id = b.shift_id
        JOIN master_services ms ON ms.master_id = s.master_id
        WHERE b.id = NEW.booking_id AND ms.service_id = NEW.service_id
    );

    SELECT RAISE(ABORT, 'Выбранные услуги не помещаются в окно записи')
    WHERE (SELECT COALESCE(SUM(duration_minutes), 0) FROM booking_services WHERE booking_id = NEW.booking_id)
          + NEW.duration_minutes
          > (SELECT (CAST(substr(end_time, 1, 2) AS INTEGER) * 60 + CAST(substr(end_time, 4, 2) AS INTEGER))
                  - (CAST(substr(start_time, 1, 2) AS INTEGER) * 60 + CAST(substr(start_time, 4, 2) AS INTEGER))
             FROM bookings WHERE id = NEW.booking_id);
END;

-- Фактическая работа: запись не отменена, дата работы в период работы мастера.
CREATE TRIGGER work_records_check_insert
BEFORE INSERT ON work_records
BEGIN
    SELECT RAISE(ABORT, 'Нельзя учесть работу по отменённой записи')
    WHERE EXISTS (SELECT 1 FROM bookings WHERE id = NEW.booking_id AND status = 'cancelled');

    SELECT RAISE(ABORT, 'Дата работы вне периода работы мастера')
    WHERE NOT EXISTS (
        SELECT 1 FROM masters m
        WHERE m.id = NEW.master_id AND date(NEW.done_at) >= m.hired_on
          AND (m.fired_on IS NULL OR date(NEW.done_at) <= m.fired_on)
    );
END;

-- Когда выполнены все услуги записи, она автоматически получает статус «done».
CREATE TRIGGER work_records_close_booking
AFTER INSERT ON work_records
BEGIN
    UPDATE bookings SET status = 'done'
    WHERE id = NEW.booking_id AND status = 'booked'
      AND NOT EXISTS (
          SELECT 1 FROM booking_services bs
          WHERE bs.booking_id = NEW.booking_id
            AND NOT EXISTS (
                SELECT 1 FROM work_records w
                WHERE w.booking_id = bs.booking_id AND w.service_id = bs.service_id
            )
      );
END;

-- ---------------------------------------------------------------------------
-- Представления для отчётов
-- ---------------------------------------------------------------------------

-- Все выполненные работы с данными мастера (в том числе уволенного) и суммой к выплате.
CREATE VIEW work_details AS
SELECT w.booking_id,
       w.service_id,
       sv.name AS service_name,
       w.master_id,
       m.last_name,
       m.first_name,
       m.middle_name,
       CASE WHEN m.fired_on IS NULL THEN 'работает' ELSE 'уволен' END AS master_status,
       w.done_at,
       w.revenue_kopecks,
       w.master_percent,
       CAST(ROUND(w.revenue_kopecks * w.master_percent / 100.0) AS INTEGER) AS salary_kopecks
FROM work_records w
JOIN masters  m  ON m.id  = w.master_id
JOIN services sv ON sv.id = w.service_id;

-- Выручка и зарплата по мастерам и месяцам.
CREATE VIEW master_month_report AS
SELECT master_id,
       last_name,
       first_name,
       master_status,
       substr(done_at, 1, 7)  AS month,
       COUNT(*)               AS works_count,
       SUM(revenue_kopecks)   AS revenue_kopecks,
       SUM(salary_kopecks)    AS salary_kopecks
FROM work_details
GROUP BY master_id, substr(done_at, 1, 7);

-- Зарплата мастеров за произвольный период (подставьте свои даты):
--   SELECT master_id, last_name, SUM(revenue_kopecks) AS revenue_kopecks, SUM(salary_kopecks) AS salary_kopecks
--   FROM work_details
--   WHERE done_at >= '2026-11-01 00:00' AND done_at < '2026-12-01 00:00'
--   GROUP BY master_id;

-- ---------------------------------------------------------------------------
-- Тестовые данные
-- ---------------------------------------------------------------------------
INSERT INTO masters (id, last_name, first_name, middle_name, hired_on, fired_on, salary_percent) VALUES
    (1, 'Фёдоров', 'Михаил', 'Андреевич',   '2023-04-10', NULL,         33),
    (2, 'Белова',  'Ольга',  'Николаевна',  '2024-01-15', NULL,         36.5),
    (3, 'Новиков', 'Сергей', 'Петрович',    '2025-05-05', NULL,         30),
    (4, 'Зайцев',  'Кирилл', 'Дмитриевич',  '2022-09-01', '2026-11-20', 35);

INSERT INTO services (id, name, duration_minutes, price_kopecks) VALUES
    (1, 'Замена масла и масляного фильтра', 40,  220000),
    (2, 'Диагностика ходовой части',        60,  180000),
    (3, 'Балансировка колёс',               40,  160000),
    (4, 'Замена тормозных дисков',          120, 550000),
    (5, 'Компьютерная диагностика двигателя', 30, 150000),
    (6, 'Замена ремня ГРМ',                 180, 900000),
    (7, 'Регулировка развала-схождения',    60,  250000);

INSERT INTO master_services (master_id, service_id) VALUES
    (1, 1), (1, 2), (1, 4), (1, 5),
    (2, 1), (2, 3), (2, 5), (2, 7),
    (3, 2), (3, 3), (3, 6), (3, 7),
    (4, 1), (4, 2), (4, 4), (4, 6);

INSERT INTO shifts (id, master_id, shift_date, start_time, end_time) VALUES
    (1,  1, '2026-11-09', '09:00', '18:00'),
    (2,  2, '2026-11-09', '10:00', '19:00'),
    (3,  3, '2026-11-10', '09:00', '17:00'),
    (4,  4, '2026-11-12', '08:00', '16:00'),
    (5,  1, '2026-11-16', '09:00', '18:00'),
    (6,  3, '2026-11-17', '10:00', '18:00'),
    (7,  2, '2026-11-18', '09:00', '17:00'),
    (8,  4, '2026-11-19', '08:00', '16:00'),
    (9,  1, date('now', 'localtime', '+1 day'),  '09:00', '18:00'),
    (10, 2, date('now', 'localtime', '+1 day'),  '10:00', '19:00'),
    (11, 3, date('now', 'localtime', '+2 days'), '09:00', '17:00');

-- Дополнительные смены на ближайшие три недели (по будням), чтобы форму записи
-- можно было проверять в любой день. Уже существующие смены пропускаются.
WITH RECURSIVE days(n) AS (
    SELECT 1 UNION ALL SELECT n + 1 FROM days WHERE n < 21
)
INSERT OR IGNORE INTO shifts (master_id, shift_date, start_time, end_time)
SELECT w.master_id, date('now', 'localtime', '+' || d.n || ' days'), w.start_time, w.end_time
FROM days d
CROSS JOIN (
    SELECT 1 AS master_id, '09:00' AS start_time, '18:00' AS end_time
    UNION ALL SELECT 2, '10:00', '19:00'
    UNION ALL SELECT 3, '09:00', '17:00'
) AS w
WHERE strftime('%w', date('now', 'localtime', '+' || d.n || ' days')) NOT IN ('0', '6');

INSERT INTO clients (id, full_name, phone) VALUES
    (1, 'Андрей Волков',     '+7 000 000-10-01'),
    (2, 'Наталья Крылова',   '+7 000 000-10-02'),
    (3, 'Егор Тихонов',      '+7 000 000-10-03'),
    (4, 'Мария Соколова',    '+7 000 000-10-04');

INSERT INTO cars (id, client_id, plate, make, model) VALUES
    (1, 1, 'А001АА', 'Toyota',  'Camry'),
    (2, 2, 'В002ВВ', 'Mazda',   '3'),
    (3, 3, 'Е003ЕЕ', 'Ford',    'Focus'),
    (4, 4, 'К004КК', 'Nissan',  'Qashqai'),
    (5, 1, 'М005ММ', 'Honda',   'Civic');

INSERT INTO bookings (id, car_id, shift_id, start_time, end_time) VALUES
    (1,  1, 1,  '09:00', '10:40'),
    (2,  2, 1,  '11:00', '13:00'),
    (3,  3, 2,  '10:00', '10:40'),
    (4,  4, 3,  '09:30', '10:30'),
    (5,  5, 4,  '08:30', '10:30'),
    (6,  1, 4,  '11:00', '12:00'),
    (7,  2, 5,  '09:00', '09:30'),
    (8,  3, 6,  '10:00', '13:00'),
    (9,  4, 7,  '09:00', '09:40'),
    (10, 5, 8,  '09:00', '10:00'),
    (11, 1, 9,  '09:30', '10:10'),
    (12, 2, 10, '10:00', '11:40');

-- Длительность и цена берутся из справочника на момент записи.
WITH chosen(booking_id, service_id) AS (
    VALUES (1, 1), (1, 2), (2, 4), (3, 3), (4, 7), (5, 4), (6, 2),
           (7, 5), (8, 6), (9, 1), (10, 2), (11, 1), (12, 3), (12, 7)
)
INSERT INTO booking_services (booking_id, service_id, duration_minutes, price_kopecks)
SELECT c.booking_id, c.service_id, s.duration_minutes, s.price_kopecks
FROM chosen c JOIN services s ON s.id = c.service_id;

UPDATE bookings SET status = 'cancelled' WHERE id = 9;

-- Выполненные работы. Процент мастера копируется из карточки мастера.
WITH done(booking_id, service_id, master_id, done_at, revenue_kopecks) AS (
    VALUES (1,  1, 1, '2026-11-09 09:40', 220000),
           (1,  2, 1, '2026-11-09 10:40', 180000),
           (2,  4, 1, '2026-11-09 13:00', 550000),
           (3,  3, 2, '2026-11-09 10:40', 150000),
           (4,  7, 3, '2026-11-10 10:30', 250000),
           (5,  4, 4, '2026-11-12 10:25', 530000),
           (6,  2, 4, '2026-11-12 12:00', 180000),
           (7,  5, 1, '2026-11-16 09:30', 150000),
           (8,  6, 3, '2026-11-17 13:00', 900000),
           (10, 2, 4, '2026-11-19 09:55', 170000)
)
INSERT INTO work_records (booking_id, service_id, master_id, done_at, revenue_kopecks, master_percent)
SELECT d.booking_id, d.service_id, d.master_id, d.done_at, d.revenue_kopecks, m.salary_percent
FROM done d JOIN masters m ON m.id = d.master_id;

COMMIT;
