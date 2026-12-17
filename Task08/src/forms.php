<?php

declare(strict_types=1);

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Returns a trimmed string field, or '' when the field is missing or is an array. */
function postedText(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function parseId(mixed $value): ?int
{
    if (!is_string($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function isValidDate(string $value): bool
{
    if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function isValidTime(string $value): bool
{
    return preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $value) === 1;
}

/** Non-empty text without control characters, at most $limit characters long. */
function isValidText(string $value, int $limit): bool
{
    return preg_match('/\A[^\p{Cc}]{1,' . $limit . '}\z/u', $value) === 1;
}

function startSession(): void
{
    session_start(['use_strict_mode' => 1, 'cookie_httponly' => 1, 'cookie_samesite' => 'Strict']);
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function checkCsrfToken(): void
{
    if (!hash_equals($_SESSION['csrf_token'], postedText($_POST, 'csrf_token'))) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Страница устарела. Откройте форму заново и повторите отправку.');
    }
}

function pullFlash(): string
{
    $message = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    return is_string($message) ? $message : '';
}

function redirectWithFlash(string $page, string $message): never
{
    $_SESSION['flash'] = $message;
    header('Location: ' . $page, true, 303);
    exit;
}
