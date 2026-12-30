<?php
// app/Controllers/ProductController.php
// Controller điều phối Thực đơn bán hàng, Tồn kho theo chi nhánh, Combo, Công thức BOM,
// Dynamic Modifiers, Đồng bộ Best Seller & Kho nguyên liệu Lô FEFO đa chi nhánh

require_once APP_PATH . '/Models/ProductModel.php';
require_once APP_PATH . '/Models/IngredientModel.php';

class ProductController extends Controller {
    private $productModel;
    private $ingredientModel;

    public function __construct() {
        $this->productModel = $this->model('ProductModel');
        $this->ingredientModel = $this->model('IngredientModel');
    }

    /**
     * Lấy vai trò người dùng hiện tại ('admin', 'manager', 'cashier')
     */
    protected function getCurrentRole() {
        return strtolower($_SESSION['user']['role'] ?? 'cashier');
    }

    /**
     * Lấy ID chi nhánh đang thao tác (Manager khóa theo chi nhánh được giao, Admin lấy theo Header)
     */
    protected function getActiveBranchId() {
        $role = $this->getCurrentRole();
        $userBranch = (int)($_SESSION['user']['branch_id'] ?? 1);
        if ($role !== 'admin') {
            return max(1, $userBranch);
        }
        return (int)($_SESSION['current_branch_id'] ?? $userBranch);
    }

    protected function getCurrentUserName() {
        return $_SESSION['user']['fullname'] ?? ($_SESSION['fullname'] ?? 'Quản Trị Viên');
    }

    /**
     * Chốt chặn chỉ cho phép Admin thực hiện các thao tác thay đổi thực đơn gốc / BOM toàn chuỗi
     */
    private function requireManagerOrAdmin($isAjax = true) {
        if (!in_array($this->getCurrentRole(), ['admin', 'manager'], true)) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['success'=>false,'message'=>'Chức năng chỉ dành cho Admin/Manager.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $_SESSION['error'] = 'Bạn không có quyền thực hiện thao tác này!';
            header('Location: ' . BASE_URL . '/pos');
            exit;
        }
    }

    private function isShiftLead() {
        return $this->getCurrentRole() === 'cashier' && (int)($_SESSION['user']['is_shift_lead'] ?? 0) === 1;
    }

