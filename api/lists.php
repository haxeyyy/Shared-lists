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
   

    require_once __DIR__ . "/controllers/ListController.php";
    if(!isset($_SESSION['user_id'])){
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }



    // Read logged-in user ID and initialize controller 
    $userId = (int)$_SESSION['user_id'];
    $listController = new ListController();
    $method = $_SERVER['REQUEST_METHOD'];

    // Handle GET request with optional ?category_id= and ?search= filters
    if($method === 'GET'){
        $categoryId = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id']: null;
        $search = isset($_GET['search']) ? trim($_GET['search']): null;
        $lists = $listController->getUserLists($userId, $categoryId, $search);
        echo json_encode(['lists' => $lists]);
        exit;
   }

    // Handle POST request to create a new list
    if($method === 'POST'){
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $categoryId = isset($data['category_id']) ? (int)$data['category_id'] : 0;
        $description = isset ($data['description']) ? trim($data['description']) : null;

        // Validate required fields
        if($name === '' || $categoryId <= 0){
            http_response_code(400);
            echo json_encode(['error' => 'List name and category_id are required']);
            exit;
        }

        // Save new list in database
        $newListId = $listController->createList($userId, $categoryId, $name, $description);
        if($newListId){
            http_response_code(201);
            echo json_encode(['message' => 'List created', 'id' => $newListId]);
        }else{
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create list']);
        }
        exit;
    }

    // Handle PATCH/PUT request to update list details
    if($method === 'PATCH' || $method === 'PUT'){
        $listId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $categoryId = isset($data['category_id']) ? (int)$data['category_id'] : 0;
        $description = isset($data['description']) ? trim($data['description']) : null;

        // Validate list ID and required fields
        if($listId <= 0 || $name === '' || $categoryId <= 0){
            http_response_code(400);
            echo json_encode(['error' => 'Valid list id, name and category_id are required']);
            exit;
        }
    

    // Update list in database
    $updated = $listController->updateList($userId, $listId, $categoryId, $name, $description);
    
    if($updated){
        http_response_code(200);
        echo json_encode(['message' => 'List updated']);
    }else{
        http_response_code(404);
        echo json_encode(['error' => 'List not found or access denied']);
    }
    exit;
    }

    // Handle DELETE request to remove a list
    if($method === 'DELETE'){
        $listId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        
        // Validate list ID
        if($listId <= 0){
            http_response_code(400);
            echo json_encode(['error' => 'Valid list id is required']);
            exit;
        }

        // Delete list from database
        $deleted = $listController->deleteList($userId, $listId);

        if($deleted){
            http_response_code(200);
            echo json_encode(['message' => 'List deleted']);
        }else{
            http_response_code(404);
            echo json_encode(['error' => 'List not found or access denied']);
        }
        exit;
    }

    // Reject unsupported HTTP methods
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
?>