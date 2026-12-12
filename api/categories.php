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
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized. Please log in.']);
        exit;
    }

    require_once __DIR__ . '/controllers/CategoryController.php';

    // Read user ID, HTTP method and initialize controller
    $userId = (int)$_SESSION['user_id'];
    $method = $_SERVER['REQUEST_METHOD'];
    $categoryController = new CategoryController();

    // Helper function to read and validate JSON body when required
    $getJsonBody = function(): array{
        $data = json_decode(file_get_contents('php://input'), true);
        if(!is_array($data)){
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON payload']);
            exit;
        }
        return $data;
    };


    // Route request based on HTTP method
    switch ($method){
        case 'GET':
            // Get all categories
            $categories = $categoryController->getCategories($userId);
            http_response_code(200);
            echo json_encode(['categories' => $categories]);
            break;
        case 'POST':
            // Validate name and create a new custom category
            $data = $getJsonBody();
            $name = trim($data['name'] ?? '');

            if($name === ''){
                http_response_code(400);
                echo json_encode(['error' => 'Category name is required']);
                exit;
            }

            $newId = $categoryController->createCategory($userId, $name);
            http_response_code(201);
            echo json_encode([
                'message' => 'Category created successfully',
                'category_id' => $newId
            ]);
            break;



        case 'PUT':
        case 'PATCH':
            // Validate ID and new name, then update user cateogry
            $categoryId = isset($_GET['id']) ? (int)$_GET['id']: 0;
            $data = $getJsonBody();
            $name = trim($data['name'] ?? '');

            if($categoryId <= 0 || $name === ''){
                http_response_code(400);
                echo json_encode(['error' => 'Valid category ID and name are required']);
                exit;
            }

            $updated = $categoryController->updateCategory($userId, $categoryId, $name);
            if(!$updated){
                http_response_code(404);
                echo json_encode(['error' => 'Category not found or no changes made']);
                exit;
            }

            // Return 200 OK and stop switch execution before DELETE
            http_response_code(200);
            echo json_encode(['message' => 'Category updated successfully']);
            break;


        case 'DELETE':
            // Validate ID and delete user category
            $categoryId = isset($_GET['id']) ? (int)$_GET['id']: 0;

            if($categoryId <= 0){
                http_response_code(400);
                echo json_encode(['error' => 'Valid category ID is required']);
                exit;
            }

            $deleted = $categoryController->deleteCategory($userId, $categoryId);
            if(!$deleted){
                http_response_code(404);
                echo json_encode(['error' => 'Category not found or access denied']);
                exit;
            }

            http_response_code(200);
            echo json_encode(['message' => 'Category deleted successfully']);
            break;


        default:
            // Reject unsupported HTTP methods
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            break;
    }

?>