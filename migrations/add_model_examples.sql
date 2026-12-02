-- Model reference photos are local PNG paths plus captions. No existing data is rewritten.
-- Select the journal database before running this idempotent migration.
SET @model_examples_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'setup_models' AND COLUMN_NAME = 'reference_images_json'),
  'SELECT 1',
  'ALTER TABLE setup_models ADD COLUMN reference_images_json LONGTEXT NULL'
);
PREPARE model_examples_migration FROM @model_examples_sql;
EXECUTE model_examples_migration;
DEALLOCATE PREPARE model_examples_migration;
