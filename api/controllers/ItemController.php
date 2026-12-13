<?php
    require_once __DIR__ ."/../config/Database.php";

    class ItemController{
        private PDO $db;

        // Database connection
        public function __construct()
        {
            $this->db = Database::getInstance()->getConnection();
        }

        // Check user's roles on a given list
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

            // Otherwise check if the user is an accepted collaborator on this list
            $stmt = $this->db->prepare("SELECT role FROM list_collaborators WHERE list_id = :list_id AND user_id = :user_id");
            $stmt->execute(['list_id' => $listId, 'user_id' => $userId]);
            $collab = $stmt->fetch();

            return $collab ? $collab['role'] : null;
        }


        // Escalate overdue items and raise their priority
        private function escalateOverdueItems(int $listId): void{
            $stmt = $this->db->prepare(
                "UPDATE items 
                 SET status = 'Overdue',
                     priority = CASE priority
                         WHEN 'Low' THEN 'Medium'
                         WHEN 'Medium' THEN 'High'
                         ELSE 'High'
                     END
                 WHERE list_id = :list_id 
                   AND status = 'Pending' 
                   AND due_date IS NOT NULL 
                   AND due_date < NOW()"
            );
            $stmt->execute(['list_id' => $listId]);
        }

        // Get all items from a specific list with optional filters
        public function getListItems(int $userId, int $listId, ?string $status = null, ?string $priority = null, ?string $assignedTo = null): ?array {
            // Verify user has access to the list
            $role = $this->getUserRoleOnList($userId, $listId);
            if (!$role) {
                return null;
            }

            // Escalate any overdue items before fetching the list
            $this->escalateOverdueItems($listId);

            // Build dynamic WHERE conditions based on active query filters
            $conditions = ["list_id = :list_id"];
            $parameters = ['list_id' => $listId];

            if ($status !== null) {
                $conditions[] = "status = :status";
                $parameters['status'] = $status;
            }

            if ($priority !== null) {
                $conditions[] = "priority = :priority";
                $parameters['priority'] = $priority;
            }

            if ($assignedTo !== null) {
                if ($assignedTo === 'unassigned') {
                    $conditions[] = "assigned_to_user_id IS NULL";
                } elseif (ctype_digit($assignedTo)) {
                    $conditions[] = "assigned_to_user_id = :assigned_to";
                    $parameters['assigned_to'] = (int)$assignedTo;
                }
            }

            $whereClause = implode(' AND ', $conditions);

            // Fetch items sorted by completion status and creation date
            $stmt = $this->db->prepare(
                "SELECT id, list_id, assigned_to_user_id, name, description, quantity, unit, priority, status, 
                    due_date, notes, is_recurring, recurring_frequency, created_at, updated_at 
                FROM items 
                WHERE $whereClause 
                ORDER BY (status = 'Completed') ASC, created_at DESC"
            );
            $stmt->execute($parameters);
            return $stmt->fetchAll();
        }



        // Fetch all items assigned to the current user across accessible lists
        public function getMyItems(int $userId): array {
            // Escalate overdue items across all lists the user owns or collaborates on
            $stmt = $this->db->prepare(
                "UPDATE items i
                 JOIN lists l ON i.list_id = l.id
                 LEFT JOIN list_collaborators lc ON l.id = lc.list_id AND lc.user_id = :user_id
                 SET i.status = 'Overdue',
                     i.priority = CASE i.priority
                         WHEN 'Low' THEN 'Medium'
                         WHEN 'Medium' THEN 'High'
                         ELSE 'High'
                     END
                 WHERE (l.owner_id = :owner_id OR lc.user_id IS NOT NULL)
                   AND i.status = 'Pending'
                   AND i.due_date IS NOT NULL
                   AND i.due_date < NOW()"
            );
            $stmt->execute(['user_id' => $userId, 'owner_id' => $userId]);

            // Return assigned items joined with their parent list name
            $stmt = $this->db->prepare(
                "SELECT DISTINCT i.id, i.list_id, l.name AS list_name, i.assigned_to_user_id,
                        i.name, i.description, i.quantity, i.unit, i.priority, i.status,
                        i.due_date, i.notes, i.is_recurring, i.recurring_frequency,
                        i.created_at, i.updated_at
                 FROM items i
                 JOIN lists l ON i.list_id = l.id
                 LEFT JOIN list_collaborators lc ON l.id = lc.list_id AND lc.user_id = :user_id
                 WHERE i.assigned_to_user_id = :assigned_user_id
                   AND (l.owner_id = :owner_id OR lc.user_id IS NOT NULL)
                 ORDER BY (i.status = 'Completed') ASC, i.due_date IS NULL ASC, i.due_date ASC, i.created_at DESC"
            );
            $stmt->execute([
                'user_id' => $userId,
                'assigned_user_id' => $userId,
                'owner_id' => $userId
            ]);
            return $stmt->fetchAll();
        }

        // Fetch items with due dates in a given range across all accessible lists
        public function getCalendarItems(int $userId, string $fromDate, string $toDate): array {
            // Escalate overdue items across all lists the user owns or collaborates on
            $stmt = $this->db->prepare(
                "UPDATE items i
                 JOIN lists l ON i.list_id = l.id
                 LEFT JOIN list_collaborators lc ON l.id = lc.list_id AND lc.user_id = :user_id
                 SET i.status = 'Overdue',
                     i.priority = CASE i.priority
                         WHEN 'Low' THEN 'Medium'
                         WHEN 'Medium' THEN 'High'
                         ELSE 'High'
                     END
                 WHERE (l.owner_id = :owner_id OR lc.user_id IS NOT NULL)
                   AND i.status = 'Pending'
                   AND i.due_date IS NOT NULL
                   AND i.due_date < NOW()"
            );
            $stmt->execute(['user_id' => $userId, 'owner_id' => $userId]);

            // Return items falling within [fromDate, toDate] along with their parent list name
            $stmt = $this->db->prepare(
                "SELECT DISTINCT i.id, i.list_id, l.name AS list_name, i.assigned_to_user_id,
                        i.name, i.description, i.quantity, i.unit, i.priority, i.status,
                        i.due_date, i.notes, i.is_recurring, i.recurring_frequency,
                        i.created_at, i.updated_at
                 FROM items i
                 JOIN lists l ON i.list_id = l.id
                 LEFT JOIN list_collaborators lc ON l.id = lc.list_id AND lc.user_id = :user_id
                 WHERE (l.owner_id = :owner_id OR lc.user_id IS NOT NULL)
                   AND i.due_date IS NOT NULL
                   AND i.due_date >= :from_date
                   AND i.due_date <= :to_date
                 ORDER BY i.due_date ASC, (i.status = 'Completed') ASC"
            );
            $stmt->execute([
                'user_id' => $userId,
                'owner_id' => $userId,
                'from_date' => $fromDate . ' 00:00:00',
                'to_date' => $toDate . ' 23:59:59'
            ]);
            return $stmt->fetchAll();
        }


        // Create a new item or merge quantity
        public function createItem(int $userId, int $listId, string $name, float $quantity = 1.00, string $unit = 'pcs',
            ?string $description = null, string $priority = 'Medium', ?string $dueDate = null, ?string $notes = null,
            ?int $assignedToUserId = null,
            int $isRecurring = 0, ?string $recurringFrequency = null, string $status = 'Pending'): ?array{

            $role = $this->getUserRoleOnList($userId, $listId);
            if ($role !== 'owner' && $role !== 'editor') {
                return null;
            }

            // Normalize initial status (only Pending or Completed allowed on creation)
            $status = ($status === 'Completed') ? 'Completed' : 'Pending';

            // Smart deduplication: check if an item with the same name, unit, and status exists on this list
            $checkStmt = $this->db->prepare(
                "SELECT id, quantity FROM items WHERE list_id = :list_id 
                    AND status = :status AND LOWER(name) = LOWER(:name) AND LOWER(unit) = LOWER(:unit) LIMIT 1"
            );
            $checkStmt->execute([
                'list_id' => $listId,
                'status' => $status,
                'name' => $name,
                'unit' => $unit
            ]);
            $existing = $checkStmt->fetch();

            // Merge quantities instead of creating a duplicate item
            if($existing){
                $mergeStmt = $this->db->prepare("UPDATE items SET quantity = quantity + :quantity WHERE id = :id");
                $mergeStmt->execute([
                    'quantity' => $quantity,
                    'id' => (int)$existing['id']
                ]);

                return [
                    'id' => (int)$existing['id'],
                    'merged' => true
                ];
            }

            // Determine status based on due_date (only for Pending items)
            if($status === 'Pending' && $dueDate !== null && strtotime($dueDate) < time()){
                $status = 'Overdue';
            }

            // Insert new item into the database
            $stmt = $this->db->prepare(
                "INSERT INTO items (
                    list_id, assigned_to_user_id, name, description, quantity, unit, 
                    priority, status, due_date, notes, is_recurring, recurring_frequency
                ) VALUES (
                    :list_id, :assigned_to_user_id, :name, :description, :quantity, :unit, 
                    :priority, :status, :due_date, :notes, :is_recurring, :recurring_frequency
                )"
            );

            $stmt->execute([
                'list_id' => $listId,
                'assigned_to_user_id' => $assignedToUserId,
                'name' => $name,
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'priority' => $priority,
                'status' => $status,
                'due_date' => $dueDate,
                'notes' => $notes,
                'is_recurring' => $isRecurring,
                'recurring_frequency' => $isRecurring === 1 ? $recurringFrequency : null
            ]);

            return [
                'id' => (int)$this->db->lastInsertId(),
                'merged' => false
            ];

        }

        
        
        // Update an existing item, handling recurring schedules and concurrent edits
        public function updateItem(int $userId, int $itemId, string $name, float $quantity, string $unit, ?string $description,
            string $priority, string $status, ?string $dueDate = null, ?string $notes = null, ?int $assignedToUserId = null,
            int $isRecurring = 0, ?string $recurringFrequency = null, ?string $clientUpdatedAt = null): string {
            // Find the parent list and current timestamps of the item
            $stmt = $this->db->prepare("SELECT list_id, due_date, updated_at FROM items WHERE id = :item_id");
            $stmt->execute(['item_id' => $itemId]);
            $item = $stmt->fetch();

            if(!$item){
                return 'forbidden';
            }

            // Only owners and editors can update items
            $role = $this->getUserRoleOnList($userId, (int)$item['list_id']);
            if($role !== 'owner' && $role !== 'editor'){
                return 'forbidden';
            }

            // Reject update if the item was modified by someone else in the meantime
            if($clientUpdatedAt !== null && $item['updated_at'] !== $clientUpdatedAt){
                return 'conflict';
            }

            // Advance due_date and reset status to Pending when a recurring item is completed
            if($isRecurring === 1 && $status === 'Completed' && $recurringFrequency !== null){
                $baseDate = $dueDate ?? $item['due_date'] ?? date('Y-m-d H:i:s');
                $intervalMap = [
                    'Daily' => '+1 day',
                    'Weekly' => '+1 week',
                    'Monthly' => '+1 month'
                ];
                $interval = $intervalMap[$recurringFrequency] ?? '+1 week';
                $dueDate = date('Y-m-d H:i:s', strtotime($baseDate . ' ' . $interval));
                $status = 'Pending';
            } elseif ($status === 'Overdue' && ($dueDate === null || strtotime($dueDate) >= time())) {
                // Reset Overdue status to Pending if due_date was moved to the future or cleared
                $status = 'Pending';
            }

            // Update item fields in the database
            $stmt = $this->db->prepare("UPDATE items SET 
                    name = :name, description = :description, quantity = :quantity, unit = :unit, 
                    priority = :priority, status = :status, due_date = :due_date, notes = :notes,
                    assigned_to_user_id = :assigned_to_user_id, is_recurring = :is_recurring,
                    recurring_frequency = :recurring_frequency WHERE id = :item_id"
            );

            $success = $stmt->execute([
                'name' => $name,
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'priority' => $priority,
                'status' => $status,
                'due_date' => $dueDate,
                'notes' => $notes,
                'assigned_to_user_id' => $assignedToUserId,
                'is_recurring' => $isRecurring,
                'recurring_frequency' => $isRecurring === 1 ? $recurringFrequency : null,
                'item_id' => $itemId
            ]);

            return $success ? 'updated' : 'forbidden';
        }


        // Delete an item completely or decrement its quantity by a given amount
        public function deleteItem(int $userId, int $itemId, ?float $quantityToRemove = null): ?array {
            $stmt = $this->db->prepare("SELECT list_id, quantity FROM items WHERE id = :item_id");
            $stmt->execute(['item_id' => $itemId]);
            $item = $stmt->fetch();

            if (!$item) {
                return null;
            }

            $role = $this->getUserRoleOnList($userId, (int)$item['list_id']);
            if ($role !== 'owner' && $role !== 'editor') {
                return null;
            }

            $currentQuantity = (float)$item['quantity'];

            // Decrement quantity if a positive amount smaller than current quantity is specified
            if ($quantityToRemove !== null && $quantityToRemove > 0 && $currentQuantity > $quantityToRemove) {
                $newQuantity = $currentQuantity - $quantityToRemove;
                $stmt = $this->db->prepare("UPDATE items SET quantity = :quantity WHERE id = :item_id");
                $stmt->execute([
                    'quantity' => $newQuantity,
                    'item_id' => $itemId
                ]);

                return [
                    'deleted' => false,
                    'remaining_quantity' => $newQuantity
                ];
            }

            // Otherwise remove the item record completely
            $stmt = $this->db->prepare("DELETE FROM items WHERE id = :item_id");
            $stmt->execute(['item_id' => $itemId]);

            if ($stmt->rowCount() === 0) {
                return null;
            }

            return [
                'deleted' => true,
                'remaining_quantity' => 0
            ];
        }

    }

?>
