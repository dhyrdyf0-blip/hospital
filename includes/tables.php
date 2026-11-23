<?php
/** Server-side table state. All SQL and field names come from application code. */
function table_param(string $name, string $default = ''): string {
    return isset($_GET[$name]) && is_string($_GET[$name]) ? $_GET[$name] : $default;
}

function table_expression(PDO $pdo, string $field): string {
    if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $field)) throw new InvalidArgumentException('Invalid table field');
    $column = 'grid_data.`'.$field.'`';
    $labels = [];
    if ($field === 'status') foreach (status_definitions() as $key=>$definition) $labels[$key] = $definition[1];
    if ($field === 'role') foreach (['admin','doctor','reception','pharmacist','accountant','lab'] as $role) $labels[$role] = display_label($role);
    if ($field === 'gender') $labels = ['male'=>'ذكر','female'=>'أنثى'];
    if ($field === 'is_active') $labels = ['1'=>'فعال','0'=>'موقوف'];
    if (!$labels) return $column;
    $expression = 'CASE '.$column;
    foreach ($labels as $key=>$label) $expression .= ' WHEN '.$pdo->quote((string)$key).' THEN '.$pdo->quote($label);
    return $expression.' ELSE CAST('.$column.' AS CHAR) END';
}

function paginate_table(PDO $pdo, string $sql, array $columns, string $prefix, string $label, array $default_order): array {
    $size = (int)table_param($prefix.'_size', '10');
    if (!in_array($size, [10,25,50], true)) $size = 10;
    $search = trim(table_param($prefix.'_q'));
    $search = preg_match('/^.{0,150}/us', $search, $match) ? $match[0] : '';
    $sort = table_param($prefix.'_sort');
    if (!array_key_exists($sort, $columns) || $sort === '__actions') $sort = '';
    $direction = table_param($prefix.'_dir') === 'desc' ? 'desc' : 'asc';
    $from = ' FROM ('.$sql.') AS grid_data';
    $total = (int)$pdo->query('SELECT COUNT(*)'.$from)->fetchColumn();
    $parameters = [];
    $conditions = [];
    if ($search !== '') {
        $term = '%'.str_replace(['!','%','_'], ['!!','!%','!_'], $search).'%';
        foreach (array_keys($columns) as $field) {
            if ($field === '__actions') continue;
            $placeholder = 'search_'.count($parameters);
            $conditions[] = 'CAST('.table_expression($pdo, $field).' AS CHAR) LIKE :'.$placeholder." ESCAPE '!'";
            $parameters[$placeholder] = $term;
        }
    }
    $where = $conditions ? ' WHERE ('.implode(' OR ', $conditions).')' : '';
    $counter = $pdo->prepare('SELECT COUNT(*)'.$from.$where);
    $counter->execute($parameters);
    $filtered = (int)$counter->fetchColumn();
    $pages = max(1, (int)ceil($filtered / $size));
    $page = filter_var(table_param($prefix.'_page', '1'), FILTER_VALIDATE_INT) ?: 1;
    $page = max(1, min($page, $pages));
    $order = [];
    if ($sort !== '') $order[] = table_expression($pdo, $sort).' '.strtoupper($direction);
    foreach ($default_order as $field=>$dir) {
        if (!in_array($dir, ['asc','desc'], true)) throw new InvalidArgumentException('Invalid table order');
        $order[] = table_expression($pdo, $field).' '.strtoupper($dir);
    }
    $statement = $pdo->prepare('SELECT grid_data.*'.$from.$where.' ORDER BY '.implode(', ', $order).' LIMIT :page_limit OFFSET :page_offset');
    foreach ($parameters as $name=>$value) $statement->bindValue(':'.$name, $value, PDO::PARAM_STR);
    $statement->bindValue(':page_limit', $size, PDO::PARAM_INT);
    $statement->bindValue(':page_offset', ($page - 1) * $size, PDO::PARAM_INT);
    $statement->execute();
    return ['rows'=>$statement->fetchAll(), 'total'=>$total, 'filtered'=>$filtered, 'page'=>$page, 'pages'=>$pages, 'size'=>$size, 'q'=>$search, 'sort'=>$sort, 'dir'=>$direction, 'columns'=>$columns, 'prefix'=>$prefix, 'label'=>$label, 'id'=>'table-'.$prefix];
}

function table_query_state(): array {
    return array_filter($_GET, fn($value, $key)=>is_string($value) && ($key==='module' || (bool)preg_match('/^[a-z]+_(q|sort|dir|size|page)$/', $key)), ARRAY_FILTER_USE_BOTH);
}

function table_url(array $table, array $changes): string {
    $query = table_query_state();
    foreach ($changes as $key=>$value) $query[$table['prefix'].'_'.$key] = $value;
    return '?'.http_build_query($query).'#'.$table['id'];
}

