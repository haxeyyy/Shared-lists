<?php
    session_start();
    header('Content-Type: application/json; charset=utf-8');
    require_once __DIR__ . "/controllers/ListController.php";
    if(!isset($_SESSION['user_id'])){
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    $userId = (int)$_SESSION['user_id'];
    $listController = new ListController();
    $method = $_SERVER['REQUEST_METHOD'];

   if($method === 'GET'){
    $lists = $listController->getUserLists($userId);
    echo json_encode(['lists' => $lists]);
    exit;
   }

   if($method === 'POST'){
    $data = json_decode(file_get_contents('php://input'), true);
    $name = trim($data['name'] ?? '');
    $categoryId = isset($data['category_id']) ? (int)$data['category_id'] : 0;
    $description = isset ($data['description']) ? trim($data['description']) : null;

    if($name === '' || $categoryId <= 0){
        http_response_code(400);
        echo json_encode(['error' => 'List name and category_id are required']);
        exit;
    }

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

   if($method === 'PATCH' || $method === 'PUT'){
    $listId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $data = json_decode(file_get_contents('php://input'), true);
    $name = trim($data['name'] ?? '');
    $categoryId = isset($data['category_id']) ? (int)$data['category_id'] : 0;
    $description = isset($data['description']) ? trim($data['description']) : null;

    if($listId <= 0 || $name === '' || $categoryId <= 0){
        http_response_code(400);
        echo json_encode(['error' => 'Valid list id, name and category_id are required']);
        exit;
    }
   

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

   if($method === 'DELETE'){
    $listId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if($listId <= 0){
        http_response_code(400);
        echo json_encode(['error' => 'Valid list id is required']);
        exit;
    }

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


   http_response_code(405);
   echo json_encode(['error' => 'Method not allowed']);
   exit;
?>