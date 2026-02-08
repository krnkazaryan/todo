<?php
/**
 * Загрузчик переменных окружения из .env файла
 */

function loadEnv($path = '.env') {
    if (!file_exists($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    
    foreach ($lines as $line) {
        // Пропускаем комментарии и пустые строки
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        // Разделяем ключ и значение
        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $key = trim($parts[0]);
        $value = trim($parts[1]);

        // Убираем кавычки, если есть
        $value = trim($value, '"\'');

        // Устанавливаем переменную окружения
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
        }

        // Устанавливаем глобальную переменную, если ещё не установлена
        if (!array_key_exists($key, $_SERVER)) {
            $_SERVER[$key] = $value;
        }

        // Устанавливаем постоянную переменную окружения
        if (!getenv($key)) {
            putenv("$key=$value");
        }
    }
}

// Автоматически загружаем .env при подключении файла
loadEnv(__DIR__ . '/../.env');
