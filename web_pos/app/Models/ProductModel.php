<?php

class ProductModel {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    /**
     * Giải mã & chuẩn hóa cấu hình Dynamic Modifiers (JSON) của sản phẩm
     */
    public static function normalizeModifiersConfig($rawJson) {
        if (empty($rawJson)) return [];
        $decoded = is_string($rawJson) ? json_decode($rawJson, true) : $rawJson;
        if (!is_array($decoded)) return [];

        if (isset($decoded[0]) && is_array($decoded[0]) && isset($decoded[0]['name'])) {
            return $decoded;
        }

        // Tương thích ngược định dạng cũ
        $groups = [];
        if (!empty($decoded['sizes'])) {
            $opts = [];
            foreach ($decoded['sizes'] as $sz) {
                $opts[] = [
                    'label'       => $sz,
                    'extra_price' => ($sz === 'L') ? 6000 : 0,
                    'max_qty'     => 1,
                    'ingredients' => []
                ];
            }
            $groups[] = [
                'code'       => 'size',
                'name'       => 'Kích cỡ (Size)',
                'type'       => 'single',
                'min_select' => 1,
                'max_select' => 1,
                'options'    => $opts
            ];
        }
        if (!empty($decoded['ice'])) {
            $opts = array_map(fn($v) => ['label' => $v, 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []], $decoded['ice']);
            $groups[] = [
                'code'       => 'ice',
                'name'       => 'Mức đá',
                'type'       => 'single',
                'min_select' => 1,
                'max_select' => 1,
                'options'    => $opts
            ];
        }
        if (!empty($decoded['sugar'])) {
            $opts = array_map(fn($v) => ['label' => $v, 'extra_price' => 0, 'max_qty' => 1, 'ingredients' => []], $decoded['sugar']);
            $groups[] = [
                'code'       => 'sugar',
                'name'       => 'Mức đường',
                'type'       => 'single',
                'min_select' => 1,
                'max_select' => 1,
                'options'    => $opts
            ];
        }
        if (!empty($decoded['toppings'])) {
            $opts = array_map(fn($v) => ['label' => $v, 'extra_price' => 7000, 'max_qty' => 3, 'ingredients' => []], $decoded['toppings']);
            $groups[] = [
                'code'       => 'topping',
                'name'       => 'Topping đi kèm',
                'type'       => 'stepper',
                'min_select' => 0,
                'max_select' => 5,
                'options'    => $opts
            ];
        }
        return $groups;
    }

