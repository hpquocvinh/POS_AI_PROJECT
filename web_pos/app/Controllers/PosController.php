<?php
require_once __DIR__ . '/OrderController.php';
class PosController extends OrderController {
    public function index() { parent::index(); }
}
