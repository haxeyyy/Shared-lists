<?php
    // Set response headers for JSON REST API and CORS
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    // Handle browser OPTIONS requests
    if($_SERVER['REQUEST_METHOD'] === 'OPTIONS'){
        http_response_code(200);
        exit;
    }

    // Start session and verify logged-in user
    session_start();
    
    require_once __DIR__ . "/controllers/ItemController.php";

    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    $userId = (int)$_SESSION['user_id'];
    $itemController = new ItemController();
    $method = $_SERVER['REQUEST_METHOD'];

    if($method === 'GET'){
        $listId = isset($_GET['list_id']) ? (int)$_GET['list_id'] : 0;

        if($listId <= 0){
            http_response_code(400);
            echo json_encode(['error' => 'Valid list_id is required']);
            exit;
        }

        $items = $itemController->getListItems($userId, $listId);

        if($items === null){
            http_response_code(403);
            echo json_encode(['error' => 'Access denied or list not found']);
            exit;
        }

        echo json_encode(['items' => $items]);
        exit;
    }


    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        $listId = isset($data['list_id']) ? (int)$data['list_id'] : 0;
        $name = trim($data['name'] ?? '');
        $quantity = isset($data['quantity']) ? (float)$data['quantity'] : 1.00;
        $unit = isset($data['unit']) && trim($data['unit']) !== '' ? trim($data['unit']) : 'pcs';
        $description = isset($data['description']) ? trim($data['description']) : null;
        $priority = $data['priority'] ?? 'Medium';

        $allowedPriorities = ['Low', 'Medium', 'High'];
        if (!in_array($priority, $allowedPriorities, true)) {
            $priority = 'Medium';
        }

        if ($listId <= 0 || $name === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Valid list_id and item name are required']);
            exit;
        }

        $newItemId = $itemController->createItem($userId, $listId, $name, $quantity, $unit, $description, $priority);

        if ($newItemId === null) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied or list not found']);
        } elseif ($newItemId > 0) {
            http_response_code(201);
            echo json_encode(['message' => 'Item created', 'id' => $newItemId]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create item']);
        }
        exit;
}

    if ($method === 'PUT' || $method === 'PATCH') {
        $itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $quantity = isset($data['quantity']) ? (float)$data['quantity'] : 1.00;
        $unit = isset($data['unit']) && trim($data['unit']) !== '' ? trim($data['unit']) : 'pcs';
        $description = isset($data['description']) ? trim($data['description']) : null;
        $priority = $data['priority'] ?? 'Medium';
        $status = $data['status'] ?? 'Pending';

        $allowedPriorities = ['Low', 'Medium', 'High'];
        if (!in_array($priority, $allowedPriorities, true)) {
            $priority = 'Medium';
        }

        $allowedStatuses = ['Pending', 'Completed', 'Overdue'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Pending';
        }

        if ($itemId <= 0 || $name === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Valid item id and name are required']);
            exit;
        }

        $updated = $itemController->updateItem($userId, $itemId, $name, $quantity, $unit, $description, $priority, $status);

        if ($updated) {
            http_response_code(200);
            echo json_encode(['message' => 'Item updated']);
        } else {
            http_response_code(403);
            echo json_encode(['error' => 'Item not found or access denied']);
        }
        exit;
    }

    if ($method === 'DELETE') {
        $itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

        if ($itemId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid item id is required']);
            exit;
        }

        $deleted = $itemController->deleteItem($userId, $itemId);

        if ($deleted) {
            http_response_code(200);
            echo json_encode(['message' => 'Item deleted']);
        } else {
            http_response_code(403);
            echo json_encode(['error' => 'Item not found or access denied']);
        }
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
?>