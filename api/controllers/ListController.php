<?php

require_once __DIR__ . '/../config/Database.php';

class ListController
{
    private PDO $db;
    
    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }
    
    public function getUserLists(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT l.id, l.category_id, c.name AS category_name,
            l.name, l.description, l.created_at, l.updated_at
            FROM lists l
            LEFT JOIN categories c ON c.id = l.category_id
            WHERE l.owner_id = :owner_id
            ORDER BY l.created_at DESC"
        );
        
        $stmt->execute(['owner_id' => $userId]);
        $lists = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!$lists) {
            return [];
        }
        
        $itemsStmt = $this->db->prepare(
            "SELECT i.id, i.list_id, i.name, i.status
            FROM items i
            WHERE i.list_id = :list_id
            ORDER BY i.id"
        );
        
        foreach ($lists as &$list) {
            $itemsStmt->execute(['list_id' => $list['id']]);
            $list['items'] = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($list);
        
        return $lists;
    }
    
    public function createList(
        int $userId,
        int $categoryId,
        string $name,
        ?string $description,
        array $items
    ): int {
        $this->db->beginTransaction();
        
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO lists (owner_id, category_id, name, description)
            VALUES (:owner_id, :category_id, :name, :description)"
            );
            
            $stmt->execute([
                'owner_id' => $userId,
                'category_id' => $categoryId,
                'name' => $name,
                'description' => $description
            ]);
            
            $listId = (int) $this->db->lastInsertId();
            
            $itemStmt = $this->db->prepare(
                "INSERT INTO items (list_id, name, status)
            VALUES (:list_id, :name, 'Pending')"
            );
            
            foreach ($items as $item) {
                $itemName = trim((string) $item);
                
                if ($itemName !== '') {
                    $itemStmt->execute([
                        'list_id' => $listId,
                        'name' => $itemName
                    ]);
                }
            }
            
            $this->db->commit();
            return $listId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            throw $e;
        }
    }
    
    public function updateList(
        int $userId,
        int $listId,
        int $categoryId,
        string $name,
        ?string $description
    ): bool {
        $stmt = $this->db->prepare(
            "UPDATE lists
            SET category_id = :category_id,
            name = :name,
            description = :description
            WHERE id = :id AND owner_id = :owner_id"
        );
        
        $stmt->execute([
            'category_id' => $categoryId,
            'name' => $name,
            'description' => $description,
            'id' => $listId,
            'owner_id' => $userId
        ]);
        
        // Check existence too, because rowCount() can be zero if values did not change.
        $check = $this->db->prepare(
            "SELECT id FROM lists WHERE id = :id AND owner_id = :owner_id"
        );
        $check->execute([
            'id' => $listId,
            'owner_id' => $userId
        ]);
        
        return (bool) $check->fetchColumn();
    }
    
    public function updateItemStatus(
        int $userId,
        int $itemId,
        string $status
    ): bool {
        if (!in_array($status, ['Pending', 'Completed', 'Overdue'], true)) {
            return false;
        }
        
        $check = $this->db->prepare(
            "SELECT i.id
            FROM items i
            INNER JOIN lists l ON l.id = i.list_id
            WHERE i.id = :item_id AND l.owner_id = :owner_id"
        );
        
        $check->execute([
            'item_id' => $itemId,
            'owner_id' => $userId
        ]);
        
        if (!$check->fetchColumn()) {
            return false;
        }
        
        $stmt = $this->db->prepare(
            "UPDATE items
            SET status = :status
            WHERE id = :item_id"
        );
        
        $stmt->execute([
            'status' => $status,
            'item_id' => $itemId
        ]);
        
        return true;
    }
    
    public function deleteList(int $userId, int $listId): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM lists WHERE id = :id AND owner_id = :owner_id"
        );
        
        $stmt->execute([
            'id' => $listId,
            'owner_id' => $userId
        ]);
        
        return $stmt->rowCount() > 0;
    }
}
