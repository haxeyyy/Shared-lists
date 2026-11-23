<?php
    require_once __DIR__ ."/../config/Database.php";

    class ListController{
        private PDO $db;


        public function __construct()
        {
            $this->db = Database::getInstance()->getConnection();
        }

        public function getUserLists(int $userId): array{
            $stmt = $this->db->prepare("SELECT id, category_id, name, description, created_at, updated_at FROM lists WHERE owner_id = :owner_id ORDER BY created_at DESC");
            $stmt->execute(['owner_id' => $userId]);
            return $stmt->fetchAll();
        }
        public function createList(int $userId, int $categoryId, string $name, ?string $description = null): int{
            $stmt = $this->db->prepare("INSERT INTO lists (owner_id, category_id, name, description) VALUES (:owner_id, :category_id, :name, :description)");
            $stmt->execute(['owner_id' => $userId, 'category_id' => $categoryId, 'name' => $name, 'description' => $description]);
            return (int)$this->db->lastInsertId();
        } 

        public function updateList(int $userId, int $listId, int $categoryId, string $name, ?string $description = null): bool{
            $stmt = $this->db->prepare("UPDATE lists SET category_id = :category_id, name = :name, description = :description WHERE id = :id AND owner_id = :owner_id");
            $stmt->execute(['category_id' => $categoryId, 'name' => $name, 'description' => $description, 'id' => $listId, 'owner_id' => $userId]);
            return $stmt->rowCount() > 0;
        }

        public function deleteList(int $userId, int $listId): bool{
            $stmt = $this->db->prepare("DELETE FROM lists WHERE id = :id AND owner_id = :owner_id");
            $stmt->execute(['id' => $listId, 'owner_id' => $userId]);
            return $stmt->rowCount() > 0;
        }
    
    
        }



?>