    /**
     * Lấy danh sách sản phẩm + Combo kèm tồn kho & trạng thái phục vụ theo từng chi nhánh
     */
    public function getAllProducts($branchId = 0) {
        if ($branchId > 0) {
            $sql = "SELECT p.*, 
                           c.category_name,
                           COALESCE(bps.is_available, 1) AS branch_available,
                           COALESCE(bps.stock_quantity, 0) AS branch_stock,
                           (SELECT COUNT(*) FROM product_combo_items pci WHERE pci.combo_product_id = p.id) AS combo_item_count
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    LEFT JOIN branch_product_status bps 
                        ON bps.product_id = p.id AND bps.branch_id = :branch_id
                    ORDER BY p.is_combo DESC, p.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':branch_id' => (int)$branchId]);
        } else {
            $sql = "SELECT p.*, 
                           c.category_name,
                           1 AS branch_available,
                           COALESCE((SELECT SUM(bps.stock_quantity) FROM branch_product_status bps WHERE bps.product_id = p.id), p.stock_quantity) AS branch_stock,
                           (SELECT COUNT(*) FROM product_combo_items pci WHERE pci.combo_product_id = p.id) AS combo_item_count
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    ORDER BY p.is_combo DESC, p.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        $list = $stmt->fetchAll(PDO::FETCH_OBJ);
        foreach ($list as $item) {
            $item->modifiers_parsed = self::normalizeModifiersConfig($item->modifiers_config ?? '');
        }
        return $list;
    }

    /**
     * Bật/tắt trạng thái phục vụ món tại một chi nhánh cụ thể
     */
    public function toggleBranchAvailability($branchId, $productId, $isAvailable) {
        $bId = max(1, (int)$branchId);
        $pId = (int)$productId;
        $avail = $isAvailable ? 1 : 0;

        $sql = "INSERT INTO branch_product_status (branch_id, product_id, is_available, stock_quantity)
                VALUES (:b_id, :p_id, :avail, 0)
                ON DUPLICATE KEY UPDATE is_available = VALUES(is_available)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':b_id'  => $bId,
            ':p_id'  => $pId,
            ':avail' => $avail
        ]);
    }

    /**
     * Cập nhật tồn kho riêng của sản phẩm bán sẵn (manage_stock = 1) tại chi nhánh
     */
    public function updateBranchProductStock($branchId, $productId, $qty) {
        $bId = max(1, (int)$branchId);
        $pId = (int)$productId;
        $val = max(0, (int)$qty);

        try {
            $this->db->beginTransaction();

            $sql = "INSERT INTO branch_product_status (branch_id, product_id, is_available, stock_quantity)
                    VALUES (:b_id, :p_id, 1, :qty)
                    ON DUPLICATE KEY UPDATE stock_quantity = VALUES(stock_quantity)";
            $this->db->prepare($sql)->execute([
                ':b_id' => $bId,
                ':p_id' => $pId,
                ':qty'  => $val
            ]);

            $this->db->prepare("
                UPDATE products p
                SET p.stock_quantity = (SELECT COALESCE(SUM(stock_quantity), 0) FROM branch_product_status WHERE product_id = :p_id)
                WHERE p.id = :p_id
            ")->execute([':p_id' => $pId]);

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    /**
     * Đồng bộ tự động danh mục Best Seller dựa trên Top 10 món bán chạy nhất 30 ngày qua
     * Đã chuẩn hóa tên bảng order_items & gỡ món rớt hạng khỏi Best Seller
     */
    public function syncBestSellerCategory() {
        try {
            $this->db->beginTransaction();

            // 1. Tìm hoặc tạo danh mục 'Best Seller' (type = 'product')
            $stmtCat = $this->db->prepare("SELECT id FROM categories WHERE LOWER(category_name) = 'best seller' AND type = 'product' LIMIT 1");
            $stmtCat->execute();
            $bestCatId = (int)$stmtCat->fetchColumn();

            if ($bestCatId <= 0) {
                $this->db->prepare("INSERT INTO categories (category_name, type) VALUES ('Best Seller', 'product')")->execute();
                $bestCatId = (int)$this->db->lastInsertId();
            }

            // 2. Lấy danh mục fallback (danh mục sản phẩm khác Best Seller có id nhỏ nhất) để trả các món rớt hạng về
            $stmtFallback = $this->db->prepare("SELECT id FROM categories WHERE type = 'product' AND id != :best_id ORDER BY id ASC LIMIT 1");
            $stmtFallback->execute([':best_id' => $bestCatId]);
            $fallbackCatId = (int)$stmtFallback->fetchColumn();

            // 3. Thống kê Top 10 món bán chạy từ bảng order_items (đơn hàng completed 30 ngày qua)
            $sqlTop = "
                SELECT oi.product_id, SUM(oi.quantity) AS total_sold
                FROM order_items oi
                INNER JOIN orders o ON o.id = oi.order_id
                INNER JOIN products p ON p.id = oi.product_id
                WHERE o.status = 'completed'
                  AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                  AND p.status = 1
                GROUP BY oi.product_id
                ORDER BY total_sold DESC
                LIMIT 10
            ";
            $topRows = $this->db->query($sqlTop)->fetchAll(PDO::FETCH_OBJ);

            if (empty($topRows)) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Chưa có đủ dữ liệu đơn hàng hoàn thành trong 30 ngày qua để xếp hạng Best Seller!'];
            }

            $topIds = array_map(fn($r) => (int)$r->product_id, $topRows);
            $placeholders = implode(',', array_fill(0, count($topIds), '?'));

            // 4. Gỡ các món cũ không còn nằm trong Top 10 ra khỏi danh mục Best Seller
            if ($fallbackCatId > 0) {
                $sqlDemote = "UPDATE products SET category_id = ? WHERE category_id = ? AND id NOT IN ($placeholders)";
                $paramsDemote = array_merge([$fallbackCatId, $bestCatId], $topIds);
                $this->db->prepare($sqlDemote)->execute($paramsDemote);
            }

            // 5. Cập nhật Top 10 vào danh mục Best Seller
            $sqlPromote = "UPDATE products SET category_id = ? WHERE id IN ($placeholders)";
            $paramsPromote = array_merge([$bestCatId], $topIds);
            $this->db->prepare($sqlPromote)->execute($paramsPromote);

            $this->db->commit();
            return ['success' => true, 'count' => count($topIds)];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ['success' => false, 'message' => 'Lỗi hệ thống khi đồng bộ Best Seller: ' . $e->getMessage()];
        }
    }

    /**
     * Lấy danh sách danh mục sản phẩm
     */
    public function getAllCategories() {
        $stmt = $this->db->query("SELECT * FROM categories WHERE type = 'product' OR type IS NULL ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Lấy thông tin chi tiết 1 sản phẩm (kèm tồn chi nhánh nếu truyền branchId)
     */
    public function getProductById($id, $branchId = 0) {
        if ($branchId > 0) {
            $stmt = $this->db->prepare("
                SELECT p.*, 
                       COALESCE(bps.stock_quantity, p.stock_quantity) AS branch_stock,
                       COALESCE(bps.is_available, 1) AS branch_available
                FROM products p
                LEFT JOIN branch_product_status bps ON bps.product_id = p.id AND bps.branch_id = :b_id
                WHERE p.id = :id
            ");
            $stmt->execute([':id' => (int)$id, ':b_id' => (int)$branchId]);
        } else {
            $stmt = $this->db->prepare("SELECT p.*, p.stock_quantity AS branch_stock, 1 AS branch_available FROM products p WHERE p.id = :id");
            $stmt->execute([':id' => (int)$id]);
        }
        $prod = $stmt->fetch(PDO::FETCH_OBJ);
        if ($prod) {
            $prod->modifiers_parsed = self::normalizeModifiersConfig($prod->modifiers_config ?? '');
        }
        return $prod;
    }

    /**
     * Lấy danh sách món thành phần của một gói Combo
     */
    public function getComboItems($comboProductId) {
        $sql = "SELECT pci.child_product_id, pci.quantity,
                       p.product_code, p.product_name, p.price, p.cost_price
                FROM product_combo_items pci
                INNER JOIN products p ON p.id = pci.child_product_id
                WHERE pci.combo_product_id = :id
                ORDER BY pci.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$comboProductId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Lưu danh sách món thành phần cho Combo và tự động tính lại Giá Cost Combo
     */
    public function saveComboItems($comboProductId, $items) {
        $cId = (int)$comboProductId;
        $this->db->prepare("DELETE FROM product_combo_items WHERE combo_product_id = :id")->execute([':id' => $cId]);

        $totalComboCost = 0;
        if (!empty($items) && is_array($items)) {
            $ins = $this->db->prepare("
                INSERT INTO product_combo_items (combo_product_id, child_product_id, quantity)
                VALUES (:c_id, :child_id, :qty)
            ");
            $costStmt = $this->db->prepare("SELECT cost_price FROM products WHERE id = :id");

            foreach ($items as $item) {
                $childId = (int)($item['product_id'] ?? 0);
                $qty     = max(1, (int)($item['quantity'] ?? 1));
                if ($childId > 0 && $childId !== $cId) {
                    $ins->execute([
                        ':c_id'     => $cId,
                        ':child_id' => $childId,
                        ':qty'      => $qty
                    ]);
                    $costStmt->execute([':id' => $childId]);
                    $childCost = (float)$costStmt->fetchColumn();
                    $totalComboCost += ($childCost * $qty);
                }
            }
        }

        $roundedCost = round($totalComboCost);
        $this->db->prepare("UPDATE products SET cost_price = :cost WHERE id = :id")
                 ->execute([':cost' => $roundedCost, ':id' => $cId]);
        return $roundedCost;
    }

    /**
     * Đếm số nguyên liệu trong công thức từng sản phẩm
     */
    public function getAllRecipeCounts() {
        $stmt = $this->db->query("SELECT product_id, COUNT(*) AS cnt FROM product_recipes GROUP BY product_id");
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);
        $map = [];
        foreach ($rows as $r) {
            $map[$r->product_id] = (int)$r->cnt;
        }
        return $map;
    }

    /**
     * Lấy chi tiết công thức BOM của 1 sản phẩm
     */
    public function getRecipesByProduct($productId) {
        $sql = "SELECT pr.id, pr.product_id, pr.ingredient_id, pr.quantity_required,
                       i.ingredient_code, COALESCE(i.name, i.ingredient_name) AS ingredient_name,
                       i.unit, i.cost_price, i.conversion_rate, i.stock_quantity
                FROM product_recipes pr
                INNER JOIN ingredients i ON pr.ingredient_id = i.id
                WHERE pr.product_id = :product_id
                ORDER BY pr.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':product_id' => (int)$productId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Lưu công thức BOM và tự động cập nhật Giá Cost (COGS)
     */
    public function saveProductRecipe($productId, $items) {
        try {
            $this->db->beginTransaction();

            $del = $this->db->prepare("DELETE FROM product_recipes WHERE product_id = :product_id");
            $del->execute([':product_id' => (int)$productId]);

            $totalCalculatedCost = 0;

            if (!empty($items) && is_array($items)) {
                $ins = $this->db->prepare("
                    INSERT INTO product_recipes (product_id, ingredient_id, quantity_required)
                    VALUES (:product_id, :ingredient_id, :qty)
                ");
                $costQuery = $this->db->prepare("SELECT cost_price, conversion_rate FROM ingredients WHERE id = :ing_id");

                foreach ($items as $item) {
                    $ingId = (int)($item['ingredient_id'] ?? 0);
                    $qty   = (float)($item['quantity_required'] ?? 0);
                    if ($ingId > 0 && $qty > 0) {
                        $ins->execute([
                            ':product_id'    => (int)$productId,
                            ':ingredient_id' => $ingId,
                            ':qty'           => $qty
                        ]);

                        $costQuery->execute([':ing_id' => $ingId]);
                        $ingRow = $costQuery->fetch(PDO::FETCH_OBJ);
                        if ($ingRow) {
                            $convRate = max(1, (float)($ingRow->conversion_rate ?? 1));
                            $unitCost = (float)$ingRow->cost_price / $convRate;
                            $totalCalculatedCost += ($unitCost * $qty);
                        }
                    }
                }
            }

            $roundedCost = round($totalCalculatedCost);
            $updCost = $this->db->prepare("UPDATE products SET cost_price = :cost WHERE id = :id");
            $updCost->execute([':cost' => $roundedCost, ':id' => (int)$productId]);

            $this->db->commit();
            return $roundedCost;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }

    /**
     * Kiểm tra trùng mã SKU
     */
    public function checkSkuExists($sku, $excludeId = null) {
        $sql = "SELECT COUNT(*) FROM products WHERE product_code = :sku";
        $params = [':sku' => $sku];

        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params[':exclude_id'] = (int)$excludeId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Tạo mã SKU tự động từ tên món
     */
    public function generateAutoSku($name = '') {
        $prefix = 'SP';
        if (!empty(trim($name))) {
            $str = mb_strtolower(trim($name), 'UTF-8');
            $unicode = [
                'a'=>'á|à|ả|ã|ạ|ă|ắ|ặ|ằ|ẳ|ẵ|â|ấ|ầ|ẩ|ẫ|ậ',
                'd'=>'đ',
                'e'=>'é|è|ẻ|ẽ|ẹ|ê|ế|ề|ể|ễ|ệ',
                'i'=>'í|ì|ỉ|ĩ|ị',
                'o'=>'ó|ò|ỏ|õ|ọ|ô|ố|ồ|ổ|ỗ|ộ|ơ|ớ|ờ|ở|ỡ|ợ',
                'u'=>'ú|ù|ủ|ũ|ụ|ư|ứ|ừ|ử|ữ|ự',
                'y'=>'ý|ỳ|ỷ|ỹ|ỵ',
            ];
            foreach ($unicode as $nonUnicode => $uni) {
                $str = preg_replace("/($uni)/i", $nonUnicode, $str);
            }
            $words = preg_split('/\s+/', preg_replace('/[^a-z0-9\s]/', '', $str));
            $initials = '';
            foreach ($words as $w) {
                if (!empty($w)) $initials .= strtoupper($w[0]);
            }
            if (strlen($initials) >= 2) {
                $prefix = substr($initials, 0, 4);
            }
        }

        $stmt = $this->db->prepare("SELECT product_code FROM products WHERE product_code LIKE :prefix ORDER BY id DESC LIMIT 1");
        $stmt->execute([':prefix' => $prefix . '%']);
        $lastCode = $stmt->fetchColumn();

        $nextNumber = 1;
        if ($lastCode && preg_match('/(\d+)$/', $lastCode, $matches)) {
            $nextNumber = (int)$matches[1] + 1;
        }

        $sku = $prefix . str_pad($nextNumber, 2, '0', STR_PAD_LEFT);
        while ($this->checkSkuExists($sku)) {
            $nextNumber++;
            $sku = $prefix . str_pad($nextNumber, 2, '0', STR_PAD_LEFT);
        }
        return $sku;
    }

    /**
     * Thêm sản phẩm hoặc Combo mới + khởi tạo tồn kho riêng cho chi nhánh hiện tại
     */
    public function createProduct($data, $branchId = 1) {
        $bId = max(1, (int)$branchId);
        $isCombo     = !empty($data['is_combo']) ? 1 : 0;
        $manageStock = (!$isCombo && isset($data['manage_stock']) && $data['manage_stock'] == 1) ? 1 : 0;
        $stockQty    = $manageStock ? max(0, (int)($data['stock_quantity'] ?? 0)) : 0;
        $minStock    = $manageStock ? max(0, (int)($data['min_stock'] ?? 5)) : 0;
        $expiryDate  = ($manageStock && !empty($data['expiry_date'])) ? $data['expiry_date'] : null;
        $modifiersJson = (!$isCombo && !empty($data['modifiers_config'])) ? $data['modifiers_config'] : '[]';

        $sql = "INSERT INTO products 
                    (product_code, product_name, category_id, price, cost_price, is_combo, manage_stock, stock_quantity, min_stock, expiry_date, modifiers_config, image, status) 
                VALUES 
                    (:code, :name, :cat_id, :price, :cost, :is_combo, :manage_stock, :stock, :min_stock, :expiry_date, :modifiers, :image, :status)";
        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute([
            ':code'         => $data['product_code'],
            ':name'         => $data['product_name'],
            ':cat_id'       => $data['category_id'],
            ':price'        => $data['price'],
            ':cost'         => $data['cost_price'],
            ':is_combo'     => $isCombo,
            ':manage_stock' => $manageStock,
            ':stock'        => $stockQty,
            ':min_stock'    => $minStock,
            ':expiry_date'  => $expiryDate,
            ':modifiers'    => $modifiersJson,
            ':image'        => $data['image'],
            ':status'       => $data['status']
        ]);

        if (!$ok) return false;
        $newProductId = (int)$this->db->lastInsertId();

        // Khởi tạo trạng thái phục vụ & tồn riêng trên branch_product_status cho tất cả chi nhánh
        $branches = $this->db->query("SELECT id FROM branches")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($branches)) $branches = [1];
        $insBranch = $this->db->prepare("
            INSERT INTO branch_product_status (branch_id, product_id, is_available, stock_quantity)
            VALUES (:b_id, :p_id, 1, :qty)
        ");
        foreach ($branches as $brId) {
            $insBranch->execute([
                ':b_id' => (int)$brId,
                ':p_id' => $newProductId,
                ':qty'  => ((int)$brId === $bId) ? $stockQty : 0
            ]);
        }

        if ($isCombo && !empty($data['combo_items']) && is_array($data['combo_items'])) {
            $this->saveComboItems($newProductId, $data['combo_items']);
        } elseif (!$isCombo && $manageStock == 0 && !empty($data['recipe_items']) && is_array($data['recipe_items'])) {
            $this->saveProductRecipe($newProductId, $data['recipe_items']);
        }

        return $newProductId;
    }

    /**
     * Cập nhật sản phẩm hoặc Combo (cập nhật tồn kho riêng của chi nhánh hiện tại)
     */
    public function updateProduct($id, $data, $branchId = 1) {
        $bId = max(1, (int)$branchId);
        $isCombo     = !empty($data['is_combo']) ? 1 : 0;
        $manageStock = (!$isCombo && isset($data['manage_stock']) && $data['manage_stock'] == 1) ? 1 : 0;
        $stockQty    = $manageStock ? max(0, (int)($data['stock_quantity'] ?? 0)) : 0;
        $minStock    = $manageStock ? max(0, (int)($data['min_stock'] ?? 5)) : 0;
        $expiryDate  = ($manageStock && !empty($data['expiry_date'])) ? $data['expiry_date'] : null;
        $modifiersJson = (!$isCombo && !empty($data['modifiers_config'])) ? $data['modifiers_config'] : '[]';

        $sql = "UPDATE products 
                SET product_code = :code, 
                    product_name = :name, 
                    category_id = :cat_id, 
                    price = :price, 
                    cost_price = :cost, 
                    is_combo = :is_combo,
                    manage_stock = :manage_stock,
                    min_stock = :min_stock,
                    expiry_date = :expiry_date,
                    modifiers_config = :modifiers,
                    image = :image, 
                    status = :status 
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute([
            ':code'         => $data['product_code'],
            ':name'         => $data['product_name'],
            ':cat_id'       => $data['category_id'],
            ':price'        => $data['price'],
            ':cost'         => $data['cost_price'],
            ':is_combo'     => $isCombo,
            ':manage_stock' => $manageStock,
            ':min_stock'    => $minStock,
            ':expiry_date'  => $expiryDate,
            ':modifiers'    => $modifiersJson,
            ':image'        => $data['image'],
            ':status'       => $data['status'],
            ':id'           => (int)$id
        ]);

        if (!$ok) return false;

        if ($manageStock == 1) {
            $this->updateBranchProductStock($bId, (int)$id, $stockQty);
        } else {
            $this->db->prepare("UPDATE products SET stock_quantity = 0 WHERE id = :id")->execute([':id' => (int)$id]);
        }

        if ($isCombo) {
            $this->db->prepare("DELETE FROM product_recipes WHERE product_id = :id")->execute([':id' => (int)$id]);
            if (isset($data['combo_items']) && is_array($data['combo_items'])) {
                $this->saveComboItems($id, $data['combo_items']);
            }
        } else {
            $this->db->prepare("DELETE FROM product_combo_items WHERE combo_product_id = :id")->execute([':id' => (int)$id]);
            if ($manageStock == 0 && isset($data['recipe_items']) && is_array($data['recipe_items'])) {
                $this->saveProductRecipe($id, $data['recipe_items']);
            }
        }

        return true;
    }

    /**
     * Xóa sản phẩm
     */
    public function deleteProduct($id) {
        $stmt = $this->db->prepare("DELETE FROM products WHERE id = :id");
        return $stmt->execute([':id' => (int)$id]);
    }
}