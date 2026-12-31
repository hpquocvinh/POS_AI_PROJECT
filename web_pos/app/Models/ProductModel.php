<?php
// app/Models/ProductModel.php
// Model quản lý Thực đơn bán hàng, Tồn kho sản phẩm theo chi nhánh, Công thức định lượng (BOM),
// Sản phẩm Combo, Dynamic Modifiers nâng cao, Đồng bộ Best Seller & Trạng thái phục vụ theo chi nhánh

class ProductModel {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?: Database::getInstance();
        // Cấu trúc CSDL được quản lý tập trung bằng schema_updates.sql, không ALTER TABLE khi khởi tạo Model.
    }

    // ==================== CHUẨN HÓA & XỬ LÝ DYNAMIC MODIFIERS ====================

    public function parseModifiersConfig($rawConfig) {
        if (empty($rawConfig)) {
            return [];
        }

        $decoded = json_decode((string)$rawConfig, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        $legacyKeys = array_filter(array_map('trim', explode(',', (string)$rawConfig)));
        $groups = [];

        foreach ($legacyKeys as $key) {
            if ($key === 'size') {
                $groups[] = [
                    'code'       => 'size',
                    'name'       => 'Kích cỡ (Size)',
                    'type'       => 'single',
                    'min_select' => 1,
                    'max_select' => 1,
                    'options'    => [
                        ['label' => 'Size M', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => 'Size L', 'extra_price' => 6000, 'max_qty' => 1, 'ingredients' => []]
                    ]
                ];
            } elseif ($key === 'sugar') {
                $groups[] = [
                    'code'       => 'sugar',
                    'name'       => 'Mức đường',
                    'type'       => 'single',
                    'min_select' => 1,
                    'max_select' => 1,
                    'options'    => [
                        ['label' => '100% Đường', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => '70% Đường', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => '50% Đường', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => '30% Đường', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => 'Không Đường', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []]
                    ]
                ];
            } elseif ($key === 'ice') {
                $groups[] = [
                    'code'       => 'ice',
                    'name'       => 'Mức đá',
                    'type'       => 'single',
                    'min_select' => 1,
                    'max_select' => 1,
                    'options'    => [
                        ['label' => '100% Đá', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => '70% Đá', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => '50% Đá', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => 'Không Đá', 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []]
                    ]
                ];
            } elseif ($key === 'topping') {
                $groups[] = [
                    'code'       => 'topping',
                    'name'       => 'Topping đi kèm',
                    'type'       => 'multi',
                    'min_select' => 0,
                    'max_select' => 5,
                    'options'    => [
                        ['label' => 'Trân Châu Đen', 'extra_price' => 7000, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => 'Trân Châu 3Q', 'extra_price' => 9000, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => 'Thạch Khúc Bạch', 'extra_price' => 10000, 'max_qty' => 1, 'ingredients' => []],
                        ['label' => 'Trân Châu Hoàng Kim', 'extra_price' => 10000, 'max_qty' => 1, 'ingredients' => []]
                    ]
                ];
            }
        }
        return $groups;
    }

    public function sanitizeModifiersJson($rawJson) {
        if (empty($rawJson)) {
            return '';
        }

        $decoded = is_array($rawJson) ? $rawJson : json_decode((string)$rawJson, true);
        if (!is_array($decoded) || empty($decoded)) {
            return '';
        }

        $cleanGroups = [];
        $allowedTypes = ['single', 'multi', 'stepper'];

        foreach ($decoded as $gIdx => $grp) {
            $gName = trim((string)($grp['name'] ?? ''));
            if ($gName === '') {
                continue;
            }

            $gCode = trim((string)($grp['code'] ?? '')) ?: ('group_' . ($gIdx + 1));
            $gType = in_array(($grp['type'] ?? 'single'), $allowedTypes, true) ? $grp['type'] : 'single';

            $minSel = max(0, (int)($grp['min_select'] ?? ($gType === 'single' ? 1 : 0)));
            $maxSel = max($minSel, (int)($grp['max_select'] ?? ($gType === 'single' ? 1 : 5)));
            if ($gType === 'single') {
                $minSel = min(1, $minSel);
                $maxSel = 1;
            }

            $cleanOptions = [];
            foreach (($grp['options'] ?? []) as $opt) {
                $oLabel = trim((string)($opt['label'] ?? ''));
                if ($oLabel === '') {
                    continue;
                }

                $extraPrice = max(0, (float)($opt['extra_price'] ?? 0));
                $maxQty     = ($gType === 'stepper') ? max(1, (int)($opt['max_qty'] ?? 5)) : 1;

                $cleanIngs = [];
                foreach (($opt['ingredients'] ?? []) as $ing) {
                    $ingId = (int)($ing['ingredient_id'] ?? 0);
                    $qty   = (float)($ing['quantity'] ?? 0);
                    if ($ingId > 0 && $qty > 0) {
                        $cleanIngs[] = [
                            'ingredient_id' => $ingId,
                            'quantity'      => $qty
                        ];
                    }
                }

                $cleanOptions[] = [
                    'label'       => $oLabel,
                    'extra_price' => $extraPrice,
                    'max_qty'     => $maxQty,
                    'ingredients' => $cleanIngs
                ];
            }

            if (!empty($cleanOptions)) {
                $cleanGroups[] = [
                    'code'       => $gCode,
                    'name'       => $gName,
                    'type'       => $gType,
                    'min_select' => $minSel,
                    'max_select' => $maxSel,
                    'options'    => $cleanOptions
                ];
            }
        }

        return empty($cleanGroups) ? '' : json_encode($cleanGroups, JSON_UNESCAPED_UNICODE);
    }

    // ==================== TRUY VẤN & CRUD SẢN PHẨM THEO CHI NHÁNH ====================

    public function getAllProducts($branchId = 0) {
        $bid = (int)$branchId;
        if ($bid > 0) {
            $sql = "SELECT p.*, 
                           c.category_name,
                           (SELECT COUNT(*) FROM product_combo_items pci WHERE pci.combo_product_id = p.id) AS combo_item_count,
                           COALESCE(bps.is_available, 1) AS branch_available,
                           COALESCE(bps.stock_quantity, 0) AS branch_stock,
                           COALESCE(bps.expiry_date, p.expiry_date) AS branch_expiry_date
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id
                    LEFT JOIN branch_product_status bps ON bps.product_id = p.id AND bps.branch_id = :branch_id
                    ORDER BY p.is_combo DESC, p.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':branch_id' => $bid]);
        } else {
            $sql = "SELECT p.*, 
                           c.category_name,
                           (SELECT COUNT(*) FROM product_combo_items pci WHERE pci.combo_product_id = p.id) AS combo_item_count,
                           1 AS branch_available,
                           COALESCE((SELECT SUM(bps2.stock_quantity) FROM branch_product_status bps2 WHERE bps2.product_id = p.id), 0) AS branch_stock,
                           p.expiry_date AS branch_expiry_date
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id
                    ORDER BY p.is_combo DESC, p.id DESC";
            $stmt = $this->db->query($sql);
        }

        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);
        foreach ($rows as $row) {
            $row->modifiers_parsed = $this->parseModifiersConfig($row->modifiers_config ?? '');
        }
        return $rows;
    }

    public function getProductById($id, $branchId = 0) {
        $bid = max(1, (int)$branchId);
        $sql = "SELECT p.*,
                       COALESCE(bps.is_available, 1) AS branch_available,
                       COALESCE(bps.stock_quantity, 0) AS branch_stock,
                       COALESCE(bps.expiry_date, p.expiry_date) AS branch_expiry_date
                FROM products p
                LEFT JOIN branch_product_status bps ON bps.product_id = p.id AND bps.branch_id = :branch_id
                WHERE p.id = :id LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id, ':branch_id' => $bid]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        if ($row) {
            $row->modifiers_parsed = $this->parseModifiersConfig($row->modifiers_config ?? '');
        }
        return $row;
    }

    public function checkCodeExists($code, $excludeId = null) {
        if ($excludeId) {
            $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM products WHERE LOWER(product_code) = LOWER(:code) AND id != :id");
            $stmt->execute([':code' => trim($code), ':id' => (int)$excludeId]);
        } else {
            $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM products WHERE LOWER(product_code) = LOWER(:code)");
            $stmt->execute([':code' => trim($code)]);
        }
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return ($row->count ?? 0) > 0;
    }

    public function checkNameExists($name, $excludeId = null) {
        if ($excludeId) {
            $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM products WHERE LOWER(product_name) = LOWER(:name) AND id != :id");
            $stmt->execute([':name' => trim($name), ':id' => (int)$excludeId]);
        } else {
            $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM products WHERE LOWER(product_name) = LOWER(:name)");
            $stmt->execute([':name' => trim($name)]);
        }
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return ($row->count ?? 0) > 0;
    }

    public function insertProduct($data, $branchId = 1) {
        $sql = "INSERT INTO products (
                    category_id, product_code, product_name, price, cost_price, 
                    stock_quantity, min_stock, expiry_date, manage_stock, is_combo, modifiers_config, image, status
                ) VALUES (
                    :category_id, :product_code, :product_name, :price, :cost_price, 
                    :stock_quantity, :min_stock, :expiry_date, :manage_stock, :is_combo, :modifiers_config, :image, :status
                )";
        $stmt = $this->db->prepare($sql);
        if ($stmt->execute($data)) {
            $newId = (int)$this->db->lastInsertId();
            if (!empty($data[':manage_stock']) && (int)$branchId > 0) {
                $this->setBranchStock((int)$branchId, $newId, (int)($data[':stock_quantity'] ?? 0));
            }
            return $newId;
        }
        return false;
    }

    public function updateProduct($data, $branchId = 0) {
        $sql = "UPDATE products 
                SET category_id = :category_id,
                    product_code = :product_code,
                    product_name = :product_name,
                    price = :price,
                    cost_price = :cost_price,
                    min_stock = :min_stock,
                    expiry_date = :expiry_date,
                    manage_stock = :manage_stock,
                    is_combo = :is_combo,
                    modifiers_config = :modifiers_config,
                    image = :image,
                    status = :status
                WHERE id = :id";
        $updateParams = $data;
        unset($updateParams[':stock_quantity']);

        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute($updateParams);

        if ($ok && !empty($data[':manage_stock']) && (int)$branchId > 0 && isset($data[':stock_quantity'])) {
            $this->setBranchStock((int)$branchId, (int)$data[':id'], (int)$data[':stock_quantity']);
        }
        return $ok;
    }

    public function setBranchStock($branchId, $productId, $stockQuantity) {
        $pId = (int)$productId;
        $sql = "INSERT INTO branch_product_status (branch_id, product_id, is_available, stock_quantity)
                VALUES (:branch_id, :product_id, 1, :stock_qty)
                ON DUPLICATE KEY UPDATE stock_quantity = VALUES(stock_quantity)";
        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute([
            ':branch_id'  => (int)$branchId,
            ':product_id' => $pId,
            ':stock_qty'  => max(0, (int)$stockQuantity)
        ]);
        if ($ok) {
            $this->db->prepare("
                UPDATE products 
                SET stock_quantity = (SELECT COALESCE(SUM(stock_quantity), 0) FROM branch_product_status WHERE product_id = :pid)
                WHERE id = :pid
            ")->execute([':pid' => $pId]);
        }
        return $ok;
    }

    public function toggleBranchAvailability($branchId, $productId, $isAvailable) {
        $sql = "INSERT INTO branch_product_status (branch_id, product_id, is_available)
                VALUES (:branch_id, :product_id, :is_available)
                ON DUPLICATE KEY UPDATE is_available = VALUES(is_available)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':branch_id'    => (int)$branchId,
            ':product_id'   => (int)$productId,
            ':is_available' => (int)$isAvailable
        ]);
    }

    /** Top 10 Best Seller theo chi nhánh; không sửa category_id toàn chuỗi. */
    public function syncBestSellerForBranch($branchId) {
        $branchId = (int)$branchId;
        if ($branchId <= 0) return ['success'=>false,'message'=>'Cần chọn một chi nhánh cụ thể để đồng bộ Best Seller.'];
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare("SELECT od.product_id, SUM(od.quantity) AS total_sold
                FROM order_details od INNER JOIN orders o ON o.id=od.order_id
                INNER JOIN products p ON p.id=od.product_id
                WHERE o.branch_id=? AND o.order_status='completed' AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                  AND od.product_id IS NOT NULL AND p.status=1
                  AND COALESCE(od.item_note, '') NOT LIKE '[QUÀ TẶNG%' 
                GROUP BY od.product_id ORDER BY total_sold DESC, od.product_id ASC LIMIT 10");
            $stmt->execute([$branchId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->db->prepare("DELETE FROM branch_best_sellers WHERE branch_id=?")->execute([$branchId]);
            if ($rows) {
                $ins = $this->db->prepare("INSERT INTO branch_best_sellers (branch_id, product_id, total_sold, computed_at) VALUES (?, ?, ?, NOW())");
                foreach ($rows as $row) $ins->execute([$branchId, (int)$row['product_id'], (float)$row['total_sold']]);
            }
            $this->db->commit();
            return ['success'=>true,'count'=>count($rows),'message'=>'Đã đồng bộ Top '.count($rows).' Best Seller riêng cho chi nhánh trong 30 ngày qua.'];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ['success'=>false,'message'=>'Không thể đồng bộ Best Seller cho chi nhánh.'];
        }
    }

    public function deleteProduct($id) {
        $pid = (int)$id;
        try {
            $this->db->beginTransaction();
            $this->db->prepare("DELETE FROM product_recipes WHERE product_id = :id")->execute([':id' => $pid]);
            $this->db->prepare("DELETE FROM product_combo_items WHERE combo_product_id = :combo_id OR child_product_id = :child_id")->execute([':combo_id' => $pid, ':child_id' => $pid]);
            $this->db->prepare("DELETE FROM branch_product_status WHERE product_id = :id")->execute([':id' => $pid]);
            $stmt = $this->db->prepare("DELETE FROM products WHERE id = :id");
            $ok = $stmt->execute([':id' => $pid]);
            $this->db->commit();
            return $ok;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    // ==================== QUẢN LÝ COMBO THỦ CÔNG ====================

    // Chuẩn hóa danh sách món; chỉ chấp nhận món lẻ đang kinh doanh.
    public function validateComboItems(array $items): array {
        $merged = [];
        foreach ($items as $item) {
            if (!is_array($item)) throw new RuntimeException('Danh sách món thành phần không hợp lệ.');
            $id = (int)($item['product_id'] ?? 0);
            $qty = (int)($item['quantity'] ?? 0);
            if ($id <= 0 || $qty < 1 || $qty > 20 || isset($merged[$id])) {
                throw new RuntimeException('Mỗi món thành phần chỉ được chọn một lần, số lượng từ 1 đến 20.');
            }
            $merged[$id] = $qty;
        }
        if (count($merged) < 2 || count($merged) > 30) throw new RuntimeException('Combo cần từ 2 đến 30 món khác nhau.');
        ksort($merged);
        $result = [];
        foreach ($merged as $id => $qty) {
            $st = $this->db->prepare("SELECT id, product_name, price, cost_price FROM products WHERE id=? AND status=1 AND is_combo=0");
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Một món đã ngừng bán hoặc không còn trong thực đơn.');
            $result[] = ['product_id'=>$id, 'quantity'=>$qty, 'product_name'=>$row['product_name'], 'price'=>(float)$row['price'], 'cost_price'=>(float)$row['cost_price']];
        }
        return $result;
    }

    // So sánh cả thành phần và số lượng, không chỉ tên combo.
    public function findEquivalentCombo(array $items): ?int {
        $wanted = [];
        foreach ($items as $x) $wanted[(int)$x['product_id']] = (int)$x['quantity'];
        ksort($wanted);
        $rows = $this->db->query("SELECT c.combo_product_id, c.child_product_id, c.quantity FROM product_combo_items c JOIN products p ON p.id=c.combo_product_id WHERE p.is_combo=1")->fetchAll(PDO::FETCH_ASSOC);
        $groups = [];
        foreach ($rows as $r) $groups[(int)$r['combo_product_id']][(int)$r['child_product_id']] = (int)$r['quantity'];
        foreach ($groups as $id=>$group) { ksort($group); if ($group === $wanted) return $id; }
        return null;
    }

    // Lưu thông tin và thành phần trong cùng giao dịch, tránh combo rỗng nếu lưu thất bại.
    public function insertComboProduct(array $data, array $items, int $branchId): int {
        try {
            $this->db->beginTransaction();
            $ids = array_map(fn($x)=>(int)$x['product_id'], $items);
            sort($ids);
            $st = $this->db->prepare("SELECT id FROM products WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).") ORDER BY id FOR UPDATE");
            $st->execute($ids);
            $st->fetchAll();
            $items = $this->validateComboItems($items);
            if ($this->findEquivalentCombo($items)) throw new RuntimeException('Combo có cùng thành phần và số lượng đã tồn tại.');
            $cost = array_sum(array_map(fn($x)=>$x['quantity']*$x['cost_price'], $items));
            if ($data[':price'] <= $cost) throw new RuntimeException('Giá bán combo phải cao hơn tổng giá vốn đã ghi nhận.');
            $data[':cost_price'] = round($cost);
            $id = $this->insertProduct($data, $branchId);
            if (!$id) throw new RuntimeException('Chưa thể lưu combo.');
            $st = $this->db->prepare("INSERT INTO product_combo_items (combo_product_id, child_product_id, quantity) VALUES (?,?,?)");
            foreach ($items as $x) $st->execute([$id,$x['product_id'],$x['quantity']]);
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function getComboItems($comboProductId) {
        $sql = "SELECT pci.id, pci.combo_product_id, pci.child_product_id, pci.quantity,
                       p.product_code, p.product_name, p.price, p.cost_price, p.image
                FROM product_combo_items pci
                INNER JOIN products p ON pci.child_product_id = p.id
                WHERE pci.combo_product_id = :combo_id
                ORDER BY pci.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':combo_id' => (int)$comboProductId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function saveComboItems($comboProductId, $items, $autoUpdateCost = true) {
        $comboId = (int)$comboProductId;
        if ($comboId <= 0 || !is_array($items)) return false;

        $merged = [];
        foreach ($items as $it) {
            $childId = (int)($it['product_id'] ?? $it['child_product_id'] ?? 0);
            $qty     = max(1, (int)($it['quantity'] ?? 1));
            if ($childId > 0 && $childId !== $comboId) {
                $merged[$childId] = ($merged[$childId] ?? 0) + $qty;
            }
        }

        try {
            $this->db->beginTransaction();
            $this->db->prepare("DELETE FROM product_combo_items WHERE combo_product_id = :cid")->execute([':cid' => $comboId]);

            if (!empty($merged)) {
                $stmtIns = $this->db->prepare("INSERT INTO product_combo_items (combo_product_id, child_product_id, quantity) VALUES (:cid, :pid, :qty)");
                foreach ($merged as $childId => $qty) {
                    $stmtIns->execute([':cid' => $comboId, ':pid' => $childId, ':qty' => $qty]);
                }
            }

            if ($autoUpdateCost && !empty($merged)) {
                $stmtCost = $this->db->prepare("
                    SELECT COALESCE(SUM(pci.quantity * p.cost_price), 0) AS total_cost
                    FROM product_combo_items pci
                    INNER JOIN products p ON pci.child_product_id = p.id
                    WHERE pci.combo_product_id = :cid
                ");
                $stmtCost->execute([':cid' => $comboId]);
                $totalCost = round((float)($stmtCost->fetch(PDO::FETCH_OBJ)->total_cost ?? 0));
                $this->db->prepare("UPDATE products SET cost_price = :cost WHERE id = :id")->execute([':cost' => $totalCost, ':id' => $comboId]);
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    // ==================== QUẢN LÝ CÔNG THỨC ĐỊNH LƯỢNG (BOM) ====================

    public function getProductRecipes($productId) {
        $sql = "SELECT pr.id, pr.product_id, pr.ingredient_id, pr.quantity_required,
                       i.ingredient_code, i.ingredient_name, i.unit, i.cost_price, i.conversion_rate,
                       (i.cost_price / GREATEST(i.conversion_rate, 1)) AS unit_cost
                FROM product_recipes pr
                INNER JOIN ingredients i ON pr.ingredient_id = i.id
                WHERE pr.product_id = :product_id
                ORDER BY pr.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':product_id' => (int)$productId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function saveProductRecipes($productId, $items, $autoUpdateCost = true, $allowClearAll = true) {
        if (!is_array($items)) {
            return ['success' => false, 'calculated_cost' => 0];
        }

        $validItems = [];
        foreach ($items as $item) {
            $ingId = (int)($item['ingredient_id'] ?? 0);
            $qty   = (float)($item['quantity_required'] ?? 0);
            if ($ingId > 0 && $qty > 0) {
                $validItems[$ingId] = ($validItems[$ingId] ?? 0) + $qty;
            }
        }

        if (empty($validItems) && !$allowClearAll) {
            return ['success' => true, 'calculated_cost' => 0, 'preserved' => true];
        }

        try {
            $this->db->beginTransaction();

            $stmtDel = $this->db->prepare("DELETE FROM product_recipes WHERE product_id = :product_id");
            $stmtDel->execute([':product_id' => (int)$productId]);

            if (!empty($validItems)) {
                $stmtIns = $this->db->prepare("INSERT INTO product_recipes (product_id, ingredient_id, quantity_required) VALUES (:product_id, :ingredient_id, :qty)");
                foreach ($validItems as $ingId => $qty) {
                    $stmtIns->execute([
                        ':product_id'    => (int)$productId,
                        ':ingredient_id' => $ingId,
                        ':qty'           => $qty
                    ]);
                }
            }

            $calculatedCost = 0;
            if ($autoUpdateCost) {
                $stmtCalc = $this->db->prepare("
                    SELECT COALESCE(SUM(pr.quantity_required * (i.cost_price / GREATEST(i.conversion_rate, 1))), 0) AS total_cost
                    FROM product_recipes pr
                    INNER JOIN ingredients i ON pr.ingredient_id = i.id
                    WHERE pr.product_id = :product_id
                ");
                $stmtCalc->execute([':product_id' => (int)$productId]);
                $row = $stmtCalc->fetch(PDO::FETCH_OBJ);
                $calculatedCost = round((float)($row->total_cost ?? 0));

                $stmtUpd = $this->db->prepare("UPDATE products SET cost_price = :cost WHERE id = :id");
                $stmtUpd->execute([':cost' => $calculatedCost, ':id' => (int)$productId]);
            }

            $this->db->commit();
            return ['success' => true, 'calculated_cost' => $calculatedCost];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'calculated_cost' => 0];
        }
    }

    public function syncProductCostsByIngredient($ingredientId) {
        try {
            $stmt = $this->db->prepare("SELECT DISTINCT product_id FROM product_recipes WHERE ingredient_id = :ing_id");
            $stmt->execute([':ing_id' => (int)$ingredientId]);
            $productIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($productIds)) return 0;

            $stmtCalc = $this->db->prepare("
                SELECT COALESCE(SUM(pr.quantity_required * (i.cost_price / GREATEST(i.conversion_rate, 1))), 0) AS total_cost
                FROM product_recipes pr
                INNER JOIN ingredients i ON pr.ingredient_id = i.id
                WHERE pr.product_id = :product_id
            ");
            $stmtUpd = $this->db->prepare("UPDATE products SET cost_price = :cost WHERE id = :id AND manage_stock = 0 AND is_combo = 0");

            $updatedCount = 0;
            foreach ($productIds as $pid) {
                $stmtCalc->execute([':product_id' => $pid]);
                $row = $stmtCalc->fetch(PDO::FETCH_OBJ);
                $newCost = round((float)($row->total_cost ?? 0));
                if ($stmtUpd->execute([':cost' => $newCost, ':id' => $pid])) {
                    $updatedCount++;
                }
            }

            $this->db->exec("
                UPDATE products c
                SET c.cost_price = (
                    SELECT COALESCE(SUM(pci.quantity * p.cost_price), 0)
                    FROM product_combo_items pci
                    INNER JOIN products p ON pci.child_product_id = p.id
                    WHERE pci.combo_product_id = c.id
                )
                WHERE c.is_combo = 1
            ");

            return $updatedCount;
        } catch (Exception $e) {
            return 0;
        }
    }

    public function getRecipeCountsByProduct() {
        try {
            $stmt = $this->db->query("SELECT product_id, COUNT(*) as total FROM product_recipes GROUP BY product_id");
            $rows = $stmt->fetchAll(PDO::FETCH_OBJ);
            $map = [];
            foreach ($rows as $r) {
                $map[$r->product_id] = (int)$r->total;
            }
            return $map;
        } catch (Exception $e) {
            return [];
        }
    }

    /** Chỉ cập nhật HSD tại chi nhánh, không ghi đè số lượng tồn hoặc trạng thái bán. */
    public function updateDirectProductExpiry(int $branchId, int $productId, ?string $expiryDate): void {
        $stmt = $this->db->prepare("INSERT INTO branch_product_status (branch_id, product_id, is_available, stock_quantity, expiry_date) VALUES (?, ?, 1, 0, ?) ON DUPLICATE KEY UPDATE expiry_date = VALUES(expiry_date)");
        $stmt->execute([$branchId, $productId, $expiryDate]);
    }
}