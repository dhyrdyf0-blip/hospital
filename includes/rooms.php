<?php
declare(strict_types=1);

function hospital_room_labels_sql(): string {
    return "CONCAT('غرفة ',r.room_number,' — ',COALESCE(NULLIF(TRIM(d.name),''),'القسم غير معيّن'),' — ',COALESCE(NULLIF(TRIM(r.room_type),''),'النوع غير معيّن'))";
}

/** Available rooms plus the current room when editing an existing admission. */
function hospital_room_options(PDO $pdo, ?int $currentId = null, bool $onlyAvailable = true): array {
    $sql='SELECT r.id,'.hospital_room_labels_sql().' AS label FROM rooms r LEFT JOIN departments d ON d.id=r.department_id WHERE r.archived_at IS NULL';
    $parameters=[];
    if ($onlyAvailable) {
        $sql.=" AND (r.status='available'";
        if ($currentId!==null) { $sql.=' OR r.id=?'; $parameters[]=$currentId; }
        $sql.=')';
    }
    $sql.=' ORDER BY r.room_number,d.name,r.id';
    $statement=$pdo->prepare($sql);$statement->execute($parameters);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
