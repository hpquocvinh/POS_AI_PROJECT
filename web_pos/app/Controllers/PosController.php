<?php
// app/Controllers/PosController.php

class PosController extends Controller {

    public function index() {
        $orderModel = $this->model('OrderModel');
        $branchId = $this->getActiveBranchId();

        $data = [
            'areas'      => $orderModel->getAreasWithTables($branchId),
            'categories' => $orderModel->getCategories(),
            'products'   => $orderModel->getProducts($branchId)
        ];

        $this->view('pos/index', $data);
    }
}