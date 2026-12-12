<?php
    // Set response headers for JSON REST API and CORS
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    // Handle browser OPTIONS requests
    if($_SERVER['REQUEST_METHOD'] === 'OPTIONS'){
        http_response_code(200);
        exit;
    }

    require_once __DIR__ . '/controllers/AuthController.php';

    // Read HTTP method and requested action from query string
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';
    $authController = new AuthController();
    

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
    
    
    // Route request to the matching authentication method
    switch ($action) {
        case 'register':
            // Require POST and JSON body for new account registration
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['error' => 'Method Not Allowed. Use POST.']);
                exit;
            }
            $authController->register($getJsonBody());
            break;

        case 'login':
            // Require POST and JSON body for user login
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['error' => 'Method Not Allowed. Use POST.']);
                exit;
            }
            $authController->login($getJsonBody());
            break;

        case 'logout':
            // Require POST to destroy the active session
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['error' => 'Method Not Allowed. Use POST.']);
                exit;
            }
            $authController->logout();
            break;

        case 'me':
            // Require GET to check current logged-in user
            if ($method !== 'GET') {
                http_response_code(405);
                echo json_encode(['error' => 'Method Not Allowed. Use GET.']);
                exit;
            }
            $authController->me();
            break;

        default:
            // Reject unknown or missing action parameter
            http_response_code(400);
            echo json_encode(['error' => 'Invalid or missing action. Use ?action=register, login, logout, or me']);
            break;
   }