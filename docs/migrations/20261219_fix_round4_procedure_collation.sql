DROP PROCEDURE IF EXISTS sp_round4_seed_demo_floor;
DELIMITER $$
CREATE PROCEDURE sp_round4_seed_demo_floor (
    IN p_branch_code VARCHAR(20),
    IN p_area_name VARCHAR(100),
    IN p_table_prefix VARCHAR(12),
    IN p_table_count INT
)
BEGIN
    DECLARE v_branch_id INT DEFAULT NULL;
    DECLARE v_area_id INT DEFAULT NULL;
    DECLARE v_i INT DEFAULT 1;
    DECLARE v_table_name VARCHAR(50);

    SELECT id INTO v_branch_id
      FROM branches
     WHERE branch_code COLLATE utf8mb4_unicode_ci = p_branch_code COLLATE utf8mb4_unicode_ci
       AND status = 1
     LIMIT 1;

    IF v_branch_id IS NOT NULL THEN
        INSERT INTO areas (branch_id, area_name, status, created_at)
        SELECT v_branch_id, p_area_name, 1, NOW()
         WHERE NOT EXISTS (
             SELECT 1 FROM areas
              WHERE branch_id = v_branch_id
                AND area_name COLLATE utf8mb4_unicode_ci = p_area_name COLLATE utf8mb4_unicode_ci
         );

        SELECT id INTO v_area_id
          FROM areas
         WHERE branch_id = v_branch_id
           AND area_name COLLATE utf8mb4_unicode_ci = p_area_name COLLATE utf8mb4_unicode_ci
         ORDER BY id ASC LIMIT 1;

        WHILE v_i <= GREATEST(0, LEAST(p_table_count, 40)) DO
            SET v_table_name = CONCAT('Bàn ', p_table_prefix, '-', LPAD(v_i, 2, '0'));
            INSERT INTO tables (area_id, table_name, table_type, status, created_at)
            SELECT v_area_id, v_table_name, 'dine_in', 0, NOW()
             WHERE NOT EXISTS (
                 SELECT 1 FROM tables
                  WHERE area_id = v_area_id
                    AND table_name COLLATE utf8mb4_unicode_ci = v_table_name COLLATE utf8mb4_unicode_ci
             );
            SET v_i = v_i + 1;
        END WHILE;
    END IF;
END$$
DELIMITER ;
