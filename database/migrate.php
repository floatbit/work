<?php
// Run from the command line: php database/migrate.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$c = require __DIR__ . '/../config/database.php';
$address = $c['socket'] ? 'unix_socket=' . $c['socket'] : 'host=' . $c['host'] . ';port=' . $c['port'];
$db = new PDO('mysql:' . $address . ';dbname=' . $c['database'] . ';charset=utf8mb4', $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE IF NOT EXISTS boards (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("INSERT IGNORE INTO boards (id, name) VALUES (1, 'My board')");
$column = $db->query("SHOW COLUMNS FROM items LIKE 'board_id'")->fetch();
if (!$column) {
    $db->exec('ALTER TABLE items ADD board_id BIGINT UNSIGNED NOT NULL DEFAULT 1, ADD INDEX board_items_order (board_id, type, position, id), ADD CONSTRAINT items_board FOREIGN KEY (board_id) REFERENCES boards(id)');
}
if (!$db->query("SHOW COLUMNS FROM items LIKE 'tags'")->fetch()) $db->exec('ALTER TABLE items ADD tags TEXT DEFAULT NULL');
$db->exec("CREATE TABLE IF NOT EXISTS board_tags (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, board_id BIGINT UNSIGNED NOT NULL, name VARCHAR(40) NOT NULL, last_used_at DATETIME(6) NOT NULL, UNIQUE KEY board_tag (board_id, name), CONSTRAINT tag_board FOREIGN KEY (board_id) REFERENCES boards(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec("CREATE TABLE IF NOT EXISTS global_tags (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(40) NOT NULL, last_used_at DATETIME(6) NOT NULL, UNIQUE KEY tag_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec("INSERT INTO global_tags (name, last_used_at) SELECT name, MAX(last_used_at) FROM board_tags GROUP BY name ON DUPLICATE KEY UPDATE last_used_at=GREATEST(global_tags.last_used_at, VALUES(last_used_at))");
$db->exec(file_get_contents(__DIR__ . '/time-schema.sql'));
$stateColumn=$db->query("SHOW COLUMNS FROM time_entries LIKE 'state'")->fetch(PDO::FETCH_ASSOC);
if (strpos($stateColumn['Type'], 'disabled') === false) $db->exec("ALTER TABLE time_entries MODIFY state ENUM('scheduled','ringing','done','disabled') NOT NULL DEFAULT 'scheduled'");
if (!$db->query("SHOW COLUMNS FROM time_entries LIKE 'duration_ms'")->fetch()) $db->exec('ALTER TABLE time_entries ADD duration_ms BIGINT UNSIGNED DEFAULT NULL');
$db->exec("UPDATE time_entries SET duration_ms=GREATEST(60000, ROUND((due_ms - UNIX_TIMESTAMP(created_at)*1000)/60000)*60000) WHERE kind='timer' AND duration_ms IS NULL");
$db->exec(file_get_contents(__DIR__ . '/attachment-schema.sql'));
if (!$db->query("SHOW COLUMNS FROM items LIKE 'pinned'")->fetch()) $db->exec('ALTER TABLE items ADD pinned TINYINT(1) NOT NULL DEFAULT 0');
echo "Boards, tags, timers, alarms, attachments and pins ready. Existing cards preserved on My board.\n";

if (!$db->query("SHOW COLUMNS FROM items LIKE 'checklist'")->fetch()) $db->exec('ALTER TABLE items ADD checklist TEXT DEFAULT NULL');
if (!$db->query("SHOW COLUMNS FROM items LIKE 'deleted_at'")->fetch()) $db->exec('ALTER TABLE items ADD deleted_at DATETIME DEFAULT NULL, ADD undo_token VARCHAR(64) DEFAULT NULL');
$db->exec("CREATE TABLE IF NOT EXISTS scratchpad (id TINYINT PRIMARY KEY, content MEDIUMTEXT NOT NULL, version INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("INSERT IGNORE INTO scratchpad (id,content) VALUES (1,'')");
echo "Checklists, undo delete and scratchpad ready.\n";

$db->exec(file_get_contents(__DIR__ . '/settings-schema.sql'));
echo "Shared application settings and eyedropper image ready.\n";

if (!$db->query("SHOW COLUMNS FROM items LIKE 'archived'")->fetch()) $db->exec('ALTER TABLE items ADD archived TINYINT(1) NOT NULL DEFAULT 0');
echo "Note archiving ready.\n";

if (!$db->query("SHOW COLUMNS FROM items LIKE 'link_group'")->fetch()) $db->exec("ALTER TABLE items ADD link_group VARCHAR(40) DEFAULT NULL, ADD link_group_name VARCHAR(100) DEFAULT NULL, ADD link_group_collapsed TINYINT(1) NOT NULL DEFAULT 0");
echo "Link groups ready.\n";

if (!$db->query("SHOW COLUMNS FROM items LIKE 'link_kind'")->fetch()) $db->exec("ALTER TABLE items ADD link_kind ENUM('url','snippet') NOT NULL DEFAULT 'url'");
echo "Snippets ready.\n";

$db->exec(file_get_contents(__DIR__ . '/theme-paths-schema.sql'));
echo "Theme path presets ready.\n";

$db->exec(file_get_contents(__DIR__ . '/ssh-commands-schema.sql'));
echo "SSH command presets ready.\n";

$db->exec(file_get_contents(__DIR__ . '/server-access-schema.sql'));
$db->beginTransaction();
$q=$db->prepare('INSERT IGNORE INTO work_migrations (name) VALUES (?)');$q->execute(['server-access-presets-v1']);
if($q->rowCount()){
 $db->exec("INSERT IGNORE INTO server_access_presets (ssh_command,app_name,theme_name,entry_hash) SELECT '',app_name,theme_name,SHA2(CONCAT('',CHAR(0),app_name,CHAR(0),theme_name),256) FROM theme_path_presets");
 $db->exec("INSERT IGNORE INTO server_access_presets (ssh_command,app_name,theme_name,entry_hash) SELECT command,'','',SHA2(CONCAT(command,CHAR(0),'',CHAR(0),''),256) FROM ssh_command_presets");
}
$db->commit();
echo "Combined server entries ready; existing presets preserved.\n";
