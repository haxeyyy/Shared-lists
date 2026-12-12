<?php
    require_once __DIR__ . '/../config/Database.php';

    class CategoryController{
        private PDO $db;
        
        // Database connection
        public function __construct() {
            $this->db = Database::getInstance()->getConnection();
        }

        // Get all categories
        public function getCategories(int $userId): array{
            $stmt = $this->db->prepare("SELECT id, name, user_id 
                FROM categories 
                WHERE user_id IS NULL OR user_id = :user_id 
                ORDER BY user_id ASC, name ASC");
            $stmt->execute(['user_id' => $userId]);
            return $stmt->fetchAll();
        }

        // Create a new custom category for a logged-in user
        public function createCategory(int $userId, string $name): int{
            $stmt = $this->db->prepare("INSERT INTO categories (name, user_id) VALUES (:name, :user_id)");
            $stmt->execute(['name' => trim($name), 'user_id' => $userId]);
            return (int)$this->db->lastInsertId();
        }

        // Update category
        public function updateCategory(int $userId, int $categoryId, string $name): bool{
            $stmt = $this->db->prepare("UPDATE categories SET name = :name 
            WHERE id = :id AND user_id = :user_id");
            $stmt->execute([
                'name' => trim($name),
                'id' => $categoryId,
                'user_id' => $userId
            ]);
            return $stmt->rowCount() > 0;
        }

        // Delete category
        public function deleteCategory(int $userId, int $categoryId): bool{
            $stmt = $this->db->prepare("DELETE FROM categories WHERE user_id = :user_id AND id = :id");
            $stmt->execute(['user_id' => $userId, 'id' => $categoryId]);
            return $stmt->rowCount() > 0;
        }

    }

?>