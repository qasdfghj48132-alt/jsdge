<?php
declare(strict_types=1);

/**
 * Общая функция получения параметра из массива источника ($_GET, $_POST и т.д.).
 * Выполняет проверку существования и базовую проверку типа.
 */
function getParam(array $source, string $key, $default = null)
{
    if (!array_key_exists($key, $source)) {
        return $default;
    }

    $value = $source[$key];

    // Параметр не должен быть массивом или объектом, если ожидается скалярное значение.
    if (is_array($value) || is_object($value)) {
        return $default;
    }

    return $value;
}

/**
 * Получение строкового параметра с проверкой типа и нормализацией.
 */
function getString(array $source, string $key, string $default = '', bool $trim = true): string
{
    $value = getParam($source, $key, $default);

    if (!is_scalar($value)) {
        return $default;
    }

    $result = (string)$value;

    if ($trim) {
        $result = trim($result);
    }

    return $result;
}

/**
 * Получение целочисленного параметра с проверкой типа и диапазона.
 */
function getInt(array $source, string $key, int $default = 0, ?int $min = null, ?int $max = null): int
{
    $value = getParam($source, $key, null);

    if ($value === null || $value === '') {
        return $default;
    }

    if (is_int($value)) {
        $result = $value;
    } elseif (is_string($value) && preg_match('/^[+-]?\d+$/', $value)) {
        $result = (int)$value;
    } else {
        // Некорректный тип/формат числа.
        return $default;
    }

    if ($min !== null && $result < $min) {
        return $default;
    }

    if ($max !== null && $result > $max) {
        return $default;
    }

    return $result;
}

/**
 * Проверка, что строковый параметр не пустой после нормализации.
 */
function isNonEmptyString(string $value): bool
{
    return $value !== '';
}
