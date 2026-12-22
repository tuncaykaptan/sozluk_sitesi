USE sozluk;

DROP PROCEDURE IF EXISTS tmp_apply_admin_panel_migration;
DELIMITER $$
CREATE PROCEDURE tmp_apply_admin_panel_migration()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'examples' AND column_name = 'is_active'
    ) THEN
        ALTER TABLE examples ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE() AND table_name = 'examples'
          AND constraint_name = 'chk_examples_active' AND constraint_type = 'CHECK'
    ) THEN
        ALTER TABLE examples ADD CONSTRAINT chk_examples_active CHECK (is_active IN (0, 1));
    END IF;
END$$
DELIMITER ;

CALL tmp_apply_admin_panel_migration();
DROP PROCEDURE tmp_apply_admin_panel_migration;

GRANT UPDATE (status) ON sozluk.users TO 'sozluk_application';
