<?php
    require_once __DIR__ ."/../config/Database.php";

    // Database connection
    class ListController{
        private PDO $db;


        public function __construct()
        {
            $this->db = Database::getInstance()->getConnection();
        }

        // Get all lists for a user
        public function getUserLists(int $userId, ?int $categoryId = null, ?string $search = null): array{
            $sql = "SELECT 
                 l.id, l.category_id, c.name AS category_name, l.name, l.description, l.created_at, l.updated_at 
                FROM lists l LEFT JOIN categories c ON l.category_id = c.id WHERE l.owner_id = :owner_id";
        
            // Start parameters
            $parameters = ['owner_id' => $userId];

            // Filter by category ID if provided
            if($categoryId != null && $categoryId > 0){
                $sql .= " AND l.category_id = :category_id";
                $parameters['category_id'] = $categoryId;
            }

            // Filter by search query in list name or description if provided
            if($search !== null && trim($search) !== ''){
                $sql .= " AND (l.name LIKE :search_name OR l.description LIKE :search_desc)";
                $searchTerm = '%' . trim($search) . '%';
                $parameters['search_name'] = $searchTerm;
                $parameters['search_desc'] = $searchTerm;
            }

            $sql .= " ORDER BY l.created_at DESC";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($parameters);
            return $stmt->fetchAll();

        }

        // Create a list
        public function createList(int $userId, int $categoryId, string $name, ?string $description = null): int{
            $stmt = $this->db->prepare("INSERT INTO lists (owner_id, category_id, name, description) VALUES (:owner_id, :category_id, :name, :description)");
            $stmt->execute(['owner_id' => $userId, 'category_id' => $categoryId, 'name' => $name, 'description' => $description]);
            return (int)$this->db->lastInsertId();
        } 

        // Update a list
        public function updateList(int $userId, int $listId, int $categoryId, string $name, ?string $description = null): bool{
            $stmt = $this->db->prepare("UPDATE lists SET category_id = :category_id, name = :name, description = :description WHERE id = :id AND owner_id = :owner_id");
            $stmt->execute(['category_id' => $categoryId, 'name' => $name, 'description' => $description, 'id' => $listId, 'owner_id' => $userId]);
            return $stmt->rowCount() > 0;
        }

        // Delete a list
        public function deleteList(int $userId, int $listId): bool{
            $stmt = $this->db->prepare("DELETE FROM lists WHERE id = :id AND owner_id = :owner_id");
            $stmt->execute(['id' => $listId, 'owner_id' => $userId]);
            return $stmt->rowCount() > 0;
        }
    
    
    }
?>