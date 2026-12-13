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

    // Fetch items by special view (my, calendar) or for a specific list with filters
    if($method === 'GET'){
        $view = isset($_GET['view']) ? trim($_GET['view']) : '';

        if ($view === 'my') {
            $items = $itemController->getMyItems($userId);
            echo json_encode(['items' => $items]);
            exit;
        }

        if ($view === 'calendar') {
            $from = isset($_GET['from']) ? trim($_GET['from']) : '';
            $to = isset($_GET['to']) ? trim($_GET['to']) : '';

            // Validate YYYY-MM-DD date format
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                http_response_code(400);
                echo json_encode(['error' => 'Valid from and to dates (YYYY-MM-DD) are required']);
                exit;
            }

            $items = $itemController->getCalendarItems($userId, $from, $to);
            echo json_encode(['items' => $items]);
            exit;
        }

        $listId = isset($_GET['list_id']) ? (int)$_GET['list_id'] : 0;

        if($listId <= 0){
            http_response_code(400);
            echo json_encode(['error' => 'Valid list_id is required']);
            exit;
        }

        // Optional filters inside a list
        $status = isset($_GET['status']) && in_array($_GET['status'], ['Pending', 'Completed', 'Overdue'], true)
            ? $_GET['status'] : null;
        $priority = isset($_GET['priority']) && in_array($_GET['priority'], ['Low', 'Medium', 'High'], true)
            ? $_GET['priority'] : null;
        $assignedTo = isset($_GET['assigned_to']) && trim($_GET['assigned_to']) !== ''
            ? trim($_GET['assigned_to']) : null;

        $items = $itemController->getListItems($userId, $listId, $status, $priority, $assignedTo);

        if($items === null){
            http_response_code(403);
            echo json_encode(['error' => 'Access denied or list not found']);
            exit;
        }

        echo json_encode(['items' => $items]);
        exit;
    }
    
    // Create a new item or merge an item
    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        $listId = isset($data['list_id']) ? (int)$data['list_id'] : 0;
        $name = trim($data['name'] ?? '');
        $quantity = isset($data['quantity']) ? (float)$data['quantity'] : 1.00;
        $unit = isset($data['unit']) && trim($data['unit']) !== '' ? trim($data['unit']) : 'pcs';
        $description = isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null;
        $priority = $data['priority'] ?? 'Medium';
        $status = $data['status'] ?? 'Pending';
        $dueDate = isset($data['due_date']) && trim($data['due_date']) !== '' ? trim($data['due_date']) : null;
        $notes = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;
        $assignedToUserId = isset($data['assigned_to_user_id']) && $data['assigned_to_user_id'] !== '' ? (int)$data['assigned_to_user_id'] : null;
        $isRecurring = !empty($data['is_recurring']) ? 1 : 0;
        $recurringFrequency = $data['recurring_frequency'] ?? null;

        // Validate priority, status, and recurring frequency
        $allowedPriorities = ['Low', 'Medium', 'High'];
        if (!in_array($priority, $allowedPriorities, true)) {
            $priority = 'Medium';
        }

        $allowedStatuses = ['Pending', 'Completed'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Pending';
        }

        $allowedFrequencies = ['Daily', 'Weekly', 'Monthly'];
        if ($isRecurring === 1 && !in_array($recurringFrequency, $allowedFrequencies, true)) {
            $recurringFrequency = 'Weekly';
        }

        if ($listId <= 0 || $name === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Valid list_id and item name are required']);
            exit;
        }

        $result = $itemController->createItem(
            $userId, $listId, $name, $quantity, $unit, $description, 
            $priority, $dueDate, $notes, $assignedToUserId, $isRecurring, $recurringFrequency, $status
        );

        // Return 200 if merged into an existing item, 201 if newly created
        if ($result === null) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied or list not found']);
        } elseif ($result['merged']) {
            http_response_code(200);
            echo json_encode(['message' => 'Item quantity merged', 'id' => $result['id'], 'merged' => true]);
        } elseif ($result['id'] > 0) {
            http_response_code(201);
            echo json_encode(['message' => 'Item created', 'id' => $result['id']]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create item']);
        }
        exit;
    }

    // Update an existing item
    if ($method === 'PUT' || $method === 'PATCH') {
        $itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $quantity = isset($data['quantity']) ? (float)$data['quantity'] : 1.00;
        $unit = isset($data['unit']) && trim($data['unit']) !== '' ? trim($data['unit']) : 'pcs';
        $description = isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null;
        $priority = $data['priority'] ?? 'Medium';
        $status = $data['status'] ?? 'Pending';
        $dueDate = isset($data['due_date']) && trim($data['due_date']) !== '' ? trim($data['due_date']) : null;
        $notes = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;
        $assignedToUserId = isset($data['assigned_to_user_id']) && $data['assigned_to_user_id'] !== '' ? (int)$data['assigned_to_user_id'] : null;
        $isRecurring = !empty($data['is_recurring']) ? 1 : 0;
        $recurringFrequency = $data['recurring_frequency'] ?? null;
        $clientUpdatedAt = isset($data['updated_at']) && trim($data['updated_at']) !== '' ? trim($data['updated_at']) : null;

        // Validate priority, status, and recurring frequency
        $allowedPriorities = ['Low', 'Medium', 'High'];
        if (!in_array($priority, $allowedPriorities, true)) {
            $priority = 'Medium';
        }

        $allowedStatuses = ['Pending', 'Completed', 'Overdue'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Pending';
        }

        $allowedFrequencies = ['Daily', 'Weekly', 'Monthly'];
        if ($isRecurring === 1 && !in_array($recurringFrequency, $allowedFrequencies, true)) {
            $recurringFrequency = 'Weekly';
        }

        if ($itemId <= 0 || $name === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Valid item id and name are required']);
            exit;
        }

        $result = $itemController->updateItem(
            $userId, $itemId, $name, $quantity, $unit, $description, 
            $priority, $status, $dueDate, $notes, $assignedToUserId, $isRecurring, $recurringFrequency, $clientUpdatedAt
        );

        // Return 200 on success, 409 on concurrent edit conflict, or 403 if denied
        if ($result === 'updated') {
            http_response_code(200);
            echo json_encode(['message' => 'Item updated']);
        } elseif ($result === 'conflict') {
            http_response_code(409);
            echo json_encode(['error' => 'Item was modified by another user. Please refresh.']);
        } else {
            http_response_code(403);
            echo json_encode(['error' => 'Item not found or access denied']);
        }
        exit;
    }

    // Delete an item by ID or decrement its quantity
    if ($method === 'DELETE') {
        $itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

        if ($itemId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid item id is required']);
            exit;
        }

        $quantityToRemove = null;
        if (isset($_GET['quantity']) && $_GET['quantity'] !== '') {
            if (!is_numeric($_GET['quantity']) || (float)$_GET['quantity'] <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Quantity to remove must be a positive number']);
                exit;
            }
            $quantityToRemove = (float)$_GET['quantity'];
        }

        $result = $itemController->deleteItem($userId, $itemId, $quantityToRemove);

        if ($result === null) {
            http_response_code(403);
            echo json_encode(['error' => 'Item not found or access denied']);
            exit;
        }

        http_response_code(200);
        echo json_encode([
            'message' => $result['deleted'] ? 'Item deleted' : 'Item quantity decreased',
            'deleted' => $result['deleted'],
            'remaining_quantity' => $result['remaining_quantity']
        ]);
        exit;
    }

    // Reject unsupported HTTP methods
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
?>