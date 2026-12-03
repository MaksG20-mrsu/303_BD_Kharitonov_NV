PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

-- Пять новых пользователей (я и четыре ближайших соседа по списку группы 303).
-- Дата регистрации определяется по системному времени, профессия берётся из справочника по названию.
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Иван', 'Суханкин', 'ivan.sukhankin@example.com', 'male', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Азиза', 'Тоймырадова', 'aziza.toymyradova@example.com', 'female', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Николай', 'Харитонов', 'nikolay.kharitonov@example.com', 'male', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Дарья', 'Харитонова', 'darya.kharitonova@example.com', 'female', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Илья', 'Черентаев', 'ilya.cherentaev@example.com', 'male', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));

-- Три новых фильма
INSERT INTO movies (title, year) VALUES ('Dune', 2021);
INSERT INTO movies (title, year) VALUES ('Joker', 2019);
INSERT INTO movies (title, year) VALUES ('Soul', 2020);

-- Жанры фильмов (идентификаторы берутся из справочника по названиям)
INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id
FROM movies m
JOIN genres g ON g.name IN ('Adventure', 'Drama', 'Sci-Fi')
WHERE m.title = 'Dune' AND m.year = 2021;

INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id
FROM movies m
JOIN genres g ON g.name IN ('Crime', 'Thriller')
WHERE m.title = 'Joker' AND m.year = 2019;

INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id
FROM movies m
JOIN genres g ON g.name IN ('Animation', 'Children', 'Comedy', 'Fantasy', 'Musical')
WHERE m.title = 'Soul' AND m.year = 2020;

-- Три отзыва от меня (Харитонов Николай) о добавленных фильмах
INSERT INTO ratings (user_id, movie_id, rating)
VALUES ((SELECT id FROM users WHERE email = 'nikolay.kharitonov@example.com'),
        (SELECT id FROM movies WHERE title = 'Dune' AND year = 2021), 4.5);

INSERT INTO ratings (user_id, movie_id, rating)
VALUES ((SELECT id FROM users WHERE email = 'nikolay.kharitonov@example.com'),
        (SELECT id FROM movies WHERE title = 'Joker' AND year = 2019), 4.0);

INSERT INTO ratings (user_id, movie_id, rating)
VALUES ((SELECT id FROM users WHERE email = 'nikolay.kharitonov@example.com'),
        (SELECT id FROM movies WHERE title = 'Soul' AND year = 2020), 5.0);

COMMIT;
