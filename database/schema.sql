-- SMART F&B POS schema only; no users, credentials or transactions.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE `areas` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `area_name` varchar(100) NOT NULL,
  `status` tinyint(4) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `user_id` int(11) DEFAULT NULL,
  `actor_name` varchar(100) NOT NULL,
  `actor_role` varchar(30) NOT NULL,
  `module` varchar(40) NOT NULL COMMENT 'pos, order, reservation, inventory, product, staff, customer',
  `action` varchar(50) NOT NULL COMMENT 'cancel_order, cancel_booking, import_stock, discard_expired, close_shift, etc.',
  `severity` enum('normal','warning','danger') NOT NULL DEFAULT 'normal',
  `target_code` varchar(60) DEFAULT NULL,
  `summary` varchar(255) NOT NULL,
  `detail_json` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branches` (
  `id` int(11) NOT NULL,
  `branch_code` varchar(20) NOT NULL,
  `branch_name` varchar(120) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1: Hoạt động, 0: Ngừng hoạt động',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_best_sellers` (
  `branch_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `total_sold` decimal(15,3) NOT NULL DEFAULT 0.000,
  `computed_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_ingredient_stocks` (
  `branch_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `stock_quantity` decimal(12,3) NOT NULL DEFAULT 0.000,
  `nearest_expiry_date` date DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_product_status` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `stock_quantity` int(11) NOT NULL DEFAULT 0,
  `expiry_date` date DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('product','ingredient') NOT NULL DEFAULT 'product',
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `total_points` int(11) DEFAULT 0,
  `member_rank` varchar(20) DEFAULT 'Bronze',
  `rank_updated_at` datetime DEFAULT current_timestamp(),
  `maintained_points` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `lifetime_spend` decimal(15,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `forecast_results` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `forecast_date` date NOT NULL,
  `predicted_quantity` int(11) NOT NULL,
  `accuracy_score` float DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `ingredients` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `ingredient_code` varchar(50) NOT NULL,
  `ingredient_name` varchar(150) NOT NULL,
  `unit` varchar(30) NOT NULL DEFAULT 'gam',
  `purchase_unit` varchar(30) DEFAULT NULL,
  `conversion_rate` decimal(12,4) NOT NULL DEFAULT 1.0000,
  `cost_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `min_stock` decimal(12,2) NOT NULL DEFAULT 10.00,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `supplier` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ingredient_batches` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `ingredient_id` int(11) NOT NULL,
  `batch_code` varchar(50) NOT NULL,
  `initial_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `remaining_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `unit_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  `expiry_date` date DEFAULT NULL,
  `imported_at` datetime DEFAULT current_timestamp(),
  `received_at` datetime DEFAULT current_timestamp(),
  `note` varchar(255) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ingredient_logs` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `ingredient_id` int(11) NOT NULL,
  `action_type` varchar(30) NOT NULL DEFAULT 'import',
  `change_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `before_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `after_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `note` varchar(255) DEFAULT NULL,
  `created_by` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `loyalty_settings` (
  `id` int(11) NOT NULL DEFAULT 1,
  `vnd_per_point_earn` int(11) NOT NULL DEFAULT 10000,
  `vnd_per_point_redeem` int(11) NOT NULL DEFAULT 100,
  `silver_min_spend` bigint(20) NOT NULL DEFAULT 1000000,
  `gold_min_spend` bigint(20) NOT NULL DEFAULT 3000000,
  `diamond_min_spend` bigint(20) NOT NULL DEFAULT 6000000,
  `vip_min_spend` bigint(20) NOT NULL DEFAULT 10000000,
  `bronze_discount` decimal(5,2) NOT NULL DEFAULT 0.00,
  `silver_discount` decimal(5,2) NOT NULL DEFAULT 0.00,
  `gold_discount` decimal(5,2) NOT NULL DEFAULT 5.00,
  `diamond_discount` decimal(5,2) NOT NULL DEFAULT 10.00,
  `vip_discount` decimal(5,2) NOT NULL DEFAULT 15.00,
  `bronze_multiplier` decimal(4,2) NOT NULL DEFAULT 1.00,
  `silver_multiplier` decimal(4,2) NOT NULL DEFAULT 1.20,
  `gold_multiplier` decimal(4,2) NOT NULL DEFAULT 1.50,
  `diamond_multiplier` decimal(4,2) NOT NULL DEFAULT 2.00,
  `vip_multiplier` decimal(4,2) NOT NULL DEFAULT 2.50,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `shift_id` int(11) DEFAULT NULL,
  `table_id` int(11) DEFAULT NULL,
  `order_type` enum('dine_in','takeaway','grab','shopee') DEFAULT 'dine_in',
  `app_order_code` varchar(50) DEFAULT NULL,
  `driver_name` varchar(100) DEFAULT NULL,
  `driver_phone` varchar(20) DEFAULT NULL,
  `order_code` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT 0.00,
  `customer_pay` decimal(15,2) DEFAULT 0.00,
  `change_amount` decimal(15,2) DEFAULT 0.00,
  `discount` decimal(15,2) DEFAULT 0.00,
  `vat_percent` decimal(5,2) DEFAULT 0.00,
  `commission_rate` decimal(5,2) DEFAULT 0.00,
  `final_amount` decimal(15,2) DEFAULT 0.00,
  `net_amount` decimal(12,2) DEFAULT 0.00,
  `points_earned` int(11) DEFAULT 0,
  `points_redeemed` int(11) DEFAULT 0,
  `payment_method` enum('cash','banking','card','app') DEFAULT 'cash',
  `order_status` enum('serving','completed','cancelled','refunded') NOT NULL DEFAULT 'completed',
  `cancel_reason` varchar(255) DEFAULT NULL,
  `audit_log` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_cancel_requests` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `order_id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `requested_by_name` varchar(120) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_by_name` varchar(120) DEFAULT NULL,
  `review_reason` varchar(255) DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_details` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `options_json` text DEFAULT NULL,
  `item_note` varchar(255) DEFAULT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `point_transactions` (
  `id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `type` enum('earn','redeem_bill','redeem_gift','adjust') NOT NULL DEFAULT 'earn',
  `points_change` int(11) NOT NULL COMMENT 'Số dương là cộng, số âm là trừ',
  `balance_after` int(11) NOT NULL DEFAULT 0,
  `description` varchar(255) DEFAULT NULL,
  `created_by` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `product_code` varchar(50) NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `cost_price` decimal(12,2) DEFAULT 0.00,
  `stock_quantity` int(11) NOT NULL DEFAULT 0,
  `min_stock` int(11) NOT NULL DEFAULT 5,
  `expiry_date` date DEFAULT NULL,
  `manage_stock` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0: Pha chế theo nguyên liệu, 1: Quản lý tồn kho trực tiếp',
  `is_combo` tinyint(1) NOT NULL DEFAULT 0,
  `modifiers_config` longtext DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `product_combo_items` (
  `id` int(11) NOT NULL,
  `combo_product_id` int(11) NOT NULL,
  `child_product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_recipes` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `quantity_required` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `table_id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `guest_count` int(11) DEFAULT 2,
  `reservation_time` datetime NOT NULL,
  `note` text DEFAULT NULL,
  `status` enum('pending','confirmed','completed','cancelled') DEFAULT 'pending',
  `cancel_reason` varchar(255) DEFAULT NULL,
  `cancelled_by` varchar(100) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `reservation_cancel_requests` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `requested_by_name` varchar(120) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_by_name` varchar(120) DEFAULT NULL,
  `review_reason` varchar(255) DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rewards` (
  `id` int(11) NOT NULL,
  `reward_name` varchar(255) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `points_required` int(11) NOT NULL DEFAULT 0,
  `min_rank` enum('Bronze','Silver','Gold','Diamond','VIP') NOT NULL DEFAULT 'Bronze',
  `stock` int(11) NOT NULL DEFAULT 999,
  `discount_amount` decimal(15,2) DEFAULT 0.00,
  `reward_type` enum('voucher','product','gift') DEFAULT 'voucher',
  `status` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `schema_migrations` (
  `migration_key` varchar(120) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `shifts` (
  `id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `user_id` int(11) DEFAULT NULL,
  `shift_name` varchar(50) NOT NULL,
  `user_name` varchar(100) NOT NULL DEFAULT 'Nhân viên',
  `start_time` datetime NOT NULL,
  `end_time` datetime DEFAULT NULL,
  `initial_cash` decimal(15,2) DEFAULT 0.00,
  `ending_cash_actual` decimal(15,2) DEFAULT 0.00,
  `total_cash_sales` decimal(15,2) DEFAULT 0.00,
  `total_bank_sales` decimal(15,2) DEFAULT 0.00,
  `total_app_sales` decimal(15,2) DEFAULT 0.00,
  `status` enum('open','closed') DEFAULT 'open',
  `created_at` datetime DEFAULT current_timestamp(),
  `cashier_id` varchar(50) DEFAULT NULL,
  `shift_type` varchar(50) DEFAULT NULL,
  `total_revenue` decimal(15,2) DEFAULT 0.00,
  `offline_revenue` decimal(15,2) DEFAULT 0.00,
  `online_revenue` decimal(15,2) DEFAULT 0.00,
  `total_orders` int(11) DEFAULT 0,
  `total_cups` int(11) DEFAULT 0,
  `total_cakes` int(11) DEFAULT 0,
  `variance_note` varchar(255) DEFAULT NULL,
  `retained_cash` decimal(15,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `system_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tables` (
  `id` int(11) NOT NULL,
  `area_id` int(11) NOT NULL,
  `table_name` varchar(50) NOT NULL,
  `table_type` enum('dine_in','takeaway','online') DEFAULT 'dine_in',
  `status` tinyint(4) DEFAULT 0 COMMENT '0: Trống, 1: Có khách',
  `created_at` datetime DEFAULT current_timestamp(),
  `active_cart_json` longtext DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `staff_code` varchar(30) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('admin','manager','cashier') NOT NULL DEFAULT 'cashier',
  `is_shift_lead` tinyint(1) NOT NULL DEFAULT 0,
  `branch_id` int(11) NOT NULL DEFAULT 1,
  `status` tinyint(1) DEFAULT 1,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `areas`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_branch_date` (`branch_id`,`created_at`),
  ADD KEY `idx_audit_user` (`user_id`),
  ADD KEY `idx_audit_module` (`module`);

ALTER TABLE `branches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_branch_code` (`branch_code`);

ALTER TABLE `branch_best_sellers`
  ADD PRIMARY KEY (`branch_id`,`product_id`),
  ADD KEY `idx_branch_best_seller_rank` (`branch_id`,`total_sold`);

ALTER TABLE `branch_ingredient_stocks`
  ADD PRIMARY KEY (`branch_id`,`ingredient_id`);

ALTER TABLE `branch_product_status`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_branch_product` (`branch_id`,`product_id`);

ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_customer_phone` (`phone`);

ALTER TABLE `forecast_results`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

ALTER TABLE `ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ingredient_code` (`ingredient_code`),
  ADD KEY `fk_ingredient_category` (`category_id`);

ALTER TABLE `ingredient_batches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_batch_branch_ing` (`branch_id`,`ingredient_id`),
  ADD KEY `idx_batch_expiry` (`expiry_date`),
  ADD KEY `idx_batch_remaining` (`remaining_qty`);

ALTER TABLE `ingredient_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ing_id` (`ingredient_id`),
  ADD KEY `idx_branch_ing_date` (`branch_id`,`ingredient_id`,`created_at`);

ALTER TABLE `loyalty_settings`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_code` (`order_code`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `idx_orders_branch_date` (`branch_id`,`created_at`);

ALTER TABLE `order_cancel_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cancel_req_branch_status_time` (`branch_id`,`status`,`requested_at`),
  ADD KEY `idx_cancel_req_order` (`order_id`);

ALTER TABLE `order_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `idx_product_id` (`product_id`);

ALTER TABLE `point_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pt_customer` (`customer_id`);

ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `product_code` (`product_code`),
  ADD KEY `category_id` (`category_id`);

ALTER TABLE `product_combo_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_combo_parent` (`combo_product_id`),
  ADD KEY `idx_combo_child` (`child_product_id`);

ALTER TABLE `product_recipes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `ingredient_id` (`ingredient_id`);

ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `table_id` (`table_id`),
  ADD KEY `customer_id` (`customer_id`);

ALTER TABLE `reservation_cancel_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_res_cancel_reservation` (`reservation_id`),
  ADD KEY `idx_res_cancel_branch_status` (`branch_id`,`status`),
  ADD KEY `idx_res_cancel_requested_at` (`requested_at`);

ALTER TABLE `rewards`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `schema_migrations`
  ADD PRIMARY KEY (`migration_key`);

ALTER TABLE `shifts`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_key`);

ALTER TABLE `tables`
  ADD PRIMARY KEY (`id`),
  ADD KEY `area_id` (`area_id`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

ALTER TABLE `areas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `audit_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `branches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `branch_product_status`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `forecast_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ingredients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ingredient_batches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ingredient_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `order_cancel_requests`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `order_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `point_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `product_combo_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `product_recipes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `reservation_cancel_requests`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `rewards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `shifts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `tables`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `forecast_results`
  ADD CONSTRAINT `forecast_results_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

ALTER TABLE `ingredients`
  ADD CONSTRAINT `fk_ingredient_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);

ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL;

ALTER TABLE `order_details`
  ADD CONSTRAINT `order_details_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_details_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

ALTER TABLE `point_transactions`
  ADD CONSTRAINT `fk_pt_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE;

ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;

ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`table_id`) REFERENCES `tables` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL;

ALTER TABLE `tables`
  ADD CONSTRAINT `tables_ibfk_1` FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`) ON DELETE CASCADE;
SET FOREIGN_KEY_CHECKS=1;