function render_table_controls(array $table): void {
    $prefix = $table['prefix'];
    echo '<form class="table-tools" method="get" action="'.e($_SERVER['SCRIPT_NAME']).'#'.e($table['id']).'" role="search" aria-label="بحث في '.e($table['label']).'">';
    foreach (table_query_state() as $key=>$value) {
        if (in_array($key, [$prefix.'_q',$prefix.'_size',$prefix.'_page'], true)) continue;
        echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
    }
    echo '<input type="hidden" name="'.e($prefix).'_page" value="1"><label class="table-length-label">عرض <select class="table-length" name="'.e($prefix).'_size" aria-label="عدد السجلات لكل صفحة — '.e($table['label']).'">';
    foreach ([10,25,50] as $size) echo '<option value="'.$size.'"'.($table['size']===$size ? ' selected' : '').'>'.$size.'</option>';
    echo '</select> سجلات</label><div class="table-search"><label class="sr-only" for="'.e($prefix).'_q">بحث في '.e($table['label']).'</label><input id="'.e($prefix).'_q" type="search" name="'.e($prefix).'_q" value="'.e($table['q']).'" placeholder="ابحث في السجلات…" maxlength="150"><button class="btn small" type="submit">بحث</button>';
    if ($table['q'] !== '') echo '<a class="table-reset" href="'.e(table_url($table, ['q'=>'','page'=>1])).'">مسح البحث</a>';
    echo '</div></form>';
}

function render_table_header(array $table): void {
    echo '<thead><tr>';
    foreach ($table['columns'] as $field=>$label) {
        if ($field === '__actions') { echo '<th scope="col">'.e($label).'</th>'; continue; }
        $active = $table['sort'] === $field;
        $direction = $active && $table['dir']==='asc' ? 'desc' : 'asc';
        $aria = $active ? ($table['dir']==='asc' ? 'ascending' : 'descending') : 'none';
        echo '<th scope="col" aria-sort="'.$aria.'"><a class="column-sort" href="'.e(table_url($table, ['sort'=>$field,'dir'=>$direction,'page'=>1])).'">'.e($label).'<span class="sort-indicator" aria-hidden="true">'.($active ? ($table['dir']==='asc' ? '↑' : '↓') : '↕').'</span><span class="sr-only"> — ترتيب '.($direction==='asc' ? 'تصاعدي' : 'تنازلي').'</span></a></th>';
    }
    echo '</tr></thead>';
}

function render_table_pagination(array $table): void {
    $first = $table['filtered'] ? ($table['page'] - 1) * $table['size'] + 1 : 0;
    $last = min($table['page'] * $table['size'], $table['filtered']);
    echo '<div class="table-footer"><p class="table-info">عرض <b dir="ltr">'.$first.'–'.$last.'</b> من <b>'.$table['filtered'].'</b> سجل'.($table['q']!=='' ? ' (من أصل '.$table['total'].')' : '').'<span class="page-summary">الصفحة '.$table['page'].' من '.$table['pages'].'</span></p><nav class="pagination" aria-label="صفحات '.e($table['label']).'">';
    $link = function(int $number, string $label, bool $disabled = false) use ($table): void {
        $class = 'page-link'.(in_array($label, ['الأولى','الأخيرة'], true) ? ' page-edge' : '');
        if ($disabled) echo '<span class="'.$class.' disabled" aria-disabled="true">'.e($label).'</span>';
        else echo '<a class="'.$class.'" href="'.e(table_url($table, ['page'=>$number])).'" aria-label="'.e($label).'">'.e($label).'</a>';
    };
    $link(1, 'الأولى', $table['page']===1);
    $link(max(1, $table['page']-1), 'السابق', $table['page']===1);
    $numbers = array_unique(array_merge([1], range(max(1, $table['page']-2), min($table['pages'], $table['page']+2)), [$table['pages']]));
    sort($numbers);
    $previous = 0;
    foreach ($numbers as $number) {
        if ($number > $previous+1) echo '<span class="page-ellipsis" aria-hidden="true">…</span>';
        if ($number===$table['page']) echo '<span class="page-link current" aria-current="page" aria-label="الصفحة '.$number.'">'.$number.'</span>';
        else echo '<a class="page-link" href="'.e(table_url($table, ['page'=>$number])).'" aria-label="الصفحة '.$number.'">'.$number.'</a>';
        $previous = $number;
    }
    $link(min($table['pages'], $table['page']+1), 'التالي', $table['page']===$table['pages']);
    $link($table['pages'], 'الأخيرة', $table['page']===$table['pages']);
    echo '</nav></div>';
}
