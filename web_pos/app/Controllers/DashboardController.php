<?php
class DashboardController extends Controller {
    public function index() {
        if (!isset($_SESSION['user'])) {
            header('Location: ' . BASE_URL . '/auth/login');
            exit();
        }

        $role = $this->getCurrentRole();
        $branchId = $this->getActiveBranchId();
        if ($role !== 'admin') {
            $branchId = (int)($_SESSION['user']['branch_id'] ?? 1);
        }

        $model = $this->model('DashboardModel');
        $rangeDays = max(7, min(365, (int)($_GET['days'] ?? 7)));
        if (!in_array($rangeDays, [7, 14, 15, 30, 90, 180, 365], true)) $rangeDays = 7;
        $branches = [];
        if ($role === 'admin') {
            $staffModel = $this->model('StaffModel');
            $branches = $staffModel->getAllBranches(true);
            if ($branchId > 0 && !array_filter($branches, function ($branch) use ($branchId) { return (int)$branch['id'] === $branchId; })) {
                $branchId = 0;
            }
        }

        $this->view('dashboard/index', [
            'user' => $_SESSION['user'],
            'currentRole' => $role,
            'branchId' => $branchId,
            'branches' => $branches,
            'summary' => $model->getSummary($branchId),
            'rangeDays' => $rangeDays,
            'revenueTrend' => $model->getRevenueTrend($branchId, $rangeDays),
            'topProducts' => $model->getTopProducts($branchId, 5, $rangeDays),
            'inventoryAlerts' => $model->getInventoryAlerts($branchId, 8),
            'nearExpiryBatches' => $model->getNearExpiryBatches($branchId, 7, 8),
            'cancellationSummary' => $model->getCancellationSummary($branchId, $rangeDays)
        ]);
    }
}
