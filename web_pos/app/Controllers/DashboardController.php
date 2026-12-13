<?php
class DashboardController extends Controller {
    public function index() {
        if (!isset($_SESSION['user'])) {
            header('Location: ' . BASE_URL . '/auth/login');
            exit();
        }

        $role = $this->getCurrentRole();
        $branchId = $role === 'admin'
            ? (isset($_GET['branch_id']) ? max(0, (int)$_GET['branch_id']) : $this->getActiveBranchId())
            : (int)($_SESSION['user']['branch_id'] ?? 1);

        $model = $this->model('DashboardModel');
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
            'revenueTrend' => $model->getRevenueTrend($branchId, 7),
            'topProducts' => $model->getTopProducts($branchId, 5),
            'inventoryAlerts' => $model->getInventoryAlerts($branchId, 8),
            'nearExpiryBatches' => $model->getNearExpiryBatches($branchId, 7, 8),
            'cancellationSummary' => $model->getCancellationSummary($branchId)
        ]);
    }
}