    private function requireStockOperator($isAjax = true) {
        if (!in_array($this->getCurrentRole(), ['admin', 'manager'], true) && !$this->isShiftLead()) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Chỉ Admin, Manager hoặc nhân viên được phân công Trưởng ca mới có quyền thao tác kho.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $_SESSION['error'] = 'Bạn không có quyền thao tác kho!';
            header('Location: ' . BASE_URL . '/product?tab=ingredients');
            exit;
        }
    }

    private function requireAdminOnly($isAjax = false) {
        if ($this->getCurrentRole() !== 'admin') {
            if ($isAjax) {
                header('Content-Type: application/json');
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Chỉ Quản trị viên chuỗi (Admin) mới có quyền thay đổi thực đơn gốc & định mức BOM!']);
                exit;
            }
            $_SESSION['error'] = 'Chỉ Quản trị viên chuỗi (Admin) mới có quyền thêm/sửa/xóa thực đơn gốc!';
            header("Location: " . BASE_URL . "/product");
            exit;
        }
    }

    /**
     * Trang chính Quản lý Sản phẩm & Kho nguyên liệu đa chi nhánh
     */
    public function index() {
        $role     = $this->getCurrentRole();
        $branchId = $this->getActiveBranchId();

        // Truyền đúng $branchId để lấy tồn kho & trạng thái phục vụ riêng từng chi nhánh
        $products    = $this->productModel->getAllProducts($branchId);
        $ingredients = $this->ingredientModel->getAllIngredients($branchId);

        $categoryModel = $this->model('CategoryModel');
        $ingredientCategories = $categoryModel ? $categoryModel->getIngredientCategories(true) : [];

        $lowStockCount = 0;
        foreach ($ingredients as $ing) {
            $item = (array)$ing;
            $qty = (float)($item['stock_quantity'] ?? 0);
            $min = (float)($item['min_stock'] ?? 0);
            if ($qty <= $min) {
                $lowStockCount++;
            }
        }
        $recipeCounts = $this->productModel->getRecipeCountsByProduct();
        $activeTab = $_GET['tab'] ?? 'products';

        $this->view('products/index', [
            'products'             => $products,
            'ingredients'          => $ingredients,
            'ingredientCategories' => $ingredientCategories,
            'lowStockCount'        => $lowStockCount,
            'recipeCounts'         => $recipeCounts,
            'activeTab'            => $activeTab,
            'isAdmin'              => ($role === 'admin'),
            'isReadOnly'           => ($role === 'cashier' && !$this->isShiftLead()),
            'isShiftLead'          => $this->isShiftLead(),
            'activeBranchId'       => $branchId
        ]);
    }

    // ==================== QUẢN LÝ NGUYÊN LIỆU & KHO LÔ FEFO ====================

    public function storeIngredient() {
        $this->requireAdminOnly(false);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $code            = trim($_POST['ingredient_code'] ?? '');
            $name            = trim($_POST['ingredient_name'] ?? '');
            $category_id     = $_POST['category_id'] ?? null;
            $unit            = trim($_POST['unit'] ?? '');
            $purchase_unit   = trim($_POST['purchase_unit'] ?? '');
            $conversion_rate = (float)($_POST['conversion_rate'] ?? 1);
            $cost_price      = (float)($_POST['cost_price'] ?? 0);
            $input_stock     = (float)($_POST['stock_quantity'] ?? 0);
            $min_stock       = (float)($_POST['min_stock'] ?? 0);
            $expiry_date     = trim($_POST['nearest_expiry_date'] ?? '');

            if (empty($code) || empty($name) || empty($category_id) || empty($unit)) {
                $_SESSION['error'] = "Vui lòng điền đầy đủ Mã, Tên, Nhóm nguyên liệu và Đơn vị tính!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            if (empty($purchase_unit) || $purchase_unit === $unit || $conversion_rate <= 1) {
                $purchase_unit = null;
                $conversion_rate = 1;
            }

            if ($input_stock < 0 || $min_stock < 0 || $cost_price < 0) {
                $_SESSION['error'] = "Số lượng tồn, mức cảnh báo và giá nhập không được là số âm!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            if ($this->ingredientModel->checkCodeExists($code)) {
                $_SESSION['error'] = "Mã nguyên liệu '{$code}' đã tồn tại!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $baseStockQuantity = $purchase_unit ? ($input_stock * $conversion_rate) : $input_stock;
            $targetBranch = $this->getActiveBranchId();

            if ($baseStockQuantity > 0 && $targetBranch <= 0) {
                $_SESSION['error'] = "Vui lòng chọn một chi nhánh cụ thể trên thanh Header nếu có nhập tồn đầu kỳ!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $data = [
                'category_id'         => $category_id,
                'ingredient_code'     => $code,
                'ingredient_name'     => $name,
                'unit'                => $unit,
                'purchase_unit'       => $purchase_unit,
                'conversion_rate'     => $conversion_rate,
                'cost_price'          => $cost_price,
                'stock_quantity'      => $baseStockQuantity,
                'min_stock'           => $min_stock,
                'nearest_expiry_date' => $expiry_date !== '' ? $expiry_date : null
            ];

            if ($this->ingredientModel->createIngredient($data, max(1, $targetBranch), $this->getCurrentUserName())) {
                AuditLogger::log('INVENTORY', 'CREATE_INGREDIENT', "Tạo danh mục nguyên liệu mới: {$name} ({$code})", $code, 'normal', null, max(1, $targetBranch));
                $_SESSION['success'] = "Đã thêm nguyên liệu '{$name}' vào kho!";
            } else {
                $_SESSION['error'] = "Lỗi khi lưu nguyên liệu!";
            }
            header("Location: " . BASE_URL . "/product?tab=ingredients");
            exit;
        }
    }

    /**
     * Nhập hàng vào kho chi nhánh -> Tạo Lô FEFO mới & ghi Audit Log
     */
    public function importIngredient() {
        $this->requireStockOperator(false);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $targetBranch = $this->getActiveBranchId();
            if ($targetBranch <= 0) {
                $_SESSION['error'] = "Vui lòng chọn một chi nhánh cụ thể trên thanh Header trước khi nhập lô kho!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $id           = (int)($_POST['id'] ?? 0);
            $add_quantity = (float)($_POST['add_quantity'] ?? 0);
            $import_mode  = trim($_POST['import_unit_mode'] ?? 'base');
            $cost_price   = isset($_POST['cost_price']) && $_POST['cost_price'] !== '' ? (float)$_POST['cost_price'] : null;
            $expiry_date  = trim($_POST['expiry_date'] ?? '');
            $note         = trim($_POST['import_note'] ?? '');

            if ($id <= 0 || $add_quantity <= 0) {
                $_SESSION['error'] = "Số lượng nhập thêm phải lớn hơn 0!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $ing = $this->ingredientModel->getById($id, $targetBranch);
            if (!$ing) {
                $_SESSION['error'] = "Không tìm thấy nguyên liệu!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            // Chỉ Admin mới được đổi giá vốn chuẩn toàn chuỗi; Manager nhập kho giữ nguyên giá vốn chuẩn
            if ($this->getCurrentRole() !== 'admin') {
                $cost_price = null;
            }

            $convRate = (float)($ing->conversion_rate ?? 1);
            $hasPurchaseUnit = !empty($ing->purchase_unit) && $convRate > 1;

            if ($import_mode === 'purchase' && $hasPurchaseUnit) {
                $addBaseQty = $add_quantity * $convRate;
                $unitLabel  = "{$add_quantity} {$ing->purchase_unit} (+{$addBaseQty} {$ing->unit})";
                $logNote    = "Nhập {$add_quantity} {$ing->purchase_unit}" . ($note ? " - {$note}" : '');
            } else {
                $addBaseQty = $add_quantity;
                $unitLabel  = "+{$addBaseQty} {$ing->unit}";
                $logNote    = "Nhập lẻ {$add_quantity} {$ing->unit}" . ($note ? " - {$note}" : '');
                if ($hasPurchaseUnit) {
                    $cost_price = null;
                }
            }

            $batchCode = $this->ingredientModel->importStock($targetBranch, $id, $addBaseQty, $cost_price, $expiry_date, $logNote, $this->getCurrentUserName());
            if ($batchCode) {
                if ($cost_price !== null) {
                    $this->productModel->syncProductCostsByIngredient($id);
                }
                AuditLogger::log('INVENTORY', 'IMPORT_BATCH', "Nhập kho {$ing->ingredient_name} ({$unitLabel}) - Mã lô {$batchCode}", $batchCode, 'normal', ['expiry' => $expiry_date], $targetBranch);
                $_SESSION['success'] = "Nhập kho thành công ({$unitLabel}) — Đã tạo lô {$batchCode}!";
            } else {
                $_SESSION['error'] = "Không thể cập nhật nhập kho!";
            }
            header("Location: " . BASE_URL . "/product?tab=ingredients");
            exit;
        }
    }

    /** Xuất báo cáo lô FEFO theo chi nhánh đang chọn (Excel hoặc bản in PDF). */
    public function exportFefoReport() {
        $this->requireManagerOrAdmin(true);
        $branchId = $this->getActiveBranchId();
        if ($branchId <= 0 && $this->getCurrentRole() !== 'admin') {
            http_response_code(403);
            exit('Không có quyền xuất báo cáo toàn chuỗi.');
        }
        $rows = $this->ingredientModel->getFefoReport($branchId);
        require_once APP_PATH.'/Helpers/ReportExport.php';
        $headers=['Mã CN', 'Chi nhánh', 'Mã nguyên liệu', 'Nguyên liệu', 'ĐVT', 'Mã lô', 'SL nhập', 'SL còn', 'Giá nhập/ĐVT', 'Hạn sử dụng', 'Ngày nhập', 'Ngày nhận', 'Trạng thái', 'Ghi chú'];
        $records=[];
        foreach ($rows as $r) {
            $records[]=[$r['branch_code'], $r['branch_name'], $r['ingredient_code'], $r['ingredient_name'], $r['unit'], $r['batch_code'], $r['initial_qty'], $r['remaining_qty'], $r['unit_cost'], $r['expiry_date'], $r['imported_at'], $r['received_at'], ((int)$r['status'] === 1 ? 'Đang hoạt động' : 'Đã khóa/xuất hết'), $r['note']];
        }
                ReportExport::send('Bao_Cao_FEFO','Báo cáo lô FEFO · '.($branchId>0?'Chi nhánh #'.$branchId:'Toàn chuỗi'),$headers,$records,[6,7,8],($_GET['format']??'')==='pdf');
        exit;
    }

    /**
     * API lấy danh sách các lô nhập theo thứ tự FEFO của 1 nguyên liệu
     */
    public function getIngredientBatches() {
        header('Content-Type: application/json');
        $id       = (int)($_GET['id'] ?? 0);
        $branchId = $this->getActiveBranchId();
        if ($id <= 0) {
            echo json_encode(['success' => false, 'batches' => []]);
            exit;
        }
        $batches = $this->ingredientModel->getBatchesByIngredient($branchId, $id);
        echo json_encode(['success' => true, 'batches' => $batches]);
        exit;
    }

    /**
     * API Xuất hủy lô nguyên liệu hết hạn / hư hỏng + Ghi nhận Audit Log cảnh báo
     */
    public function disposeBatch() {
        $this->requireManagerOrAdmin(true);
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid method']);
            exit;
        }

        $branchId = $this->getActiveBranchId();
        if ($branchId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Vui lòng chọn một chi nhánh cụ thể trên thanh Header trước khi xuất hủy lô hàng!']);
            exit;
        }

        $batchId = (int)($_POST['batch_id'] ?? 0);
        $reason  = trim($_POST['reason'] ?? 'Hết hạn sử dụng');
        if ($batchId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Mã lô không hợp lệ!']);
            exit;
        }

        $res = $this->ingredientModel->disposeBatch($branchId, $batchId, $reason, $this->getCurrentUserName());
        if (is_array($res) && !empty($res['success'])) {
            $summary = "Xuất hủy lô {$res['batch_code']} ({$res['ingredient_name']}: {$res['disposed_qty']} {$res['unit']}, thiệt hại ~" . number_format($res['loss_value']) . "đ)";
            AuditLogger::log('INVENTORY', 'DISPOSE_EXPIRED_BATCH', $summary, $res['batch_code'], 'warning', ['reason' => $reason, 'loss_vnd' => $res['loss_value']], $branchId);
            echo json_encode(['success' => true, 'message' => "Đã xuất hủy thành công lô {$res['batch_code']} & ghi nhận nhật ký!"]);
        } else {
            echo json_encode(is_array($res) ? $res : ['success' => false, 'message' => 'Không thể xuất hủy lô hàng!']);
        }
        exit;
    }
    /**
     * API cập nhật lại Hạn sử dụng (HSD) của từng lô FEFO
     */
    public function updateDirectProductExpiry() {
        $this->requireManagerOrAdmin(true);
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonResponse(['success' => false, 'message' => 'Phương thức không hợp lệ.'], 405);
        }

        $branchId = $this->getActiveBranchId();
        $productId = (int)($_POST['product_id'] ?? 0);
        $expiryDate = trim($_POST['expiry_date'] ?? '');
        if ($branchId <= 0 || $productId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Hãy chọn một chi nhánh cụ thể và sản phẩm hợp lệ.'], 422);
        }
        if ($expiryDate !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $expiryDate);
            if (!$date || $date->format('Y-m-d') !== $expiryDate) {
                $this->jsonResponse(['success' => false, 'message' => 'Ngày HSD không hợp lệ.'], 422);
            }
        } else {
            $expiryDate = null;
        }

        $product = $this->productModel->getProductById($productId, $branchId);
        if (!$product || (int)$product->manage_stock !== 1 || (int)$product->is_combo === 1) {
            $this->jsonResponse(['success' => false, 'message' => 'Chỉ được cập nhật HSD cho sản phẩm quản lý tồn thành phẩm trực tiếp.'], 422);
        }

        try {
            $this->productModel->updateDirectProductExpiry($branchId, $productId, $expiryDate);
            $label = $expiryDate ? date('d/m/Y', strtotime($expiryDate)) : 'theo HSD mặc định của sản phẩm';
            AuditLogger::log('PRODUCT', 'UPDATE_DIRECT_PRODUCT_EXPIRY', "Cập nhật HSD {$product->product_name} tại chi nhánh: {$label}", $product->product_code, 'normal', ['expiry_date' => $expiryDate], $branchId);
            $this->jsonResponse(['success' => true, 'message' => 'Đã cập nhật HSD sản phẩm tại chi nhánh.']);
        } catch (Throwable $e) {
            error_log('Direct product expiry update failed: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Không thể cập nhật HSD sản phẩm lúc này.'], 500);
        }
    }

    public function updateBatchExpiry() {
        $this->requireManagerOrAdmin(true);
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid method']);
            exit;
        }

        $branchId   = $this->getActiveBranchId();
        $batchId    = (int)($_POST['batch_id'] ?? 0);
        $expiryDate = trim($_POST['expiry_date'] ?? '');
        if ($branchId <= 0 || $batchId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Chi nhánh hoặc mã lô không hợp lệ!']);
            exit;
        }

        $res = $this->ingredientModel->updateBatchExpiry($branchId, $batchId, $expiryDate, $this->getCurrentUserName());
        if (is_array($res) && !empty($res['success'])) {
            $expLabel = !empty($res['expiry_date']) ? date('d/m/Y', strtotime($res['expiry_date'])) : 'Không giới hạn';
            AuditLogger::log('INVENTORY', 'UPDATE_BATCH_EXPIRY', "Cập nhật HSD lô {$res['batch_code']} ({$res['ingredient_name']}) thành {$expLabel}", $res['batch_code'], 'normal', null, $branchId);
            echo json_encode(['success' => true, 'message' => "Đã cập nhật HSD lô {$res['batch_code']} thành {$expLabel}!"]);
        } else {
            echo json_encode(is_array($res) ? $res : ['success' => false, 'message' => 'Không thể cập nhật hạn sử dụng!']);
        }
        exit;
    }

    /**
     * Kiểm kê tồn kho thực tế tại chi nhánh
     */
    public function auditIngredient() {
        $this->requireStockOperator(false);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $targetBranch = $this->getActiveBranchId();
            if ($targetBranch <= 0) {
                $_SESSION['error'] = "Vui lòng chọn một chi nhánh cụ thể trên thanh Header trước khi kiểm kê kho!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $id              = (int)($_POST['id'] ?? 0);
            $actual_quantity = (float)($_POST['actual_quantity'] ?? 0);
            $audit_reason    = trim($_POST['audit_reason'] ?? '');

            if ($id <= 0 || $actual_quantity < 0) {
                $_SESSION['error'] = "Số lượng kiểm kê thực tế không hợp lệ!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $ing = $this->ingredientModel->getById($id, $targetBranch);
            $res = $this->ingredientModel->auditStock($targetBranch, $id, $actual_quantity, $audit_reason, $this->getCurrentUserName());
            if ($res) {
                $diff = (float)($res['diff'] ?? 0);
                if ($diff != 0 && $ing) {
                    $severity = ($diff < 0) ? 'warning' : 'normal';
                    $summary  = "Kiểm kê {$ing->ingredient_name}: chênh lệch " . ($diff > 0 ? "+{$diff}" : $diff) . " {$ing->unit}" . ($audit_reason ? " ({$audit_reason})" : "");
                    AuditLogger::log('INVENTORY', 'STOCK_AUDIT_DIFF', $summary, $ing->ingredient_code, $severity, $res, $targetBranch);
                }
                $_SESSION['success'] = "Đã cập nhật số liệu kiểm kê & lưu vào Thẻ kho!";
            } else {
                $_SESSION['error'] = "Lỗi khi cập nhật kiểm kê!";
            }
            header("Location: " . BASE_URL . "/product?tab=ingredients");
            exit;
        }
    }

    public function getIngredientLogs() {
        header('Content-Type: application/json');
        $id       = (int)($_GET['id'] ?? 0);
        $branchId = $this->getActiveBranchId();
        if ($id <= 0) {
            echo json_encode(['success' => false, 'logs' => []]);
            exit;
        }
        $logs = $this->ingredientModel->getLogsByIngredient($id, $branchId, 50);
        echo json_encode(['success' => true, 'logs' => $logs]);
        exit;
    }

    public function updateIngredient() {
        $this->requireAdminOnly(false);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id              = (int)($_POST['id'] ?? 0);
            $code            = trim($_POST['ingredient_code'] ?? '');
            $name            = trim($_POST['ingredient_name'] ?? '');
            $category_id     = $_POST['category_id'] ?? null;
            $unit            = trim($_POST['unit'] ?? '');
            $purchase_unit   = trim($_POST['purchase_unit'] ?? '');
            $conversion_rate = (float)($_POST['conversion_rate'] ?? 1);
            $cost_price      = (float)($_POST['cost_price'] ?? 0);
            $min_stock       = (float)($_POST['min_stock'] ?? 0);

            if ($id <= 0 || empty($code) || empty($name) || empty($category_id) || empty($unit)) {
                $_SESSION['error'] = "Vui lòng điền đầy đủ thông tin bắt buộc!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            if (empty($purchase_unit) || $purchase_unit === $unit || $conversion_rate <= 1) {
                $purchase_unit = null;
                $conversion_rate = 1;
            }

            if ($this->ingredientModel->checkCodeExists($code, $id)) {
                $_SESSION['error'] = "Mã nguyên liệu '{$code}' bị trùng!";
                header("Location: " . BASE_URL . "/product?tab=ingredients");
                exit;
            }

            $data = [
                'category_id'         => $category_id,
                'ingredient_code'     => $code,
                'ingredient_name'     => $name,
                'unit'                => $unit,
                'purchase_unit'       => $purchase_unit,
                'conversion_rate'     => $conversion_rate,
                'cost_price'          => $cost_price,
                'min_stock'           => $min_stock
            ];

            if ($this->ingredientModel->updateIngredient($id, $data)) {
                $this->productModel->syncProductCostsByIngredient($id);
                AuditLogger::log('INVENTORY', 'UPDATE_INGREDIENT', "Cập nhật danh mục nguyên liệu: {$name} ({$code})", $code, 'normal');
                $_SESSION['success'] = "Cập nhật nguyên liệu thành công!";
            } else {
                $_SESSION['error'] = "Cập nhật nguyên liệu thất bại!";
            }
            header("Location: " . BASE_URL . "/product?tab=ingredients");
            exit;
        }
    }

    public function deleteIngredient() {
        $this->requireAdminOnly(false);

        $id = (int)($_POST['id'] ?? 0);
        $ing = $id > 0 ? $this->ingredientModel->getById($id, $this->getActiveBranchId()) : null;
        $deleteResult = $id > 0 ? $this->ingredientModel->deleteIngredient($id) : 'ERROR';
        if ($deleteResult === 'DELETED') {
            AuditLogger::log('INVENTORY', 'DELETE_INGREDIENT', "Xóa nguyên liệu khỏi hệ thống: " . ($ing->ingredient_name ?? "ID #{$id}"), $ing->ingredient_code ?? null, 'warning');
            $_SESSION['success'] = "Đã xóa nguyên liệu khỏi kho!";
        } elseif ($deleteResult === 'IN_USE') {
            $_SESSION['error'] = "Không thể xóa nguyên liệu vì đang được sử dụng trong công thức BOM!";
        } else {
            $_SESSION['error'] = "Không thể xóa nguyên liệu này!";
        }
        header("Location: " . BASE_URL . "/product?tab=ingredients");
        exit;
    }

    public function checkIngredientCode() {
        header('Content-Type: application/json');
        $code = trim($_GET['code'] ?? '');
        $excludeId = $_GET['exclude_id'] ?? null;
        if (empty($code)) {
            echo json_encode(['exists' => false]);
            exit;
        }
        echo json_encode(['exists' => $this->ingredientModel->checkCodeExists($code, $excludeId)]);
        exit;
    }

    public function checkIngredientName() {
        header('Content-Type: application/json');
        $name = trim($_GET['name'] ?? '');
        $excludeId = $_GET['exclude_id'] ?? null;
        if (empty($name)) {
            echo json_encode(['exists' => false]);
            exit;
        }
        echo json_encode(['exists' => $this->ingredientModel->checkNameExists($name, $excludeId)]);
        exit;
    }

    // ==================== QUẢN LÝ SẢN PHẨM BÁN, TỒN CHI NHÁNH, COMBO & MODIFIERS ====================

    /**
     * API bật/tắt trạng thái "Tạm hết món" tại chi nhánh (Manager & Admin đều dùng được)
     */
    public function toggleBranchStatus() {
        $this->requireManagerOrAdmin(true);
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid method']);
            exit;
        }

        $productId   = (int)($_POST['product_id'] ?? 0);
        $isAvailable = (int)($_POST['is_available'] ?? 1);
        $branchId    = $this->getActiveBranchId();

        if ($branchId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Vui lòng chọn một chi nhánh cụ thể trên thanh Header để bật/tắt trạng thái món!']);
            exit;
        }

        $product = $this->productModel->getProductById($productId, $branchId);
        if (!$product) {
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy sản phẩm!']);
            exit;
        }

        if ($this->productModel->toggleBranchAvailability($branchId, $productId, $isAvailable)) {
            $stateText = $isAvailable ? 'Mở bán lại' : 'Báo tạm hết món';
            AuditLogger::log('PRODUCT', 'TOGGLE_BRANCH_STOCK', "{$stateText} tại chi nhánh: {$product->product_name}", $product->product_code, 'normal', null, $branchId);
            echo json_encode(['success' => true, 'message' => "Đã cập nhật trạng thái: {$stateText}!"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lỗi cập nhật trạng thái món!']);
        }
        exit;
    }

    /**
     * API chỉnh nhanh tồn kho sản phẩm bán sẵn (manage_stock = 1) riêng cho chi nhánh đang chọn
     */
    public function updateBranchProductStock() {
        $this->requireStockOperator(true);
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid method']);
            exit;
        }

        $branchId  = $this->getActiveBranchId();
        $productId = (int)($_POST['product_id'] ?? 0);
        $stockQty  = max(0, (int)($_POST['stock_quantity'] ?? 0));

        if ($branchId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Vui lòng chọn một chi nhánh cụ thể trên thanh Header trước khi cập nhật tồn kho món!']);
            exit;
        }

        $product = $this->productModel->getProductById($productId, $branchId);
        if (!$product || (int)$product->manage_stock !== 1) {
            echo json_encode(['success' => false, 'message' => 'Sản phẩm không hợp lệ hoặc không quản lý tồn kho trực tiếp!']);
            exit;
        }

        if ($this->productModel->setBranchStock($branchId, $productId, $stockQty)) {
            AuditLogger::log('PRODUCT', 'UPDATE_BRANCH_STOCK', "Cập nhật tồn kho chi nhánh món {$product->product_name}: {$stockQty}", $product->product_code, 'normal', null, $branchId);
            echo json_encode(['success' => true, 'message' => "Đã cập nhật tồn kho tại chi nhánh thành {$stockQty}!"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lỗi cập nhật tồn kho chi nhánh!']);
        }
        exit;
    }

    /**
     * API đồng bộ danh mục Best Seller theo số liệu bán thực tế 30 ngày
     */
    public function syncBestSeller() {
        $this->requireAdminOnly(true);
        header('Content-Type: application/json');
        $res = $this->productModel->syncBestSellerForBranch($this->getActiveBranchId());
        if (!empty($res['success'])) {
            AuditLogger::log('PRODUCT', 'SYNC_BEST_SELLER', $res['message'], null, 'normal');
        }
        echo json_encode($res);
        exit;
    }

    // Không chấp nhận phần mở rộng do trình duyệt khai báo; chỉ cho ảnh được nhận diện theo nội dung.
    private function uploadedImageExtension(array $file): ?string {
        if (!is_uploaded_file($file['tmp_name'] ?? '') || (int)($file['size'] ?? 0)>8*1024*1024) return null;
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        return ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','image/avif'=>'avif'][$mime] ?? null;
    }

    public function create() {
        $this->requireAdminOnly(false);

        $categoryModel = $this->model('CategoryModel');
        $categories  = $categoryModel ? $categoryModel->getProductCategories(true) : [];
        $ingredients = $this->ingredientModel->getAllIngredients(1);
        $allProducts = $this->productModel->getAllProducts(1);

        // Gợi ý AI chỉ mở form nháp, người có quyền phải xác nhận lưu.
        $draft = null;
        if (isset($_GET['ai_pair'])) {
            try {
                $ids = explode(',', (string)$_GET['ai_pair']);
                if (count($ids)!==2) throw new RuntimeException('Vui lòng chọn đúng hai món từ gợi ý.');
                $items = $this->productModel->validateComboItems(array_map(fn($id)=>['product_id'=>(int)$id,'quantity'=>1],$ids));
                $existing = $this->productModel->findEquivalentCombo($items);
                if ($existing) {
                    $_SESSION['success'] = 'Combo tương đương đã có trong thực đơn. Có thể xem hoặc chỉnh sửa tại đây.';
                    header('Location: '.BASE_URL.'/product/edit?id='.$existing); exit;
                }
                $retail = array_sum(array_column($items,'price'));
                $cost = array_sum(array_column($items,'cost_price'));
                $price = round($retail*.88/1000)*1000;
                $category = 0;
                foreach ($categories as $cat) if (stripos($cat->category_name,'combo')!==false) { $category=(int)$cat->id; break; }
                $draft = ['items'=>$items,'name'=>mb_substr('Combo '.implode(' + ',array_column($items,'product_name')),0,150),
                          'code'=>'CB-'.strtoupper(bin2hex(random_bytes(3))),
                          'category'=>$category,'cost'=>$cost,'price'=>$price>$cost && $price>0 ? $price : '',
                          'cost_known'=>min(array_column($items,'cost_price'))>0];
            } catch (RuntimeException $e) { $_SESSION['error']=$e instanceof PDOException ? 'Chưa thể kiểm tra thực đơn. Vui lòng thử lại.' : $e->getMessage(); }
        }
        if (empty($_SESSION['create_product_token'])) $_SESSION['create_product_token']=bin2hex(random_bytes(32));
        $this->view('products/create', [
            'categories'=>$categories, 'ingredients'=>$ingredients, 'allProducts'=>$allProducts, 'aiDraft'=>$draft
        ]);
    }

    private function sendProductFormError(): void {
        if (!$this->isProductAjax()) return;
        $error = $_SESSION['error'] ?? 'Không thể lưu sản phẩm. Vui lòng thử lại.';
        unset($_SESSION['error']);
        $this->jsonResponse(['success'=>false,'message'=>$error],422);
    }

    private function isProductAjax(): bool {
        return ($_SERVER['HTTP_X_PRODUCT_FORM'] ?? '') === '1';
    }

    public function store() {
        $this->requireAdminOnly(false);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (empty($_SESSION['create_product_token']) || !hash_equals($_SESSION['create_product_token'], (string)($_POST['create_product_token'] ?? ''))) {
                $_SESSION['error']='Phiên tạo món đã hết hạn. Vui lòng mở lại biểu mẫu.';
                $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/create'); exit;
            }
            $product_code   = trim($_POST['product_code'] ?? '');
            $product_name   = trim($_POST['product_name'] ?? '');
            $category_id    = $_POST['category_id'] ?? null;
            $price          = (float)($_POST['price'] ?? 0);
            $cost_price     = (float)($_POST['cost_price'] ?? 0);
            $is_combo       = isset($_POST['is_combo']) && (int)$_POST['is_combo'] === 1 ? 1 : 0;
            $manage_stock   = (!$is_combo && isset($_POST['manage_stock'])) ? 1 : 0;
            $stock_quantity = $manage_stock ? (int)($_POST['stock_quantity'] ?? 0) : 0;
            $min_stock      = $manage_stock ? max(0, (int)($_POST['min_stock'] ?? 5)) : 5;
            $expiry_date    = ($manage_stock && !empty($_POST['expiry_date'])) ? trim($_POST['expiry_date']) : null;
            $status         = (int)($_POST['status'] ?? 1);
            $recipe_json    = $_POST['recipe_items_json'] ?? '[]';
            $combo_json     = $_POST['combo_items_json'] ?? '[]';

            // Chuẩn hóa cấu hình Dynamic Modifiers (Radio, Checkbox, Stepper, Min/Max & BOM option)
            $rawModifiersCfg = $_POST['modifiers_config'] ?? '';
            $modifiers_cfg   = $is_combo ? '' : $this->productModel->sanitizeModifiersJson($rawModifiersCfg);

            $maxLimit = 100000000;

            if (empty($product_code) || empty($product_name) || empty($category_id)) {
                $_SESSION['error'] = "Vui lòng điền đầy đủ các trường bắt buộc (*)!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/create");
                exit;
            }

            if ($price <= 0 || $price > $maxLimit) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'price','message'=>'Giá bán không hợp lệ. Vui lòng nhập lại.'],422);
                $_SESSION['error'] = "Giá bán phải lớn hơn 0 và không vượt quá 100,000,000 đ!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/create");
                exit;
            }

            if ($cost_price < 0 || $cost_price > $maxLimit || $cost_price >= $price) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'price','message'=>'Giá bán phải lớn hơn giá vốn. Vui lòng nhập lại.'],422);
                $_SESSION['error'] = "Giá bán phải lớn hơn giá vốn và nằm trong khoảng hợp lệ!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/create");
                exit;
            }

            if ($this->productModel->checkCodeExists($product_code)) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'product_code','message'=>'Mã sản phẩm đã tồn tại. Vui lòng nhập mã khác.'],422);
                $_SESSION['error'] = "Mã SKU '{$product_code}' đã tồn tại trong hệ thống!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/create");
                exit;
            }

            if ($this->productModel->checkNameExists($product_name)) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'product_name','message'=>'Tên sản phẩm đã tồn tại. Vui lòng nhập tên khác.'],422);
                $_SESSION['error'] = "Sản phẩm tên '{$product_name}' đã tồn tại trong hệ thống!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/create");
                exit;
            }

            if ($is_combo === 1) {
                try {
                    $decoded = json_decode($combo_json, true);
                    $comboItems = $this->productModel->validateComboItems(is_array($decoded) ? $decoded : []);
                    $existing = $this->productModel->findEquivalentCombo($comboItems);
                    if ($existing) {
                        $_SESSION['error']='Combo có cùng thành phần và số lượng đã tồn tại.';
                        $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/edit?id='.$existing); exit;
                    }
                } catch (RuntimeException $e) {
                    $_SESSION['error']=$e instanceof PDOException ? 'Chưa thể kiểm tra thực đơn. Vui lòng thử lại.' : $e->getMessage(); $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/create'); exit;
                }
            }

            $imageName = 'default.jpg';
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = __DIR__ . '/../../public/uploads/';
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $fileExtension = $this->uploadedImageExtension($_FILES['image']);
                if (!$fileExtension) {
                    $_SESSION['error']='Chỉ nhận ảnh JPG, PNG, WebP, GIF hoặc AVIF tối đa 8 MB.';
                    $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/create'); exit;
                }
                $imageName = time() . '_' . uniqid() . '.' . $fileExtension;
                if (!move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $imageName)) {
                    $_SESSION['error']='Chưa thể lưu ảnh. Vui lòng thử lại.'; $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/create'); exit;
                }
            }

            $data = [
                ':category_id'      => $category_id,
                ':product_code'     => $product_code,
                ':product_name'     => $product_name,
                ':price'            => $price,
                ':cost_price'       => $cost_price,
                ':stock_quantity'   => $stock_quantity,
                ':min_stock'        => $min_stock,
                ':expiry_date'      => $expiry_date,
                ':manage_stock'     => $manage_stock,
                ':is_combo'         => $is_combo,
                ':modifiers_config' => $modifiers_cfg,
                ':image'            => $imageName,
                ':status'           => $status
            ];

            $activeBranch = $this->getActiveBranchId();
            try {
                $newProductId = $is_combo ? $this->productModel->insertComboProduct($data,$comboItems,max(1,$activeBranch))
                                          : $this->productModel->insertProduct($data,max(1,$activeBranch));
            } catch (Throwable $e) {
                error_log('[Tạo món] '.$e->getMessage());
                $_SESSION['error'] = 'Chưa thể lưu món hoặc combo. Kiểm tra thành phần, tên và giá bán trước khi thử lại.';
                $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/create'); exit;
            }
            if ($newProductId) {
                if (!$is_combo && $manage_stock === 0) {
                    $recipeItems = json_decode($recipe_json, true);
                    if (is_array($recipeItems) && !empty($recipeItems)) {
                        $this->productModel->saveProductRecipes($newProductId, $recipeItems, true);
                    }
                }
                $typeLabel = $is_combo ? 'Combo ưu đãi' : 'sản phẩm';
                AuditLogger::log('PRODUCT', 'CREATE_PRODUCT', "Thêm {$typeLabel} mới: {$product_name} ({$product_code}) - Giá " . number_format($price) . "đ", $product_code, 'normal');
                $_SESSION['success'] = "Thêm {$typeLabel} mới thành công!";
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>true,'message'=>$_SESSION['success']]);
                header("Location: " . BASE_URL . "/product");
                exit;
            } else {
                $_SESSION['error'] = "Đã xảy ra lỗi khi lưu sản phẩm vào CSDL!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/create");
                exit;
            }
        }
    }

    public function edit() {
        $this->requireAdminOnly(false);

        $id = (int)($_GET['id'] ?? 0);
        $branchId = $this->getActiveBranchId();
        $product = $this->productModel->getProductById($id, $branchId);
        $categoryModel = $this->model('CategoryModel');
        $categories  = $categoryModel ? $categoryModel->getProductCategories() : [];
        $ingredients = $this->ingredientModel->getAllIngredients(1);
        $recipes     = $product ? $this->productModel->getProductRecipes($product->id) : [];
        $comboItems  = $product ? $this->productModel->getComboItems($product->id) : [];
        $allProducts = $this->productModel->getAllProducts(1);

        if ($product) {
            $this->view('products/edit', [
                'product'        => $product,
                'categories'     => $categories,
                'ingredients'    => $ingredients,
                'recipes'        => $recipes,
                'comboItems'     => $comboItems,
                'allProducts'    => $allProducts,
                'activeBranchId' => $branchId
            ]);
        } else {
            $_SESSION['error'] = "Không tìm thấy sản phẩm!";
            header("Location: " . BASE_URL . "/product");
            exit();
        }
    }

    public function update() {
        $this->requireAdminOnly(false);

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $id             = (int)$_POST['id'];
            $product_code   = trim($_POST['product_code'] ?? '');
            $product_name   = trim($_POST['product_name'] ?? '');
            $category_id    = $_POST['category_id'] ?? null;
            $price          = (float)($_POST['price'] ?? 0);
            $cost_price     = (float)($_POST['cost_price'] ?? 0);
            $is_combo       = isset($_POST['is_combo']) && (int)$_POST['is_combo'] === 1 ? 1 : 0;
            $manage_stock   = (!$is_combo && isset($_POST['manage_stock'])) ? 1 : 0;
            $stock_quantity = $manage_stock ? (int)($_POST['stock_quantity'] ?? 0) : 0;
            $min_stock      = $manage_stock ? max(0, (int)($_POST['min_stock'] ?? 5)) : 5;
            $expiry_date    = ($manage_stock && !empty($_POST['expiry_date'])) ? trim($_POST['expiry_date']) : null;
            $status         = (int)($_POST['status'] ?? 1);
            $recipe_json    = $_POST['recipe_items_json'] ?? null;
            $combo_json     = $_POST['combo_items_json'] ?? null;

            // Chuẩn hóa cấu hình Dynamic Modifiers
            $rawModifiersCfg = $_POST['modifiers_config'] ?? '';
            $modifiers_cfg   = $is_combo ? '' : $this->productModel->sanitizeModifiersJson($rawModifiersCfg);

            $branchId       = $this->getActiveBranchId();
            $currentProduct = $this->productModel->getProductById($id, $branchId);
            $currentImage   = $currentProduct ? $currentProduct->image : 'default.jpg';
            $imageName      = $currentImage;

            if (empty($product_code) || empty($product_name) || empty($category_id)) {
                $_SESSION['error'] = "Vui lòng điền đầy đủ các trường bắt buộc (*)!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/edit?id=" . $id);
                exit;
            }

            if ($price <= 0 || $cost_price < 0 || $cost_price >= $price) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'price','message'=>'Giá bán phải lớn hơn giá vốn. Vui lòng nhập lại.'],422);
                $_SESSION['error'] = "Giá bán phải lớn hơn giá vốn và hợp lệ!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/edit?id=" . $id);
                exit;
            }

            if ($this->productModel->checkCodeExists($product_code, $id)) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'product_code','message'=>'Mã sản phẩm đã tồn tại. Vui lòng nhập mã khác.'],422);
                $_SESSION['error'] = "Mã SKU '{$product_code}' đã trùng với sản phẩm khác!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/edit?id=" . $id);
                exit;
            }

            if ($this->productModel->checkNameExists($product_name, $id)) {
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>false,'field'=>'product_name','message'=>'Tên sản phẩm đã tồn tại. Vui lòng nhập tên khác.'],422);
                $_SESSION['error'] = "Tên sản phẩm '{$product_name}' đã trùng với sản phẩm khác!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/edit?id=" . $id);
                exit;
            }

            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = __DIR__ . '/../../public/uploads/';
                $fileExtension = $this->uploadedImageExtension($_FILES['image']);
                if (!$fileExtension) {
                    $_SESSION['error']='Chỉ nhận ảnh JPG, PNG, WebP, GIF hoặc AVIF tối đa 8 MB.';
                    $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/edit?id='.$id); exit;
                }
                $imageName = time() . '_' . uniqid() . '.' . $fileExtension;
                if (!move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $imageName)) {
                    $_SESSION['error']='Chưa thể lưu ảnh. Vui lòng thử lại.';
                    $this->sendProductFormError();
                header('Location: '.BASE_URL.'/product/edit?id='.$id); exit;
                }
                // Giữ ảnh cũ để các chứng từ hoặc dữ liệu hiện tại vẫn tham chiếu đúng.
            }

            $data = [
                ':id'               => $id,
                ':category_id'      => $category_id,
                ':product_code'     => $product_code,
                ':product_name'     => $product_name,
                ':price'            => $price,
                ':cost_price'       => $cost_price,
                ':stock_quantity'   => $stock_quantity,
                ':min_stock'        => $min_stock,
                ':expiry_date'      => $expiry_date,
                ':manage_stock'     => $manage_stock,
                ':is_combo'         => $is_combo,
                ':modifiers_config' => $modifiers_cfg,
                ':image'            => $imageName,
                ':status'           => $status
            ];

            if ($this->productModel->updateProduct($data, $branchId)) {
                if ($is_combo === 1 && $combo_json !== null) {
                    $comboItems = json_decode($combo_json, true);
                    if (is_array($comboItems)) {
                        $this->productModel->saveComboItems($id, $comboItems, true);
                    }
                    $this->productModel->saveProductRecipes($id, [], false);
                } elseif ($manage_stock === 0 && $recipe_json !== null) {
                    $recipeItems = json_decode($recipe_json, true);
                    if (is_array($recipeItems)) {
                        $this->productModel->saveProductRecipes($id, $recipeItems, !empty($recipeItems));
                    }
                    $this->productModel->saveComboItems($id, [], false);
                } else {
                    $this->productModel->saveProductRecipes($id, [], false);
                    $this->productModel->saveComboItems($id, [], false);
                }

                AuditLogger::log('PRODUCT', 'UPDATE_PRODUCT', "Cập nhật thực đơn/công thức: {$product_name} ({$product_code}) - Giá " . number_format($price) . "đ", $product_code, 'normal');
                $_SESSION['success'] = "Cập nhật sản phẩm thành công!";
                if ($this->isProductAjax()) $this->jsonResponse(['success'=>true,'message'=>$_SESSION['success']]);
                header("Location: " . BASE_URL . "/product");
                exit();
            } else {
                $_SESSION['error'] = "Cập nhật sản phẩm thất bại!";
                $this->sendProductFormError();
                header("Location: " . BASE_URL . "/product/edit?id=" . $id);
                exit();
            }
        }
    }

    public function checkCode() {
        header('Content-Type: application/json');
        $code = trim($_GET['code'] ?? '');
        $excludeId = $_GET['exclude_id'] ?? null;
        echo json_encode(['exists' => !empty($code) ? $this->productModel->checkCodeExists($code, $excludeId) : false]);
        exit;
    }

    public function checkName() {
        header('Content-Type: application/json');
        $name = trim($_GET['name'] ?? '');
        $excludeId = $_GET['exclude_id'] ?? null;
        echo json_encode(['exists' => !empty($name) ? $this->productModel->checkNameExists($name, $excludeId) : false]);
        exit;
    }

    public function generateSku() {
        header('Content-Type: application/json');
        $name = trim($_GET['name'] ?? '');
        $prefix = 'SP';

        if (!empty($name)) {
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
            $ascii = preg_replace('/[^A-Za-z0-9\s]/', '', $ascii);
            $words = preg_split('/\s+/', trim($ascii));
            $initials = '';
            foreach ($words as $w) {
                if (!empty($w)) $initials .= strtoupper($w[0]);
            }
            if (strlen($initials) >= 2) {
                $prefix = substr($initials, 0, 4);
            }
        }

        $sku = '';
        for ($i = 1; $i <= 999; $i++) {
            $candidate = $prefix . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
            if (!$this->productModel->checkCodeExists($candidate)) {
                $sku = $candidate;
                break;
            }
        }
        if (empty($sku)) $sku = $prefix . rand(100, 999);

        echo json_encode(['sku' => $sku]);
        exit;
    }

    public function delete() {
        $this->requireAdminOnly(false);

        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $product = $this->productModel->getProductById($id);
            // Giữ tệp ảnh để chứng từ và các món dùng chung ảnh không bị mất.
            if ($this->productModel->deleteProduct($id)) {
                AuditLogger::log('PRODUCT', 'DELETE_PRODUCT', "Xóa món khỏi thực đơn: " . ($product->product_name ?? "ID #{$id}"), $product->product_code ?? null, 'warning');
                $_SESSION['success'] = "Xóa sản phẩm thành công!";
            } else {
                $_SESSION['error'] = "Không thể xóa sản phẩm này!";
            }
        }
        header("Location: " . BASE_URL . "/product");
        exit();
    }

    public function getRecipe() {
        $this->requireManagerOrAdmin(true);
        header('Content-Type: application/json');
        $productId = (int)($_GET['product_id'] ?? 0);
        if ($productId <= 0) {
            echo json_encode(['success' => false, 'recipes' => []]);
            exit;
        }
        $recipes = $this->productModel->getProductRecipes($productId);
        echo json_encode(['success' => true, 'recipes' => $recipes]);
        exit;
    }

    public function saveRecipe() {
        $this->requireAdminOnly(true);

        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid method']);
            exit;
        }

        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $productId = (int)($data['product_id'] ?? 0);
        $items     = $data['items'] ?? [];

        if ($productId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Sản phẩm không hợp lệ!']);
            exit;
        }

        $product = $this->productModel->getProductById($productId);
        if (!$product || !is_array($items) || !$items || (int)$product->is_combo === 1 || (int)$product->manage_stock === 1) {
            $this->jsonResponse(['success'=>false,'message'=>'Món pha chế phải có ít nhất một nguyên liệu hợp lệ.'],422);
        }
        foreach ($items as $item) {
            if (!is_array($item) || (int)($item['ingredient_id']??0)<=0 || !is_numeric($item['quantity_required']??null) || (float)$item['quantity_required']<=0) {
                $this->jsonResponse(['success'=>false,'message'=>'Định lượng nguyên liệu không hợp lệ.'],422);
            }
        }
        $result = $this->productModel->saveProductRecipes($productId, $items, true, false);
        if ($result['success']) {
            $costFormatted = number_format($result['calculated_cost']);
            AuditLogger::log('PRODUCT', 'UPDATE_BOM_RECIPE', "Cập nhật công thức BOM cho món {$product->product_name} (Cost mới: {$costFormatted}đ)", $product->product_code ?? null, 'normal');
            echo json_encode([
                'success'         => true,
                'calculated_cost' => $result['calculated_cost'],
                'message'         => "Đã lưu công thức & tự động cập nhật giá vốn: {$costFormatted} đ!"
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lỗi khi lưu công thức!']);
        }
        exit;
    }
}