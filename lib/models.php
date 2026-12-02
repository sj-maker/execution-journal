<?php
declare(strict_types=1);

class ModelConflictException extends RuntimeException {}
require_once __DIR__ . '/model_images.php';

/** Reusable setup definitions. Trading rules belong to the user's models. */
function modelTextValue(array $input, string $key, int $limit, bool $required = false): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) || preg_match('//u', $value) !== 1 || str_contains($value, "\0")) {
        throw new InvalidArgumentException('模型字段 ' . $key . ' 必须为有效文本。');
    }
    $value = trim($value);
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
    if (($required && $value === '') || $length > $limit) {
        throw new InvalidArgumentException('模型字段 ' . $key . ' 不能为空或超过 ' . $limit . ' 个字符。');
    }
    return $value;
}

function modelPositiveInteger(mixed $value, string $label, int $maximum = PHP_INT_MAX): int
{
    if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,17}$/D', (string) $value)
        || (float) $value > $maximum) {
        throw new InvalidArgumentException($label . ' 无效。');
    }
    return (int) $value;
}

/** Validate and normalize a rule list without relying on any particular strategy. */
function normalizeModelRules(mixed $rules): array
{
    if (!is_array($rules) || !array_is_list($rules) || count($rules) < 1 || count($rules) > 12) {
        throw new InvalidArgumentException('请设置 1 至 12 项模型核查标准。');
    }
    $normalized = [];
    $ids = [];
    $total = 0;
    foreach ($rules as $index => $rule) {
        if (!is_array($rule) || array_is_list($rule)) {
            throw new InvalidArgumentException('第 ' . ($index + 1) . ' 项核查标准格式无效。');
        }
        $id = $rule['id'] ?? null;
        if (!is_string($id) || !preg_match('/^[A-Za-z_-][A-Za-z0-9_-]{0,39}$/D', $id) || isset($ids[$id])) {
            throw new InvalidArgumentException('核查标准编号必须唯一，以字母、下划线或短横线开头，且只能包含字母、数字、下划线或短横线。');
        }
        $label = modelTextValue($rule, 'label', 180, true);
        if (preg_match('/[\r\n\t]/', $label)) {
            throw new InvalidArgumentException('核查标准标题请使用单行文本。');
        }
        $description = modelTextValue($rule, 'description', 1000);
        $weight = modelPositiveInteger($rule['weight'] ?? null, '核查标准权重', 100);
        $violation = $rule['violation'] ?? 'NONE';
        if (!is_string($violation) || !in_array($violation, ['NONE', 'FOMO_CHASE', 'EARLY_BE_PANIC'], true)) {
            throw new InvalidArgumentException('请选择有效的行为违规关联。');
        }
        $ids[$id] = true;
        $total += $weight;
        $normalized[] = ['id' => $id, 'label' => $label, 'description' => $description, 'weight' => $weight, 'violation' => $violation];
    }
    if ($total !== 100) {
        throw new InvalidArgumentException('全部核查标准的权重必须合计为 100 分，当前为 ' . $total . ' 分。');
    }
    return $normalized;
}

function normalizeModelInput(array $input): array
{
    $name = modelTextValue($input, 'name', 80, true);
    if (preg_match('/[\r\n\t]/', $name)) {
        throw new InvalidArgumentException('模型名称请使用单行文本。');
    }
    $result = ['name' => $name, 'description' => modelTextValue($input, 'description', 12000), 'rules' => normalizeModelRules($input['rules'] ?? null)];
    if (array_key_exists('id', $input) && $input['id'] !== null && $input['id'] !== '') {
        $result['id'] = modelPositiveInteger($input['id'], '模型编号');
        $result['version'] = modelPositiveInteger($input['version'] ?? null, '模型版本', 2147483646);
    }
    return $result;
}

