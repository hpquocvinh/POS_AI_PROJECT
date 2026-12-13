<?php

class IngredientModel {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?: Database::getInstance();
    }

    /**
     * Lấy danh sách danh mục nguyên liệu
     */
    public function getIngredientCategories() {
        $stmt = $this->db->query("SELECT id, category_name FROM categories WHERE type = 'ingredient' ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Đồng bộ lại tổng tồn kho KHẢ DỤNG (chỉ tính lô còn hạn) và ngày HSD gần nhất (FEFO)
     */
    public function syncBranchStockFromBatches($branchId, $ingredientId) {
        $bId = max(1, (int)$branchId);
        $iId = (int)$ingredientId;

        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(CASE WHEN expiry_date IS NULL OR expiry_date >= CURDATE() THEN remaining_qty ELSE 0 END), 0) AS valid_qty,
                   MIN(CASE WHEN remaining_qty > 0 AND (expiry_date IS NULL OR expiry_date >= CURDATE()) AND expiry_date IS NOT NULL THEN expiry_date ELSE NULL END) AS min_expiry
            FROM ingredient_batches
            WHERE branch_id = :b_id AND ingredient_id = :i_id AND status = 1
        ");
        $stmt->execute([':b_id' => $bId, ':i_id' => $iId]);
        $agg = $stmt->fetch(PDO::FETCH_OBJ);

        $validQty  = (float)($agg->valid_qty ?? 0);
        $minExpiry = $agg->min_expiry ?? null;

        $updBranch = $this->db->prepare("
            INSERT INTO branch_ingredient_stocks (branch_id, ingredient_id, stock_quantity, nearest_expiry_date)
            VALUES (:b_id, :i_id, :qty, :exp)
            ON DUPLICATE KEY UPDATE stock_quantity = VALUES(stock_quantity), nearest_expiry_date = VALUES(nearest_expiry_date)
        ");
        $updBranch->execute([
            ':b_id' => $bId,
            ':i_id' => $iId,
            ':qty'  => $validQty,
            ':exp'  => $minExpiry
        ]);

    }

    /**
     * Lấy danh sách nguyên liệu kèm tồn khả dụng, tồn quá hạn và cảnh báo FEFO
     */
    public function getAllIngredients($branchId = 0) {
        if ($branchId > 0) {
            $sql = "SELECT 
                        i.*,
                        c.category_name,
                        i.ingredient_name AS ingredient_name,
                        COALESCE(bis.stock_quantity, 0) AS stock_quantity,
                        bis.nearest_expiry_date AS nearest_expiry_date,
                        COALESCE((SELECT SUM(b.remaining_qty) FROM ingredient_batches b 
                                  WHERE b.ingredient_id = i.id AND b.branch_id = :b_exp 
                                    AND b.remaining_qty > 0 AND b.status = 1 
                                    AND b.expiry_date IS NOT NULL AND b.expiry_date < CURDATE()), 0) AS expired_qty,
                        (SELECT COUNT(*) FROM ingredient_batches b 
                         WHERE b.ingredient_id = i.id 
                           AND b.branch_id = :branch_id_count 
                           AND b.remaining_qty > 0 AND b.status = 1
                           AND b.expiry_date IS NOT NULL
                           AND b.expiry_date >= CURDATE()
                           AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
                        ) AS expiring_batches
                    FROM ingredients i
                    LEFT JOIN categories c ON c.id = i.category_id
                    LEFT JOIN branch_ingredient_stocks bis 
                        ON bis.ingredient_id = i.id AND bis.branch_id = :branch_id
                    ORDER BY CASE WHEN COALESCE(bis.stock_quantity, 0) > 0 THEN 0 ELSE 1 END ASC, ingredient_name ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':branch_id'       => $branchId,
                ':branch_id_count' => $branchId,
                ':b_exp'           => $branchId
            ]);
        } else {
            $sql = "SELECT 
                        i.*,
                        MAX(c.category_name) AS category_name,
                        i.ingredient_name AS ingredient_name,
                        COALESCE(SUM(bis.stock_quantity), 0) AS stock_quantity,
                        MIN(bis.nearest_expiry_date) AS nearest_expiry_date,
                        COALESCE((SELECT SUM(b.remaining_qty) FROM ingredient_batches b 
                                  WHERE b.ingredient_id = i.id AND b.remaining_qty > 0 AND b.status = 1 
                                    AND b.expiry_date IS NOT NULL AND b.expiry_date < CURDATE()), 0) AS expired_qty,
                        (SELECT COUNT(*) FROM ingredient_batches b 
                         WHERE b.ingredient_id = i.id 
                           AND b.remaining_qty > 0 AND b.status = 1
                           AND b.expiry_date IS NOT NULL
                           AND b.expiry_date >= CURDATE()
                           AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
                        ) AS expiring_batches
                    FROM ingredients i
                    LEFT JOIN categories c ON c.id = i.category_id
                    LEFT JOIN branch_ingredient_stocks bis ON bis.ingredient_id = i.id
                    GROUP BY i.id
                    ORDER BY CASE WHEN COALESCE(SUM(bis.stock_quantity), 0) > 0 THEN 0 ELSE 1 END ASC, ingredient_name ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Đếm số nguyên liệu dưới định mức hoặc có lô cận/quá hạn tại chi nhánh
     */
    public function countLowStockIngredients($branchId = 0) {
        if ($branchId > 0) {
            $stmt = $this->db->prepare("
                SELECT COUNT(*) FROM ingredients i
                LEFT JOIN branch_ingredient_stocks bis ON bis.ingredient_id = i.id AND bis.branch_id = :b_id
                WHERE i.status = 1 AND (COALESCE(bis.stock_quantity, 0) <= i.min_stock
                   OR (bis.nearest_expiry_date IS NOT NULL AND bis.nearest_expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)))
            ");
            $stmt->execute([':b_id' => $branchId]);
        } else {
            $stmt = $this->db->query("
                SELECT COUNT(*) FROM branch_ingredient_stocks bis
                INNER JOIN ingredients i ON i.id = bis.ingredient_id
                WHERE i.status = 1 AND (bis.stock_quantity <= i.min_stock
                   OR (bis.nearest_expiry_date IS NOT NULL AND bis.nearest_expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)))
            ");
        }
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lấy chi tiết 1 nguyên liệu kèm tồn kho riêng của chi nhánh đang chọn
     */
    public function getById($id, $branchId = 1) {
        $bId = max(1, (int)$branchId);
        $stmt = $this->db->prepare("
            SELECT i.*, 
                   i.ingredient_name AS ingredient_name,
                   COALESCE(bis.stock_quantity, 0) AS branch_stock_quantity,
                   bis.nearest_expiry_date AS branch_nearest_expiry
            FROM ingredients i
            LEFT JOIN branch_ingredient_stocks bis 
                ON bis.ingredient_id = i.id AND bis.branch_id = :b_id
            WHERE i.id = :id
        ");
        $stmt->execute([':id' => (int)$id, ':b_id' => $bId]);
        return $stmt->fetch(PDO::FETCH_OBJ);
    }

    /**
     * Kiểm tra trùng mã nguyên liệu
     */
    public function checkCodeExists($code, $excludeId = null) {
        $sql = "SELECT COUNT(*) FROM ingredients WHERE ingredient_code = :code";
        $params = [':code' => trim($code)];
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params[':exclude_id'] = (int)$excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** Kiểm tra trùng tên nguyên liệu, hỗ trợ loại trừ bản ghi đang chỉnh sửa. */
    public function checkNameExists($name, $excludeId = null) {
        $sql = "SELECT COUNT(*) FROM ingredients WHERE ingredient_name = :name2";
        $params = [':name2' => trim($name)];
        if ($excludeId !== null) {
            $sql .= " AND id <> :exclude_id";
            $params[':exclude_id'] = (int)$excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Lấy danh sách các lô hàng FEFO của 1 nguyên liệu tại chi nhánh
     */
    public function getBatchesByIngredient($branchId, $ingredientId) {
        $bId = max(1, (int)$branchId);
        $stmt = $this->db->prepare("
            SELECT * FROM ingredient_batches
            WHERE branch_id = :b_id AND ingredient_id = :i_id
            ORDER BY 
                CASE WHEN remaining_qty > 0 AND status = 1 THEN 0 ELSE 1 END ASC,
                CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC,
                expiry_date ASC,
                id ASC
        ");
        $stmt->execute([':b_id' => $bId, ':i_id' => (int)$ingredientId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Tạo một lô nhập kho mới trong ingredient_batches
     */
    public function createBatch($branchId, $ingredientId, $batchCode, $qty, $unitCost, $expiryDate = null, $note = '') {
        $stmt = $this->db->prepare("
            INSERT INTO ingredient_batches 
                (branch_id, ingredient_id, batch_code, initial_qty, remaining_qty, unit_cost, expiry_date, status, note, imported_at, received_at)
            VALUES 
                (:b_id, :i_id, :code, :init_qty, :rem_qty, :cost, :exp, 1, :note, NOW(), NOW())
        ");
        return $stmt->execute([
            ':b_id'     => max(1, (int)$branchId),
            ':i_id'     => (int)$ingredientId,
            ':code'     => $batchCode,
            ':init_qty' => (float)$qty,
            ':rem_qty'  => (float)$qty,
            ':cost'     => (float)$unitCost,
            ':exp'      => !empty($expiryDate) ? $expiryDate : null,
            ':note'     => $note
        ]);
    }

    /**
     * Cập nhật hạn sử dụng của một lô FEFO cụ thể và đồng bộ lại tồn kho chi nhánh
     */
    public function updateBatchExpiry($branchId, $batchId, $newExpiryDate, $updatedBy = 'Quản Trị Viên') {
        $bId = (int)$branchId;
        if ($bId <= 0 || (int)$batchId <= 0) return ['success' => false, 'message' => 'Chi nhánh hoặc mã lô không hợp lệ!'];

        $expVal = !empty($newExpiryDate) ? $newExpiryDate : null;
        if ($expVal !== null) {
            $date = DateTime::createFromFormat('Y-m-d', $expVal);
            if (!$date || $date->format('Y-m-d') !== $expVal) {
                return ['success' => false, 'message' => 'Ngày hết hạn không hợp lệ!'];
            }
        }

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare("SELECT * FROM ingredient_batches WHERE id = :id AND branch_id = :b_id FOR UPDATE");
            $stmt->execute([':id' => (int)$batchId, ':b_id' => $bId]);
            $batch = $stmt->fetch(PDO::FETCH_OBJ);
            if (!$batch) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Không tìm thấy lô hàng tại chi nhánh đang chọn!'];
            }

            $this->db->prepare("UPDATE ingredient_batches SET expiry_date = :exp WHERE id = :id AND branch_id = :b_id")
                     ->execute([':exp' => $expVal, ':id' => (int)$batchId, ':b_id' => $bId]);
            $this->syncBranchStockFromBatches($bId, (int)$batch->ingredient_id);
            $ing = $this->getById((int)$batch->ingredient_id, $bId);
            $curStock = (float)($ing->branch_stock_quantity ?? 0);
            $oldExpStr = $batch->expiry_date ? date('d/m/Y', strtotime($batch->expiry_date)) : 'Không HSD';
            $newExpStr = $expVal ? date('d/m/Y', strtotime($expVal)) : 'Không HSD';
            $this->addLog($bId, (int)$batch->ingredient_id, 'audit', 0, $curStock, $curStock,
                "Cập nhật HSD lô {$batch->batch_code}: {$oldExpStr} -> {$newExpStr}", $updatedBy);
            $this->db->commit();
            return ['success' => true, 'batch_code' => $batch->batch_code,
                'ingredient_name' => $ing->ingredient_name ?? '', 'expiry_date' => $expVal];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ['success' => false, 'message' => 'Không thể cập nhật hạn sử dụng của lô hàng.'];
        }
    }

    /**
     * Xuất hủy lô nguyên liệu hết hạn / hư hỏng và ghi nhận tổn thất
     */
    public function disposeBatch($branchId, $batchId, $reason = 'Hết hạn sử dụng', $createdBy = 'Quản Trị Viên') {
        $bId = (int)$branchId;
        if ($bId <= 0 || (int)$batchId <= 0) return ['success' => false, 'message' => 'Chi nhánh hoặc mã lô không hợp lệ!'];

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare("SELECT * FROM ingredient_batches WHERE id = :id AND branch_id = :b_id FOR UPDATE");
            $stmt->execute([':id' => (int)$batchId, ':b_id' => $bId]);
            $batch = $stmt->fetch(PDO::FETCH_OBJ);
            if (!$batch || (float)$batch->remaining_qty <= 0) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Lô hàng không tồn tại hoặc không còn số lượng để xuất hủy!'];
            }

            $ing = $this->getById((int)$batch->ingredient_id, $bId);
            $disposed = (float)$batch->remaining_qty;
            $lossValue = $disposed * (float)$batch->unit_cost;
            $beforeQty = (float)($ing->branch_stock_quantity ?? 0);
            $this->db->prepare("UPDATE ingredient_batches
                SET remaining_qty = 0, status = 0,
                    note = CONCAT(COALESCE(note, ''), ' | Xuất hủy: ', :reason)
                WHERE id = :id AND branch_id = :b_id")
                ->execute([':reason' => $reason, ':id' => (int)$batchId, ':b_id' => $bId]);
            $this->syncBranchStockFromBatches($bId, (int)$batch->ingredient_id);
            $afterIng = $this->getById((int)$batch->ingredient_id, $bId);
            $afterQty = (float)($afterIng->branch_stock_quantity ?? 0);
            $this->addLog($bId, (int)$batch->ingredient_id, 'dispose', -$disposed, $beforeQty, $afterQty,
                "Xuất hủy lô {$batch->batch_code} (" . number_format($disposed, 3) . ") - Lý do: {$reason}", $createdBy);
            $this->db->commit();
            return ['success' => true, 'batch_code' => $batch->batch_code,
                'ingredient_name' => $ing->ingredient_name ?? '', 'disposed_qty' => $disposed,
                'unit' => $ing->unit ?? '', 'loss_value' => $lossValue];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ['success' => false, 'message' => 'Không thể xuất hủy lô hàng.'];
        }
    }

    /**
     * Xuất trừ nguyên liệu tự động theo FEFO (CHỈ TRỪ LÔ CÒN HẠN SỬ DỤNG, khóa dòng FOR UPDATE)
     */
    public function addLog($branchId, $ingredientId, $actionType, $changeQty, $beforeQty, $afterQty, $note = '', $createdBy = 'Hệ thống') {
        $bId = max(1, (int)$branchId);
        $stmt = $this->db->prepare("
            INSERT INTO ingredient_logs (branch_id, ingredient_id, action_type, change_qty, before_qty, after_qty, note, created_by, created_at)
            VALUES (:b_id, :ing_id, :type, :change_qty, :before_qty, :after_qty, :note, :created_by, NOW())
        ");
        return $stmt->execute([
            ':b_id'       => $bId,
            ':ing_id'     => (int)$ingredientId,
            ':type'       => $actionType,
            ':change_qty' => (float)$changeQty,
            ':before_qty' => (float)$beforeQty,
            ':after_qty'  => (float)$afterQty,
            ':note'       => $note,
            ':created_by' => $createdBy
        ]);
    }

    /**
     * Lấy lịch sử thẻ kho của 1 nguyên liệu tại chi nhánh
     */
    /** Báo cáo lô nguyên liệu FEFO theo chi nhánh; branchId=0 chỉ dùng cho Admin toàn chuỗi. */
    public function getFefoReport($branchId = 0) {
        $sql = "SELECT br.branch_code, br.branch_name, i.ingredient_code, i.ingredient_name, i.unit,
                       b.batch_code, b.initial_qty, b.remaining_qty, b.unit_cost, b.expiry_date,
                       b.imported_at, b.received_at, b.status, b.note
                FROM ingredient_batches b
                INNER JOIN ingredients i ON i.id = b.ingredient_id
                INNER JOIN branches br ON br.id = b.branch_id";
        $params = [];
        if ((int)$branchId > 0) {
            $sql .= " WHERE b.branch_id = ?";
            $params[] = (int)$branchId;
        }
        $sql .= " ORDER BY br.id ASC, CASE WHEN b.expiry_date IS NULL THEN 1 ELSE 0 END ASC,
                  b.expiry_date ASC, b.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getLogsByIngredient($ingredientId, $branchId = 0, $limit = 30) {
        if ($branchId > 0) {
            $stmt = $this->db->prepare("
                SELECT * FROM ingredient_logs
                WHERE ingredient_id = :ing_id AND branch_id = :b_id
                ORDER BY id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':ing_id', (int)$ingredientId, PDO::PARAM_INT);
            $stmt->bindValue(':b_id', (int)$branchId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
        } else {
            $stmt = $this->db->prepare("
                SELECT il.*, b.branch_name 
                FROM ingredient_logs il
                LEFT JOIN branches b ON b.id = il.branch_id
                WHERE il.ingredient_id = :ing_id
                ORDER BY il.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':ing_id', (int)$ingredientId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Thêm nguyên liệu mới + Khởi tạo lô tồn đầu (FEFO) tại chi nhánh hiện tại
     */
    public function createIngredient($data, $branchId = 1, $createdBy = 'Quản Trị Viên') {
        $bId = max(1, (int)$branchId);
        $convRate = max(1, (float)($data['conversion_rate'] ?? 1));
        $purchaseUnit = !empty($data['purchase_unit']) ? trim($data['purchase_unit']) : null;
        $expiryDate = !empty($data['nearest_expiry_date']) ? $data['nearest_expiry_date'] : null;

        $rawStock = (float)($data['stock_quantity'] ?? 0);
        // Controller đã quy đổi tồn đầu kỳ về đơn vị cơ sở trước khi gọi Model.
        $baseStock = $rawStock;
        $costPrice = (float)($data['cost_price'] ?? 0);
        $unitCost = $costPrice / $convRate;

        try {
            $this->db->beginTransaction();

            $sql = "INSERT INTO ingredients
                        (category_id, ingredient_code, ingredient_name, unit, purchase_unit, conversion_rate, cost_price, min_stock, status, created_at, supplier)
                    VALUES
                        (:category_id, :code, :ingredient_name, :unit, :purchase_unit, :conversion_rate, :cost_price, :min_stock, 1, NOW(), :supplier)";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':category_id' => (int)($data['category_id'] ?? 1),
                ':code' => trim($data['ingredient_code']),
                ':ingredient_name' => trim($data['ingredient_name']),
                ':unit' => trim($data['unit']),
                ':purchase_unit' => $purchaseUnit,
                ':conversion_rate' => $convRate,
                ':cost_price' => $costPrice,
                ':min_stock' => (float)($data['min_stock'] ?? 0),
                ':supplier' => !empty($data['supplier']) ? trim($data['supplier']) : null
            ]);
            $newId = (int)$this->db->lastInsertId();

            $branches = $this->db->query("SELECT id FROM branches")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($branches)) $branches = [1];

            $insBranch = $this->db->prepare("
                INSERT INTO branch_ingredient_stocks (branch_id, ingredient_id, stock_quantity, nearest_expiry_date)
                VALUES (:b_id, :i_id, :qty, :exp)
            ");
            foreach ($branches as $brId) {
                $qtyForBr = ((int)$brId === $bId) ? $baseStock : 0;
                $expForBr = ((int)$brId === $bId) ? $expiryDate : null;
                $insBranch->execute([
                    ':b_id' => (int)$brId,
                    ':i_id' => $newId,
                    ':qty'  => $qtyForBr,
                    ':exp'  => $expForBr
                ]);
            }

            if ($baseStock > 0) {
                $batchCode = 'LOT-' . date('ymd-His') . '-01';
                if (!$this->createBatch($bId, $newId, $batchCode, $baseStock, $unitCost, $expiryDate, 'Khởi tạo tồn đầu kỳ')) {
                    throw new RuntimeException('Không thể tạo lô tồn đầu kỳ.');
                }
                $this->syncBranchStockFromBatches($bId, $newId);
                $this->addLog($bId, $newId, 'init', $baseStock, 0, $baseStock, "Khởi tạo lô đầu kỳ {$batchCode}", $createdBy);
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    /**
     * Nhập thêm hàng vào kho chi nhánh -> Tạo Lô FEFO mới + Ghi Thẻ kho
     */
    public function importStock($branchId, $id, $addBaseQuantity, $newCostPrice = null, $expiryDate = '', $note = '', $createdBy = 'Quản Trị Viên') {
        $bId = max(1, (int)$branchId);
        $ing = $this->getById($id, $bId);
        if (!$ing) return false;

        $beforeQty = (float)$ing->branch_stock_quantity;
        $convRate  = max(1, (float)($ing->conversion_rate ?? 1));
        $effectiveCost = ($newCostPrice !== null && $newCostPrice > 0) ? (float)$newCostPrice : (float)$ing->cost_price;
        $unitCost  = $effectiveCost / $convRate;

        try {
            $this->db->beginTransaction();

            if ($newCostPrice !== null && $newCostPrice > 0) {
                $this->db->prepare("UPDATE ingredients SET cost_price = :cost WHERE id = :id")
                         ->execute([':cost' => $newCostPrice, ':id' => (int)$id]);
            }

            $batchCode = 'LOT-' . date('ymd-His') . '-' . str_pad((string)rand(0, 99), 2, '0', STR_PAD_LEFT);
            $expVal    = !empty($expiryDate) ? $expiryDate : null;
            if (!$this->createBatch($bId, $id, $batchCode, $addBaseQuantity, $unitCost, $expVal, $note)) {
                throw new RuntimeException('Không thể tạo lô nhập kho.');
            }

            $this->syncBranchStockFromBatches($bId, $id);

            $afterIng = $this->getById($id, $bId);
            $afterQty = (float)($afterIng->branch_stock_quantity ?? 0);
            $fullNote = "Lô {$batchCode}" . ($expVal ? " (HSD: " . date('d/m/Y', strtotime($expVal)) . ")" : "") . ($note ? " - {$note}" : "");
            $this->addLog($bId, $id, 'import', (float)$addBaseQuantity, $beforeQty, $afterQty, $fullNote, $createdBy);

            $this->db->commit();
            return $batchCode;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    /**
     * Xuất trừ nguyên liệu tự động theo FEFO (CHỈ TRỪ LÔ CÒN HẠN SỬ DỤNG, khóa dòng FOR UPDATE)
     */
    public function deductStockFEFO($branchId, $ingredientId, $qtyToDeduct, $actionType = 'export', $note = '', $createdBy = 'Hệ thống') {
        $bId  = max(1, (int)$branchId);
        $iId  = (int)$ingredientId;
        $need = round((float)$qtyToDeduct, 4);
        if ($need <= 0) return true;

        $ownTx = !$this->db->inTransaction();
        try {
            if ($ownTx) $this->db->beginTransaction();

            $ing = $this->getById($iId, $bId);
            if (!$ing) {
                if ($ownTx && $this->db->inTransaction()) $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare("
                SELECT id, batch_code, remaining_qty, expiry_date
                FROM ingredient_batches
                WHERE branch_id = :b_id 
                  AND ingredient_id = :i_id 
                  AND remaining_qty > 0 
                  AND status = 1
                  AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                ORDER BY CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC, expiry_date ASC, id ASC
                FOR UPDATE
            ");
            $stmt->execute([':b_id' => $bId, ':i_id' => $iId]);
            $batches = $stmt->fetchAll(PDO::FETCH_OBJ);
            $beforeQty = array_sum(array_map(function ($batch) { return (float)$batch->remaining_qty; }, $batches));

            $usedBatches = [];
            foreach ($batches as $b) {
                if ($need <= 0) break;
                $avail = (float)$b->remaining_qty;
                $take  = min($avail, $need);
                $newRem = round($avail - $take, 4);

                $this->db->prepare("UPDATE ingredient_batches SET remaining_qty = :rem WHERE id = :id")
                         ->execute([':rem' => $newRem, ':id' => (int)$b->id]);

                $usedBatches[] = "{$b->batch_code} (-{$take})";
                $need = round($need - $take, 4);
            }

            // Không cho phép bán vượt tồn: rollback toàn bộ các lô đã trừ trong lần gọi này.
            if ($need > 0) {
                if ($ownTx && $this->db->inTransaction()) $this->db->rollBack();
                return false;
            }

            $this->syncBranchStockFromBatches($bId, $iId);
            $afterIngredient = $this->getById($iId, $bId);
            $afterQty = (float)($afterIngredient->branch_stock_quantity ?? 0);

            $batchInfo = !empty($usedBatches) ? " [" . implode(', ', $usedBatches) . "]" : "";
            $this->addLog($bId, $iId, $actionType, -(float)$qtyToDeduct, $beforeQty, $afterQty, $note . $batchInfo, $createdBy);

            if ($ownTx) $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($ownTx && $this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    /**
     * Kiểm kê / Điều chỉnh tồn kho thực tế tại chi nhánh và cân bằng các lô FEFO
     */
    public function auditStock($branchId, $id, $actualQuantity, $reason = '', $createdBy = 'Quản Trị Viên') {
        $bId = max(1, (int)$branchId);
        $ing = $this->getById($id, $bId);
        if (!$ing) return false;

        $beforeQty = (float)$ing->branch_stock_quantity;
        $afterQty  = max(0, (float)$actualQuantity);
        $diff      = round($afterQty - $beforeQty, 4);

        try {
            $this->db->beginTransaction();

            if ($diff < 0) {
                if (!$this->deductStockFEFO($bId, $id, abs($diff), 'audit', "Kiểm kê hao hụt: " . ($reason ?: 'Điều chỉnh thực tế'), $createdBy)) {
                    throw new RuntimeException('Không đủ tồn lô hợp lệ để điều chỉnh kiểm kê.');
                }
            } elseif ($diff > 0) {
                $convRate = max(1, (float)($ing->conversion_rate ?? 1));
                $unitCost = (float)$ing->cost_price / $convRate;
                $batchCode = 'ADJ-' . date('ymd-His');
                if (!$this->createBatch($bId, $id, $batchCode, $diff, $unitCost, $ing->branch_nearest_expiry ?? null, 'Kiểm kê thừa kho')) {
                    throw new RuntimeException('Không thể tạo lô điều chỉnh kiểm kê.');
                }
                $this->syncBranchStockFromBatches($bId, $id);
                $this->addLog($bId, $id, 'audit', $diff, $beforeQty, $afterQty, "Kiểm kê thừa kho (+{$diff}): " . ($reason ?: 'Điều chỉnh thực tế'), $createdBy);
            } else {
                $this->addLog($bId, $id, 'audit', 0, $beforeQty, $afterQty, "Kiểm kê khớp sổ: " . ($reason ?: 'Khớp tồn thực tế'), $createdBy);
            }

            $this->db->commit();
            return ['success' => true, 'diff' => $diff, 'before_qty' => $beforeQty, 'after_qty' => $afterQty];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    /**
     * Cập nhật thông tin nguyên liệu gốc
     */
    public function updateIngredient($id, $data) {
        $convRate = max(1, (float)($data['conversion_rate'] ?? 1));
        $purchaseUnit = !empty($data['purchase_unit']) ? trim($data['purchase_unit']) : null;
        $sql = "UPDATE ingredients
                SET category_id = :category_id,
                    ingredient_code = :code,
                    ingredient_name = :ingredient_name,
                    unit = :unit,
                    purchase_unit = :purchase_unit,
                    conversion_rate = :conversion_rate,
                    min_stock = :min_stock,
                    cost_price = :cost_price,
                    supplier = :supplier
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':category_id'     => (int)($data['category_id'] ?? 1),
            ':code'            => trim($data['ingredient_code']),
            ':ingredient_name' => trim($data['ingredient_name']),
            ':unit'            => trim($data['unit']),
            ':purchase_unit'   => $purchaseUnit,
            ':conversion_rate' => $convRate,
            ':min_stock'       => (float)($data['min_stock'] ?? 0),
            ':cost_price'      => (float)($data['cost_price'] ?? 0),
            ':supplier'        => !empty($data['supplier']) ? trim($data['supplier']) : null,
            ':id'              => (int)$id
        ]);
    }

    /**
     * Xóa nguyên liệu
     */
    public function deleteIngredient($id) {
        $ingredientId = (int)$id;
        if ($ingredientId <= 0) return 'ERROR';

        $checks = [
            'SELECT COUNT(*) FROM product_recipes WHERE ingredient_id = :id',
            'SELECT COUNT(*) FROM ingredient_batches WHERE ingredient_id = :id',
            'SELECT COUNT(*) FROM ingredient_logs WHERE ingredient_id = :id',
            'SELECT COUNT(*) FROM branch_ingredient_stocks WHERE ingredient_id = :id AND stock_quantity > 0'
        ];
        foreach ($checks as $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id' => $ingredientId]);
            if ((int)$stmt->fetchColumn() > 0) return 'IN_USE';
        }

        try {
            $this->db->beginTransaction();
            $this->db->prepare("DELETE FROM branch_ingredient_stocks WHERE ingredient_id = :id")
                     ->execute([':id' => $ingredientId]);
            $stmt = $this->db->prepare("DELETE FROM ingredients WHERE id = :id");
            $stmt->execute([':id' => $ingredientId]);
            $deleted = $stmt->rowCount() === 1;
            $this->db->commit();
            return $deleted ? 'DELETED' : 'ERROR';
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return 'ERROR';
        }
    }

    // Alias tương thích cho các Controller ở bản triển khai cũ còn gọi create/update/delete.
    // Luồng chuẩn hiện tại vẫn dùng createIngredient/updateIngredient/deleteIngredient.
    public function create($data, $branchId = 1, $createdBy = 'Quản Trị Viên') {
        return $this->createIngredient($data, $branchId, $createdBy);
    }

    public function update($id, $data) {
        return $this->updateIngredient($id, $data);
    }

    public function delete($id) {
        return $this->deleteIngredient($id);
    }

}