<?php
    require_once __DIR__ ."/../config/Database.php";

    class ItemController{
        private PDO $db;

        public function __construct()
        {
            $this->db = Database::getInstance()->getConnection();
        }

        private function getUserRoleOnList(int $userId, int $listId): ?string{
            $stmt = $this->db->prepare("SELECT owner_id FROM lists WHERE id = :list_id");
            $stmt->execute(['list_id' => $listId]);
            $list = $stmt->fetch();

            if(!$list){
                return null;
            }

            if((int)$list['owner_id'] === $userId) {
                return 'owner';
            }

            $stmt = $this->db->prepare("SELECT role FROM list_collaborators WHERE list_id = :list_id AND user_id = :user_id");
            $stmt->execute(['list_id' => $listId, 'user_id' => $userId]);
            $collab = $stmt->fetch();

            return $collab ? $collab['role'] : null;
        }

        public function getListItems(int $userId, int $listId): ?array {
            $role = $this->getUserRoleOnList($userId, $listId);
            if (!$role) {
                return null;
            }

            $stmt = $this->db->prepare(
                "SELECT id, list_id, assigned_to_user_id, name, description, quantity, unit, priority, status, due_date, notes, created_at, updated_at 
                FROM items 
                WHERE list_id = :list_id 
                ORDER BY (status = 'Completed') ASC, created_at DESC"
            );
            $stmt->execute(['list_id' => $listId]);
            return $stmt->fetchAll();
        }

        public function createItem(int $userId, int $listId, string $name, float $quantity = 1.00, string $unit = 'pcs', ?string $description = null, string $priority = 'Medium'): ?int {
            $role = $this->getUserRoleOnList($userId, $listId);
            if ($role !== 'owner' && $role !== 'editor') {
                return null;
            }

            $stmt = $this->db->prepare(
                "INSERT INTO items (list_id, name, description, quantity, unit, priority, status) 
                VALUES (:list_id, :name, :description, :quantity, :unit, :priority, 'Pending')"
            );
            $stmt->execute([
                'list_id' => $listId,
                'name' => $name,
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'priority' => $priority
            ]);
            return (int)$this->db->lastInsertId();
        }

        public function updateItem(int $userId, int $itemId, string $name, float $quantity, string $unit, ?string $description, string $priority, string $status): bool {
            $stmt = $this->db->prepare("SELECT list_id FROM items WHERE id = :item_id");
            $stmt->execute(['item_id' => $itemId]);
            $item = $stmt->fetch();

            if(!$item){
                return false;
            }

            $role = $this->getUserRoleOnList($userId, (int)$item['list_id']);
            if($role !== 'owner' && $role !== 'editor'){
                return false;
            }

            $stmt = $this->db->prepare("UPDATE items 
                SET name = :name, description = :description, quantity = :quantity, unit = :unit, priority = :priority, status = :status 
                WHERE id = :item_id"
            );

            return $stmt->execute([
                'name' => $name,
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'priority' => $priority,
                'status' => $status,
                'item_id' => $itemId
            ]);
        }

        public function deleteItem(int $userId, int $itemId): bool{
            $stmt = $this->db->prepare("SELECT list_id FROM items WHERE id = :item_id");
            $stmt->execute(['item_id' => $itemId]);
            $item = $stmt->fetch();

            if(!$item){
                return false;
            }

            $role = $this->getUserRoleOnList($userId, (int)$item['list_id']);
            if($role !== 'owner' && $role !== 'editor'){
                return false;
            }

            $stmt = $this->db->prepare("DELETE FROM items WHERE id = :item_id");
            $stmt->execute(['item_id' => $itemId]);
            return $stmt->rowCount() > 0;

        }

    }

?>
