<?php
/**
 * Конфигурация подключения к базе данных
 * Поддерживает MySQL и SQLite
 */

require_once __DIR__ . '/env.php';

class Database {
    private static $instance = null;
    private $pdo;
    private $config;

    private function __construct() {
        $this->loadConfig();
        $this->connect();
    }

    /**
     * Загрузка конфигурации из .env
     */
    private function loadConfig() {
        $this->config = [
            'connection' => getenv('DB_CONNECTION') ?: 'sqlite',
            'sqlite' => [
                'path' => getenv('DB_SQLITE_PATH') ?: 'tasks.db'
            ],
            'mysql' => [
                'host' => getenv('DB_MYSQL_HOST') ?: 'localhost',
                'port' => getenv('DB_MYSQL_PORT') ?: '3306',
                'database' => getenv('DB_MYSQL_DATABASE') ?: 'todo',
                'username' => getenv('DB_MYSQL_USERNAME') ?: 'root',
                'password' => getenv('DB_MYSQL_PASSWORD') ?: ''
            ]
        ];
    }

    /**
     * Подключение к базе данных
     */
    private function connect() {
        try {
            if ($this->config['connection'] === 'mysql') {
                $this->connectMySQL();
            } else {
                $this->connectSQLite();
            }

            // Устанавливаем режим ошибок
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            die("Ошибка подключения к базе данных: " . $e->getMessage());
        }
    }

    /**
     * Подключение к MySQL
     */
    private function connectMySQL() {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $this->config['mysql']['host'],
            $this->config['mysql']['port'],
            $this->config['mysql']['database']
        );

        $this->pdo = new PDO(
            $dsn,
            $this->config['mysql']['username'],
            $this->config['mysql']['password'],
            [
                PDO::ATTR_PERSISTENT => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ]
        );

        // Создаем базу данных, если она не существует
        $this->pdo->exec("CREATE DATABASE IF NOT EXISTS {$this->config['mysql']['database']}");
        $this->pdo->exec("USE {$this->config['mysql']['database']}");
    }

    /**
     * Подключение к SQLite
     */
    private function connectSQLite() {
        $dbPath = $this->config['sqlite']['path'];
        
        // Создаем директорию, если не существует
        $dbDir = dirname($dbPath);
        if (!is_dir($dbDir)) {
            mkdir($dbDir, 0755, true);
        }

        $this->pdo = new PDO("sqlite:$dbPath");

        // Включаем foreign keys для SQLite
        $this->pdo->exec("PRAGMA foreign_keys = ON");
    }

    /**
     * Получение экземпляра (синглтон)
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Получение PDO соединения
     */
    public function getConnection() {
        return $this->pdo;
    }

    /**
     * Получение типа базы данных
     */
    public function getConnectionType() {
        return $this->config['connection'];
    }

    /**
     * Инициализация базы данных (создание таблиц)
     */
    public function initialize() {
        $connectionType = $this->getConnectionType();
        $migrationFile = __DIR__ . "/../migrations/{$connectionType}/create_tasks_table.sql";

        if (!file_exists($migrationFile)) {
            die("Файл миграции не найден: $migrationFile");
        }

        $sql = file_get_contents($migrationFile);
        $this->pdo->exec($sql);

        // Добавляем тестовые данные
        $this->seedTestData();
    }

    /**
     * Добавление тестовых данных
     */
    private function seedTestData() {
        $stmt = $this->pdo->prepare("
            INSERT INTO tasks (title, description, status, created_at) 
            VALUES (?, ?, ?, datetime('now'))
        ");

        $testData = [
            ['Посетить магазин', 'Купить продукты', 'completed'],
            ['Написать отчет', 'Подготовить отчет за неделю', 'pending'],
            ['Позвонить клиенту', 'Обсудить детали проекта', 'pending'],
            ['Сделать презентацию', 'Подготовить слайды для встречи', 'in_progress'],
            ['Проверить почту', 'Ответить на важные письма', 'pending']
        ];

        foreach ($testData as $task) {
            $stmt->execute($task);
        }
    }

    /**
     * Проверка существования таблицы
     */
    public function tableExists($tableName) {
        if ($this->config['connection'] === 'mysql') {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) 
                FROM information_schema.tables 
                WHERE table_schema = ? AND table_name = ?
            ");
            $stmt->execute([$this->config['mysql']['database'], $tableName]);
            return $stmt->fetchColumn() > 0;
        } else {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) 
                FROM sqlite_master 
                WHERE type='table' AND name=?
            ");
            $stmt->execute([$tableName]);
            return $stmt->fetchColumn() > 0;
        }
    }
}