/** Idempotent, serialized upgrade. Never deletes or rewrites existing trades. */
function ensureModelSchema(PDO $pdo): void
{
    static $checked = null;
    $checked ??= new WeakMap();
    if (isset($checked[$pdo])) {
        return;
    }
    if ($pdo->inTransaction()) {
        throw new RuntimeException('模型数据库升级必须在交易保存事务开始前完成。');
    }
    $databaseQuery = $pdo->prepare('SELECT DATABASE()');
    $databaseQuery->execute();
    $database = $databaseQuery->fetchColumn();
    if (!is_string($database) || $database === '') {
        throw new RuntimeException('请先选择 execution_journal 数据库。');
    }
    $lockName = 'execution_model_schema_' . substr(hash('sha256', $database), 0, 24);
    $lock = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout)');
    $lock->execute(['lock_name' => $lockName, 'timeout' => 15]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('模型库正在初始化，请稍后重试。');
    }
    try {
        $pdo->prepare("CREATE TABLE IF NOT EXISTS setup_models (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(80) NOT NULL,
            description TEXT NOT NULL,
            rules_json LONGTEXT NOT NULL,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_setup_models_active (is_active, name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
        $modelImages = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name');
        $modelImages->execute(['schema_name' => $database, 'table_name' => 'setup_models', 'column_name' => 'reference_images_json']);
        if ((int) $modelImages->fetchColumn() === 0) {
            $pdo->prepare('ALTER TABLE setup_models ADD COLUMN reference_images_json LONGTEXT NULL')->execute();
        }
        $table = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name');
        $table->execute(['schema_name' => $database, 'table_name' => 'trades']);
        if ((int) $table->fetchColumn() !== 1) {
            throw new RuntimeException('请先导入 setup.sql，创建交易表后再使用模型库。');
        }
        // All SQL identifiers and definitions below are fixed application constants.
        $columns = [
            'model_id' => 'ALTER TABLE trades ADD COLUMN model_id BIGINT UNSIGNED NULL',
            'model_snapshot' => 'ALTER TABLE trades ADD COLUMN model_snapshot LONGTEXT NULL',
            'self_checks' => 'ALTER TABLE trades ADD COLUMN self_checks LONGTEXT NULL',
            'evaluation_source' => "ALTER TABLE trades ADD COLUMN evaluation_source VARCHAR(16) NOT NULL DEFAULT 'LINK'",
        ];
        $hasColumn = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name');
        foreach ($columns as $column => $sql) {
            $hasColumn->execute(['schema_name' => $database, 'table_name' => 'trades', 'column_name' => $column]);
            if ((int) $hasColumn->fetchColumn() === 0) {
                $pdo->prepare($sql)->execute();
            }
        }
        $hasIndex = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = :schema_name AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name');
        $hasIndex->execute(['schema_name' => $database, 'table_name' => 'trades', 'index_name' => 'idx_trades_model']);
        if ((int) $hasIndex->fetchColumn() === 0) {
            $pdo->prepare('ALTER TABLE trades ADD INDEX idx_trades_model (model_id, trade_time)')->execute();
        }
        $checked[$pdo] = true;
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $release->execute(['lock_name' => $lockName]);
    }
}

function publicSetupModel(array $row): array
{
    $rules = json_decode((string) $row['rules_json'], true, 32, JSON_THROW_ON_ERROR);
    return ['id' => (int) $row['id'], 'name' => $row['name'], 'description' => $row['description'], 'rules' => normalizeModelRules($rules), 'reference_images' => storedModelExamples($row), 'version' => (int) $row['version'], 'is_active' => (int) $row['is_active'], 'created_at' => $row['created_at'], 'updated_at' => $row['updated_at']];
}

function listSetupModels(PDO $pdo, bool $includeArchived = true): array
{
    ensureModelSchema($pdo);
    $query = $pdo->prepare('SELECT * FROM setup_models' . ($includeArchived ? '' : ' WHERE is_active = :active') . ' ORDER BY is_active DESC, name ASC, id ASC');
    $query->execute($includeArchived ? [] : ['active' => 1]);
    return array_map('publicSetupModel', $query->fetchAll(PDO::FETCH_ASSOC));
}

function findSetupModel(PDO $pdo, int $id): ?array
{
    ensureModelSchema($pdo);
    $query = $pdo->prepare('SELECT * FROM setup_models WHERE id = :id');
    $query->execute(['id' => $id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : publicSetupModel($row);
}

function saveSetupModel(PDO $pdo, array $input, array $uploadGroup = []): array
{
    $model = normalizeModelInput($input);
    ensureModelSchema($pdo);
    $before = isset($model['id']) ? findSetupModel($pdo, $model['id']) : null;
    if (isset($model['id']) && (!$before || !$before['is_active'] || $before['version'] !== $model['version'])) {
        throw new ModelConflictException('模型不存在、已归档或已被其他页面更新，请重新打开最新版本。');
    }
    $images = retainedModelExamples($input, $before['reference_images'] ?? []);
    $files = modelExampleUploads($uploadGroup);
    if (count($images) + count($files) > MODEL_EXAMPLE_LIMIT) throw new InvalidArgumentException('每个模型最多保存 4 张示例图。');
    $captions = $input['new_image_captions'] ?? array_fill(0, count($files), '');
    if (!is_array($captions) || !array_is_list($captions) || count($captions) !== count($files)) throw new InvalidArgumentException('示例图说明与上传图片数量不一致。');
    $captions = array_map(static fn($caption) => modelTextValue(['caption' => $caption], 'caption', 160), $captions);
    $newPaths = [];
    try {
        if ($files) require_once __DIR__ . '/media.php';
        foreach ($files as $index => $file) {
            $path = archiveUploadedScreenshot($file);
            $newPaths[] = $path;
            $images[] = ['path' => $path, 'caption' => $captions[$index]];
        }
        $parameters = ['name' => $model['name'], 'description' => $model['description'], 'rules_json' => json_encode($model['rules'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'reference_images_json' => json_encode($images, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        if (isset($model['id'])) {
            $query = $pdo->prepare('UPDATE setup_models SET name = :name, description = :description, rules_json = :rules_json, reference_images_json = :reference_images_json, version = version + 1 WHERE id = :id AND version = :version AND is_active = 1');
            $query->execute($parameters + ['id' => $model['id'], 'version' => $model['version']]);
            if ($query->rowCount() !== 1) throw new ModelConflictException('模型不存在或已被其他页面更新，请重新打开最新版本再保存。');
            $id = $model['id'];
        } else {
            $query = $pdo->prepare('INSERT INTO setup_models (name, description, rules_json, reference_images_json) VALUES (:name, :description, :rules_json, :reference_images_json)');
            $query->execute($parameters);
            $id = (int) $pdo->lastInsertId();
        }
    } catch (Throwable $error) {
        discardNewModelExamples($newPaths);
        throw $error;
    }
    return findSetupModel($pdo, $id) ?? throw new RuntimeException('模型已保存，请刷新模型库。');
}

function archiveSetupModel(PDO $pdo, array $input): array
{
    $id = modelPositiveInteger($input['id'] ?? null, '模型编号');
    $version = modelPositiveInteger($input['version'] ?? null, '模型版本', 2147483646);
    ensureModelSchema($pdo);
    $query = $pdo->prepare('UPDATE setup_models SET is_active = :inactive, version = version + 1 WHERE id = :id AND version = :version');
    $query->execute(['inactive' => 0, 'id' => $id, 'version' => $version]);
    if ($query->rowCount() !== 1) {
        throw new ModelConflictException('模型不存在或已被更新，请刷新模型库后再归档。');
    }
    return findSetupModel($pdo, $id) ?? throw new RuntimeException('模型已归档，请刷新模型库。');
}

function modelArrayValue(mixed $value): array
{
    if (is_string($value)) {
        $value = json_decode($value, true);
    }
    return is_array($value) ? $value : [];
}

/** Score against the stored model version, never against a later library edit. */
function scoreModelTrade(array $trade, ?int $minutes = null): array
{
    $snapshot = modelArrayValue($trade['model_snapshot'] ?? null);
    $rules = normalizeModelRules($snapshot['rules'] ?? null);
    $self = modelArrayValue($trade['self_checks'] ?? null);
    $checks = modelArrayValue($trade['ai_checks'] ?? null);
    if ($minutes === null && isset($trade['time_since_last_loss_mins'])) {
        $minutes = (int) $trade['time_since_last_loss_mins'];
    }
    $emotion = $trade['self_emotion_tag'] ?? $trade['emotion_tag'] ?? 'CALM';
    $revenge = ($minutes !== null && $minutes >= 0 && $minutes < 15) || $emotion === 'REVENGE';
    $fomo = $emotion === 'FOMO_CHASE';
    $early = $emotion === 'EARLY_BE_PANIC';
    $effective = [];
    $score = 0;
    foreach ($rules as $rule) {
        $id = $rule['id'];
        $effective[$id] = (int) (in_array($self[$id] ?? false, [true, 1, '1'], true) && ($checks[$id] ?? 'UNKNOWN') !== 'FAIL');
        $score += $effective[$id] ? $rule['weight'] : 0;
        if (!$effective[$id] && $rule['violation'] === 'FOMO_CHASE') {
            $fomo = true;
        }
        if (!$effective[$id] && $rule['violation'] === 'EARLY_BE_PANIC') {
            $early = true;
        }
    }
    $score = max(0, min(100, $score - ($revenge ? 50 : 0) - ($fomo ? 40 : 0) - ($early ? 15 : 0)));
    $derivedEmotion = $revenge ? 'REVENGE' : ($fomo ? 'FOMO_CHASE' : ($early ? 'EARLY_BE_PANIC' : $emotion));
    return ['score' => $score, 'emotion' => $derivedEmotion, 'effective_flags' => $effective, 'revenge' => $revenge, 'fomo' => $fomo, 'early' => $early];
}
