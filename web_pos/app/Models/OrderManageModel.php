<?php

require_once __DIR__ . '/IngredientModel.php';
// app/Models/OrderManageModel.php
// Model xử lý truy vấn danh sách hóa đơn, thống kê KPI, chi tiết món và nghiệp vụ hủy/hoàn tiền

class OrderManageModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    // Lấy danh sách đơn hàng có phân trang, lọc đa điều kiện và tính 4 chỉ số KPI tổng quan
    public function getOrdersWithStats($filters = [], $limit = 15, $offset = 0) {
        $where  = ["1=1"];
        $params = [];
        // Branch scope is server-derived by the controller; 0 means Admin's all-chain view.
        if (isset($filters['branch_id']) && (int)$filters['branch_id'] > 0) {
            $where[] = "o.branch_id = ?";
            $params[] = (int)$filters['branch_id'];
        }

        // Tìm kiếm theo mã hóa đơn, mã đơn sàn App, tên hoặc số điện thoại khách hàng
        if (!empty($filters['keyword'])) {
            $kw = '%' . trim($filters['keyword']) . '%';
            $where[] = "(o.order_code LIKE ? OR o.app_order_code LIKE ? OR c.customer_name LIKE ? OR c.phone LIKE ?)";
            array_push($params, $kw, $kw, $kw, $kw);
        }

        // Lọc theo mốc thời gian chọn nhanh hoặc khoảng ngày tùy chỉnh
        $datePreset = $filters['date_preset'] ?? '';
        if ($datePreset === 'today') {
            $where[] = "DATE(o.created_at) = CURDATE()";
        } elseif ($datePreset === 'yesterday') {
            $where[] = "DATE(o.created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
        } elseif ($datePreset === '7days') {
            $where[] = "DATE(o.created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
        } elseif ($datePreset === '6months' || $datePreset === '1year') {
            $interval=$datePreset==='6months'?'6 MONTH':'1 YEAR';
            $where[] = "o.created_at >= DATE_SUB(CURDATE(), INTERVAL $interval) AND o.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
        } elseif ($datePreset === 'month') {
            $where[] = "YEAR(o.created_at) = YEAR(CURDATE()) AND MONTH(o.created_at) = MONTH(CURDATE())";
        } else {
            if (!empty($filters['date_from'])) {
                $where[] = "DATE(o.created_at) >= ?";
                $params[] = $filters['date_from'];
            }
            if (!empty($filters['date_to'])) {
                $where[] = "DATE(o.created_at) <= ?";
                $params[] = $filters['date_to'];
            }
        }

        // Lọc theo kênh bán hàng (Tại chỗ, Mang về, Đơn Online App)
        if (!empty($filters['channel']) && $filters['channel'] !== 'ALL') {
            if ($filters['channel'] === 'app') {
                $where[] = "o.order_type IN ('grab', 'shopee')";
            } else {
                $where[] = "o.order_type = ?";
                $params[] = $filters['channel'];
            }
        }

        // Lọc theo trạng thái thanh toán của đơn hàng
        if (!empty($filters['status']) && $filters['status'] !== 'ALL') {
            if ($filters['status'] === 'serving') {
                $where[] = "o.order_status IN ('pending', 'preparing', 'serving')";
            } else {
                $where[] = "o.order_status = ?";
                $params[] = $filters['status'];
            }
        }

        // Lọc theo phương thức thanh toán
        if (!empty($filters['payment']) && $filters['payment'] !== 'ALL') {
            $pm = $filters['payment'];
            if ($pm === 'cash') {
                $where[] = "LOWER(o.payment_method) IN ('cash', 'tien_mat')";
            } elseif ($pm === 'banking') {
                $where[] = "LOWER(o.payment_method) IN ('banking', 'bank', 'qr')";
            } elseif ($pm === 'card') {
                $where[] = "LOWER(o.payment_method) = 'card'";
            } elseif ($pm === 'app') {
                $where[] = "(LOWER(o.payment_method) = 'app' OR o.order_type IN ('grab','shopee'))";
            }
        }

        $whereSql = implode(" AND ", $where);

        // Bước 1: Đếm tổng số bản ghi khớp điều kiện để chia trang
        $sqlCount = "SELECT COUNT(*) 
                     FROM orders o 
                     LEFT JOIN customers c ON o.customer_id = c.id 
                     WHERE {$whereSql}";
        $stmtCount = $this->db->prepare($sqlCount);
        $stmtCount->execute($params);
        $totalRecords = (int)$stmtCount->fetchColumn();

        // Bước 2: Tính toán 4 thẻ KPI (Tổng đơn thành công, Doanh thu thuần, AOV, Đơn hủy/Hoàn tiền)
        $sqlKpi = "SELECT 
                    COUNT(o.id) AS total_all,
                    COALESCE(SUM(CASE WHEN o.order_status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_orders,
                    COALESCE(SUM(CASE WHEN o.order_status = 'completed' THEN o.net_amount ELSE 0 END), 0) AS net_revenue,
                    COALESCE(SUM(CASE WHEN o.order_status IN ('cancelled','refunded') THEN 1 ELSE 0 END), 0) AS cancelled_orders
                   FROM orders o
                   LEFT JOIN customers c ON o.customer_id = c.id
                   WHERE {$whereSql}";
        $stmtKpi = $this->db->prepare($sqlKpi);
        $stmtKpi->execute($params);
        $kpiRow = $stmtKpi->fetch(PDO::FETCH_ASSOC);

        $completedCount = (int)($kpiRow['completed_orders'] ?? 0);
        $netRevenue     = (float)($kpiRow['net_revenue'] ?? 0);
        $cancelledCount = (int)($kpiRow['cancelled_orders'] ?? 0);
        $totalAll       = (int)($kpiRow['total_all'] ?? 0);

        $aov        = $completedCount > 0 ? round($netRevenue / $completedCount) : 0;
        $cancelRate = $totalAll > 0 ? round(($cancelledCount / $totalAll) * 100, 1) : 0;

        // Bước 3: Truy vấn danh sách đơn hàng hiển thị lên bảng
        $sqlList = "SELECT o.*,
                           c.customer_name, c.phone AS customer_phone, c.member_rank,
                           t.table_name, a.area_name,
                           u.fullname AS cashier_name, u.username AS cashier_code,
                           (SELECT COALESCE(SUM(od.quantity), 0) FROM order_details od WHERE od.order_id = o.id) AS total_items
                    FROM orders o
                    LEFT JOIN customers c ON o.customer_id = c.id
                    LEFT JOIN tables t ON o.table_id = t.id
                    LEFT JOIN areas a ON t.area_id = a.id
                    LEFT JOIN users u ON o.user_id = u.id
                    WHERE {$whereSql}
                    ORDER BY o.created_at DESC, o.id DESC
                    " . ($limit===null ? "" : "LIMIT ".(int)$limit." OFFSET ".(int)$offset);

        $stmtList = $this->db->prepare($sqlList);
        $stmtList->execute($params);

        return [
            'orders'        => $stmtList->fetchAll(PDO::FETCH_ASSOC),
            'total_records' => $totalRecords,
            'kpi'           => [
                'completed_orders' => $completedCount,
                'net_revenue'      => $netRevenue,
                'aov'              => $aov,
                'cancelled_orders' => $cancelledCount,
                'cancel_rate'      => $cancelRate
            ]
        ];
    }

    // Lấy dữ liệu chi tiết một hóa đơn (Khách hàng, danh sách món, tính tiền, lịch sử thao tác)
    public function getOrderDetail($orderId, $branchId = 0) {
        $sql = "SELECT o.*,
                       c.customer_name, c.phone AS customer_phone, c.member_rank,
                       t.table_name, a.area_name,
                       u.fullname AS cashier_name, u.username AS cashier_code,
                       s.shift_name
                FROM orders o
                LEFT JOIN customers c ON o.customer_id = c.id
                LEFT JOIN tables t ON o.table_id = t.id
                LEFT JOIN areas a ON t.area_id = a.id
                LEFT JOIN users u ON o.user_id = u.id
                LEFT JOIN shifts s ON o.shift_id = s.id
                WHERE o.id = ?";
        $params = [(int)$orderId];
        if ((int)$branchId > 0) { $sql .= " AND o.branch_id = ?"; $params[] = (int)$branchId; }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) return null;

        // Lấy các món đã gọi trong order_details và giải mã JSON topping/đường/đá
        $stmtItems = $this->db->prepare("SELECT od.*, p.product_name, p.product_code 
                                         FROM order_details od 
                                         LEFT JOIN products p ON od.product_id = p.id 
                                         WHERE od.order_id = ? ORDER BY od.id ASC");
        $stmtItems->execute([$orderId]);
        $rawItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        $order['items'] = array_map(function($item) {
            $opts = !empty($item['options_json']) ? json_decode($item['options_json'], true) : [];
            return [
                'product_code' => $item['product_code'] ?? '',
                'product_name' => $item['product_name'] ?? 'Sản phẩm',
                'quantity'     => (int)$item['quantity'],
                'unit_price'   => (float)$item['unit_price'],
                'subtotal'     => (float)$item['subtotal'],
                'size'         => $opts['size'] ?? '',
                'sugar'        => $opts['sugar'] ?? '',
                'ice'          => $opts['ice'] ?? '',
                'toppings'     => $opts['toppings'] ?? [],
                'item_note'    => $item['item_note'] ?? ''
            ];
        }, $rawItems);

        // Khởi tạo dữ liệu Audit Log (Nếu đơn cũ chưa có log JSON thì dựng lại từ thông tin tạo đơn)
        $logs = !empty($order['audit_log']) ? json_decode($order['audit_log'], true) : [];
        if (!is_array($logs) || empty($logs)) {
            $staffLabel = $order['cashier_name'] ?: ($order['cashier_code'] ?: 'NV01');
            $createdTime = date('H:i', strtotime($order['created_at']));
            $logs = [
                ['time' => $createdTime, 'actor' => $staffLabel, 'action' => 'Khởi tạo giao dịch tại quầy POS'],
                ['time' => $createdTime, 'actor' => $staffLabel, 'action' => 'Chuyển phiếu chế biến xuống quầy pha chế']
            ];
            if ($order['order_status'] === 'completed') {
                $pmLabel = $this->getPaymentMethodName($order['payment_method'], $order['order_type']);
                $logs[] = ['time' => $createdTime, 'actor' => $staffLabel, 'action' => "Hoàn tất thanh toán ({$pmLabel})"];
            } elseif ($order['order_status'] === 'cancelled') {
                $reason = $order['cancel_reason'] ?: 'Hủy giao dịch';
                $logs[] = ['time' => $createdTime, 'actor' => 'Quản trị viên', 'action' => "Hủy hóa đơn & hoàn tiền — Lý do: {$reason}"];
            }
        }
        $order['parsed_audit_log'] = $logs;

        return $order;
    }

    /** Hoàn tồn sản phẩm đóng gói đúng chi nhánh; combo được bung ngược về các món con. */
    private function assertProductRestorable(int $productId, int $branchId): void {
        $stmt = $this->db->prepare("SELECT COALESCE(bps.expiry_date, p.expiry_date) AS expiry_date FROM products p LEFT JOIN branch_product_status bps ON bps.product_id=p.id AND bps.branch_id=? WHERE p.id=? FOR UPDATE");
        $stmt->execute([$branchId, $productId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || (!empty($row['expiry_date']) && $row['expiry_date'] < date('Y-m-d'))) {
            throw new RuntimeException('Sản phẩm không còn đủ điều kiện hoàn tồn. Vui lòng đối soát hoặc chọn không hoàn tồn.');
        }
    }

    private function restoreProductStockForBranch($productId, $quantity, $branchId, $depth = 0) {
        if ($depth > 8 || $productId <= 0 || $quantity <= 0 || $branchId <= 0) return;
        $st = $this->db->prepare("SELECT id, manage_stock, is_combo FROM products WHERE id = ? LIMIT 1");
        $st->execute([(int)$productId]);
        $product = $st->fetch(PDO::FETCH_ASSOC);
        if (!$product) return;
        if ((int)$product['is_combo'] === 1) {
            $children = $this->db->prepare("SELECT child_product_id, quantity FROM product_combo_items WHERE combo_product_id = ?");
            $children->execute([(int)$productId]);
            foreach ($children->fetchAll(PDO::FETCH_ASSOC) as $child) {
                $this->restoreProductStockForBranch((int)$child['child_product_id'], $quantity * (int)$child['quantity'], $branchId, $depth + 1);
            }
            // Tiếp tục để hoàn cả tồn trực tiếp nếu combo có bật quản lý tồn riêng.
        }
        if ((int)$product['manage_stock'] === 1) {
            $this->assertProductRestorable((int)$productId, (int)$branchId);
            $upsert = $this->db->prepare("INSERT INTO branch_product_status (branch_id, product_id, is_available, stock_quantity) VALUES (?, ?, 1, ?) ON DUPLICATE KEY UPDATE stock_quantity = stock_quantity + VALUES(stock_quantity)");
            $upsert->execute([$branchId, (int)$productId, (int)$quantity]);
            $this->db->prepare("UPDATE products p SET p.stock_quantity = (SELECT COALESCE(SUM(bps.stock_quantity),0) FROM branch_product_status bps WHERE bps.product_id = p.id) WHERE p.id = ?")
                     ->execute([(int)$productId]);
        }
    }

    /**
     * Khôi phục nguyên liệu từ log FEFO gốc của đơn. Log lưu batch_code và lượng trừ,
     * nên việc hoàn đơn trả đúng lô đã xuất thay vì cộng vào tồn nguyên liệu tổng.
     */
    private function restoreIngredientBatchesFromOrderLogs($order, $branchId, $actorName) {
        if ($branchId <= 0 || empty($order['order_code'])) return;
        $needle = '%đơn #' . $order['order_code'] . '%';
        $logs = $this->db->prepare("SELECT id, ingredient_id, change_qty, note FROM ingredient_logs WHERE branch_id = ? AND action_type = 'export' AND note LIKE ? ORDER BY id ASC");
        $logs->execute([$branchId, $needle]);
        $ingredientModel = new IngredientModel($this->db);
        $restored = [];
        foreach ($logs->fetchAll(PDO::FETCH_ASSOC) as $log) {
            if (!preg_match('/đơn #' . preg_quote((string)$order['order_code'], '/') . '(?=\s|$)/u', (string)$log['note'])) continue;
            $logRestored = 0.0;
            preg_match_all('/\[([^\]]+)\]/u', (string)$log['note'], $groups);
            foreach (($groups[1] ?? []) as $group) {
                // Mỗi nhóm FEFO có dạng: MÃ_LÔ (-số_lượng), MÃ_LÔ_2 (-số_lượng)
                if (!preg_match('/\(-([0-9]+(?:\.[0-9]+)?)\)/', $group)) continue;
                $parts = preg_split('/,\s*(?=[^,]+\s+\(-[0-9])/', $group);
                foreach ($parts as $part) {
                    if (!preg_match('/^\s*(.*?)\s+\(-([0-9]+(?:\.[0-9]+)?)\)\s*$/u', $part, $m)) continue;
                    $batchCode = trim($m[1]);
                    $qty = (float)$m[2];
                    if ($batchCode === '' || $qty <= 0) continue;
                    $batchQ = $this->db->prepare("SELECT id, note, expiry_date FROM ingredient_batches WHERE branch_id = ? AND ingredient_id = ? AND batch_code = ? LIMIT 1 FOR UPDATE");
                    $batchQ->execute([$branchId, (int)$log['ingredient_id'], $batchCode]);
                    $batch = $batchQ->fetch(PDO::FETCH_ASSOC);
                    if (!$batch || stripos((string)($batch['note'] ?? ''), 'Xuất hủy:') !== false ||
                        (!empty($batch['expiry_date']) && $batch['expiry_date'] < date('Y-m-d'))) {
                        throw new RuntimeException('Lô nguyên liệu không còn đủ điều kiện hoàn tồn. Hãy đối soát hoặc chọn không hoàn tồn.');
                    }
                    $this->db->prepare("UPDATE ingredient_batches SET remaining_qty = remaining_qty + ?, status = 1 WHERE id = ? AND branch_id = ?")
                             ->execute([$qty, (int)$batch['id'], $branchId]);
                    $key = (int)$log['ingredient_id'];
                    $restored[$key] = ($restored[$key] ?? 0) + $qty;
                    $logRestored += $qty;
                }
            }
            if (abs($logRestored - abs((float)$log['change_qty'])) > 0.002) {
                throw new RuntimeException('Nhật ký xuất lô không đủ thông tin hoàn tồn. Vui lòng đối soát hoặc chọn không hoàn tồn.');
            }
        }
        foreach ($restored as $ingredientId => $qty) {
            $ingredientModel->syncBranchStockFromBatches($branchId, (int)$ingredientId);
            $ing = $ingredientModel->getById((int)$ingredientId, $branchId);
            $after = (float)($ing->branch_stock_quantity ?? 0);
            $ingredientModel->addLog($branchId, (int)$ingredientId, 'adjust', $qty, max(0, $after - $qty), $after,
                'Hoàn tồn theo lô FEFO do hủy đơn ' . $order['order_code'], $actorName);
        }
    }

    // Nghiệp vụ Hủy hóa đơn / Hoàn tiền: Cập nhật trạng thái, hoàn tồn kho và điều chỉnh lại điểm thành viên
    public function cancelAndRefundOrder($orderId, $reason, $actorName = 'Quản trị viên', $branchId = 0, $cancelRequestId = 0, $reviewerId = 0, $reviewReason = '', $stockAction = '') {
        if (!in_array($stockAction, ['restore', 'waste'], true)) {
            return ['success'=>false,'message'=>'Vui lòng chọn cách xử lý tồn kho.'];
        }
        try {
            $this->db->beginTransaction();

            // Khóa dòng dữ liệu đơn hàng để tránh xung đột khi nhiều thao tác cùng lúc
            $sqlOrder = "SELECT * FROM orders WHERE id = ?";
            $orderParams = [(int)$orderId];
            if ((int)$branchId > 0) { $sqlOrder .= " AND branch_id = ?"; $orderParams[] = (int)$branchId; }
            $sqlOrder .= " FOR UPDATE";
            $stmt = $this->db->prepare($sqlOrder);
            $stmt->execute($orderParams);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Không tìm thấy dữ liệu hóa đơn trên hệ thống.'];
            }
            if ($order['order_status'] === 'cancelled') {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Hóa đơn này đã được hủy và hoàn tiền trước đó.'];
            }
            $createdTs = strtotime($order['created_at'] ?? 'now');
            if (!$createdTs || $createdTs < (time() - 86400)) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Không thể hủy đơn hàng đã quá 24 giờ kể từ lúc tạo.'];
            }
            if (!in_array($order['order_status'], ['completed', 'serving', 'pending', 'preparing'], true)) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Trạng thái đơn hàng hiện tại không hỗ trợ hủy.'];
            }

            $paid = $order['order_status'] === 'completed';
            $stockAction = $paid ? $stockAction : 'none';
            $stockLabel = ['restore'=>'Hoàn tồn hàng còn sử dụng được', 'waste'=>'Không hoàn tồn (ghi nhận hao hụt)', 'none'=>'Đơn chưa thanh toán, không hoàn tồn'][$stockAction];

            // Ghi nhận dấu vết hủy đơn vào Audit Log
            $existingLogs = !empty($order['audit_log']) ? json_decode($order['audit_log'], true) : [];
            if (!is_array($existingLogs)) $existingLogs = [];
            if (empty($existingLogs)) {
                $existingLogs[] = [
                    'time'   => date('H:i', strtotime($order['created_at'])),
                    'actor'  => 'Thu ngân',
                    'action' => 'Khởi tạo & thanh toán hóa đơn tại quầy POS'
                ];
            }
            $existingLogs[] = [
                'time'   => date('H:i d/m'),
                'actor'  => $actorName,
                'action' => ($paid ? 'Hủy hóa đơn/hoàn tiền' : 'Hủy đơn chưa thanh toán') . ' — ' . $stockLabel . ' — Lý do: ' . $reason,
                'stock_action' => $stockAction
            ];

            // Bước 1: Cập nhật trạng thái đơn sang cancelled
            $stmtUpd = $this->db->prepare("UPDATE orders SET order_status = 'cancelled', cancel_reason = ?, audit_log = ? WHERE id = ?");
            $stmtUpd->execute([$reason, json_encode($existingLogs, JSON_UNESCAPED_UNICODE), $orderId]);

            // Chỉ hoàn những hàng đã xuất khi thanh toán; món đã chế biến không tăng tồn.
            if ($stockAction === 'restore') {
                $orderBranchId = (int)$order['branch_id'];
                $issuedProducts = null;
                foreach ($existingLogs as $entry) {
                    if (isset($entry['issued_products']) && is_array($entry['issued_products'])) $issuedProducts = $entry['issued_products'];
                }
                if ($issuedProducts !== null) {
                    foreach ($issuedProducts as $pid => $qty) {
                        $this->assertProductRestorable((int)$pid, $orderBranchId);
                        $stock = $this->db->prepare("UPDATE branch_product_status SET stock_quantity = stock_quantity + ? WHERE branch_id = ? AND product_id = ?");
                        $stock->execute([(int)$qty, $orderBranchId, (int)$pid]);
                        if ($stock->rowCount() !== 1) throw new RuntimeException('Không tìm thấy tồn sản phẩm gốc; vui lòng đối soát.');
                        $this->db->prepare("UPDATE products p SET p.stock_quantity = (SELECT COALESCE(SUM(bps.stock_quantity),0) FROM branch_product_status bps WHERE bps.product_id = p.id) WHERE p.id = ?")->execute([(int)$pid]);
                    }
                } else {
                    // Đơn lịch sử chưa có snapshot: đối soát thành phần hiện tại trước khi chọn hoàn.
                    $stmtDetails = $this->db->prepare("SELECT od.*, p.manage_stock, p.is_combo FROM order_details od LEFT JOIN products p ON od.product_id = p.id WHERE od.order_id = ?");
                    $stmtDetails->execute([$orderId]);
                    foreach ($stmtDetails->fetchAll(PDO::FETCH_ASSOC) as $d) {
                        if (strpos($d['item_note'] ?? '', '[QUÀ TẶNG') !== false) continue;
                        $this->restoreProductStockForBranch((int)$d['product_id'], (int)$d['quantity'], $orderBranchId);
                    }
                }
                $this->restoreIngredientBatchesFromOrderLogs($order, $orderBranchId, $actorName);
            }

            // Bước 3: Điều chỉnh lại điểm thưởng & doanh số tích lũy nếu hóa đơn có gắn thẻ thành viên
            if ($paid && !empty($order['customer_id'])) {
                $cid = (int)$order['customer_id'];
                $earned = (int)($order['points_earned'] ?? 0);
                $redeemed = (int)($order['points_redeemed'] ?? 0);
                $netPointDelta = $redeemed - $earned;
                $finalAmt = (float)($order['final_amount'] ?? 0);

                $stmtCust = $this->db->prepare("UPDATE customers SET 
                    total_points = GREATEST(0, total_points + ?),
                    maintained_points = GREATEST(0, maintained_points - ?),
                    lifetime_spend = GREATEST(0, lifetime_spend - ?)
                    WHERE id = ?");
                $stmtCust->execute([$netPointDelta, max(0, $earned), $finalAmt, $cid]);

                if ($netPointDelta !== 0) {
                    $stmtBal = $this->db->prepare("SELECT total_points FROM customers WHERE id = ?");
                    $stmtBal->execute([$cid]);
                    $balAfter = (int)$stmtBal->fetchColumn();

                    $stmtLog = $this->db->prepare("INSERT INTO point_transactions (customer_id, order_id, type, points_change, balance_after, description, created_by) 
                                                   VALUES (?, ?, 'adjust', ?, ?, ?, ?)");
                    $stmtLog->execute([
                        $cid,
                        $orderId,
                        $netPointDelta,
                        $balAfter,
                        "Điều chỉnh điểm do hủy hóa đơn {$order['order_code']} ({$reason})",
                        $actorName
                    ]);
                }
            }

            if ((int)$cancelRequestId > 0) {
                $reviewUpdate = $this->db->prepare("UPDATE order_cancel_requests SET status='approved', reviewed_by=?, reviewed_by_name=?, review_reason=?, reviewed_at=NOW() WHERE id=? AND order_id=? AND status='pending'");
                $reviewUpdate->execute([(int)$reviewerId, (string)$actorName, mb_substr(($reviewReason !== '' ? $reviewReason . ' — ' : '') . $stockLabel, 0, 255), (int)$cancelRequestId, (int)$orderId]);
                if ($reviewUpdate->rowCount() !== 1) {
                    throw new RuntimeException('Yêu cầu hủy đã được xử lý hoặc không còn hợp lệ; giao dịch hoàn đơn đã được hủy.');
                }
            }

            $this->db->commit();
            return [
                'success' => true,
                'stock_action' => $stockAction, 'message' => "Đã hủy hóa đơn {$order['order_code']}. {$stockLabel}."
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[Hủy đơn] ' . $e->getMessage());
            return ['success'=>false,'message'=>$e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Không thể hoàn tất hủy đơn. Vui lòng thử lại.'];
        }
    }

    // Lấy toàn bộ danh sách đơn theo bộ lọc để xuất file báo cáo Excel/CSV
    public function getOrdersForExport($filters = []) {
        $res = $this->getOrdersWithStats($filters, null, 0);
        return $res['orders'] ?? [];
    }

    // Chuẩn hóa tên phương thức thanh toán sang tiếng Việt thương mại
    private function getPaymentMethodName($method, $orderType) {
        $pm = strtolower($method ?? 'cash');
        if (in_array($orderType, ['grab', 'shopee']) || $pm === 'app') return 'Ứng dụng giao hàng';
        if (in_array($pm, ['banking', 'bank', 'qr'])) return 'Chuyển khoản / QR Code';
        if (in_array($pm, ['card', 'wallet', 'momo', 'zalopay'])) return 'Thẻ (lịch sử)';
        return 'Tiền mặt';
    }

    /** Danh sách theo chi nhánh đã được Controller xác thực. */
    public function getCancelledOrders(int $branchId): array {
        $sql = "SELECT o.id, o.order_code, o.created_at, o.final_amount, o.cancel_reason,
                       o.order_status, o.audit_log, b.branch_name, u.fullname AS cashier_name
                FROM orders o
                LEFT JOIN branches b ON b.id = o.branch_id
                LEFT JOIN users u ON u.id = o.user_id
                WHERE o.order_status IN ('cancelled','refunded')";
        $params = [];
        if ($branchId > 0) { $sql .= " AND o.branch_id = ?"; $params[] = $branchId; }
        $sql .= " ORDER BY o.created_at DESC LIMIT 300";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['stock_action'] = null;
            foreach ((json_decode($row['audit_log'] ?? '[]', true) ?: []) as $entry) {
                if (isset($entry['stock_action'])) $row['stock_action'] = $entry['stock_action'];
            }
            unset($row['audit_log']);
        }
        return $rows;
    }

    /** Danh sách theo chi nhánh đã được Controller xác thực. */
    public function getCancelRequests(int $branchId): array {
        $sql = "SELECT cr.*, o.order_code, o.order_status, o.created_at AS order_created_at, u.fullname AS cashier_name
                FROM order_cancel_requests cr INNER JOIN orders o ON o.id = cr.order_id
                LEFT JOIN users u ON u.id = cr.requested_by WHERE 1=1";
        $params = [];
        if ($branchId > 0) { $sql .= " AND cr.branch_id = ?"; $params[] = $branchId; }
        $sql .= " ORDER BY CASE WHEN cr.status='pending' THEN 0 ELSE 1 END, cr.requested_at DESC LIMIT 200";
        $st = $this->db->prepare($sql); $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Khi quản lý hủy trực tiếp, đóng các yêu cầu chờ của chính hóa đơn đó. */
    public function closePendingAfterDirectCancel(int $orderId, int $reviewerId, string $actorName): void {
        $stmt = $this->db->prepare("UPDATE order_cancel_requests SET status='approved', reviewed_by=?, reviewed_by_name=?, review_reason='Quản lý hủy trực tiếp', reviewed_at=NOW() WHERE order_id=? AND status='pending'");
        $stmt->execute([$reviewerId, $actorName, $orderId]);
    }

    /**
     * Khóa bản ghi đơn trong khi kiểm tra thời hạn và yêu cầu đang chờ.
     * Điều này ngăn hai phiên thu ngân gửi trùng yêu cầu cho cùng một đơn.
     */
    public function createCancellationRequest(int $orderId, int $branchId, int $userId, string $name, string $reason): array {
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare("SELECT id, order_code, order_status, created_at FROM orders WHERE id = ? AND branch_id = ? LIMIT 1 FOR UPDATE");
            $q->execute([$orderId, $branchId]);
            $order = $q->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new RuntimeException('Không tìm thấy đơn trong chi nhánh được phân công.', 404);
            }
            if (!$order['created_at'] || strtotime($order['created_at']) < time() - 86400) {
                throw new RuntimeException('Đơn hàng đã quá 24 giờ, không thể yêu cầu hủy.', 422);
            }
            if (!in_array($order['order_status'], ['completed','serving','pending','preparing'], true)) {
                throw new RuntimeException('Trạng thái đơn không hỗ trợ yêu cầu hủy.', 422);
            }
            $pending = $this->db->prepare("SELECT id FROM order_cancel_requests WHERE order_id = ? AND status = 'pending' LIMIT 1");
            $pending->execute([$orderId]);
            if ($pending->fetchColumn()) {
                throw new RuntimeException('Đơn này đã có yêu cầu hủy đang chờ duyệt.', 409);
            }
            $ins = $this->db->prepare("INSERT INTO order_cancel_requests (order_id, branch_id, requested_by, requested_by_name, reason) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$orderId, $branchId, $userId, $name, $reason]);
            $this->db->commit();
            return $order;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Không trả yêu cầu ngoài phạm vi chi nhánh hoặc yêu cầu đã được xử lý. */
    public function findPendingCancellation(int $requestId, int $branchId) {
        $sql = "SELECT * FROM order_cancel_requests WHERE id = ?";
        $params = [$requestId];
        if ($branchId > 0) { $sql .= " AND branch_id = ?"; $params[] = $branchId; }
        $sql .= " AND status = 'pending' LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    /** Chỉ thay đổi yêu cầu còn pending để tránh duyệt/từ chối đè nhau. */
    public function rejectPendingCancellation(int $requestId, int $reviewerId, string $reviewer, string $reviewReason): bool {
        $stmt = $this->db->prepare("UPDATE order_cancel_requests SET status='rejected', reviewed_by=?, reviewed_by_name=?, review_reason=?, reviewed_at=NOW() WHERE id=? AND status='pending'");
        $stmt->execute([$reviewerId, $reviewer, $reviewReason, $requestId]);
        return $stmt->rowCount() === 1;
    }
}
