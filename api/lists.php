<?php

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/controllers/ListController.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

try {
    $listController = new ListController();
    
    if ($method === 'GET') {
        echo json_encode([
            'lists' => $listController->getUserLists($userId)
        ]);
        exit;
    }
    
    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON body']);
            exit;
        }
        
        $name = trim((string) ($data['name'] ?? ''));
        $categoryId = (int) ($data['category_id'] ?? 0);
        $description = isset($data['description'])
        ? trim((string) $data['description'])
        : null;
        $items = $data['items'] ?? [];
        
        if ($name === '' || $categoryId <= 0 || !is_array($items)) {
            http_response_code(400);
            echo json_encode([
                'error' => 'List name, category_id, and a valid items array are required'
            ]);
            exit;
        }
        
        $newListId = $listController->createList(
            $userId,
            $categoryId,
            $name,
            $description,
            $items
        );
        
        http_response_code(201);
        echo json_encode([
            'message' => 'List created',
            'id' => $newListId
        ]);
        exit;
    }
    
    if ($method === 'PATCH') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON body']);
            exit;
        }
        
        // Item checkbox update.
        if (isset($data['item_id'], $data['status'])) {
            $itemId = (int) $data['item_id'];
            $status = (string) $data['status'];
            
            if (
                $itemId <= 0 ||
                !in_array($status, ['Pending', 'Completed', 'Overdue'], true)
            ) {
                http_response_code(400);
                echo json_encode([
                    'error' => 'Valid item_id and status are required'
                ]);
                exit;
            }
            
            $updated = $listController->updateItemStatus(
                $userId,
                $itemId,
                $status
            );
            
            if (!$updated) {
                http_response_code(404);
                echo json_encode([
                    'error' => 'Item not found or access denied'
                ]);
                exit;
            }
            
            echo json_encode(['message' => 'Item status updated']);
            exit;
        }
        
        // List update.
        $listId = (int) ($_GET['id'] ?? 0);
        $name = trim((string) ($data['name'] ?? ''));
        $categoryId = (int) ($data['category_id'] ?? 0);
        $description = isset($data['description'])
        ? trim((string) $data['description'])
        : null;
        
        if ($listId <= 0 || $name === '' || $categoryId <= 0) {
            http_response_code(400);
            echo json_encode([
                'error' => 'Valid list id, name, and category_id are required'
            ]);
            exit;
        }
        
        $updated = $listController->updateList(
            $userId,
            $listId,
            $categoryId,
            $name,
            $description
        );
        
        if (!$updated) {
            http_response_code(404);
            echo json_encode([
                'error' => 'List not found or access denied'
            ]);
            exit;
        }
        
        echo json_encode(['message' => 'List updated']);
        exit;
    }
    
    if ($method === 'PUT') {
        $listId = (int) ($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON body']);
            exit;
        }
        
        $name = trim((string) ($data['name'] ?? ''));
        $categoryId = (int) ($data['category_id'] ?? 0);
        $description = isset($data['description'])
        ? trim((string) $data['description'])
        : null;
        
        if ($listId <= 0 || $name === '' || $categoryId <= 0) {
            http_response_code(400);
            echo json_encode([
                'error' => 'Valid list id, name, and category_id are required'
            ]);
            exit;
        }
        
        $updated = $listController->updateList(
            $userId,
            $listId,
            $categoryId,
            $name,
            $description
        );
        
        if (!$updated) {
            http_response_code(404);
            echo json_encode([
                'error' => 'List not found or access denied'
            ]);
            exit;
        }
        
        echo json_encode(['message' => 'List updated']);
        exit;
    }
    
    if ($method === 'DELETE') {
        $listId = (int) ($_GET['id'] ?? 0);
        
        if ($listId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid list id is required']);
            exit;
        }
        
        $deleted = $listController->deleteList($userId, $listId);
        
        if (!$deleted) {
            http_response_code(404);
            echo json_encode([
                'error' => 'List not found or access denied'
            ]);
            exit;
        }
        
        echo json_encode(['message' => 'List deleted']);
        exit;
    }
    
    header('Allow: GET, POST, PUT, PATCH, DELETE');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'A server error occurred']);
}
