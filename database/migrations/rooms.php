<?php
declare(strict_types=1);

/** Add room identity within departments, without assigning any existing room by guesswork. */
function hospital_rooms_migrate(PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'department_id'")->fetch()) {
        $pdo->exec('ALTER TABLE rooms ADD COLUMN department_id INT NULL');
    }
    $indexes=$pdo->query("SELECT INDEX_NAME AS name, NON_UNIQUE AS non_unique, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_list FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rooms' GROUP BY INDEX_NAME,NON_UNIQUE")->fetchAll(PDO::FETCH_ASSOC);
    if (!array_filter($indexes, fn($index)=>(int)$index['non_unique']===0 && $index['columns_list']==='room_number,department_id')) {
        // Add the narrower uniqueness guarantee before removing the old global one.
        $pdo->exec('ALTER TABLE rooms ADD UNIQUE KEY uq_room_number_department (room_number,department_id)');
    }
    $hasFk=$pdo->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rooms' AND COLUMN_NAME='department_id' AND REFERENCED_TABLE_NAME='departments' AND REFERENCED_COLUMN_NAME='id'")->fetchColumn();
    if (!(int)$hasFk) $pdo->exec('ALTER TABLE rooms ADD CONSTRAINT fk_room_department FOREIGN KEY(department_id) REFERENCES departments(id)');
    foreach ($indexes as $index) {
        if ((int)$index['non_unique']===0 && $index['columns_list']==='room_number' && $index['name']!=='PRIMARY') {
            // The legacy schema auto-names this index room_number; support renamed installations too.
            $pdo->exec('ALTER TABLE rooms DROP INDEX `'.str_replace('`','``',$index['name']).'`');
        }
    }
}
