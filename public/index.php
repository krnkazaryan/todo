<?php
/**
 * Точка входа для REST API
 */

require_once __DIR__ . '/../config/database.php';

// Установка заголовков для CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

// Обработка OPTIONS запроса (для CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Получаем метод запроса
$method = $_SERVER['REQUEST_METHOD'];
$request_uri = $_SERVER['REQUEST_URI'];

// Определяем базовый путь
$base_path = '/todo'; // Измените на свой путь, если нужно
$request_uri = str_replace($base_path, '', $request_uri);

// Очищаем путь
$request_uri = parse_url($request_uri, PHP_URL_PATH);
$request_uri = rtrim($request_uri, '/');

// Инициализация базы данных
$db = Database::getInstance();

// Проверяем, существует ли таблица, если нет - инициализируем
if (!$db->tableExists('tasks')) {
    $db->initialize();
}

// Роутинг
$routes = [
    'GET /tasks' => 'getTasks',
    'GET /tasks/(\d+)' => 'getTask',
    'POST /tasks' => 'createTask',
    'PUT /tasks/(\d+)' => 'updateTask',
    'DELETE /tasks/(\d+)' => 'deleteTask'
];

// Поиск подходящего маршрута
$matched_route = null;
$matches = [];
foreach ($routes as $pattern => $handler) {
    $pattern = str_replace('(\d+)', '(\d+)', $pattern);
    if (preg_match('#^' . $pattern . '$#', $request_uri, $matches)) {
        $matched_route = $handler;
        break;
    }
}

// Обработка ошибки 404
if (!$matched_route) {
    http_response_code(404);
    echo json_encode(['error' => 'Route not found', 'request_uri' => $request_uri]);
    exit;
}

// Вызов соответствующего обработчика
switch ($matched_route) {
    case 'getTasks':
        getTasks($db);
        break;
    case 'getTask':
        getTask($db, $matches[1]);
        break;
    case 'createTask':
        createTask($db);
        break;
    case 'updateTask':
        updateTask($db, $matches[1]);
        break;
    case 'deleteTask':
        deleteTask($db, $matches[1]);
        break;
}

// Получить все задачи
function getTasks($db) {
    $pdo = $db->getConnection();
    $stmt = $pdo->query("SELECT * FROM tasks ORDER BY created_at DESC");
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($tasks, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

// Получить одну задачу
function getTask($db, $id) {
    $pdo = $db->getConnection();
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$task) {
        http_response_code(404);
        echo json_encode(['error' => 'Task not found'], JSON_UNESCAPED_UNICODE);
        return;
    }
    
    echo json_encode($task, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

// Создать задачу
function createTask($db) {
    $pdo = $db->getConnection();
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['title']) || !isset($data['description'])) {
        http_response_code(400);
        echo json_encode([
            'error' => 'Title and description are required',
            'received' => $data
        ], JSON_UNESCAPED_UNICODE);
        return;
    }
    
    $allowedStatuses = ['pending', 'in_progress', 'completed'];
    $status = isset($data['status']) && in_array($data['status'], $allowedStatuses) 
        ? $data['status'] 
        : 'pending';
    
    $stmt = $pdo->prepare("
        INSERT INTO tasks (title, description, status, created_at) 
        VALUES (?, ?, ?, datetime('now'))
    ");
    $stmt->execute([
        $data['title'],
        $data['description'],
        $status
    ]);
    
    $taskId = $pdo->lastInsertId();
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    http_response_code(201);
    echo json_encode($task, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

// Обновить задачу
function updateTask($db, $id) {
    $pdo = $db->getConnection();
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Проверяем существование задачи
    $stmt = $pdo->prepare("SELECT id FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$task) {
        http_response_code(404);
        echo json_encode(['error' => 'Task not found'], JSON_UNESCAPED_UNICODE);
        return;
    }
    
    $allowedStatuses = ['pending', 'in_progress', 'completed'];
    $status = isset($data['status']) && in_array($data['status'], $allowedStatuses) 
        ? $data['status'] 
        : 'pending';
    
    $stmt = $pdo->prepare("
        UPDATE tasks 
        SET title = ?, description = ?, status = ? 
        WHERE id = ?
    ");
    $stmt->execute([
        $data['title'] ?? $task['title'],
        $data['description'] ?? $task['description'],
        $status,
        $id
    ]);
    
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode($task, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

// Удалить задачу
function deleteTask($db, $id) {
    $pdo = $db->getConnection();
    
    // Проверяем существование задачи
    $stmt = $pdo->prepare("SELECT id FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$task) {
        http_response_code(404);
        echo json_encode(['error' => 'Task not found'], JSON_UNESCAPED_UNICODE);
        return;
    }
    
    $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    
    http_response_code(204);
    echo json_encode(['message' => 'Task deleted successfully'], JSON_UNESCAPED_UNICODE);
}